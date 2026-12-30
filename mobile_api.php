<?php
/**
 * mobile_api.php — Local-Only LAN Handshake & Auto-Wake Bridge for mBoard Pad Android APK.
 *
 * Exempt from ci_guard.php browser cookie gate via the standard `mobile_api.php` rule,
 * and strictly guarded to Local Wi-Fi / LAN clients via mobile_cloud_guard.php.
 *
 * When the Android APK scans a QR code or reconnects on Wi-Fi, hitting `?action=handshake`
 * guarantees `ws_relay.py` (:8790 + UDP :45459) is awake BEFORE upgrading to WebSocket.
 */
require_once(__DIR__ . '/relay_lib.php');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if (!isStrictLocalLanClient()) {
    http_response_code(403);
    echo json_encode([
        'ok'    => false,
        'error' => 'mBoard mobile LAN API is strictly restricted to Local Wi-Fi devices.',
    ]);
    exit;
}

$action = trim((string)($_GET['action'] ?? 'handshake'));

// Clean SQLite helper for mBoard Mobile Reviews (single 120s cooldown + idempotent UUID)
function mboardReviewsDb(): PDO {
    $dbPath = __DIR__ . '/data/mboard.db';
    $pdo = new PDO('sqlite:' . $dbPath);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('PRAGMA synchronous = NORMAL');
    $pdo->exec('PRAGMA busy_timeout = 10000');
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS app_reviews (
            id TEXT PRIMARY KEY,
            device_id TEXT DEFAULT '',
            device_name TEXT DEFAULT 'mBoard Pad',
            rating INTEGER NOT NULL,
            topic TEXT DEFAULT 'Writing & Ink',
            message TEXT NOT NULL,
            app_version TEXT DEFAULT '',
            created_at TEXT NOT NULL,
            synced_at TEXT NOT NULL
        );
        CREATE INDEX IF NOT EXISTS idx_mboard_reviews_created
            ON app_reviews(created_at DESC);
    ");
    return $pdo;
}

if ($action === 'review_sync') {
    $pdo = mboardReviewsDb();
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($method === 'POST') {
        $raw = file_get_contents('php://input');
        $payload = $raw ? @json_decode($raw, true) : [];
        if (!is_array($payload)) $payload = [];
        $devId = trim((string)($payload['device_id'] ?? ($_SERVER['REMOTE_ADDR'] ?? 'mobile')));
        $devName = trim((string)($payload['device_name'] ?? 'mBoard Pad')) ?: 'mBoard Pad';
        $batch = isset($payload['reviews']) && is_array($payload['reviews'])
            ? $payload['reviews']
            : ((isset($payload['rating']) || isset($payload['message'])) ? [$payload] : []);

        $acceptedIds = [];
        $rejected = [];
        foreach ($batch as $rev) {
            if (!is_array($rev)) continue;
            $id = trim((string)($rev['id'] ?? ''));
            $rating = (int)($rev['rating'] ?? 0);
            $topic = trim((string)($rev['topic'] ?? 'Writing & Ink')) ?: 'Writing & Ink';
            $message = trim((string)($rev['message'] ?? ''));
            $appVer = trim((string)($rev['app_version'] ?? ''));
            $createdAt = trim((string)($rev['created_at'] ?? '')) ?: date('c');
            $srcDev = trim((string)($rev['device_name'] ?? '')) ?: $devName;

            if ($rating < 1 || $rating > 5 || $message === '') {
                $rejected[] = ['id' => $id, 'code' => 'invalid', 'error' => 'Rating (1-5) and message are required.'];
                continue;
            }
            if ($id === '') {
                $id = 'rev_' . substr(hash('sha256', $devId . '|' . $createdAt . '|' . $message . '|' . mt_rand()), 0, 16);
            }
            $chk = $pdo->prepare("SELECT id FROM app_reviews WHERE id = ? LIMIT 1");
            $chk->execute([$id]);
            if ($chk->fetchColumn()) {
                $acceptedIds[] = $id;
                continue;
            }
            // Single 120s cooldown check per device
            $prevStmt = $pdo->prepare("SELECT created_at FROM app_reviews WHERE device_id = ? ORDER BY created_at DESC LIMIT 1");
            $prevStmt->execute([$devId]);
            $prevCreated = $prevStmt->fetchColumn();
            if ($prevCreated) {
                $prevTs = strtotime((string)$prevCreated);
                $newTs = strtotime($createdAt) ?: time();
                if ($prevTs && abs($newTs - $prevTs) < 120) {
                    $rejected[] = [
                        'id' => $id,
                        'code' => 'cooldown',
                        'retry_after_seconds' => max(1, 120 - abs($newTs - $prevTs)),
                        'error' => 'Cooldown active — please wait before submitting another review.',
                    ];
                    continue;
                }
            }
            $ins = $pdo->prepare("
                INSERT INTO app_reviews (id, device_id, device_name, rating, topic, message, app_version, created_at, synced_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $ins->execute([$id, $devId, $srcDev, $rating, $topic, substr($message, 0, 1200), $appVer, $createdAt, date('c')]);
            $acceptedIds[] = $id;
        }
        $sum = $pdo->query("SELECT COUNT(*) AS total, COALESCE(AVG(rating), 0) AS avg_rating FROM app_reviews")->fetch();
        echo json_encode([
            'ok' => true,
            'synced_count' => count($acceptedIds),
            'accepted_ids' => $acceptedIds,
            'rejected' => $rejected,
            'total_reviews' => (int)($sum['total'] ?? 0),
            'avg_rating' => round((float)($sum['avg_rating'] ?? 0), 2),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }
    $rows = $pdo->query("SELECT * FROM app_reviews ORDER BY created_at DESC LIMIT 120")->fetchAll();
    $sum = $pdo->query("SELECT COUNT(*) AS total, COALESCE(AVG(rating), 0) AS avg_rating FROM app_reviews")->fetch();
    echo json_encode([
        'ok' => true,
        'total' => (int)($sum['total'] ?? 0),
        'avg_rating' => round((float)($sum['avg_rating'] ?? 0), 2),
        'reviews' => $rows,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

$health = ensureMBoardRelay();
$net = mboardDetectNetwork(false, false);
$lanIp = $net['lan_ip'];
$pairUri = mboardBuildPairUri($lanIp, MBOARD_WS_PORT, 80);

if ($action === 'qr') {
    echo json_encode([
        'ok'          => true,
        'lan_ip'      => $lanIp,
        'pair_uri'    => $pairUri,
        'pair_qr_svg' => $net['online'] ? mboardGenerateQrSvg($pairUri, '#1B2432') : '',
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

$boardsResp = ($health !== null) ? mboardRelayBoards(1.0) : null;

if ($action === 'boards') {
    echo json_encode([
        'ok'              => $health !== null,
        'service'         => 'mboard-mobile-api',
        'lan_ip'          => $lanIp,
        'ws_port'         => MBOARD_WS_PORT,
        'active_board_id' => $boardsResp['active_board_id'] ?? ($health['active_board_id'] ?? null),
        'peers'           => $boardsResp['peers'] ?? ($health['peers'] ?? ['desktop' => 0, 'mobile' => 0]),
        'boards'          => $boardsResp['boards'] ?? [],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

// Default: handshake / status
echo json_encode([
    'ok'              => $health !== null,
    'service'         => 'mboard-mobile-api',
    'version'         => 2,
    'relay_ok'        => $health !== null,
    'lan_online'      => $net['online'],
    'lan_ip'          => $lanIp,
    'wifi_ssid'       => $net['ssid'],
    'hostname'        => $net['hostname'],
    'ws_port'         => MBOARD_WS_PORT,
    'udp_port'        => MBOARD_UDP_PORT,
    'ws_url'          => 'ws://' . $lanIp . ':' . MBOARD_WS_PORT,
    'pair_uri'        => $pairUri,
    'active_board_id' => $boardsResp['active_board_id'] ?? ($health['active_board_id'] ?? null),
    'boards'          => $boardsResp['boards'] ?? [],
    'peers'           => $boardsResp['peers'] ?? ($health['peers'] ?? ['desktop' => 0, 'mobile' => 0]),
    'timestamp'       => time(),
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

