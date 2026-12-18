<?php

declare(strict_types=1);

/**
 * Minimal SMTP client for plain-text transactional email (D-037). Built in because the Docker
 * image has no sendmail, so mail() cannot work, and external packages need approval.
 * Supports STARTTLS, implicit TLS and AUTH LOGIN; certificates are always verified.
 */
final class Mailer
{
    /** @var resource|null */
    private $socket = null;

    public static function isConfigured(): bool
    {
        return Config::get('mail.host') !== '' && Config::get('mail.from') !== '';
    }

    /** @throws RuntimeException with a message safe to store (never contains the password) */
    public static function send(string $to, string $subject, string $body): void
    {
        if (!self::isConfigured()) {
            throw new RuntimeException('Email sending is not configured (set SMTP_HOST and SMTP_FROM).');
        }
        $from = (string) Config::get('mail.from');
        foreach ([$to, $from] as $address) {
            if (filter_var($address, FILTER_VALIDATE_EMAIL) === false || preg_match('/[\r\n<>]/', $address) === 1) {
                throw new RuntimeException('Invalid email address.');
            }
        }
        (new self())->deliver($from, $to, self::buildMessage($from, $to, $subject, $body));
    }

    public static function buildMessage(string $from, string $to, string $subject, string $body): string
    {
        $domain = substr((string) strrchr($from, '@'), 1);
        $headers = [
            'Date: ' . gmdate('D, d M Y H:i:s') . ' +0000',
            'From: ' . self::encodeHeader((string) Config::get('mail.from_name')) . ' <' . $from . '>',
            'To: <' . $to . '>',
            'Subject: ' . self::encodeHeader($subject),
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $domain . '>',
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            // Base64 keeps lines short and 7-bit regardless of what the body contains.
            'Content-Transfer-Encoding: base64',
            'Auto-Submitted: auto-generated',
        ];
        $text = str_replace(["\r\n", "\r"], "\n", $body);
        return implode("\r\n", $headers) . "\r\n\r\n" . rtrim(chunk_split(base64_encode($text), 76, "\r\n")) . "\r\n";
    }

    /** RFC 2047 encoding; line breaks are removed so user text cannot add headers. */
    private static function encodeHeader(string $value): string
    {
        $value = trim((string) preg_replace('/[\r\n\t]+/', ' ', $value));
        return preg_match('/[^\x20-\x7E]/', $value) === 1 ? '=?UTF-8?B?' . base64_encode($value) . '?=' : $value;
    }

    private function deliver(string $from, string $to, string $message): void
    {
        $host = (string) Config::get('mail.host');
        $port = (int) Config::get('mail.port');
        $encryption = (string) Config::get('mail.encryption');
        $timeout = (int) Config::get('mail.timeout', 10);
        $isLocal = in_array($host, ['localhost', '127.0.0.1', '::1'], true);
        if ($encryption === 'none' && !$isLocal) {
            throw new RuntimeException('Unencrypted SMTP is only allowed to a relay on this machine. Set SMTP_ENCRYPTION to tls or ssl.');
        }
        $context = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host]]);
        $target = ($encryption === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $socket = @stream_socket_client($target, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $context);
        if ($socket === false) {
            throw new RuntimeException('Could not connect to the mail server: ' . $errstr);
        }
        $this->socket = $socket;
        stream_set_timeout($socket, $timeout);
        try {
            $this->expect(220);
            $helo = (string) (parse_url((string) Config::get('app.url'), PHP_URL_HOST) ?: 'localhost');
            $this->command('EHLO ' . $helo, 250);
            if ($encryption === 'tls') {
                $this->command('STARTTLS', 220);
                if (@stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) !== true) {
                    throw new RuntimeException('The mail server\'s TLS certificate could not be verified.');
                }
                $this->command('EHLO ' . $helo, 250);
            }
            $user = (string) Config::get('mail.user');
            if ($user !== '') {
                $this->command('AUTH LOGIN', 334);
                $this->command(base64_encode($user), 334);
                $this->command(base64_encode((string) Config::get('mail.pass')), 235, 'Mail server rejected the SMTP username or password.');
            }
            $this->command('MAIL FROM:<' . $from . '>', 250);
            $this->command('RCPT TO:<' . $to . '>', [250, 251]);
            $this->command('DATA', 354);
            // Dot-stuffing (RFC 5321 4.5.2). Base64 bodies never start with ".", headers might.
            $data = preg_replace('/^\./m', '..', $message);
            $this->command($data . '.', 250);
            $this->command('QUIT', 221);
        } finally {
            fclose($socket);
            $this->socket = null;
        }
    }

    /** @param int|int[] $expected */
    private function command(string $line, int|array $expected, ?string $failure = null): void
    {
        if (fwrite($this->socket, $line . "\r\n") === false) {
            throw new RuntimeException('Lost the connection to the mail server.');
        }
        $this->expect($expected, $failure);
    }

    /** @param int|int[] $expected */
    private function expect(int|array $expected, ?string $failure = null): void
    {
        $response = '';
        while (($line = fgets($this->socket, 1024)) !== false) {
            $response .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        $code = (int) substr($response, 0, 3);
        if (!in_array($code, (array) $expected, true)) {
            $detail = $response === '' ? 'no response (timeout)' : trim((string) preg_replace('/\s+/', ' ', $response));
            throw new RuntimeException($failure ?? ('Mail server said: ' . substr($detail, 0, 300)));
        }
    }
}
