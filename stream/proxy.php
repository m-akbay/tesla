<?php
declare(strict_types=1);

session_start();
header('X-Content-Type-Options: nosniff');

function fail(int $status, string $message): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

function account(): array {
    if (empty($_SESSION['xtream']) || !is_array($_SESSION['xtream'])) fail(401, 'Önce Xtream hesabına bağlan.');
    return $_SESSION['xtream'];
}

function upstream(string $url, bool $stream = false): never {
    $acc = account();
    session_write_close();
    $target = parse_url($url);
    $origin = parse_url($acc['server']);
    if (!$target || !$origin || !in_array($target['scheme'] ?? '', ['http', 'https'], true) ||
        strtolower($target['host'] ?? '') !== strtolower($origin['host'] ?? '') ||
        ($target['port'] ?? null) !== ($origin['port'] ?? null)) fail(400, 'Geçersiz yayın adresi.');

    $path = strtolower(parse_url($url, PHP_URL_PATH) ?: '');
    $manifest = $stream && str_ends_with($path, '.m3u8');
    $ch = curl_init($url);
    $headers = [];
    $opts = [CURLOPT_RETURNTRANSFER => !$stream || $manifest, CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 12,
        CURLOPT_TIMEOUT => $stream && !$manifest ? 0 : 30, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_USERAGENT => 'TeslaStream/1.0', CURLOPT_HEADERFUNCTION => static function ($curl, $line) use (&$headers) {
            $length = strlen($line);
            if (str_contains($line, ':')) { [$name, $value] = explode(':', $line, 2); $headers[strtolower(trim($name))] = trim($value); }
            return $length;
        }];
    if ($stream && !$manifest) {
        $opts[CURLOPT_HEADERFUNCTION] = static function ($curl, $line) {
            $length = strlen($line);
            if (preg_match('~^HTTP/\S+\s+(\d+)~', $line, $m)) http_response_code((int)$m[1]);
            elseif (stripos($line, 'Content-Type:') === 0) header('Content-Type: '.trim(substr($line, 13)));
            elseif (stripos($line, 'Content-Range:') === 0) header('Content-Range: '.trim(substr($line, 14)));
            elseif (stripos($line, 'Accept-Ranges:') === 0) header('Accept-Ranges: '.trim(substr($line, 14)));
            elseif (stripos($line, 'Content-Length:') === 0) header('Content-Length: '.trim(substr($line, 15)));
            return $length;
        };
        $opts[CURLOPT_WRITEFUNCTION] = static function ($curl, $chunk) { echo $chunk; flush(); return strlen($chunk); };
    }
    if ($stream && !empty($_SERVER['HTTP_RANGE'])) $opts[CURLOPT_RANGE] = preg_replace('/[^0-9,-]/', '', $_SERVER['HTTP_RANGE']);
    curl_setopt_array($ch, $opts);
    $body = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $type = curl_getinfo($ch, CURLINFO_CONTENT_TYPE) ?: 'application/octet-stream';
    if ($body === false) { $err = curl_error($ch); curl_close($ch); fail(502, 'Sağlayıcıya ulaşılamadı: '.$err); }
    curl_close($ch);

    if ($stream && !$manifest) exit;

    http_response_code($status ?: 200);
    header('Content-Type: '.$type);
    foreach (['content-length'=>'Content-Length','content-range'=>'Content-Range','accept-ranges'=>'Accept-Ranges'] as $key=>$name) if (isset($headers[$key])) header($name.': '.$headers[$key]);
    if ($stream && (str_contains(strtolower($type), 'mpegurl') || str_ends_with(strtolower(parse_url($url, PHP_URL_PATH) ?: ''), '.m3u8'))) {
        $base = $url;
        $rewrite = static function (string $uri) use ($base): string {
            $absolute = resolve_uri($base, $uri);
            return 'proxy.php?mode=resource&url='.rawurlencode(base64_encode($absolute));
        };
        $body = preg_replace_callback('/URI="([^"]+)"/', static fn($m) => 'URI="'.$rewrite($m[1]).'"', $body);
        $lines = preg_split('/\r?\n/', $body);
        foreach ($lines as &$line) if ($line !== '' && $line[0] !== '#') $line = $rewrite($line);
        header('Content-Type: application/vnd.apple.mpegurl');
        header('Content-Length: '.strlen(implode("\n", $lines)));
        echo implode("\n", $lines);
    } else echo $body;
    exit;
}

function resolve_uri(string $base, string $relative): string {
    if (preg_match('~^https?://~i', $relative)) return $relative;
    $p = parse_url($base);
    $root = $p['scheme'].'://'.$p['host'].(isset($p['port']) ? ':'.$p['port'] : '');
    if (str_starts_with($relative, '/')) return $root.$relative;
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
        $_SESSION['xtream'] = ['server'=>rtrim($server, '/'), 'username'=>(string)$data['username'], 'password'=>(string)$data['password']];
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
