<?php
// Guest-facing endpoints, called by index.html. PHP 7.3 compatible.
require __DIR__ . '/lib.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');

function wr_out($arr, $status = 200) { http_response_code($status); echo json_encode($arr); exit; }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { wr_out(array('error' => 'Not available.'), 405); }
$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in)) { wr_out(array('error' => 'Bad request.'), 400); }

$c = wr_config();
if (wr_config_problems()) { wr_out(array('error' => 'This page is not open yet. Please check back soon.'), 503); }

$action = isset($in['action']) ? $in['action'] : '';
$code = wr_clean_code(isset($in['code']) ? $in['code'] : '');

// What a booking looks like to the guest, including how to pay.
function wr_public_booking($b) {
    $c = wr_config();
    return array(
        'name' => $b['name'], 'email' => $b['email'], 'nights' => $b['nights'], 'note' => isset($b['note']) ? $b['note'] : '',
        'rate' => $b['rate'], 'amount' => $b['amount'], 'status' => $b['status'], 'memo' => wr_memo($b),
        'venmo_link' => wr_venmo_link($b), 'venmo_username' => $c['venmo_username'],
        'zelle_contact' => $c['zelle_contact'], 'zelle_name' => $c['zelle_name'], 'pay_by' => $c['pay_by'],
    );
}
function wr_rooms_taken($d, $exceptCode) {
    $n = 0;
    foreach ($d['bookings'] as $k => $b) { if ($k !== $exceptCode && $b['status'] !== 'cancelled') { $n++; } }
    return $n;
}

try {
    if ($action === 'invite') {
        $res = wr_store(function (&$d) use ($code, $c) {
            $ok = $code !== '' && isset($d['invites'][$code]) && empty($d['invites'][$code]['disabled']);
            $saw = !$ok ? 'invalid code' : (!empty($d['invites'][$code]['offer']) ? 'offer' : 'hotels only');
            $d['visits'][] = array('at' => date('c'), 'code' => substr($code, 0, 12), 'saw' => $saw);
            if (count($d['visits']) > 4000) { $d['visits'] = array_slice($d['visits'], -4000); }
            if (!$ok) { return array('ok' => false); }
            $inv = $d['invites'][$code];
            $booking = isset($d['bookings'][$code]) && $d['bookings'][$code]['status'] !== 'cancelled' ? $d['bookings'][$code] : null;
            $full = $c['max_rooms'] > 0 && !$booking && wr_rooms_taken($d, $code) >= $c['max_rooms'];
            return array('ok' => true, 'invite' => $inv, 'booking' => $booking, 'full' => $full);
        });
        if (!$res['ok']) { usleep(400000); wr_out(array('error' => 'That code was not recognised. Please check it and try again.'), 404); }
        $inv = $res['invite'];
        $out = array(
            'site_title' => $c['site_title'], 'name' => $inv['name'], 'email' => isset($inv['email']) ? $inv['email'] : '',
            'offer' => !empty($inv['offer']), 'public_hotels' => array_values($c['public_hotels']),
        );
        if (!empty($inv['offer'])) {
            $out['rate'] = (float)$c['nightly_rate'];
            $out['hotel_name'] = $c['hotel_name'];
            $out['nights'] = $c['nights'];
            $out['pay_by'] = $c['pay_by'];
            $out['full'] = $res['full'];
            $out['booking'] = $res['booking'] ? wr_public_booking($res['booking']) : null;
        }
        wr_out($out);
    }

    if ($action === 'book') {
        $name  = wr_line(isset($in['name']) ? $in['name'] : '', 120);
        $email = wr_line(isset($in['email']) ? $in['email'] : '', 200);
        $note  = wr_line(isset($in['note']) ? $in['note'] : '', 500);
        $nights = array();
        if (isset($in['nights']) && is_array($in['nights'])) {
            foreach (array_keys($c['nights']) as $k) { if (in_array($k, $in['nights'], true)) { $nights[] = $k; } }
        }
        if ($name === '') { wr_out(array('error' => 'Please enter your name.'), 422); }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { wr_out(array('error' => 'Please enter a valid email address.'), 422); }
        if (!$nights) { wr_out(array('error' => 'Please choose at least one night.'), 422); }

        $res = wr_store(function (&$d) use ($code, $c, $name, $email, $note, $nights) {
            if ($code === '' || !isset($d['invites'][$code]) || !empty($d['invites'][$code]['disabled']) || empty($d['invites'][$code]['offer'])) {
                return array('error' => 'That code was not recognised.', 'status' => 404, 'save' => false);
            }
            $old = isset($d['bookings'][$code]) ? $d['bookings'][$code] : null;
            if ($old && $old['status'] === 'paid') {
                return array('error' => 'Your room is already paid for and confirmed. To change it, please get in touch with us directly.', 'status' => 409, 'save' => false);
            }
            $isNew = !$old || $old['status'] === 'cancelled';
            if ($c['max_rooms'] > 0 && $isNew && wr_rooms_taken($d, $code) >= $c['max_rooms']) {
                return array('error' => 'We are sorry, all of the rooms have now been taken.', 'status' => 409, 'save' => false);
            }
            $rate = (float)$c['nightly_rate'];
            $b = array(
                'code' => $code, 'name' => $name, 'email' => $email, 'note' => $note, 'nights' => $nights,
                'rate' => $rate, 'amount' => round($rate * count($nights), 2), 'status' => 'pending',
                'created_at' => $isNew ? date('c') : $old['created_at'], 'updated_at' => date('c'),
            );
            $d['bookings'][$code] = $b;
            return array('booking' => $b);
        });
        if (isset($res['error'])) { wr_out(array('error' => $res['error']), $res['status']); }
        $sent = wr_send_signup_emails($res['booking']);
        wr_out(array('booking' => wr_public_booking($res['booking']), 'emailed' => $sent));
    }

    wr_out(array('error' => 'Bad request.'), 400);
} catch (Exception $e) {
    wr_out(array('error' => 'Something went wrong on our side. Please try again in a little while.'), 500);
}
