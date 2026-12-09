<?php
// Public endpoint used by the guest-facing site. A guest's link code only ever
// returns that guest's own details.
declare(strict_types=1);
require __DIR__ . '/lib.php';

function find_guest(array $guests, string $token): ?int {
    if (!preg_match('/^[a-z0-9]{6,20}$/', $token)) return null;
    foreach ($guests as $i => $g) if (hash_equals($g['token'], $token)) return $i;
    return null;
}
function public_view(array $g, array $s): array {
    $out = [
        'first' => $g['first'], 'last' => $g['last'], 'lodging' => $g['lodging'],
        'events' => $g['events'], 'rsvp' => $g['rsvp'] ?? null,
        'privateEvents' => array_values(array_filter(private_events(), fn($e) => in_array($e['id'], $g['events'], true))),
    ];
    if ($g['lodging'] === 'reduced') {
        $out['offer'] = $s['reduced'];
        if (!empty($g['payLink'])) $out['offer']['paymentLink'] = $g['payLink'];
        $out['offer']['note'] = $g['payNote'] ?? '';
        $out['offer']['canReserve'] = reservations_open($s);
        $out['reservation'] = $g['reservation'] ?? null;
    } elseif ($g['lodging'] === 'hosted') {
        $out['offer'] = $s['hosted'];
        $out['hosted'] = $g['hosted'] ?? null;
    }
    return $out;
}

$action = $_GET['action'] ?? '';
$in = $_SERVER['REQUEST_METHOD'] === 'POST' ? body() : $_GET;
$token = strtolower(str_in($in['t'] ?? '', 20));

with_lock(function () use ($action, $in, $token) {
    $s = settings();
    if (throttle_hit('guest', 30, 600, false)) fail(429, 'Too many tries. Wait a few minutes and try again.');
    $guests = read_data('guests');
    $i = find_guest($guests, $token);
    if ($i === null) { throttle_hit('guest', 30, 600); fail(404, 'We could not find that invitation.'); }
    $g = &$guests[$i];

    if ($action === 'guest') {
        if (!empty($in['view'])) {
            $g['views'] = ($g['views'] ?? 0) + 1;
            $g['firstSeen'] = $g['firstSeen'] ?? now_iso();
            $g['lastSeen'] = now_iso();
            write_data('guests', $guests);
        }
        json_out(['guest' => public_view($g, $s)]);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail(405, 'Use POST.');

    if ($action === 'rsvp') {
        $answers = [];
        foreach ($g['events'] as $e) $answers[$e] = !empty($in['answers'][$e]);
        $g['rsvp'] = ['answers' => $answers, 'notes' => str_in($in['notes'] ?? '', 1000), 'at' => now_iso()];
        write_data('guests', $guests);
        json_out(['ok' => true, 'guest' => public_view($g, $s)]);
    }
    if ($action === 'reserve') {
        if ($g['lodging'] !== 'reduced' || !reservations_open($s)) fail(403, 'Not available for this invitation.');
        if (!empty($g['reservation']['paid'])) fail(409, 'Your room is already paid for. Email us if you need to change it.');
        $picked = is_array($in['nights'] ?? null) ? $in['nights'] : [];
        $nights = array_values(array_filter($s['reduced']['nights'], fn($n) => in_array($n, $picked, true)));
        if (!$nights) unset($g['reservation']);       // unticking every night cancels the reservation
        else $g['reservation'] = ['nights' => $nights, 'rate' => $s['reduced']['nightlyRate'],
            'total' => round($s['reduced']['nightlyRate'] * count($nights), 2), 'paid' => false, 'at' => now_iso()];
        write_data('guests', $guests);
        json_out(['ok' => true, 'guest' => public_view($g, $s)]);
    }
    if ($action === 'hosted') {
        if ($g['lodging'] !== 'hosted') fail(403, 'Not available for this invitation.');
        $g['hosted'] = ['accept' => ($in['accept'] ?? '') === 'yes', 'nights' => str_in($in['nights'] ?? '', 200), 'at' => now_iso()];
        write_data('guests', $guests);
        json_out(['ok' => true, 'guest' => public_view($g, $s)]);
    }
    fail(400, 'Unknown action.');
});
