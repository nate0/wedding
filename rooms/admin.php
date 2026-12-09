<?php
// Private admin page: invites, QR codes, sign-ups, and "Mark paid". PHP 7.3 compatible.
require __DIR__ . '/lib.php';
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
session_name('wr_admin');
session_set_cookie_params(0, '/', '', !empty($_SERVER['HTTPS']), true);
session_start();
$c = wr_config();
$self = basename(__FILE__);

function wr_flash($msg) { $_SESSION['flash'] = $msg; }
function wr_back($anchor = '') { header('Location: ' . basename(__FILE__) . $anchor); exit; }

$pwUnset = ($c['admin_password'] === 'CHANGE-ME' || strlen($c['admin_password']) < 8);

// ---- sign in / out ----
if (isset($_POST['do']) && $_POST['do'] === 'login' && !$pwUnset) {
    if (hash_equals($c['admin_password'], isset($_POST['password']) ? (string)$_POST['password'] : '')) {
        session_regenerate_id(true);
        $_SESSION['admin'] = true;
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    } else { sleep(1); wr_flash('That password is not right.'); }
    wr_back();
}
if (isset($_GET['logout'])) { $_SESSION = array(); session_destroy(); wr_back(); }
$authed = !empty($_SESSION['admin']);

// ---- actions ----
if ($authed && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf']) || !hash_equals($_SESSION['csrf'], (string)$_POST['csrf'])) { wr_flash('That form had expired. Please try again.'); wr_back(); }
    $do = isset($_POST['do']) ? $_POST['do'] : '';
    $code = wr_clean_code(isset($_POST['code']) ? $_POST['code'] : '');

    if ($do === 'add_invites') {
        // One guest per line: Name, email, yes/no  (tabs from a spreadsheet work too). Email and offer are optional.
        $lines = preg_split('/\r\n|\r|\n/', isset($_POST['lines']) ? (string)$_POST['lines'] : '');
        $defaultOffer = !empty($_POST['offer']);
        $added = wr_store(function (&$d) use ($lines, $defaultOffer) {
            $n = 0;
            foreach ($lines as $line) {
                if (trim($line) === '') { continue; }
                $parts = strpos($line, "\t") !== false ? explode("\t", $line) : preg_split('/\s*[,;]\s*(?=[^,;]*@|(?:yes|no|y|n|offer|true|false)\s*$)/i', $line);
                $name = wr_line($parts[0], 120); if ($name === '') { continue; }
                $email = ''; $offer = $defaultOffer;
                for ($i = 1; $i < count($parts); $i++) {
                    $p = trim($parts[$i]);
                    if (strpos($p, '@') !== false) { $email = wr_line($p, 200); }
                    elseif (preg_match('/^(yes|y|offer|true|x|1)$/i', $p)) { $offer = true; }
                    elseif (preg_match('/^(no|n|false|0)$/i', $p)) { $offer = false; }
                }
                $code = wr_new_code($d['invites']);
                $d['invites'][$code] = array('code' => $code, 'name' => $name, 'email' => $email, 'offer' => $offer, 'created_at' => date('c'));
                $n++;
            }
            return $n;
        });
        wr_flash($added . ' invite' . ($added === 1 ? '' : 's') . ' added.');
        wr_back('#invites');
    }

    if ($do === 'toggle_offer' || $do === 'toggle_disabled' || $do === 'delete_invite') {
        $msg = wr_store(function (&$d) use ($do, $code) {
            if (!isset($d['invites'][$code])) { return 'That invite no longer exists.'; }
            if ($do === 'toggle_offer') { $d['invites'][$code]['offer'] = empty($d['invites'][$code]['offer']); return 'Offer ' . ($d['invites'][$code]['offer'] ? 'shown to ' : 'hidden from ') . $d['invites'][$code]['name'] . '.'; }
            if ($do === 'toggle_disabled') { $d['invites'][$code]['disabled'] = empty($d['invites'][$code]['disabled']); return 'Code ' . $code . ($d['invites'][$code]['disabled'] ? ' switched off.' : ' switched back on.'); }
            if (isset($d['bookings'][$code]) && $d['bookings'][$code]['status'] !== 'cancelled') { return 'That guest has a room request. Cancel it first, or switch the code off instead.'; }
            $name = $d['invites'][$code]['name']; unset($d['invites'][$code]); unset($d['bookings'][$code]);
            return 'Invite for ' . $name . ' deleted.';
        });
        wr_flash($msg); wr_back('#invites');
    }

    if ($do === 'mark_paid') {
        $via = wr_line(isset($_POST['via']) ? $_POST['via'] : '', 30);
        $b = wr_store(function (&$d) use ($code, $via) {
            if (!isset($d['bookings'][$code]) || $d['bookings'][$code]['status'] !== 'pending') { return null; }
            $d['bookings'][$code]['status'] = 'paid';
            $d['bookings'][$code]['paid_at'] = date('c');
            $d['bookings'][$code]['paid_via'] = $via;
            return $d['bookings'][$code];
        });
        if (!$b) { wr_flash('That request is not waiting for payment.'); }
        else { $ok = wr_send_paid_emails($b); wr_flash('Marked ' . $b['name'] . ' as paid. ' . ($ok ? 'Confirmation emails sent to you both.' : 'The confirmation email could NOT be sent. Please email them yourself.')); }
        wr_back('#bookings');
    }

    if ($do === 'unmark_paid' || $do === 'cancel_booking' || $do === 'resend') {
        $out = wr_store(function (&$d) use ($do, $code) {
            if (!isset($d['bookings'][$code])) { return array('msg' => 'That request no longer exists.'); }
            $b = $d['bookings'][$code];
            if ($do === 'unmark_paid') { $d['bookings'][$code]['status'] = 'pending'; unset($d['bookings'][$code]['paid_at'], $d['bookings'][$code]['paid_via']); return array('msg' => $b['name'] . ' is back to waiting for payment. No email was sent.'); }
            if ($do === 'cancel_booking') { $d['bookings'][$code]['status'] = 'cancelled'; return array('msg' => 'Request from ' . $b['name'] . ' cancelled. No email was sent.'); }
            return array('resend' => $b);
        });
        if (isset($out['resend'])) {
            $b = $out['resend'];
            $ok = $b['status'] === 'paid' ? wr_send_paid_emails($b) : ($b['status'] === 'pending' ? wr_send_signup_emails($b) : false);
            wr_flash($ok ? 'Emails sent again for ' . $b['name'] . '.' : 'The email could not be sent.');
        } else { wr_flash($out['msg']); }
        wr_back('#bookings');
    }

    if ($do === 'test_email') {
        $ok = wr_mail($c['owner_email'], $c['site_title'] . ': test email', "This is a test from the wedding rooms admin page.\nIf you are reading it, email sending works.\n");
        wr_flash($ok ? 'Test email sent to ' . $c['owner_email'] . '. Check your inbox and your spam folder.' : 'The test email could not be sent. Check owner_email and from_email in config.php.');
        wr_back();
    }
    wr_back();
}

// ---- downloads ----
if ($authed && isset($_GET['download'])) {
    $d = wr_read();
    if ($_GET['download'] === 'json') {
        header('Content-Type: application/json'); header('Content-Disposition: attachment; filename="wedding-rooms-backup-' . date('Y-m-d-Hi') . '.json"');
        echo json_encode($d, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit;
    }
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="wedding-room-requests-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, array('Name', 'Email', 'Nights', 'Number of nights', 'Rate', 'Amount', 'Status', 'Paid via', 'Paid at', 'Requested at', 'Note', 'Code'));
    foreach ($d['bookings'] as $b) {
        fputcsv($out, array($b['name'], $b['email'], implode(', ', wr_night_labels($b['nights'])), count($b['nights']), $b['rate'], $b['amount'], $b['status'],
            isset($b['paid_via']) ? $b['paid_via'] : '', isset($b['paid_at']) ? $b['paid_at'] : '', $b['created_at'], isset($b['note']) ? $b['note'] : '', $b['code']));
    }
    exit;
}

$flash = isset($_SESSION['flash']) ? $_SESSION['flash'] : ''; unset($_SESSION['flash']);
if ($authed) { wr_remember_base_url(); }
$d = $authed ? wr_read() : null;
$base = $authed ? wr_base_url(isset($d['settings']['base_url']) ? $d['settings']['base_url'] : '') : '';
$csrf = $authed ? $_SESSION['csrf'] : '';
function wr_form($do, $code, $label, $class = 'btn', $confirm = '', $extra = '') {
    global $csrf;
    return '<form method="post" style="display:inline"' . ($confirm ? ' onsubmit="return confirm(' . wr_h(json_encode($confirm)) . ')"' : '') . '>'
        . '<input type="hidden" name="csrf" value="' . wr_h($csrf) . '"><input type="hidden" name="do" value="' . wr_h($do) . '"><input type="hidden" name="code" value="' . wr_h($code) . '">'
        . $extra . '<button class="' . $class . '">' . wr_h($label) . '</button></form>';
}
function wr_when($iso) { $t = strtotime($iso); return $t ? date('M j, g:ia', $t) : ''; }
$printing = $authed && isset($_GET['print']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Wedding rooms: admin</title>
<style>
:root{--bg:#f6f3ee;--card:#fffdf9;--ink:#2b2a27;--muted:#7c776d;--line:#ddd6c9;--accent:#3f6b63;--warn:#a8552c;--warn-bg:#fbeee5}
*{box-sizing:border-box}
body{margin:0;background:var(--bg);color:var(--ink);font:15px/1.45 Georgia,serif}
header{display:flex;flex-wrap:wrap;gap:10px 18px;align-items:center;padding:14px 22px;background:var(--card);border-bottom:1px solid var(--line)}
h1{font-size:24px;margin:0;flex:1} h2{font-size:20px;margin:26px 0 6px}
main{padding:8px 22px 70px}
.sub{color:var(--muted);font-size:13.5px;margin:0 0 10px}
.wrap{overflow-x:auto;background:var(--card);border:1px solid var(--line);border-radius:8px}
table{border-collapse:collapse;width:100%}
th,td{padding:7px 9px;text-align:left;border-bottom:1px solid var(--line);vertical-align:middle;white-space:nowrap}
th{font-size:12px;color:var(--muted);text-transform:uppercase;letter-spacing:.05em;background:#faf7f1}
tr:last-child td{border-bottom:0}
td.wrapcell{white-space:normal;min-width:160px}
.btn,button{font:inherit;font-size:13.5px;padding:5px 10px;border:1px solid var(--line);background:var(--card);border-radius:6px;cursor:pointer;color:var(--ink);text-decoration:none;display:inline-block}
.btn.primary,button.primary{background:var(--accent);color:#fff;border-color:var(--accent)}
.btn.quiet,button.quiet{border-color:transparent;color:var(--muted)}
input[type=text],input[type=password],textarea,select{font:inherit;font-size:14px;padding:6px 8px;border:1px solid var(--line);border-radius:5px;background:#fff}
textarea{width:100%;min-height:96px;font-family:ui-monospace,Menlo,monospace;font-size:13px}
.flash{background:#e9f1ee;border:1px solid #bcd3cb;border-radius:8px;padding:9px 13px;margin:14px 0}
.warn{background:var(--warn-bg);border:1px solid #e6c4ae;color:var(--warn);border-radius:8px;padding:9px 13px;margin:14px 0}
.stats{display:flex;flex-wrap:wrap;gap:26px;margin:16px 0 4px}
.stat b{display:block;font-size:24px} .stat span{font-size:12px;color:var(--muted);text-transform:uppercase;letter-spacing:.05em}
.tag{display:inline-block;font-size:11.5px;padding:1px 8px;border-radius:10px;color:#fff;background:var(--muted)}
.tag.paid{background:var(--accent)} .tag.pending{background:#a98a3a} .tag.cancelled{background:#b9b3a7}
code{font:13px ui-monospace,Menlo,monospace;background:#f1ede4;padding:2px 6px;border-radius:4px}
.login{max-width:340px;margin:70px auto;background:var(--card);border:1px solid var(--line);border-radius:10px;padding:24px}
.login input{width:100%;margin:8px 0 12px}
dialog{border:1px solid var(--line);border-radius:10px;padding:22px;text-align:center}
#build{position:fixed;right:8px;bottom:6px;font:11px ui-monospace,Menlo,monospace;color:var(--muted);opacity:.8}
.sheet{display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:16px;padding:20px}
.ticket{border:1px dashed #999;border-radius:8px;padding:14px;text-align:center;background:#fff;break-inside:avoid}
.ticket .q{display:inline-block;margin:8px 0} .ticket small{color:#555;word-break:break-all}
@media print{header,.noprint,#build{display:none!important}body{background:#fff}.sheet{padding:0}}
</style>
</head>
<body>
<?php if (!$authed): ?>
  <div class="login">
    <h1 style="font-size:22px">Wedding rooms: admin</h1>
    <?php if ($pwUnset): ?>
      <p class="warn">Set <code>admin_password</code> in config.php (at least 8 characters) before using this page.</p>
    <?php else: ?>
      <?php if ($flash): ?><p class="warn"><?= wr_h($flash) ?></p><?php endif; ?>
      <form method="post"><input type="hidden" name="do" value="login">
        <label>Password<input type="password" name="password" autofocus></label>
        <button class="primary">Sign in</button></form>
    <?php endif; ?>
  </div>
<?php elseif ($printing): ?>
  <header><h1>Invite QR codes</h1><button class="primary" onclick="window.print()">Print</button><a class="btn" href="<?= wr_h($self) ?>">Back</a></header>
  <div class="sheet">
  <?php foreach ($d['invites'] as $inv): if (!empty($inv['disabled'])) { continue; } if (isset($_GET['offer']) && empty($inv['offer'])) { continue; } $url = $base . '?code=' . $inv['code']; ?>
    <div class="ticket"><b><?= wr_h($inv['name']) ?></b><br><span class="q" data-qr="<?= wr_h($url) ?>"></span><br>Code: <code><?= wr_h($inv['code']) ?></code><br><small><?= wr_h($base) ?></small></div>
  <?php endforeach; ?>
  </div>
<?php else:
  $problems = wr_config_problems();
  $visitsBy = array();
  foreach ($d['visits'] as $v) { if (!isset($visitsBy[$v['code']])) { $visitsBy[$v['code']] = array('n' => 0, 'last' => ''); } $visitsBy[$v['code']]['n']++; $visitsBy[$v['code']]['last'] = $v['at']; }
  $owed = 0; $got = 0; $nPending = 0; $nPaid = 0;
  foreach ($d['bookings'] as $b) { if ($b['status'] === 'pending') { $owed += $b['amount']; $nPending++; } if ($b['status'] === 'paid') { $got += $b['amount']; $nPaid++; } }
  $nOffer = 0; foreach ($d['invites'] as $inv) { if (!empty($inv['offer'])) { $nOffer++; } }
?>
  <header><h1>Wedding rooms: admin</h1>
    <a class="btn" href="?download=csv">Download requests (CSV)</a><a class="btn" href="?download=json">Backup (JSON)</a>
    <a class="btn" href="index.html" target="_blank">Guest page</a><a class="btn quiet" href="?logout=1">Sign out</a></header>
  <main>
    <?php if ($flash): ?><div class="flash"><?= wr_h($flash) ?></div><?php endif; ?>
    <?php if ($problems): ?><div class="warn"><b>The guest page is closed until config.php is finished:</b><ul style="margin:4px 0 0 18px;padding:0"><?php foreach ($problems as $p) { echo '<li>' . wr_h($p) . '</li>'; } ?></ul></div><?php endif; ?>
    <?php if (!empty($c['mail_log_only'])): ?><div class="warn">Test mode: emails are being written to data/mail.log and not sent (mail_log_only in config.php).</div><?php endif; ?>

    <div class="stats">
      <div class="stat"><b><?= count($d['invites']) ?></b><span>invites (<?= $nOffer ?> with the offer)</span></div>
      <div class="stat"><b><?= $nPending ?></b><span>waiting for payment · <?= wr_h(wr_money($owed)) ?></span></div>
      <div class="stat"><b><?= $nPaid ?></b><span>paid · <?= wr_h(wr_money($got)) ?></span></div>
      <?php if ($c['max_rooms'] > 0): ?><div class="stat"><b><?= ($nPending + $nPaid) ?> / <?= (int)$c['max_rooms'] ?></b><span>rooms taken</span></div><?php endif; ?>
      <div class="stat"><b><?= wr_h(wr_money($c['nightly_rate'])) ?></b><span>per night</span></div>
    </div>

    <h2 id="bookings">Room requests</h2>
    <p class="sub">When a guest's Venmo or Zelle payment arrives, press Mark paid. That sends the confirmation email to the guest and to you.</p>
    <div class="wrap"><?php if (!$d['bookings']): ?><p style="padding:22px;text-align:center;color:var(--muted);margin:0">No requests yet.</p><?php else: ?>
      <table><tr><th>Guest</th><th>Email</th><th>Nights</th><th>Amount</th><th>Status</th><th>Requested</th><th>Note</th><th></th></tr>
      <?php foreach (array_reverse($d['bookings']) as $b): ?>
        <tr><td><?= wr_h($b['name']) ?></td><td><a href="mailto:<?= wr_h($b['email']) ?>"><?= wr_h($b['email']) ?></a></td>
          <td><?= wr_h(implode(', ', wr_night_labels($b['nights']))) ?></td><td><?= wr_h(wr_money($b['amount'])) ?></td>
          <td><span class="tag <?= wr_h($b['status']) ?>"><?= wr_h($b['status'] === 'pending' ? 'waiting for payment' : $b['status']) ?></span><?php if ($b['status'] === 'paid'): ?> <span class="sub"><?= wr_h((isset($b['paid_via']) ? $b['paid_via'] . ' · ' : '') . wr_when($b['paid_at'])) ?></span><?php endif; ?></td>
          <td class="sub"><?= wr_h(wr_when($b['created_at'])) ?></td><td class="wrapcell sub"><?= wr_h(isset($b['note']) ? $b['note'] : '') ?></td>
          <td><?php
            if ($b['status'] === 'pending') {
                echo wr_form('mark_paid', $b['code'], 'Mark paid', 'btn primary', '', '<select name="via"><option>Venmo</option><option>Zelle</option><option>Cheque</option><option>Other</option></select> ');
                echo ' ' . wr_form('resend', $b['code'], 'Resend email', 'btn quiet') . wr_form('cancel_booking', $b['code'], 'Cancel', 'btn quiet', 'Cancel the request from ' . $b['name'] . '? No email is sent.');
            } elseif ($b['status'] === 'paid') {
                echo wr_form('resend', $b['code'], 'Resend confirmation', 'btn quiet') . wr_form('unmark_paid', $b['code'], 'Undo paid', 'btn quiet', 'Put ' . $b['name'] . ' back to waiting for payment? No email is sent.');
            } ?></td></tr>
      <?php endforeach; ?></table><?php endif; ?></div>

    <h2 id="invites">Invites</h2>
    <p class="sub">Each guest gets their own code. The link and QR code carry the code, so the guest does not have to type it. "Offer" decides whether they see the reduced-rate room or only the hotels anyone can book. Visits show when each code was used.</p>
    <p class="noprint"><a class="btn" href="?print=1">Print all QR codes</a> <a class="btn" href="?print=1&amp;offer=1">Print QR codes for guests with the offer</a></p>
    <div class="wrap"><?php if (!$d['invites']): ?><p style="padding:22px;text-align:center;color:var(--muted);margin:0">No invites yet. Add some below.</p><?php else: ?>
      <table><tr><th>Guest</th><th>Email</th><th>Sees</th><th>Code</th><th>Link</th><th>Visits</th><th>Request</th><th></th></tr>
      <?php foreach ($d['invites'] as $inv): $url = $base . '?code=' . $inv['code']; $v = isset($visitsBy[$inv['code']]) ? $visitsBy[$inv['code']] : null; $bk = isset($d['bookings'][$inv['code']]) ? $d['bookings'][$inv['code']] : null; ?>
        <tr<?= !empty($inv['disabled']) ? ' style="opacity:.5"' : '' ?>><td><?= wr_h($inv['name']) ?></td><td class="sub"><?= wr_h($inv['email']) ?></td>
          <td><?= !empty($inv['offer']) ? '<b>offer</b>' : 'hotels only' ?> <?= wr_form('toggle_offer', $inv['code'], 'change', 'btn quiet') ?></td>
          <td><code><?= wr_h($inv['code']) ?></code><?= !empty($inv['disabled']) ? ' <span class="sub">off</span>' : '' ?></td>
          <td><button class="btn" data-copy="<?= wr_h($url) ?>">Copy link</button> <button class="btn" data-showqr="<?= wr_h($url) ?>" data-name="<?= wr_h($inv['name']) ?>">QR</button></td>
          <td class="sub"><?= $v ? (int)$v['n'] . ' · last ' . wr_h(wr_when($v['last'])) : 'never' ?></td>
          <td><?= $bk ? '<span class="tag ' . wr_h($bk['status']) . '">' . wr_h($bk['status'] === 'pending' ? 'waiting' : $bk['status']) . '</span>' : '' ?></td>
          <td><?= wr_form('toggle_disabled', $inv['code'], !empty($inv['disabled']) ? 'Switch on' : 'Switch off', 'btn quiet') . wr_form('delete_invite', $inv['code'], 'Delete', 'btn quiet', 'Delete the invite for ' . $inv['name'] . '?') ?></td></tr>
      <?php endforeach; ?></table><?php endif; ?></div>

    <h2>Add invites</h2>
    <p class="sub">One guest per line: <code>Name, email, yes</code>. Email is optional. End the line with <b>yes</b> or <b>no</b> to say whether that guest gets the offer; without it, the tick box below decides. Rows copied from a spreadsheet (Name, Email, yes/no columns) also work.</p>
    <form method="post"><input type="hidden" name="csrf" value="<?= wr_h($csrf) ?>"><input type="hidden" name="do" value="add_invites">
      <textarea name="lines" placeholder="Alex Kim, alex@example.com, yes&#10;Sam Lee"></textarea>
      <p><label><input type="checkbox" name="offer" value="1"> Give the offer to lines that do not say yes or no</label> &nbsp; <button class="primary">Add invites</button></p></form>

    <h2>Recent visits</h2>
    <div class="wrap"><?php $recent = array_slice(array_reverse($d['visits']), 0, 60); if (!$recent): ?><p style="padding:22px;text-align:center;color:var(--muted);margin:0">Nobody has visited yet.</p><?php else: ?>
      <table><tr><th>When</th><th>Guest</th><th>Code</th><th>What they saw</th></tr>
      <?php foreach ($recent as $v): ?><tr><td class="sub"><?= wr_h(wr_when($v['at'])) ?></td><td><?= wr_h(isset($d['invites'][$v['code']]) ? $d['invites'][$v['code']]['name'] : 'unknown') ?></td><td><code><?= wr_h($v['code']) ?></code></td><td><?= wr_h($v['saw']) ?></td></tr><?php endforeach; ?>
      </table><?php endif; ?></div>

    <h2>Email</h2>
    <p class="sub">Emails go to <?= wr_h($c['owner_email']) ?> and to the guest, from <?= wr_h($c['from_email']) ?>. Guest links and QR codes currently point to <code><?= wr_h($base) ?></code>.</p>
    <?= wr_form('test_email', '', 'Send me a test email') ?>
  </main>
  <dialog id="qrDlg"><b id="qrName"></b><div id="qrBox" style="margin:14px auto"></div><small id="qrUrl" style="display:block;max-width:260px;word-break:break-all;color:#555"></small><p><button onclick="document.getElementById('qrDlg').close()">Close</button></p></dialog>
<?php endif; ?>
<div id="build"><?= wr_h(WR_BUILD) ?></div>
<?php if ($authed): ?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
document.querySelectorAll('[data-qr]').forEach(function (el) { new QRCode(el, {text: el.dataset.qr, width: 150, height: 150, correctLevel: QRCode.CorrectLevel.M}); });
document.addEventListener('click', function (e) {
  var c = e.target.closest('[data-copy]');
  if (c && navigator.clipboard) { navigator.clipboard.writeText(c.dataset.copy).then(function () { var t = c.textContent; c.textContent = 'Copied'; setTimeout(function () { c.textContent = t; }, 1400); }); }
  var q = e.target.closest('[data-showqr]');
  if (q) { var box = document.getElementById('qrBox'); box.innerHTML = ''; new QRCode(box, {text: q.dataset.showqr, width: 220, height: 220, correctLevel: QRCode.CorrectLevel.M});
    document.getElementById('qrName').textContent = q.dataset.name; document.getElementById('qrUrl').textContent = q.dataset.showqr; document.getElementById('qrDlg').showModal(); }
});
</script>
<?php endif; ?>
</body>
</html>
