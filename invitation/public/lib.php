<?php
// Shared helpers for the wedding site. All guest data lives in /data as JSON,
// wrapped in PHP files so the web server never hands the contents to a browser.
declare(strict_types=1);

const DATA_DIR = __DIR__ . '/data';
const GUARD = "<?php http_response_code(404); exit; ?>\n";
const LODGING = ['standard', 'reduced', 'hosted'];

function data_init(): void {
    if (!is_dir(DATA_DIR)) mkdir(DATA_DIR, 0700, true);
    if (!is_file(DATA_DIR . '/.htaccess')) file_put_contents(DATA_DIR . '/.htaccess', "Require all denied\n");
    if (!is_file(DATA_DIR . '/index.html')) file_put_contents(DATA_DIR . '/index.html', '');
}
function data_path(string $name): string { return DATA_DIR . "/$name.json.php"; }

function read_data(string $name, array $default = []): array {
    $f = data_path($name);
    if (!is_file($f)) return $default;
    $raw = (string) file_get_contents($f);
    if (strncmp($raw, GUARD, strlen(GUARD)) === 0) $raw = substr($raw, strlen(GUARD));
    $d = json_decode($raw, true);
    return is_array($d) ? $d : $default;
}
function write_data(string $name, array $data): void {
    $f = data_path($name);
    $tmp = $f . '.' . bin2hex(random_bytes(6)) . '.tmp';
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG);
    if ($json === false || file_put_contents($tmp, GUARD . $json, LOCK_EX) === false) fail(500, 'Could not save. Check that the data folder is writable.');
    rename($tmp, $f);
}
/** Run $fn while holding an exclusive lock, so two requests never overwrite each other. */
function with_lock(callable $fn) {
    data_init();
    $h = fopen(DATA_DIR . '/.lock', 'c');
    flock($h, LOCK_EX);
    try { return $fn(); } finally { flock($h, LOCK_UN); fclose($h); }
}

function settings_defaults(): array {
    return [
        // nightlyRate + nights turn on room reservations for reduced-rate guests
        'reduced' => ['description' => '', 'price' => '', 'nightlyRate' => 0, 'nights' => [], 'payBy' => '',
                      'venmo' => '', 'zelle' => '', 'paymentLink' => ''],
        'hosted'  => ['description' => '', 'replyBy' => ''],
        // Starting values for the admin's Email tab. The mailbox password is entered there, never here.
        'mail'    => ['host' => 'smtp.gmail.com', 'port' => 465, 'username' => 'nateandkerry.ackerman@gmail.com', 'password' => '',
                      'fromName' => 'Nate & Kerry', 'fromEmail' => 'nateandkerry.ackerman@gmail.com', 'replyTo' => ''],
    ];
}
function settings(): array {
    $s = read_data('settings');
    if (empty($s['secret'])) {
        $s['secret'] = bin2hex(random_bytes(32));
        write_data('settings', $s);
    }
    $d = settings_defaults();
    foreach ($d as $k => $v) $s[$k] = array_merge($v, is_array($s[$k] ?? null) ? $s[$k] : []);
    return $s;
}
function reservations_open(array $s): bool { return $s['reduced']['nightlyRate'] > 0 && count($s['reduced']['nights']) > 0; }

/** The guest's private link code: a keyed hash of their name, so it can't be worked out from the name alone. */
function make_token(string $secret, string $id, string $first, string $last): string {
    $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
    $h = hash_hmac('sha256', mb_strtolower(trim($first) . ' ' . trim($last)) . '|' . $id, $secret, true);
    $out = '';
    for ($i = 0; $i < 10; $i++) $out .= $alphabet[ord($h[$i]) % strlen($alphabet)];
    return $out;
}

/** Invitation-only activities from private-content.php. */
function private_events(): array {
    $f = __DIR__ . '/private-content.php';
    $c = is_file($f) ? (include $f) : [];
    $out = [];
    foreach ((is_array($c) ? ($c['events'] ?? []) : []) as $e) {
        if (!is_array($e) || !preg_match('/^[A-Za-z0-9_-]{1,40}$/', (string) ($e['id'] ?? ''))) continue;
        $out[] = ['id' => $e['id'], 'day' => (string) ($e['day'] ?? ''), 'time' => (string) ($e['time'] ?? ''),
            'name' => (string) ($e['name'] ?? $e['id']), 'where' => (string) ($e['where'] ?? ''), 'details' => (string) ($e['details'] ?? ''),
            'when' => ($e['when'] ?? 'before') === 'after' ? 'after' : 'before'];
    }
    return $out;
}

function client_ip(): string { return $_SERVER['REMOTE_ADDR'] ?? 'unknown'; }

/** Count a failed attempt for this visitor; true once they've had too many in the window. Call inside with_lock. */
function throttle_hit(string $bucket, int $limit, int $windowSeconds, bool $record = true): bool {
    $t = read_data('throttle');
    $now = time();
    foreach ($t as $k => $v) if ($v[1] + $windowSeconds * 4 < $now) unset($t[$k]);
    $key = $bucket . ':' . hash('sha256', client_ip());
    $v = $t[$key] ?? [0, $now];
    if ($v[1] + $windowSeconds < $now) $v = [0, $now];
    if ($record) { $v[0]++; $t[$key] = $v; write_data('throttle', $t); }
    return $v[0] > $limit;
}

function json_out($data, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function fail(int $status, string $message): void { json_out(['error' => $message], $status); }
function body(): array {
    $d = json_decode((string) file_get_contents('php://input'), true);
    return is_array($d) ? $d : [];
}
function str_in($v, int $max): string { return mb_substr(trim(is_string($v) ? $v : ''), 0, $max); }
function now_iso(): string { return gmdate('c'); }
