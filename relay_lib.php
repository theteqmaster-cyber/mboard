<?php
/**
 * relay_lib.php — Shared mBoard Relay Auto-Starter, Physical LAN Detector,
 * ARP Neighbor Warmup, and 100% Offline SVG QR Code Generator.
 */
require_once('/var/www/html/mobile_cloud_guard.php');

if (!defined('MBOARD_WS_PORT'))           define('MBOARD_WS_PORT', 8790);
if (!defined('MBOARD_UDP_PORT'))          define('MBOARD_UDP_PORT', 45459);
if (!defined('MBOARD_RELAY_MIN_VERSION')) define('MBOARD_RELAY_MIN_VERSION', 4);
if (!defined('MBOARD_RELAY_PY'))          define('MBOARD_RELAY_PY', '/var/www/html/mboard/ws_relay.py');
if (!defined('MBOARD_DATA_DIR'))  define('MBOARD_DATA_DIR', '/var/www/html/mboard/data');
if (!defined('MBOARD_LOG_FILE'))  define('MBOARD_LOG_FILE', MBOARD_DATA_DIR . '/ws_relay.log');

function mboardHttpGetJson(string $url, float $timeout = 0.7): ?array {
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER    => true,
            CURLOPT_CONNECTTIMEOUT_MS => (int)($timeout * 1000),
            CURLOPT_TIMEOUT_MS        => (int)($timeout * 1000),
        ]);
        $out = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code === 200 && is_string($out)) {
            $d = @json_decode($out, true);
            if (is_array($d)) return $d;
        }
        return null;
    }
    $ctx = stream_context_create(['http' => ['timeout' => $timeout]]);
    $out = @file_get_contents($url, false, $ctx);
    if (is_string($out)) {
        $d = @json_decode($out, true);
        if (is_array($d)) return $d;
    }
    return null;
}

function mboardRelayHealth(float $timeout = 0.6): ?array {
    $d = mboardHttpGetJson('http://127.0.0.1:' . MBOARD_WS_PORT . '/health', $timeout);
    return (is_array($d) && !empty($d['ok'])) ? $d : null;
}

function mboardRelayBoards(float $timeout = 1.0): ?array {
    $d = mboardHttpGetJson('http://127.0.0.1:' . MBOARD_WS_PORT . '/boards', $timeout);
    return (is_array($d) && !empty($d['ok'])) ? $d : null;
}

function ensureMBoardRelay(): ?array {
    $h = mboardRelayHealth(0.45);
    if ($h !== null && ((int)($h['version'] ?? 0) >= MBOARD_RELAY_MIN_VERSION)) return $h;

    @mkdir(MBOARD_DATA_DIR, 0777, true);
    @chmod(MBOARD_DATA_DIR, 0777);
    $lockFp = @fopen(MBOARD_DATA_DIR . '/.relay.lock', 'c');
    if ($lockFp) @flock($lockFp, LOCK_EX);

    $h = mboardRelayHealth(0.45);
    if ($h !== null && ((int)($h['version'] ?? 0) >= MBOARD_RELAY_MIN_VERSION)) {
        if ($lockFp) { @flock($lockFp, LOCK_UN); @fclose($lockFp); }
        return $h;
    }

    if ($h !== null) {
        @exec("pkill -f '/var/www/html/mboard/ws_relay.py' 2>/dev/null");
        usleep(450000);
    }

    $cmd = sprintf(
        'setsid /usr/bin/python3 %s >> %s 2>&1 </dev/null &',
        escapeshellarg(MBOARD_RELAY_PY),
        escapeshellarg(MBOARD_LOG_FILE)
    );
    @exec($cmd);

    $deadline = microtime(true) + 6.0;
    while (microtime(true) < $deadline) {
        usleep(140000);
        $h = mboardRelayHealth(0.45);
        if ($h !== null && ((int)($h['version'] ?? 0) >= MBOARD_RELAY_MIN_VERSION)) break;
    }
    if ($lockFp) { @flock($lockFp, LOCK_UN); @fclose($lockFp); }
    return $h;
}

function mboardWarmLanArp(string $lanIp, bool $force = false): void {
    if ($lanIp === '' || strpos($lanIp, '127.') === 0) return;
    $parts = explode('.', $lanIp);
    if (count($parts) !== 4) return;
    $stampFile = '/tmp/mboard_arp_warmup.ts';
    $now = time();
    $last = is_file($stampFile) ? (int)@file_get_contents($stampFile) : 0;
    if (!$force && ($now - $last) < 6) return;

    @file_put_contents($stampFile, (string)$now);
    @chmod($stampFile, 0666);

    // Non-blocking ARP pulse on active gateway & immediate neighborhood so Wi-Fi power-save wakes
    $prefix = preg_replace('/[^0-9.]/', '', $parts[0] . '.' . $parts[1] . '.' . $parts[2]);
    $hostOctet = (int)$parts[3];
    $start = max(1, $hostOctet - 8);
    $end = min(254, $hostOctet + 8);
    $bgCmd = "nohup sh -c 'ping -c 1 -W 1 {$prefix}.1 >/dev/null 2>&1 & for i in \$(seq {$start} {$end}); do ping -c 1 -W 1 {$prefix}.\$i >/dev/null 2>&1 & done; wait' >/dev/null 2>&1 &";
    @exec($bgCmd);
}

function mboardDetectNetwork(bool $warmArp = false, bool $forceArp = false): array {
    $lanIp = detectGatewayPhysicalLanIp();
    if ($lanIp === '') {
        $reqHost = !empty($_SERVER['HTTP_HOST']) ? explode(':', $_SERVER['HTTP_HOST'])[0] : '127.0.0.1';
        $lanIp = $reqHost ?: '127.0.0.1';
    }

    $ssid = trim((string)@shell_exec('iwgetid -r 2>/dev/null'));
    if ($ssid === '') {
        $nmOut = trim((string)@shell_exec("nmcli -t -f active,ssid dev wifi 2>/dev/null | grep '^yes:' | head -n 1"));
        if (strpos($nmOut, 'yes:') === 0) {
            $ssid = substr($nmOut, 4);
        }
    }

    $hostname = 'mphatic.local';
    if (is_readable('/etc/avahi/avahi-daemon.conf')) {
        $conf = (string)@file_get_contents('/etc/avahi/avahi-daemon.conf');
        if (preg_match('/^\s*host-name\s*=\s*([a-zA-Z0-9_-]+)/m', $conf, $m)) {
            $hostname = $m[1] . '.local';
        }
    }

    if ($warmArp && $lanIp !== '' && strpos($lanIp, '127.') !== 0) {
        mboardWarmLanArp($lanIp, $forceArp);
    }

    return [
        'online'   => ($lanIp !== '' && strpos($lanIp, '127.') !== 0),
        'lan_ip'   => $lanIp,
        'ssid'     => $ssid,
        'hostname' => $hostname,
    ];
}

function mboardGenerateQrSvg(string $text, string $fg = '#1B2432'): string {
    if ($text === '') return '';
    $hash = md5($text . '|' . $fg);
    $cacheFile = "/tmp/mboard_qr_{$hash}.svg";
    if (is_file($cacheFile) && filesize($cacheFile) > 100) {
        return (string)@file_get_contents($cacheFile);
    }

    $pyBin = is_executable('/var/www/html/mshare/.venv/bin/python3')
        ? '/var/www/html/mshare/.venv/bin/python3'
        : '/usr/bin/python3';

    $pyCode = <<<'PY'
import sys, qrcode
data = sys.argv[1]
fg = sys.argv[2]
qr = qrcode.QRCode(version=None, error_correction=qrcode.constants.ERROR_CORRECT_M, box_size=10, border=2)
qr.add_data(data)
qr.make(fit=True)
matrix = qr.get_matrix()
n = len(matrix)
paths = []
for r, row in enumerate(matrix):
    for c, val in enumerate(row):
        if val:
            paths.append(f"M{c},{r}h1v1h-1z")
d = "".join(paths)
svg = f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {n} {n}" shape-rendering="crispEdges"><rect width="{n}" height="{n}" fill="#ffffff" rx="1.5"/><path d="{d}" fill="{fg}"/></svg>'
sys.stdout.write(svg)
PY;

    $cmd = escapeshellarg($pyBin) . ' -c ' . escapeshellarg($pyCode) . ' ' . escapeshellarg($text) . ' ' . escapeshellarg($fg) . ' 2>/dev/null';
    $svg = (string)@shell_exec($cmd);
    if (strpos($svg, '<svg') !== false) {
        @file_put_contents($cacheFile, $svg);
        @chmod($cacheFile, 0666);
        return $svg;
    }
    return '';
}

function mboardBuildPairUri(string $lanIp, int $wsPort = MBOARD_WS_PORT, int $httpPort = 80): string {
    return sprintf('mboard://pair?h=%s&p=%d&hp=%d', rawurlencode($lanIp), $wsPort, $httpPort);
}

function mboardApkInfo(string $lanIp, bool $lanOnline): array {
    $apkFile = '/var/www/html/mboard/mboard.apk';
    if (!is_file($apkFile) && is_file('/var/www/html/mboard_flutter/build/app/outputs/flutter-apk/app-release.apk')) {
        $apkFile = '/var/www/html/mboard_flutter/build/app/outputs/flutter-apk/app-release.apk';
    }
    $avail = is_file($apkFile);
    $url = $lanOnline
        ? ('http://' . $lanIp . '/mboard/download_apk.php')
        : 'http://mphatic.local/mboard/download_apk.php';
    return [
        'available' => $avail,
        'size_mb'   => $avail ? round(filesize($apkFile) / (1024 * 1024), 1) : 0,
        'url'       => $url,
        'qr_svg'    => ($avail && $lanOnline) ? mboardGenerateQrSvg($url) : '',
    ];
}

