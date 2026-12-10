<?php
/*
 * Cachái: ponte entre o site e a IA (Groq).
 * A chave NUNCA fica neste arquivo nem no repositório. Ela fica em
 * cachai-config.php, uma pasta ACIMA de public_html (veja README).
 */
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function out(int $code, array $body): void {
    http_response_code($code);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

/* config: duas pastas acima deste arquivo (fora de public_html) */
$base = dirname(__DIR__, 2);
$cfg = [];
foreach ([$base . '/cachai-config.php', __DIR__ . '/cachai-config.local.php'] as $f) {
    if (is_file($f)) { $c = include $f; if (is_array($c)) { $cfg = $c; break; } }
}
$key      = (string)($cfg['groq_key'] ?? getenv('GROQ_API_KEY') ?: '');
$model    = (string)($cfg['model'] ?? 'openai/gpt-oss-120b');
$upstream = (string)($cfg['upstream'] ?? 'https://api.groq.com/openai/v1/chat/completions');
$origins  = $cfg['origins'] ?? ['https://cachai.oxcio.com.br'];
$pass     = (string)($cfg['passphrase'] ?? '');
$perMin   = (int)($cfg['per_minute'] ?? 20);
$perDay   = (int)($cfg['per_day'] ?? 900);
$dataDir  = (string)($cfg['data_dir'] ?? ($base . '/cachai-data'));

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

/* teste de presença: o site descobre se o servidor está pronto */
if ($method === 'GET') {
    out(200, ['cachai' => true, 'configured' => $key !== '', 'needs_pass' => $pass !== '']);
}
if ($method !== 'POST') out(405, ['error' => 'method']);

/* só o próprio site pode usar */
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (!in_array($origin, $origins, true)) out(403, ['error' => 'origin']);

if ($key === '') out(503, ['error' => 'not_configured', 'message' => 'Chave não configurada no servidor.']);

if ($pass !== '') {
    $given = (string)($_SERVER['HTTP_X_CACHAI_PASS'] ?? '');
    if (!hash_equals($pass, $given)) out(401, ['error' => 'pass']);
}

/* corpo: só {prompt}, com tamanho limitado */
$raw = file_get_contents('php://input', false, null, 0, 40001);
if ($raw === false || strlen($raw) > 40000) out(413, ['error' => 'too_large']);
$in = json_decode($raw, true);
$prompt = is_array($in) ? ($in['prompt'] ?? null) : null;
if (!is_string($prompt) || $prompt === '' || mb_strlen($prompt) > 12000) out(400, ['error' => 'bad_request']);

/* limite por IP e por dia */
function rate_ok(string $dir, string $ip, int $perMin, int $perDay): bool {
    if (!is_dir($dir) && !@mkdir($dir, 0700, true)) return true; // sem pasta: não bloqueia
    $fh = @fopen($dir . '/rate.json', 'c+');
    if (!$fh) return true;
    flock($fh, LOCK_EX);
    $d = json_decode((string)stream_get_contents($fh), true);
    if (!is_array($d)) $d = ['ips' => [], 'day' => '', 'n' => 0];
    $now = time(); $today = date('Y-m-d');
    if (($d['day'] ?? '') !== $today) { $d['day'] = $today; $d['n'] = 0; }
    foreach (($d['ips'] ?? []) as $k => $v) {
        $v = array_values(array_filter($v, fn($t) => $t > $now - 60));
        if ($v) $d['ips'][$k] = $v; else unset($d['ips'][$k]);
    }
    $mine = $d['ips'][$ip] ?? [];
    $ok = count($mine) < $perMin && (int)$d['n'] < $perDay;
    if ($ok) { $mine[] = $now; $d['ips'][$ip] = $mine; $d['n'] = (int)$d['n'] + 1; }
    ftruncate($fh, 0); rewind($fh); fwrite($fh, json_encode($d)); fflush($fh);
    flock($fh, LOCK_UN); fclose($fh);
    return $ok;
}
if (!rate_ok($dataDir, (string)($_SERVER['REMOTE_ADDR'] ?? '0'), $perMin, $perDay)) {
    header('Retry-After: 30');
    out(429, ['error' => 'rate']);
}

/* chamada à IA */
function call_ai(string $url, string $key, array $body): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $key],
        CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 50,
    ]);
    $res = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$res, $code];
}
$body = [
    'model' => $model,
    'messages' => [['role' => 'user', 'content' => $prompt]],
    'temperature' => 0.4,
    'max_tokens' => 1800,
    'response_format' => ['type' => 'json_object'],
];
if (strpos($model, 'gpt-oss') !== false) { // modelo de raciocínio: pouco raciocínio, mais folga de tokens
    $body['reasoning_effort'] = 'low';
    $body['max_tokens'] = 4000;
}
[$res, $code] = call_ai($upstream, $key, $body);
if ($res !== false && $code === 400) { // modelo sem JSON mode: tenta sem
    unset($body['response_format']);
    [$res, $code] = call_ai($upstream, $key, $body);
}
if ($res === false || $code === 0) out(502, ['error' => 'network', 'message' => 'Não consegui falar com a IA.']);
if ($code === 429) out(429, ['error' => 'rate']);
if ($code >= 400) {
    $j = json_decode((string)$res, true);
    $m = is_array($j) ? (string)($j['error']['message'] ?? '') : '';
    if ($code === 401 || $code === 403) $m = 'A chave do servidor foi recusada pela Groq.';
    out(502, ['error' => 'upstream', 'message' => mb_substr($m, 0, 160)]);
}
$j = json_decode((string)$res, true);
$text = is_array($j) ? ($j['choices'][0]['message']['content'] ?? null) : null;
if (!is_string($text)) out(502, ['error' => 'format']);
out(200, ['text' => $text]);
