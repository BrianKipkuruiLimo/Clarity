<?php

declare(strict_types=1);

// Test-only SMTP server for tests/run.sh; the application never uses it.
// Usage: php fake-smtp.php DIR PLAIN_PORT TLS_PORT
//   PLAIN_PORT: no encryption, AUTH LOGIN with user "u" / password "p".
//   TLS_PORT:   offers STARTTLS with a self-signed certificate, which the app must refuse.
// Each accepted message is written to DIR/mail/NNNN.eml. While DIR/fail exists, RCPT gets 451.

[, $dir, $plainPort, $tlsPort] = $argv + [null, null, '2525', '2526'];
if ($dir === null) {
    fwrite(STDERR, "Usage: php fake-smtp.php DIR PLAIN_PORT TLS_PORT\n");
    exit(1);
}
is_dir("$dir/mail") || mkdir("$dir/mail", 0700, true);
if (!is_file("$dir/cert.pem")) {
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    $cert = openssl_csr_sign(openssl_csr_new(['commonName' => '127.0.0.1'], $key), null, $key, 2);
    openssl_x509_export($cert, $certPem);
    openssl_pkey_export($key, $keyPem);
    file_put_contents("$dir/cert.pem", $certPem . $keyPem);
}
$context = stream_context_create(['ssl' => ['local_cert' => "$dir/cert.pem", 'verify_peer' => false]]);
$plain = stream_socket_server("tcp://127.0.0.1:$plainPort", $errno, $error);
$tls = stream_socket_server("tcp://127.0.0.1:$tlsPort", $errno, $error, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);
if ($plain === false || $tls === false) {
    fwrite(STDERR, "Cannot listen on ports $plainPort/$tlsPort: $error\n");
    exit(1);
}
echo "ready\n";
$count = count(glob("$dir/mail/*.eml") ?: []);

// The app sends one message at a time, so connections are handled one after another.
while (true) {
    $ready = [$plain, $tls];
    $none = null;
    if (@stream_select($ready, $none, $none, null) < 1) {
        continue;
    }
    foreach ($ready as $server) {
        $connection = @stream_socket_accept($server, 5);
        if ($connection === false) {
            continue;
        }
        stream_set_timeout($connection, 10);
        handle($connection, $server === $tls, $dir, $count);
        @fclose($connection);
    }
}

function handle($connection, bool $offerTls, string $dir, int &$count): void
{
    $say = static function (string $line) use ($connection): void {
        fwrite($connection, $line . "\r\n");
    };
    $say('220 fake ESMTP');
    $stage = null;
    while (($line = fgets($connection)) !== false) {
        $command = rtrim($line, "\r\n");
        $upper = strtoupper($command);
        if ($stage === 'user') {
            $stage = 'pass';
            $say('334 UGFzc3dvcmQ6');
            continue;
        }
        if ($stage === 'pass') {
            $stage = null;
            $say(base64_decode($command) === 'p' ? '235 ok' : '535 bad credentials');
            continue;
        }
        if (str_starts_with($upper, 'EHLO')) {
            fwrite($connection, "250-fake\r\n" . ($offerTls ? "250-STARTTLS\r\n" : ''));
            $say('250 AUTH LOGIN');
        } elseif ($upper === 'STARTTLS') {
            $say('220 go');
            if (@stream_socket_enable_crypto($connection, true, STREAM_CRYPTO_METHOD_TLS_SERVER) !== true) {
                return; // The client rejected our certificate, as it should.
            }
        } elseif ($upper === 'AUTH LOGIN') {
            $stage = 'user';
            $say('334 VXNlcm5hbWU6');
        } elseif (str_starts_with($upper, 'MAIL FROM')) {
            $say('250 ok');
        } elseif (str_starts_with($upper, 'RCPT TO')) {
            clearstatcache(true, "$dir/fail"); // PHP caches file checks in a long-running process.
            $say(is_file("$dir/fail") ? '451 try later' : '250 ok');
        } elseif ($upper === 'DATA') {
            $say('354 go');
            $data = '';
            while (($dataLine = fgets($connection)) !== false && $dataLine !== ".\r\n") {
                $data .= str_starts_with($dataLine, '..') ? substr($dataLine, 1) : $dataLine;
            }
            file_put_contents(sprintf('%s/mail/%04d.eml', $dir, ++$count), $data);
            $say('250 queued');
        } elseif ($upper === 'QUIT') {
            $say('221 bye');
            return;
        } else {
            $say('500 unknown command');
        }
    }
}
