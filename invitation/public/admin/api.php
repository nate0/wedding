<?php
// Admin endpoint. Everything except sign-in and first-time setup needs a signed-in admin.
declare(strict_types=1);
require __DIR__ . '/../lib.php';
require __DIR__ . '/../mail.php';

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
    if (!is_string($v) || strlen($v) < 6) fail(400, 'Passwords need at least 6 characters.');
    return password_hash($v, PASSWORD_DEFAULT);
}
function full_state(): array {
    $s = settings();
    return ['guests' => array_values(read_data('guests')), 'admins' => array_keys(read_data('admins')),
        'settings' => ['reduced' => $s['reduced'], 'hosted' => $s['hosted'],
            // the mailbox password is never sent back to the browser
            'mail' => ['password' => '', 'hasPassword' => $s['mail']['password'] !== '', 'ready' => mail_ready($s['mail'])] + $s['mail']],
        'privateEvents' => array_map(fn($e) => ['id' => $e['id'], 'name' => $e['name']], private_events())];
}

/** Fill {first}, {link} and the other placeholders in for one guest. */
function fill_placeholders(string $text, array $g, array $s, string $siteUrl): string {
    $r = $g['reservation'] ?? null;
    return strtr($text, [
        '{first}' => $g['first'], '{last}' => $g['last'], '{name}' => trim($g['first'] . ' ' . $g['last']),
        '{link}' => $siteUrl . '?' . $g['token'],
        '{nights}' => $r ? implode(', ', $r['nights']) : '', '{total}' => $r ? '$' . rtrim(rtrim(number_format((float) $r['total'], 2), '0'), '.') : '',
        '{venmo}' => $s['reduced']['venmo'], '{zelle}' => $s['reduced']['zelle'], '{payby}' => $s['reduced']['payBy'],
    ]);
}

$pending = with_lock(function () use ($in, $action, $me) {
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
        case 'reservation_paid':
            $found = false;
            foreach ($guests as &$g) if ($g['id'] === (string) ($in['id'] ?? '') && !empty($g['reservation'])) {
                $g['reservation']['paid'] = !empty($in['paid']);
                $g['reservation']['paidAt'] = !empty($in['paid']) ? now_iso() : null;
                $found = true;
            }
            unset($g);
            if (!$found) fail(404, 'That guest has no reservation.');
            break;
        case 'mail_save':
            $m = $in['mail'] ?? [];
            $from = str_in($m['fromEmail'] ?? '', 200); $reply = str_in($m['replyTo'] ?? '', 200);
            foreach ([$from, $reply] as $addr) if ($addr !== '' && !filter_var($addr, FILTER_VALIDATE_EMAIL)) fail(400, "\"$addr\" is not a valid email address.");
            $host = str_in($m['host'] ?? '', 200);
            if ($host !== '' && !preg_match('/^[A-Za-z0-9.-]+$/', $host)) fail(400, 'The mail server name looks wrong. It is usually something like smtp.example.com.');
            $port = (int) ($m['port'] ?? 465);
            if ($port < 1 || $port > 65535) fail(400, 'The port is a number, usually 465 or 587.');
            $pw = is_string($m['password'] ?? null) ? $m['password'] : '';
            $s['mail'] = ['host' => $host, 'port' => $port, 'username' => str_in($m['username'] ?? '', 200),
                'password' => $pw !== '' ? $pw : $s['mail']['password'],          // blank keeps the saved one
                'fromName' => str_in($m['fromName'] ?? '', 100), 'fromEmail' => $from, 'replyTo' => $reply];
            write_data('settings', array_intersect_key($s, array_flip(['secret', 'reduced', 'hosted', 'mail'])));
            json_out(['ok' => true] + full_state());
        case 'email_send':
            // Every send needs the admin's password again, on top of being signed in.
            if (throttle_hit('emailpw', 8, 900, false)) fail(429, 'Too many wrong passwords. Wait 15 minutes and try again.');
            if (!password_verify((string) ($in['password'] ?? ''), $admins[$me]['hash'])) { throttle_hit('emailpw', 8, 900); fail(401, 'That is not your admin password. Nothing was sent.'); }
            if (empty($in['confirmed'])) fail(400, 'Confirm the send first.');
            if (!mail_ready($s['mail'])) fail(400, 'Set up the mailbox in the Email tab first.');
            $subject = str_in($in['subject'] ?? '', 200); $text = is_string($in['body'] ?? null) ? mb_substr($in['body'], 0, 20000) : '';
            if ($subject === '' || trim($text) === '') fail(400, 'The email needs a subject and a message.');
            $siteUrl = 'https://' . preg_replace('/[^A-Za-z0-9.:-]/', '', $_SERVER['HTTP_HOST'] ?? '') . rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/admin/api.php')), '/') . '/';
            $messages = []; $skipped = [];
            $testTo = str_in($in['testTo'] ?? '', 200);
            if ($testTo !== '') {
                if (!filter_var($testTo, FILTER_VALIDATE_EMAIL)) fail(400, 'The test address is not a valid email address.');
                $sample = ['first' => 'Test', 'last' => 'Guest', 'token' => 'example', 'reservation' => null];
                $messages[] = ['id' => '', 'name' => $testTo, 'to' => $testTo, 'subject' => fill_placeholders($subject, $sample, $s, $siteUrl), 'body' => fill_placeholders($text, $sample, $s, $siteUrl)];
            } else {
                foreach ($guests as $g) {
                    if (!in_array($g['id'], $ids, true)) continue;
                    $name = trim($g['first'] . ' ' . $g['last']);
                    if (!filter_var($g['email'], FILTER_VALIDATE_EMAIL)) { $skipped[] = $name; continue; }
                    $messages[] = ['id' => $g['id'], 'name' => $name, 'to' => $g['email'], 'subject' => fill_placeholders($subject, $g, $s, $siteUrl), 'body' => fill_placeholders($text, $g, $s, $siteUrl)];
                }
                if (count($messages) > 300) fail(400, 'Send to at most 300 guests at a time.');
            }
            if (!$messages) fail(400, 'None of the selected guests has an email address.');
            return ['messages' => $messages, 'skipped' => $skipped, 'mail' => $s['mail'], 'subject' => $subject, 'by' => $me];   // sent below, outside the lock
        case 'settings_save':
            $r = $in['reduced'] ?? []; $h = $in['hosted'] ?? [];
            $link = str_in($r['paymentLink'] ?? '', 500);
            if ($link !== '' && !preg_match('#^https://#i', $link)) fail(400, 'Payment links must start with https://');
            $nights = [];
            foreach (is_array($r['nights'] ?? null) ? $r['nights'] : [] as $n) { $n = str_in($n, 60); if ($n !== '' && !in_array($n, $nights, true) && count($nights) < 14) $nights[] = $n; }
            $s['reduced'] = ['description' => str_in($r['description'] ?? '', 2000), 'price' => str_in($r['price'] ?? '', 200),
                'nightlyRate' => max(0, round((float) ($r['nightlyRate'] ?? 0), 2)), 'nights' => $nights,
                'payBy' => str_in($r['payBy'] ?? '', 200), 'venmo' => ltrim(str_in($r['venmo'] ?? '', 60), '@'),
                'zelle' => str_in($r['zelle'] ?? '', 120), 'paymentLink' => $link];
            $s['hosted'] = ['description' => str_in($h['description'] ?? '', 2000), 'replyBy' => str_in($h['replyBy'] ?? '', 200)];
            write_data('settings', array_intersect_key($s, array_flip(['secret', 'reduced', 'hosted', 'mail'])));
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

// ---- sending email: outside the lock, so a slow mail server never blocks guests ----
if (is_array($pending)) {
    try { $results = smtp_send($pending['mail'], $pending['messages']); }
    catch (RuntimeException $e) { fail(502, $e->getMessage() . ' Nothing was sent.'); }
    $sent = []; $failed = [];
    foreach ($pending['messages'] as $i => $m) {
        if ($results[$i]['ok']) $sent[$m['id']] = $m['name'];
        else $failed[] = $m['name'] . ': ' . $results[$i]['error'];
    }
    with_lock(function () use ($sent, $pending) {
        $guests = read_data('guests');
        foreach ($guests as &$g) if (isset($sent[$g['id']])) {
            $g['emails'] = array_slice(array_merge($g['emails'] ?? [], [['at' => now_iso(), 'subject' => $pending['subject'], 'by' => $pending['by']]]), -20);
        }
        unset($g);
        write_data('guests', $guests);
    });
    json_out(['ok' => true, 'sent' => count($sent), 'failed' => $failed, 'skipped' => $pending['skipped']] + full_state());
}

