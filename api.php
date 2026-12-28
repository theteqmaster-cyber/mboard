<?php
/**
 * api.php — mBoard Daemon Auto-Starter, Physical LAN + ARP Bridge & Offline QR Generator.
 * Guarded by ci_guard.php; ensures ws_relay.py (WS :8790 + UDP :45459) is running.
 */
require_once('/var/www/html/ci_guard.php');
require_once(__DIR__ . '/relay_lib.php');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

$action = trim((string)($_GET['action'] ?? 'status'));
if ($action === 'reviews') {
    $dbPath = __DIR__ . '/data/mboard.db';
    try {
        $pdo = new PDO('sqlite:' . $dbPath);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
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
            )
        ");
        $rows = $pdo->query("SELECT * FROM app_reviews ORDER BY created_at DESC LIMIT 150")->fetchAll();
        $sum = $pdo->query("SELECT COUNT(*) AS total, COALESCE(AVG(rating), 0) AS avg_rating FROM app_reviews")->fetch();
        echo json_encode([
            'ok' => true,
            'total' => (int)($sum['total'] ?? 0),
            'avg_rating' => round((float)($sum['avg_rating'] ?? 0), 2),
            'reviews' => $rows,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        echo json_encode(['ok' => false, 'error' => $e->getMessage(), 'reviews' => []]);
    }
    exit;
}

$forceArp = isset($_GET['force_arp']) && $_GET['force_arp'] === '1';
$health = ensureMBoardRelay();
$net = mboardDetectNetwork(true, $forceArp);
$lanIp = $net['lan_ip'];
$lanOnline = $net['online'];
$browserHost = !empty($_SERVER['HTTP_HOST']) ? explode(':', $_SERVER['HTTP_HOST'])[0] : $lanIp;

$pairUri = mboardBuildPairUri($lanIp, MBOARD_WS_PORT, 80);
$pairQrSvg = $lanOnline ? mboardGenerateQrSvg($pairUri, '#1B2432') : '';
$apk = mboardApkInfo($lanIp, $lanOnline);
$boardsResp = ($health !== null) ? mboardRelayBoards(1.0) : null;

echo json_encode([
    'ok'              => $health !== null,
    'ws_port'         => MBOARD_WS_PORT,
    'udp_port'        => MBOARD_UDP_PORT,
    'browser_ws'      => 'ws://' . $browserHost . ':' . MBOARD_WS_PORT,
    'lan_online'      => $lanOnline,
    'lan_ip'          => $lanIp,
    'wifi_ssid'       => $net['ssid'],
    'hostname'        => $net['hostname'],
    'lan_ws'          => 'ws://' . $lanIp . ':' . MBOARD_WS_PORT,
    'pair_uri'        => $pairUri,
    'pair_qr_svg'     => $pairQrSvg,
    'apk_available'   => $apk['available'],
    'apk_url'         => $apk['url'],
    'apk_size_mb'     => $apk['size_mb'],
    'apk_qr_svg'      => $apk['qr_svg'],
    'active_board_id' => $boardsResp['active_board_id'] ?? ($health['active_board_id'] ?? null),
    'boards'          => $boardsResp['boards'] ?? [],
    'peers'           => $health['peers'] ?? ['desktop' => 0, 'mobile' => 0],
    'health'          => $health,
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
