<?php
/**
 * export_pdf.php — 1-Click Print & Share Multi-Page Vector PDF Proxy for mBoard PC.
 * Ensures ws_relay.py is awake and streams the generated A4 vector PDF directly to the browser.
 */
require_once('/var/www/html/ci_guard.php');
require_once(__DIR__ . '/relay_lib.php');

$boardId = trim((string)($_GET['board_id'] ?? ''));
$health = ensureMBoardRelay();
if ($health === null) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    echo "mBoard relay is waking up; please retry in a moment.";
    exit;
}

$url = 'http://127.0.0.1:' . MBOARD_WS_PORT . '/export_pdf?board_id=' . rawurlencode($boardId);
$ctx = stream_context_create([
    'http' => [
        'timeout' => 15,
        'ignore_errors' => true,
    ],
]);
$pdf = @file_get_contents($url, false, $ctx);
if ($pdf === false || substr($pdf, 0, 4) !== '%PDF') {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Board not found or PDF export failed.";
    exit;
}

$filename = 'mBoard_Diary.pdf';
if (isset($http_response_header) && is_array($http_response_header)) {
    foreach ($http_response_header as $hdr) {
        if (stripos($hdr, 'Content-Disposition:') === 0 && preg_match('/filename="([^"]+)"/', $hdr, $m)) {
            $filename = $m[1];
            break;
        }
    }
}

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . strlen($pdf));
header('Cache-Control: no-store, no-cache, must-revalidate');
echo $pdf;
exit;
