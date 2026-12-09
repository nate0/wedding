<?php
// Sends email through an SMTP mailbox configured in the admin's Email tab.
// Nothing here sends on its own: admin/api.php calls it only after an admin has
// confirmed the send and re-entered their password.
declare(strict_types=1);

function mail_ready(array $cfg): bool {
    return ($cfg['host'] ?? '') !== '' && filter_var($cfg['fromEmail'] ?? '', FILTER_VALIDATE_EMAIL) !== false;
}
function mime_word(string $s): string {
    return preg_match('/^[\x20-\x7E]*$/', $s) && strpbrk($s, '"\\<>,;:@()[]') === false ? $s : '=?UTF-8?B?' . base64_encode($s) . '?=';
}
function build_message(array $cfg, string $to, string $subject, string $body): string {
    $domain = substr((string) strrchr($cfg['fromEmail'], '@'), 1) ?: 'localhost';
    $subject = trim(preg_replace('/[\r\n]+/', ' ', $subject));
    $h = [
        'Date: ' . date('r'),
        'From: ' . mime_word(str_replace(["\r", "\n"], ' ', $cfg['fromName'] ?: $cfg['fromEmail'])) . ' <' . $cfg['fromEmail'] . '>',
        'To: <' . $to . '>',
        'Subject: ' . mime_word($subject),
        'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $domain . '>',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
    ];
    if (filter_var($cfg['replyTo'] ?? '', FILTER_VALIDATE_EMAIL)) $h[] = 'Reply-To: <' . $cfg['replyTo'] . '>';
    $body = str_replace(["\r\n", "\r"], "\n", $body);
    return implode("\r\n", $h) . "\r\n\r\n" . rtrim(chunk_split(base64_encode(str_replace("\n", "\r\n", $body)), 76, "\r\n"));
}

/**
 * $messages: [['to' => email, 'subject' => ..., 'body' => ...], ...]
 * Returns one entry per message: ['ok' => bool, 'error' => string].
 * Throws RuntimeException when the mailbox itself can't be reached or refuses the login.
 */
function smtp_send(array $cfg, array $messages): array {
    $host = $cfg['host']; $port = (int) $cfg['port'];
    $local = in_array($host, ['localhost', '127.0.0.1'], true);
    $fp = @stream_socket_client(($port === 465 ? 'ssl://' : 'tcp://') . $host . ':' . $port, $errno, $errstr, 15);
    if (!$fp) throw new RuntimeException("Could not connect to $host on port $port" . ($errstr ? " ($errstr)" : '') . '.');
    stream_set_timeout($fp, 25);
    $say = function (?string $line, string $expect) use ($fp): string {
        if ($line !== null) fwrite($fp, $line . "\r\n");
        $reply = '';
        while (($l = fgets($fp, 2048)) !== false) { $reply .= $l; if (strlen($l) < 4 || $l[3] === ' ') break; }
        if ($reply === '') throw new RuntimeException('The mail server stopped responding.');
        if ($reply[0] !== $expect) throw new RuntimeException('The mail server said: ' . trim($reply));
        return $reply;
    };
    $me = substr((string) strrchr($cfg['fromEmail'], '@'), 1) ?: 'localhost';
    try {
        $say(null, '2');
        $say("EHLO $me", '2');
        if ($port !== 465 && !$local) {
            $say('STARTTLS', '2');
            if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new RuntimeException('Could not start a secure connection to the mail server.');
            $say("EHLO $me", '2');
        }
        if (($cfg['username'] ?? '') !== '') {
            $say('AUTH LOGIN', '3');
            $say(base64_encode($cfg['username']), '3');
            try { $say(base64_encode((string) $cfg['password']), '2'); }
            catch (RuntimeException $e) { throw new RuntimeException('The mail server rejected the username or password.'); }
        }
        $results = [];
        foreach ($messages as $m) {
            try {
                $say('MAIL FROM:<' . $cfg['fromEmail'] . '>', '2');
                $say('RCPT TO:<' . $m['to'] . '>', '2');
                $say('DATA', '3');
                $say(build_message($cfg, $m['to'], $m['subject'], $m['body']) . "\r\n.", '2');
                $results[] = ['ok' => true, 'error' => ''];
            } catch (RuntimeException $e) {
                $results[] = ['ok' => false, 'error' => $e->getMessage()];
                try { $say('RSET', '2'); } catch (RuntimeException $ignored) { break; }
            }
        }
        while (count($results) < count($messages)) $results[] = ['ok' => false, 'error' => 'The connection to the mail server was lost.'];
        try { $say('QUIT', '2'); } catch (RuntimeException $ignored) {}
        return $results;
    } finally { fclose($fp); }
}
