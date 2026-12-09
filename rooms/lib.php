<?php
// Shared helpers. Written for PHP 7.3 (no arrow functions, no typed properties, no PHP 8 functions).

define('WR_BUILD', 'wedding-rooms v2 · 2026-11-20');
define('WR_DATA_DIR', __DIR__ . '/data');
define('WR_STORE', WR_DATA_DIR . '/store.php');      // a .php file so it can never be read over the web
define('WR_GUARD', "<?php exit; ?>\n");

function wr_config() {
    static $c = null;
    if ($c === null) { $c = require __DIR__ . '/config.php'; }
    return $c;
}

// The web address of this folder, ending in a slash. Nothing is hard-coded, so the folder can be moved.
// Order: the address set in config.php, else the address you last opened admin.php at, else the current request.
function wr_detect_base_url() {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
          || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    $host = isset($_SERVER['HTTP_HOST']) ? preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', $_SERVER['HTTP_HOST']) : 'localhost';
    $dir = isset($_SERVER['SCRIPT_NAME']) ? str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])) : '';
    return ($https ? 'https' : 'http') . '://' . $host . rtrim($dir, '/') . '/';
}
function wr_base_url($stored = null) {
    $c = wr_config();
    if (!empty($c['base_url']) && strpos($c['base_url'], 'CHANGE-ME') === false) { return rtrim($c['base_url'], '/') . '/'; }
    if ($stored === null) { $d = wr_read(); $stored = isset($d['settings']['base_url']) ? $d['settings']['base_url'] : ''; }
    return $stored !== '' ? $stored : wr_detect_base_url();
}
// Called from admin.php once you are signed in: remembers where the site lives now, so emails link to the right place after a move.
function wr_remember_base_url() {
    $c = wr_config();
    if (!empty($c['base_url']) && strpos($c['base_url'], 'CHANGE-ME') === false) { return; }
    $now = wr_detect_base_url();
    $d = wr_read();
    if (!isset($d['settings']['base_url']) || $d['settings']['base_url'] !== $now) {
        wr_store(function (&$d) use ($now) { $d['settings']['base_url'] = $now; return true; });
    }
}

function wr_h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function wr_empty_store() {
    return array('invites' => array(), 'bookings' => array(), 'visits' => array(), 'settings' => array());
}

// Run $fn(&$data) with the store locked; saves if $fn returns anything other than false.
function wr_store($fn) {
    if (!is_dir(WR_DATA_DIR)) { @mkdir(WR_DATA_DIR, 0755, true); }
    $fh = fopen(WR_STORE, 'c+');
    if (!$fh) { throw new Exception('The data folder is not writable.'); }
    flock($fh, LOCK_EX);
    $raw = stream_get_contents($fh);
    $data = wr_empty_store();
    if (strlen($raw) > strlen(WR_GUARD)) {
        $j = json_decode(substr($raw, strlen(WR_GUARD)), true);
        if (is_array($j)) { $data = array_merge($data, $j); }
    }
    $result = $fn($data);
    if ($result !== false) {
        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, WR_GUARD . json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        fflush($fh);
    }
    flock($fh, LOCK_UN);
    fclose($fh);
    return $result;
}

function wr_read() {
    $out = null;
    wr_store(function (&$d) use (&$out) { $out = $d; return false; });
    return $out;
}

// Invite codes: 8 characters, no look-alike letters or digits.
function wr_new_code($existing) {
    $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    do {
        $code = '';
        $bytes = random_bytes(8);
        for ($i = 0; $i < 8; $i++) { $code .= $alphabet[ord($bytes[$i]) % strlen($alphabet)]; }
    } while (isset($existing[$code]) || ctype_digit($code)); // never all digits, so PHP keeps it as a text key
    return $code;
}

function wr_clean_code($s) { return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)$s)); }

// One line of text: trimmed, no line breaks, limited length. Safe to place in an email header.
function wr_line($s, $max = 200) {
    $s = trim(preg_replace('/[\r\n\t]+/', ' ', (string)$s));
    return function_exists('mb_substr') ? mb_substr($s, 0, $max) : substr($s, 0, $max);
}

function wr_money($n) { return '$' . number_format((float)$n, 2); }

function wr_night_labels($keys) {
    $c = wr_config(); $out = array();
    foreach ($c['nights'] as $k => $label) { if (in_array($k, $keys, true)) { $out[] = $label; } }
    return $out;
}

function wr_memo($booking) { return 'Wedding room ' . $booking['code']; }

function wr_venmo_link($booking) {
    $c = wr_config();
    if ($c['venmo_username'] === '') { return ''; }
    return 'https://venmo.com/' . rawurlencode($c['venmo_username']) . '?txn=pay&amount=' . rawurlencode(number_format($booking['amount'], 2, '.', ''))
         . '&note=' . rawurlencode(wr_memo($booking));
}

// Plain-text description of how to pay, used in emails.
function wr_pay_text($booking) {
    $c = wr_config(); $lines = array();
    if ($c['venmo_username'] !== '') {
        $lines[] = 'Venmo: @' . $c['venmo_username'] . '  (' . wr_venmo_link($booking) . ')';
        $lines[] = '  Please send it as a personal payment, not as "goods and services".';
    }
    if ($c['zelle_contact'] !== '') {
        $lines[] = 'Zelle: send to ' . $c['zelle_contact'] . ($c['zelle_name'] !== '' ? ' (' . $c['zelle_name'] . ')' : '') . ' from your bank\'s app.';
    }
    $lines[] = 'Put this in the note or memo so we can match it: ' . wr_memo($booking);
    if ($c['pay_by'] !== '') { $lines[] = 'Please pay by ' . $c['pay_by'] . '.'; }
    return implode("\n", $lines);
}

function wr_booking_text($booking) {
    $c = wr_config();
    $nights = wr_night_labels($booking['nights']);
    $t  = 'Name: ' . $booking['name'] . "\n";
    $t .= 'Email: ' . $booking['email'] . "\n";
    if ($c['hotel_name'] !== '') { $t .= 'Hotel: ' . $c['hotel_name'] . "\n"; }
    $t .= 'Nights: ' . implode(', ', $nights) . ' (' . count($nights) . ")\n";
    $t .= 'Rate: ' . wr_money($booking['rate']) . " per night\n";
    $t .= 'Total: ' . wr_money($booking['amount']) . "\n";
    if (!empty($booking['note'])) { $t .= 'Note from guest: ' . $booking['note'] . "\n"; }
    $t .= 'Invite code: ' . $booking['code'] . "\n";
    return $t;
}

function wr_mail($to, $subject, $body) {
    $c = wr_config();
    $to = wr_line($to); $subject = wr_line($subject, 150);
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) { return false; }
    if (!empty($c['mail_log_only'])) {
        file_put_contents(WR_DATA_DIR . '/mail.log', "=== " . date('c') . "\nTo: $to\nSubject: $subject\n\n$body\n\n", FILE_APPEND | LOCK_EX);
        return true;
    }
    $from = wr_line($c['from_email']);
    $headers  = 'From: ' . wr_line($c['from_name'], 60) . ' <' . $from . ">\r\n";
    $headers .= 'Reply-To: ' . wr_line($c['owner_email']) . "\r\n";
    $headers .= "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n";
    $encoded = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    return @mail($to, $encoded, str_replace("\n", "\r\n", str_replace("\r\n", "\n", $body)), $headers, '-f' . $from);
}

// Sent to both sides when a guest signs up (payment still to come).
function wr_send_signup_emails($booking) {
    $c = wr_config();
    $guest  = "Hi " . $booking['name'] . ",\n\nThank you. We have your room request for the wedding weekend:\n\n" . wr_booking_text($booking)
            . "\nTo confirm the room, please pay " . wr_money($booking['amount']) . ":\n\n" . wr_pay_text($booking)
            . "\n\nYou will get another email from us as soon as we have received the payment.\n\n" . $c['host_names'] . "\n";
    $owner  = "New room request (payment not yet received):\n\n" . wr_booking_text($booking)
            . "\nWhen the payment arrives, open the admin page and press \"Mark paid\":\n" . wr_base_url() . "admin.php\n";
    $a = wr_mail($booking['email'], $c['site_title'] . ': your room request', $guest);
    $b = wr_mail($c['owner_email'], 'Room request: ' . $booking['name'] . ' (' . wr_money($booking['amount']) . ')', $owner);
    return $a && $b;
}

// Sent to both sides when the owner marks the booking as paid.
function wr_send_paid_emails($booking) {
    $c = wr_config();
    $guest  = "Hi " . $booking['name'] . ",\n\nWe have received your payment of " . wr_money($booking['amount']) . ". Your room is confirmed:\n\n"
            . wr_booking_text($booking) . "\nSee you there!\n\n" . $c['host_names'] . "\n";
    $owner  = "Payment recorded and confirmation sent to the guest:\n\n" . wr_booking_text($booking)
            . 'Paid: ' . $booking['paid_at'] . (!empty($booking['paid_via']) ? ' via ' . $booking['paid_via'] : '') . "\n";
    $a = wr_mail($booking['email'], $c['site_title'] . ': payment received, room confirmed', $guest);
    $b = wr_mail($c['owner_email'], 'Paid: ' . $booking['name'] . ' (' . wr_money($booking['amount']) . ')', $owner);
    return $a && $b;
}

// Settings that must be filled in before guests can use the site.
function wr_config_problems() {
    $c = wr_config(); $p = array();
    if ($c['admin_password'] === 'CHANGE-ME' || strlen($c['admin_password']) < 8) { $p[] = 'admin_password is not set (use at least 8 characters)'; }
    if (!filter_var($c['owner_email'], FILTER_VALIDATE_EMAIL) || strpos($c['owner_email'], 'CHANGE-ME') !== false) { $p[] = 'owner_email is not set'; }
    if (!($c['nightly_rate'] > 0)) { $p[] = 'nightly_rate is not set'; }
    if ($c['venmo_username'] === '' && $c['zelle_contact'] === '') { $p[] = 'neither venmo_username nor zelle_contact is set'; }
    return $p;
}
