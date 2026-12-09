<?php
// Admin endpoint. Everything except sign-in and first-time setup needs a signed-in admin.
declare(strict_types=1);
require __DIR__ . '/../lib.php';

session_name('wedding_admin');
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Strict',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
session_start();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail(405, 'Use POST.');
$in = body();
$action = str_in($in['action'] ?? '', 40);
$me = $_SESSION['admin'] ?? null;

function clean_guest(array $in): array {
    $first = str_in($in['first'] ?? '', 80); $last = str_in($in['last'] ?? '', 80);
    if ($first === '' && $last === '') fail(400, 'Each guest needs a name.');
    $email = str_in($in['email'] ?? '', 200);
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) fail(400, "\"$email\" is not a valid email address.");
    $lodging = in_array($in['lodging'] ?? '', LODGING, true) ? $in['lodging'] : 'standard';
    $payLink = str_in($in['payLink'] ?? '', 500);
    if ($payLink !== '' && !preg_match('#^https://#i', $payLink)) fail(400, 'Payment links must start with https://');
    return ['first' => $first, 'last' => $last, 'email' => $email, 'lodging' => $lodging,
        'tags' => clean_tags($in['tags'] ?? []), 'events' => clean_ids($in['events'] ?? []),
        'payLink' => $payLink, 'payNote' => str_in($in['payNote'] ?? '', 300)];
}
function clean_tags($tags): array {
    $out = [];
    foreach (is_array($tags) ? $tags : [] as $t) { $t = mb_strtolower(str_in($t, 40)); if ($t !== '' && !in_array($t, $out, true)) $out[] = $t; }
    return $out;
}
function clean_ids($ids): array {
    $out = [];
    foreach (is_array($ids) ? $ids : [] as $v) if (is_string($v) && preg_match('/^[A-Za-z0-9_-]{1,40}$/', $v) && !in_array($v, $out, true)) $out[] = $v;
    return $out;
}
function new_guest(array $clean, string $secret, array $existing): array {
    do {
        $id = bin2hex(random_bytes(6));
        $token = make_token($secret, $id, $clean['first'], $clean['last']);
    } while (in_array($token, array_column($existing, 'token'), true));
    return ['id' => $id, 'token' => $token] + $clean + ['views' => 0, 'created' => now_iso()];
}
function clean_username($v): string {
    $u = mb_strtolower(str_in($v, 40));
    if (!preg_match('/^[a-z0-9._@-]{3,40}$/', $u)) fail(400, 'Usernames are 3 to 40 letters, numbers, dots, dashes or @.');
    return $u;
}
function clean_password($v): string {
    if (!is_string($v) || strlen($v) < 10) fail(400, 'Passwords need at least 10 characters.');
    return password_hash($v, PASSWORD_DEFAULT);
}
function full_state(): array {
    $s = settings();
    return ['guests' => array_values(read_data('guests')), 'admins' => array_keys(read_data('admins')),
        'settings' => ['reduced' => $s['reduced'], 'hosted' => $s['hosted']],
        'privateEvents' => array_map(fn($e) => ['id' => $e['id'], 'name' => $e['name']], private_events())];
}

with_lock(function () use ($in, $action, $me) {
    $admins = read_data('admins');

    // ---- before sign-in ----
    if ($action === 'state') {
        if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
        $signedIn = $me !== null && isset($admins[$me]);
        json_out(['needsSetup' => !$admins, 'me' => $signedIn ? $me : null, 'csrf' => $_SESSION['csrf']] + ($signedIn ? full_state() : []));
    }
    if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], (string) ($in['csrf'] ?? ''))) fail(403, 'Your session expired. Reload the page.');

    if ($action === 'setup') {
        if ($admins) fail(403, 'Setup is already done.');
        $u = clean_username($in['username'] ?? '');
        write_data('admins', [$u => ['hash' => clean_password($in['password'] ?? null), 'created' => now_iso()]]);
        settings();
        session_regenerate_id(true); $_SESSION['admin'] = $u;
        json_out(['ok' => true]);
    }
    if ($action === 'login') {
        if (throttle_hit('login', 8, 900, false)) fail(429, 'Too many tries. Wait 15 minutes and try again.');
        $u = mb_strtolower(str_in($in['username'] ?? '', 40));
        $hash = $admins[$u]['hash'] ?? '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';
        if (!password_verify((string) ($in['password'] ?? ''), $hash) || !isset($admins[$u])) {
            throttle_hit('login', 8, 900);
            fail(401, 'That username and password don\'t match.');
        }
        session_regenerate_id(true); $_SESSION['admin'] = $u;
        json_out(['ok' => true]);
    }
    if ($action === 'logout') { $_SESSION = []; session_destroy(); json_out(['ok' => true]); }

    // ---- signed-in admins only ----
    if ($me === null || !isset($admins[$me])) fail(401, 'Sign in first.');
    $s = settings();
    $guests = read_data('guests');
    $ids = clean_ids($in['ids'] ?? []);

    switch ($action) {
        case 'guest_save':
            $clean = clean_guest($in['guest'] ?? []);
            $id = (string) ($in['guest']['id'] ?? '');
            if ($id === '') { $guests[] = new_guest($clean, $s['secret'], $guests); break; }
            $found = false;
            foreach ($guests as &$g) if ($g['id'] === $id) { $g = $clean + $g; $found = true; }   // link code stays the same after a rename
            unset($g);
            if (!$found) fail(404, 'That guest no longer exists.');
            break;
        case 'guests_add':
            $rows = is_array($in['guests'] ?? null) ? $in['guests'] : [];
            if (!$rows || count($rows) > 1000) fail(400, 'Add between 1 and 1000 guests at a time.');
            foreach ($rows as $row) $guests[] = new_guest(clean_guest(is_array($row) ? $row : []), $s['secret'], $guests);
            break;
        case 'guests_remove':
            $guests = array_values(array_filter($guests, fn($g) => !in_array($g['id'], $ids, true)));
            break;
        case 'guests_bulk':
            $op = $in['op'] ?? ''; $tags = clean_tags([$in['tag'] ?? '']);
            foreach ($guests as &$g) {
                if (!in_array($g['id'], $ids, true)) continue;
                if ($op === 'addTag' && $tags) $g['tags'] = array_values(array_unique(array_merge($g['tags'], $tags)));
                elseif ($op === 'removeTag' && $tags) $g['tags'] = array_values(array_diff($g['tags'], $tags));
                elseif ($op === 'setLodging' && in_array($in['lodging'] ?? '', LODGING, true)) $g['lodging'] = $in['lodging'];
                elseif ($op === 'setEvents') $g['events'] = clean_ids($in['events'] ?? []);
            }
            unset($g);
            break;
        case 'settings_save':
            $r = $in['reduced'] ?? []; $h = $in['hosted'] ?? [];
            $link = str_in($r['paymentLink'] ?? '', 500);
            if ($link !== '' && !preg_match('#^https://#i', $link)) fail(400, 'Payment links must start with https://');
            $s['reduced'] = ['description' => str_in($r['description'] ?? '', 2000), 'price' => str_in($r['price'] ?? '', 200),
                'payBy' => str_in($r['payBy'] ?? '', 200), 'paymentLink' => $link];
            $s['hosted'] = ['description' => str_in($h['description'] ?? '', 2000), 'replyBy' => str_in($h['replyBy'] ?? '', 200)];
            write_data('settings', $s);
            json_out(['ok' => true] + full_state());
        case 'admin_add':
            $u = clean_username($in['username'] ?? '');
            if (isset($admins[$u])) fail(400, 'That username is taken.');
            $admins[$u] = ['hash' => clean_password($in['password'] ?? null), 'created' => now_iso(), 'addedBy' => $me];
            write_data('admins', $admins);
            json_out(['ok' => true] + full_state());
        case 'admin_remove':
            $u = mb_strtolower(str_in($in['username'] ?? '', 40));
            if ($u === $me) fail(400, 'You can\'t remove yourself. Ask another admin to do it.');
            unset($admins[$u]);
            write_data('admins', $admins);
            json_out(['ok' => true] + full_state());
        case 'password_change':
            if (!password_verify((string) ($in['current'] ?? ''), $admins[$me]['hash'])) fail(400, 'Your current password is wrong.');
            $admins[$me]['hash'] = clean_password($in['password'] ?? null);
            write_data('admins', $admins);
            json_out(['ok' => true] + full_state());
        default:
            fail(400, 'Unknown action.');
    }
    write_data('guests', $guests);
    json_out(['ok' => true] + full_state());
});
