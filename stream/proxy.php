<?php
declare(strict_types=1);

session_start();
header('X-Content-Type-Options: nosniff');

function fail(int $status, string $message): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

function has_text(string $value, string $part): bool { return strpos($value, $part) !== false; }
function has_prefix(string $value, string $prefix): bool { return substr($value, 0, strlen($prefix)) === $prefix; }
function has_suffix(string $value, string $suffix): bool { return $suffix === '' || substr($value, -strlen($suffix)) === $suffix; }

function account(): array {
    if (empty($_SESSION['xtream']) || !is_array($_SESSION['xtream'])) fail(401, 'Önce Xtream hesabına bağlan.');
    return $_SESSION['xtream'];
}

function public_ips(string $host): array {
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) ? [$host] : [];
    }
    $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];
    $ips = [];
    foreach ($records as $record) {
        $ip = $record['ip'] ?? $record['ipv6'] ?? null;
        if ($ip) $ips[] = $ip;
    }
    if (!$ips) $ips = @gethostbynamel($host) ?: [];
    foreach ($ips as $ip) if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return [];
    return array_values(array_unique($ips));
}

function register_media_host(string $url): void {
    $parts = parse_url($url);
    $host = strtolower($parts['host'] ?? '');
    if (!$host || !in_array($parts['scheme'] ?? '', ['http', 'https'], true) || isset($parts['user']) || isset($parts['pass'])) fail(400, 'Yönlendirilen yayın sunucusu geçersiz.');
    $ips = public_ips($host);
    if (!$ips) fail(400, 'Yönlendirilen yayın sunucusu geçersiz.');
    $account = $_SESSION['xtream'] ?? [];
    $originHost = strtolower(parse_url($account['server'] ?? '', PHP_URL_HOST) ?: '');
    $hosts = $account['hosts'] ?? ($originHost ? [$originHost] : []);
    if (!in_array($host, $hosts, true)) { $hosts[] = $host; $_SESSION['xtream']['hosts'] = $hosts; }
}

function upstream(string $url, bool $stream = false, int $redirects = 0): void {
    $acc = account();
    $target = parse_url($url);
    $origin = parse_url($acc['server']);
    $host = strtolower($target['host'] ?? '');
    $port = $target['port'] ?? (($target['scheme'] ?? '') === 'https' ? 443 : 80);
    $trusted = $acc['hosts'] ?? [strtolower($origin['host'] ?? '')];
    if (!$target || !$origin || !in_array($target['scheme'] ?? '', ['http', 'https'], true) || isset($target['user']) || isset($target['pass']) ||
        !in_array($host, $trusted, true)) fail(400, 'Geçersiz yayın adresi.');
    $ips = public_ips($host);
    if (!$ips) fail(400, 'Geçersiz yayın adresi.');

    $path = strtolower(parse_url($url, PHP_URL_PATH) ?: '');
    $manifest = $stream && has_suffix($path, '.m3u8');
    $ch = curl_init($url);
    $headers = [];
    $status = 0;
    $sent = false;
    $opts = [CURLOPT_RETURNTRANSFER => !$stream || $manifest, CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 12,
        CURLOPT_TIMEOUT => $stream && !$manifest ? 0 : 30, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_USERAGENT => 'TeslaStream/1.0', CURLOPT_RESOLVE => [
            $host.':'.$port.':'.(has_text($ips[0], ':') ? '['.$ips[0].']' : $ips[0])
        ], CURLOPT_HEADERFUNCTION => static function ($curl, $line) use (&$headers, &$status) {
            $length = strlen($line);
            if (preg_match('~^HTTP/\S+\s+(\d+)~', $line, $m)) $status = (int)$m[1];
            if (has_text($line, ':')) { [$name, $value] = explode(':', $line, 2); $headers[strtolower(trim($name))] = trim($value); }
            return $length;
        }];
    if ($stream && !$manifest) {
        $opts[CURLOPT_WRITEFUNCTION] = static function ($curl, $chunk) use (&$status, &$headers, &$sent) {
            if ($status >= 300 && $status < 400) return strlen($chunk);
            if (!$sent) {
                if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
                http_response_code($status ?: 200);
                foreach (['content-type'=>'Content-Type','content-range'=>'Content-Range','accept-ranges'=>'Accept-Ranges','content-length'=>'Content-Length'] as $key=>$name) if (isset($headers[$key])) header($name.': '.$headers[$key]);
                $sent = true;
            }
            echo $chunk; flush(); return strlen($chunk);
        };
        $opts[CURLOPT_HEADERFUNCTION] = static function ($curl, $line) use (&$headers, &$status) {
            $length = strlen($line);
            if (preg_match('~^HTTP/\S+\s+(\d+)~', $line, $m)) $status = (int)$m[1];
            elseif (has_text($line, ':')) { [$name, $value] = explode(':', $line, 2); $headers[strtolower(trim($name))] = trim($value); }
            return $length;
        };
    }
    if ($stream && !empty($_SERVER['HTTP_RANGE'])) $opts[CURLOPT_RANGE] = preg_replace('/[^0-9,-]/', '', $_SERVER['HTTP_RANGE']);
    curl_setopt_array($ch, $opts);
    $body = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $type = curl_getinfo($ch, CURLINFO_CONTENT_TYPE) ?: 'application/octet-stream';
    if ($body === false) { $err = curl_error($ch); curl_close($ch); fail(502, 'Sağlayıcıya ulaşılamadı: '.$err); }
    curl_close($ch);

    if ($status >= 300 && $status < 400 && !empty($headers['location'])) {
        if ($redirects >= 5) fail(502, 'Sağlayıcı çok fazla yönlendirme yaptı.');
        $next = resolve_uri($url, $headers['location']);
        register_media_host($next);
        upstream($next, $stream, $redirects + 1);
    }
    if ($stream && !$manifest) {
        if (!$sent) {
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            http_response_code($status ?: 200);
            foreach (['content-type'=>'Content-Type','content-range'=>'Content-Range','accept-ranges'=>'Accept-Ranges','content-length'=>'Content-Length'] as $key=>$name) if (isset($headers[$key])) header($name.': '.$headers[$key]);
        }
        exit;
    }

    http_response_code($status ?: 200);
    header('Content-Type: '.$type);
    foreach (['content-length'=>'Content-Length','content-range'=>'Content-Range','accept-ranges'=>'Accept-Ranges'] as $key=>$name) if (isset($headers[$key])) header($name.': '.$headers[$key]);
    if ($stream && (has_text(strtolower($type), 'mpegurl') || has_suffix(strtolower(parse_url($url, PHP_URL_PATH) ?: ''), '.m3u8'))) {
        $base = $url;
        $rewrite = static function (string $uri) use ($base): string {
            $absolute = resolve_uri($base, $uri);
            register_media_host($absolute);
            return 'proxy.php?mode=resource&url='.rawurlencode(base64_encode($absolute));
        };
        $body = preg_replace_callback('/URI="([^"]+)"/', static function ($m) use ($rewrite) { return 'URI="'.$rewrite($m[1]).'"'; }, $body);
        $lines = preg_split('/\r?\n/', $body);
        foreach ($lines as &$line) if ($line !== '' && $line[0] !== '#') $line = $rewrite($line);
        header('Content-Type: application/vnd.apple.mpegurl');
        header('Content-Length: '.strlen(implode("\n", $lines)));
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        echo implode("\n", $lines);
    } else { if (session_status() === PHP_SESSION_ACTIVE) session_write_close(); echo $body; }
    exit;
}

function resolve_uri(string $base, string $relative): string {
    if (preg_match('~^https?://~i', $relative)) return $relative;
    $p = parse_url($base);
    $root = $p['scheme'].'://'.$p['host'].(isset($p['port']) ? ':'.$p['port'] : '');
    if (has_prefix($relative, '/')) return $root.$relative;
    $dir = preg_replace('~/[^/]*$~', '/', $p['path'] ?? '/');
    $parts = [];
    foreach (explode('/', $dir.$relative) as $part) { if ($part === '..') array_pop($parts); elseif ($part !== '' && $part !== '.') $parts[] = $part; }
    return $root.'/'.implode('/', $parts);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true) ?: [];
    if (($data['mode'] ?? '') === 'login') {
        $server = filter_var($data['server'] ?? '', FILTER_VALIDATE_URL);
        $parts = $server ? parse_url($server) : false;
        if (!$parts || !in_array($parts['scheme'] ?? '', ['http', 'https'], true) || empty($data['username']) || !isset($data['password'])) fail(400, 'Sunucu adresini ve giriş bilgilerini kontrol et.');
        session_regenerate_id(true);
        $_SESSION['xtream'] = ['server'=>rtrim($server, '/'), 'username'=>(string)$data['username'], 'password'=>(string)$data['password'], 'hosts'=>[strtolower($parts['host'])]];
        header('Content-Type: application/json; charset=utf-8'); echo '{"ok":true}'; exit;
    }
    if (($data['mode'] ?? '') === 'logout') { $_SESSION = []; session_destroy(); header('Content-Type: application/json'); echo '{"ok":true}'; exit; }
    $acc = account();
    session_write_close();
    $query = ['username'=>$acc['username'], 'password'=>$acc['password']];
    if (!empty($data['action'])) $query['action'] = (string)$data['action'];
    foreach (($data['extra'] ?? []) as $key=>$value) if (preg_match('/^[a-z_]+$/i', (string)$key)) $query[$key] = (string)$value;
    $url = $acc['server'].'/player_api.php?'.http_build_query($query);
    $ctx = stream_context_create(['http'=>['timeout'=>30, 'ignore_errors'=>true, 'header'=>"User-Agent: TeslaStream/1.0\r\n"]]);
    $result = @file_get_contents($url, false, $ctx);
    if ($result === false) fail(502, 'Xtream API isteği başarısız oldu.');
    header('Content-Type: application/json; charset=utf-8'); echo $result; exit;
}

$acc = account();
$mode = $_GET['mode'] ?? '';
if ($mode === 'resource') {
    $decoded = base64_decode((string)($_GET['url'] ?? ''), true);
    if (!$decoded) fail(400, 'Geçersiz kaynak.');
    upstream($decoded, true);
}
if ($mode === 'media') {
    $kind = (string)($_GET['kind'] ?? ''); $id = (string)($_GET['id'] ?? ''); $ext = (string)($_GET['ext'] ?? '');
    $dirs = ['live'=>'live', 'vod'=>'movie', 'series'=>'series'];
    if (!isset($dirs[$kind]) || !preg_match('/^[a-zA-Z0-9_-]+$/', $id) || !preg_match('/^[a-zA-Z0-9]+$/', $ext)) fail(400, 'Geçersiz yayın.');
    $url = $acc['server'].'/'.$dirs[$kind].'/'.rawurlencode($acc['username']).'/'.rawurlencode($acc['password']).'/'.rawurlencode($id).'.'.$ext;
    upstream($url, true);
}
fail(400, 'Geçersiz istek.');
