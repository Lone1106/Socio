<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

/**
 * Send a templated e-mail (HTML + plain-text alternative).
 * Transport and sender are configured in config.php (see config.sample.php).
 *
 * $content keys (all optional except greeting/lines):
 *   title     heading shown in the HTML version
 *   greeting  "Hello Anna,"
 *   lines     paragraphs before the highlighted code
 *   code      highlighted code box (e.g. login code)
 *   after     paragraphs after the code
 *   note      small grey hint at the bottom
 *
 * Throws RuntimeException on failure.
 */
function send_mail(string $to, string $subject, array $content): void
{
    if (!valid_email($to)) {
        throw new RuntimeException('Invalid recipient address.');
    }
    $from = mail_from_address();
    [$text, $html] = render_email($content);
    [$mimeHeaders, $body] = build_mime_body($text, $html);

    $headers = [
        'Date'         => date('r'),
        'From'         => encode_display_name(mail_from_name()) . " <$from>",
        'Message-ID'   => '<' . bin2hex(random_bytes(12)) . '@' . substr(strrchr($from, '@'), 1) . '>',
        'MIME-Version' => '1.0',
        'X-Mailer'     => APP_NAME,
    ] + $mimeHeaders;
    $subject = encode_header($subject);

    if (mail_transport() === 'smtp') {
        smtp_send($from, $to, $subject, $headers, $body);
        return;
    }

    unset($headers['Date']); // added by the MTA
    $lines = [];
    foreach ($headers as $k => $v) {
        $lines[] = "$k: $v";
    }
    if (!mail($to, $subject, $body, implode("\r\n", $lines), '-f' . $from)) {
        throw new RuntimeException('mail() returned false.');
    }
}

function mail_transport(): string
{
    return config('mail.transport', 'mail') === 'smtp' ? 'smtp' : 'mail';
}

function mail_from_address(): string
{
    $from = (string)config('mail.from', '');
    if ($from !== '' && valid_email($from)) {
        return $from;
    }
    $host = preg_replace('/:\d+$/', '', $_SERVER['SERVER_NAME'] ?? $_SERVER['HTTP_HOST'] ?? 'localhost');
    $host = preg_replace('/^www\./', '', $host);
    return 'noreply@' . (preg_match('/^[a-z0-9.-]+$/i', $host) ? $host : 'localhost');
}

function mail_from_name(): string
{
    return str_replace(['"', "\r", "\n"], '', (string)config('mail.from_name', '') ?: club_name());
}

/** Encode a header value (RFC 2047) if it contains non-ASCII characters; strips line breaks. */
function encode_header(string $value): string
{
    $value = str_replace(["\r", "\n"], '', $value);
    return preg_match('/[^\x20-\x7e]/', $value) ? mb_encode_mimeheader($value, 'UTF-8', 'B', "\r\n") : $value;
}

/**
 * Display name for the From header: quoted (ASCII) or completely RFC 2047-encoded (non-ASCII), so characters such as
 * the comma in "SV Musterstadt, e.V." can't split the header into several addresses.
 */
function encode_display_name(string $name): string
{
    $name = str_replace(["\r", "\n"], '', $name);
    if (!preg_match('/[^\x20-\x7e]/', $name)) {
        return '"' . addcslashes($name, '"\\') . '"';
    }
    // Encoded words may be 75 characters long at most: 45 bytes → 60 base64 characters (split between characters)
    $words = [''];
    foreach (mb_str_split($name) as $char) {
        if (strlen(end($words) . $char) > 45) {
            $words[] = '';
        }
        $words[array_key_last($words)] .= $char;
    }
    return implode("\r\n ", array_map(fn($w) => '=?UTF-8?B?' . base64_encode($w) . '?=', $words));
}

/** Render the e-mail template. Returns [text, html]. */
function render_email(array $content): array
{
    $c = $content + ['title' => '', 'greeting' => '', 'lines' => [], 'code' => null, 'after' => [], 'note' => ''];
    $club = club_name();

    // Plain-text version
    $text = $c['greeting'] . "\n\n";
    foreach ($c['lines'] as $line) {
        $text .= $line . "\n\n";
    }
    if ($c['code'] !== null) {
        $text .= '    ' . $c['code'] . "\n\n";
    }
    foreach ($c['after'] as $line) {
        $text .= $line . "\n\n";
    }
    if ($c['note'] !== '') {
        $text .= $c['note'] . "\n\n";
    }
    $text .= "-- \n" . $club . "\n";

    // HTML version
    $vars = $c + ['club' => $club, 'color' => primary_color(), 'lang' => lang()];
    $html = (static function (array $vars): string {
        extract($vars, EXTR_SKIP);
        ob_start();
        require APP_ROOT . '/src/view/email.php';
        return (string)ob_get_clean();
    })($vars);

    return [$text, $html];
}

/** Build a multipart/alternative body (plain text + HTML). Returns [headers, body]. */
function build_mime_body(string $text, string $html): array
{
    $eol = "\r\n";
    $qp = fn(string $s): string => quoted_printable_encode(preg_replace("/\r\n|\r|\n/", $eol, $s));
    $alt = 'alt-' . bin2hex(random_bytes(8));

    $body = "--$alt$eol"
          . "Content-Type: text/plain; charset=UTF-8$eol"
          . "Content-Transfer-Encoding: quoted-printable$eol$eol"
          . $qp($text) . $eol
          . "--$alt$eol"
          . "Content-Type: text/html; charset=UTF-8$eol"
          . "Content-Transfer-Encoding: quoted-printable$eol$eol"
          . $qp($html) . $eol
          . "--$alt--$eol";

    return [['Content-Type' => "multipart/alternative; boundary=\"$alt\""], $body];
}

/** Minimal SMTP client (AUTH LOGIN, SSL or STARTTLS). Settings come from config.php → mail.smtp. */
function smtp_send(string $from, string $to, string $subject, array $headers, string $body): void
{
    $host    = (string)config('mail.smtp.host', '');
    $port    = (int)config('mail.smtp.port', 587);
    $enc     = (string)config('mail.smtp.encryption', 'tls');
    $user    = (string)config('mail.smtp.username', '');
    $pass    = (string)config('mail.smtp.password', '');
    $timeout = (int)config('mail.smtp.timeout', 15);

    if ($host === '') {
        throw new RuntimeException('SMTP transport selected but mail.smtp.host is empty in config.php.');
    }

    $remote = ($enc === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $fp = @stream_socket_client($remote, $errno, $errstr, $timeout);
    if (!$fp) {
        throw new RuntimeException("SMTP connection to $host:$port failed: $errstr");
    }
    stream_set_timeout($fp, $timeout);

    $cmd = function (?string $line, array $expect) use ($fp): string {
        if ($line !== null) {
            fwrite($fp, $line . "\r\n");
        }
        $resp = '';
        while (($l = fgets($fp, 1024)) !== false) {
            $resp .= $l;
            if (strlen($l) < 4 || $l[3] === ' ') {
                break;
            }
        }
        if (!in_array((int)substr($resp, 0, 3), $expect, true)) {
            throw new RuntimeException('SMTP error: ' . trim($resp ?: 'no response'));
        }
        return $resp;
    };

    try {
        $ehlo = 'EHLO ' . (preg_replace('/[^a-z0-9.-]/i', '', gethostname() ?: '') ?: 'localhost');
        $cmd(null, [220]);
        $cmd($ehlo, [250]);
        if ($enc === 'tls') {
            $cmd('STARTTLS', [220]);
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('SMTP STARTTLS negotiation failed.');
            }
            $cmd($ehlo, [250]);
        }
        if ($user !== '') {
            $cmd('AUTH LOGIN', [334]);
            $cmd(base64_encode($user), [334]);
            $cmd(base64_encode($pass), [235]);
        }
        $cmd("MAIL FROM:<$from>", [250]);
        $cmd("RCPT TO:<$to>", [250, 251]);
        $cmd('DATA', [354]);

        $msg = '';
        foreach ($headers + ['To' => "<$to>", 'Subject' => $subject] as $k => $v) {
            $msg .= "$k: $v\r\n";
        }
        $msg .= "\r\n" . preg_replace('/^\./m', '..', $body);
        $cmd($msg . "\r\n.", [250]);
        $cmd('QUIT', [221]);
    } finally {
        fclose($fp);
    }
}
