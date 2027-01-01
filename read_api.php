<?php
/**
 * /var/www/html/mboard/read_api.php — Official mBoard Read API, assRead Drafts Mailbox & MCR Core Telemetry Bridge.
 *
 * Exposes:
 *  - GET  ?action=list               : Strictly APPROVED readable transcripts (consumed by iLearn Bridge & external tools)
 *  - GET  ?action=get&board_id=...   : Single approved readable Markdown note + board metadata
 *  - GET  ?action=drafts             : Full assRead Drafts Mailbox (pending drafts, redo requests, approved notes)
 *  - POST ?action=save_draft         : Human edits draft markdown or optional course_tag before approval
 *  - POST ?action=approve            : Human approves draft -> publishes to published_reads/ -> immediately live in iLearn Bridge!
 *  - POST ?action=request_redo       : Human requests assRead Do-Over with specific correction comment
 *  - GET  ?action=agent_config       : Fetches live assWrite/assRead config from MCR Core (graceful offline defaults!)
 *  - POST ?action=telemetry          : Batched low-data assWrite telemetry relay to MCR Core Operations
 */

$remoteIp = (string)($_SERVER['REMOTE_ADDR'] ?? '');
$isLocal = ($remoteIp === '127.0.0.1' || $remoteIp === '::1');
if (!$isLocal) {
    require_once('/var/www/html/ci_guard.php');
}
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

$dataDir = __DIR__ . '/data';
$dbPath  = $dataDir . '/mboard.db';
$pubDir  = $dataDir . '/published_reads';
if (!is_dir($pubDir)) {
    @mkdir($pubDir, 0777, true);
    @chmod($pubDir, 0777);
}

function mboardReadsDb(string $dbPath): PDO {
    $pdo = new PDO('sqlite:' . $dbPath);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('PRAGMA synchronous = NORMAL');
    $pdo->exec('PRAGMA busy_timeout = 10000');
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS board_reads (
            board_id TEXT PRIMARY KEY,
            board_title TEXT NOT NULL,
            board_version INTEGER NOT NULL DEFAULT 1,
            content_hash TEXT NOT NULL DEFAULT '',
            status TEXT NOT NULL DEFAULT 'draft',
            course_tag TEXT NOT NULL DEFAULT '',
            draft_markdown TEXT NOT NULL DEFAULT '',
            approved_markdown TEXT NOT NULL DEFAULT '',
            diagram_count INTEGER NOT NULL DEFAULT 0,
            tile_count INTEGER NOT NULL DEFAULT 1,
            redo_comment TEXT NOT NULL DEFAULT '',
            model_used TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL,
            approved_at TEXT NOT NULL DEFAULT ''
        );
    ");
    return $pdo;
}

/**
 * Rebuild `/var/www/html/mboard/data/published_reads/` strictly from APPROVED rows
 * so iLearn Bridge (`bridge_core.php`) reads them in < 1ms with zero DB locking!
 */
function syncPublishedReadsIndex(PDO $pdo, string $pubDir): array {
    if (!is_dir($pubDir)) {
        @mkdir($pubDir, 0777, true);
        @chmod($pubDir, 0777);
    }
    $rows = $pdo->query("
        SELECT r.*, b.paper_style, b.origin, b.deleted
          FROM board_reads r
          LEFT JOIN boards b ON b.id = r.board_id
         WHERE r.status = 'approved'
           AND COALESCE(b.deleted, 0) = 0
         ORDER BY COALESCE(NULLIF(r.approved_at, ''), r.updated_at) DESC
    ")->fetchAll();

    $notes = [];
    $validFiles = ['index.json' => true];
    foreach ($rows as $r) {
        $bid = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)$r['board_id']);
        if ($bid === '') continue;
        $md = trim((string)($r['approved_markdown'] ?: $r['draft_markdown']));
        if ($md === '') continue;

        $mdFile = $bid . '.md';
        $validFiles[$mdFile] = true;
        $mdPath = $pubDir . '/' . $mdFile;
        @file_put_contents($mdPath, $md . "\n");
        @chmod($mdPath, 0666);

        $plain = trim(preg_replace('/\s+/', ' ', strip_tags(preg_replace('/[#*`>_~-]+/', ' ', $md))));
        $snippet = function_exists('mb_substr') ? mb_substr($plain, 0, 220) : substr($plain, 0, 220);
        $notes[$bid] = [
            'id'            => $bid,
            'title'         => (string)$r['board_title'],
            'course_tag'    => trim((string)$r['course_tag']),
            'paper_style'   => (string)($r['paper_style'] ?: 'diary'),
            'origin'        => (string)($r['origin'] ?: 'gateway'),
            'board_version' => (int)$r['board_version'],
            'diagram_count' => (int)$r['diagram_count'],
            'size'          => strlen($md),
            'word_count'    => str_word_count($plain),
            'snippet'       => $snippet,
            'updated_at'    => (string)($r['approved_at'] ?: $r['updated_at']),
            'board_url'     => '/mboard/#board=' . rawurlencode($bid),
        ];
    }

    // Prune stale files for unapproved/deleted boards
    foreach (@scandir($pubDir) ?: [] as $f) {
        if ($f === '.' || $f === '..' || isset($validFiles[$f])) continue;
        if (str_ends_with($f, '.md')) {
            @unlink($pubDir . '/' . $f);
        }
    }

    $idxPayload = [
        'ok'         => true,
        'version'    => 1,
        'updated_at' => gmdate('c'),
        'count'      => count($notes),
        'notes'      => $notes,
    ];
    $idxPath = $pubDir . '/index.json';
    @file_put_contents($idxPath, json_encode($idxPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    @chmod($idxPath, 0666);
    return $idxPayload;
}

function mcrCoreRequest(string $path, string $method = 'GET', ?array $body = null, float $timeout = 4.0): ?array {
    $url = 'http://127.0.0.1:8787' . $path;
    $headers = ['Accept: application/json'];
    $content = '';
    if ($method === 'POST') {
        $headers[] = 'Content-Type: application/json';
        $content = json_encode($body ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    $ctx = stream_context_create([
        'http' => [
            'method'        => $method,
            'header'        => implode("\r\n", $headers) . "\r\n",
            'content'       => $content,
            'timeout'       => $timeout,
            'ignore_errors' => true,
        ],
    ]);
    $raw = @file_get_contents($url, false, $ctx);
    if ($raw === false) return null;
    $dec = @json_decode($raw, true);
    return is_array($dec) ? $dec : null;
}

$action = trim((string)($_GET['action'] ?? 'list'));
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// ── 1. MCR CORE AGENT CONFIG & TELEMETRY PROXY (Graceful Offline Defaults!) ──
if ($action === 'agent_config') {
    $defaults = [
        'ok' => true,
        'source' => 'offline_default',
        'asswrite' => [
            'enabled'          => true,
            'trigger_zone_pct' => 76,
            'dwell_ms'         => 750,
            'scroll_lines'     => 4,
            'cooldown_ms'      => 1800,
        ],
        'assread' => ['enabled' => true, 'interval_min' => 45],
        'assquiz' => ['enabled' => false, 'status' => 'standby'],
    ];
    $live = mcrCoreRequest('/api/mboard/config', 'GET', null, 1.5);
    if ($live && !empty($live['ok'])) {
        $live['source'] = 'mcrcore';
        echo json_encode($live, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } else {
        echo json_encode($defaults, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    exit;
}

if ($action === 'telemetry' && $method === 'POST') {
    $raw = file_get_contents('php://input');
    $payload = $raw ? (@json_decode($raw, true) ?: []) : [];
    $resp = mcrCoreRequest('/api/mboard/telemetry', 'POST', is_array($payload) ? $payload : [], 2.0);
    echo json_encode($resp ?: ['ok' => true, 'offline_skipped' => true], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    $pdo = mboardReadsDb($dbPath);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'mBoard database unavailable']);
    exit;
}

// ── 2. OFFICIAL READABLE API (Approved Boards ONLY — Consumed by iLearn Bridge!) ──
if ($action === 'list') {
    $idx = syncPublishedReadsIndex($pdo, $pubDir);
    echo json_encode($idx, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'get') {
    $bid = trim((string)($_GET['board_id'] ?? ''));
    if ($bid === '') {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'board_id required']);
        exit;
    }
    $stmt = $pdo->prepare("SELECT * FROM board_reads WHERE board_id = ? AND status = 'approved' LIMIT 1");
    $stmt->execute([$bid]);
    $row = $stmt->fetch();
    if (!$row) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'Approved transcript not found']);
        exit;
    }
    echo json_encode([
        'ok'       => true,
        'board_id' => $row['board_id'],
        'title'    => $row['board_title'],
        'course'   => $row['course_tag'],
        'markdown' => $row['approved_markdown'] ?: $row['draft_markdown'],
        'meta'     => [
            'board_version' => (int)$row['board_version'],
            'diagram_count' => (int)$row['diagram_count'],
            'tile_count'    => (int)$row['tile_count'],
            'approved_at'   => $row['approved_at'],
            'model_used'    => $row['model_used'],
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// ── 3. ASSREAD DRAFTS MAILBOX (Human Review, Edit, Approve -> iLearn, or Request Do-Over!) ──
if ($action === 'drafts') {
    $rows = $pdo->query("
        SELECT r.*, b.title AS live_title, b.version AS live_version, b.origin, b.paper_style,
               COALESCE(b.deleted, 0) AS board_deleted
          FROM board_reads r
          LEFT JOIN boards b ON b.id = r.board_id
         WHERE COALESCE(b.deleted, 0) = 0
         ORDER BY
           CASE r.status WHEN 'draft' THEN 0 WHEN 'redo_requested' THEN 1 ELSE 2 END,
           r.updated_at DESC
    ")->fetchAll();
    $counts = ['draft' => 0, 'redo_requested' => 0, 'approved' => 0];
    foreach ($rows as &$r) {
        $st = (string)$r['status'];
        if (isset($counts[$st])) $counts[$st]++;
        $r['stale'] = ((int)$r['live_version'] > (int)$r['board_version']);
    }
    unset($r);
    echo json_encode([
        'ok'     => true,
        'counts' => $counts,
        'drafts' => $rows,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$rawBody = ($method === 'POST') ? file_get_contents('php://input') : '';
$body = $rawBody ? (@json_decode($rawBody, true) ?: []) : [];
if (!is_array($body)) $body = [];

if ($action === 'save_draft' && $method === 'POST') {
    $bid = trim((string)($body['board_id'] ?? ''));
    $md  = (string)($body['markdown'] ?? '');
    $tag = trim((string)($body['course_tag'] ?? ''));
    if ($bid === '') {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'board_id required']);
        exit;
    }
    $now = gmdate('c');
    $stmt = $pdo->prepare("UPDATE board_reads SET draft_markdown = ?, course_tag = ?, updated_at = ? WHERE board_id = ?");
    $stmt->execute([$md, $tag, $now, $bid]);
    echo json_encode(['ok' => true, 'board_id' => $bid, 'updated_at' => $now]);
    exit;
}

if ($action === 'approve' && $method === 'POST') {
    $bid = trim((string)($body['board_id'] ?? ''));
    if ($bid === '') {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'board_id required']);
        exit;
    }
    $sel = $pdo->prepare("SELECT * FROM board_reads WHERE board_id = ? LIMIT 1");
    $sel->execute([$bid]);
    $row = $sel->fetch();
    if (!$row) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'Draft not found']);
        exit;
    }
    $md = isset($body['markdown']) ? trim((string)$body['markdown']) : trim((string)$row['draft_markdown']);
    $tag = isset($body['course_tag']) ? trim((string)$body['course_tag']) : trim((string)$row['course_tag']);
    $now = gmdate('c');
    $upd = $pdo->prepare("
        UPDATE board_reads
           SET status = 'approved',
               draft_markdown = ?,
               approved_markdown = ?,
               course_tag = ?,
               redo_comment = '',
               approved_at = ?,
               updated_at = ?
         WHERE board_id = ?
    ");
    $upd->execute([$md, $md, $tag, $now, $now, $bid]);

    $pubIdx = syncPublishedReadsIndex($pdo, $pubDir);
    // Notify MCR Core telemetry quietly (non-blocking)
    mcrCoreRequest('/api/mboard/telemetry', 'POST', [
        'agent_id' => 'assread',
        'event'    => 'draft_approved',
        'board_id' => $bid,
        'title'    => $row['board_title'],
    ], 1.2);

    echo json_encode([
        'ok'              => true,
        'board_id'        => $bid,
        'status'          => 'approved',
        'published_count' => $pubIdx['count'],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'request_redo' && $method === 'POST') {
    $bid = trim((string)($body['board_id'] ?? ''));
    $comment = trim((string)($body['comment'] ?? ''));
    $runNow = !empty($body['run_now']);
    if ($bid === '') {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'board_id required']);
        exit;
    }
    $now = gmdate('c');
    $upd = $pdo->prepare("
        UPDATE board_reads
           SET status = 'redo_requested',
               redo_comment = ?,
               updated_at = ?
         WHERE board_id = ?
    ");
    $upd->execute([$comment, $now, $bid]);

    mcrCoreRequest('/api/mboard/telemetry', 'POST', [
        'agent_id' => 'assread',
        'event'    => 'redo_requested',
        'board_id' => $bid,
        'comment'  => $comment,
    ], 1.2);

    $triggered = null;
    if ($runNow) {
        $triggered = mcrCoreRequest('/api/agents/run', 'POST', ['agent_id' => 'assread', 'ignore_cap' => true], 60.0);
    }

    echo json_encode([
        'ok'        => true,
        'board_id'  => $bid,
        'status'    => 'redo_requested',
        'triggered' => $triggered,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'trigger_assread' && $method === 'POST') {
    $res = mcrCoreRequest('/api/agents/run', 'POST', ['agent_id' => 'assread', 'ignore_cap' => true], 90.0);
    echo json_encode($res ?: ['ok' => false, 'error' => 'MCR Core daemon offline'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

http_response_code(400);
echo json_encode(['ok' => false, 'error' => 'Unknown read_api action']);
