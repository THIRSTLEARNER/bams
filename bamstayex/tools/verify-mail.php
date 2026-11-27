<?php

declare(strict_types=1);

/* SMTP transport verification for the BAMStay notification mailer.
   Usage: php tools/verify-mail.php [recipient]
   With no recipient argument, it verifies connect+EHLO+STARTTLS+AUTH only.
   With a recipient argument, it also sends a small test message to that address.
   Configure MAIL_* in .env (and the sender in config.php notifications.to/from). */

   
$base = dirname(__DIR__);
require __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../includes/notifications.php';

// Load .env the same way Laravel does (best effort, key=value lines only).
$envFile = $base . '/.env';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
            continue;
        }
        [$k, $v] = explode('=', $line, 2);
        $k = trim($k);
        $v = trim($v, " \t\n\r\0\x0B\"'");
        if ($k !== '' && !array_key_exists($k, $_ENV)) {
            $_ENV[$k] = $v;
            putenv($k . '=' . $v);
        }
    }
}

$config = require $base . '/config.php';
$sender = bamstay_notification_sender($config['notifications'] ?? null);
if (!is_string($sender) || filter_var($sender, FILTER_VALIDATE_EMAIL) === false) {
    fwrite(STDERR, "Could not resolve a valid sender (check MAIL_FROM_ADDRESS in .env and config.php notifications.from).\n");
    exit(1);
}

$recipient = $argv[1] ?? null;
echo "BAMStay mail transport verification\n";
echo "Sender: {$sender}\n";

$settings = bamstay_mail_transport_settings($sender);
if ($settings === null) {
    echo "RESULT: FAIL — MAIL_* settings are incomplete or rejected by validation.\n";
    echo "Check MAIL_MAILER/HOST/PORT/ENCRYPTION/USERNAME/PASSWORD in .env and that the username equals the configured sender.\n";
    exit(2);
}
echo "Transport resolved: {$settings['host']}:{$settings['port']} as {$settings['username']} (TLS)\n";

echo "Opening SMTP session...\n";
$socket = stream_socket_client('tcp://' . $settings['host'] . ':' . $settings['port'], $errno, $errstr, 10);
if ($socket === false) {
    echo "RESULT: FAIL — TCP connect failed: {$errstr} ({$errno})\n";
    exit(3);
}
stream_set_timeout($socket, 10);

$read = static function ($socket): string {
    $data = '';
    while (!feof($socket)) {
        $line = fgets($socket, 515);
        if ($line === false) break;
        $data .= $line;
        if (isset($line[3]) && $line[3] === ' ') break;
    }
    return $data;
};
$send = static function ($socket, string $command) use ($read): string {
    fwrite($socket, $command . "\r\n");
    return $read($socket);
};

$transcript = [];
$transcript[] = $read($socket); // 220 greeting
$transcript[] = $send($socket, 'EHLO bamstayex.local');

echo "Issuing STARTTLS...\n";
$transcript[] = $send($socket, 'STARTTLS');
if (!str_starts_with(end($transcript), '220')) {
    echo "RESULT: FAIL — STARTTLS rejected by server.\n";
    fclose($socket);
    exit(4);
}
if (!function_exists('openssl_x509_parse')) {
    echo "RESULT: FAIL — PHP OpenSSL extension missing; cannot negotiate STARTTLS.\n";
    fclose($socket);
    exit(4);
}
$crypto = stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
if ($crypto !== true) {
    echo "RESULT: FAIL — TLS handshake failed.\n";
    fclose($socket);
    exit(4);
}
$transcript[] = $send($socket, 'EHLO bamstayex.local'); // refresh capabilities over TLS

echo "Authenticating...\n";
$authUser = base64_encode($settings['username']);
$authPass = base64_encode($settings['password']);
$transcript[] = $send($socket, 'AUTH LOGIN');
$transcript[] = $send($socket, $authUser);
$transcript[] = $send($socket, $authPass);

$authResponse = end($transcript);
if (!str_starts_with($authResponse, '235')) {
    echo "RESULT: FAIL — SMTP AUTH rejected. Response line:\n" . trim($authResponse) . "\n";
    echo "This almost always means the app password is wrong, expired, or 2-Step Verification is off for that Gmail account.\n";
    fclose($socket);
    exit(5);
}
echo "AUTH OK (235).\n";

if ($recipient === null) {
    echo "RESULT: OK — connect, STARTTLS and AUTH succeeded against {$settings['host']}.\n";
    echo "Run again with an argument (php tools/verify-mail.php you@example.com) to send a test email.\n";
    $send($socket, 'QUIT');
    fclose($socket);
    exit(0);
}
if (filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
    echo "RESULT: FAIL — recipient argument is not a valid email address.\n";
    fclose($socket);
    exit(6);
}

echo "Sending test message to {$recipient}...\n";
$transcript[] = $send($socket, 'MAIL FROM:<' . $sender . '>');
$transcript[] = $send($socket, 'RCPT TO:<' . $recipient . '>');
$rcptResponse = end($transcript);
if (!str_starts_with($rcptResponse, '250') && !str_starts_with($rcptResponse, '251')) {
    echo "RESULT: FAIL — recipient rejected. Response line:\n" . trim($rcptResponse) . "\n";
    fclose($socket);
    exit(7);
}
$transcript[] = $send($socket, 'DATA');
$messageId = '<' . bin2hex(random_bytes(8)) . '@bamstayex.local>';
$date = date(DATE_RFC2822);
$body = "From: BAMStay <{$sender}>\r\n"
    . "To: {$recipient}\r\n"
    . "Subject: BAMStay transport verification\r\n"
    . "Date: {$date}\r\n"
    . "Message-ID: {$messageId}\r\n"
    . "MIME-Version: 1.0\r\n"
    . "Content-Type: text/plain; charset=utf-8\r\n"
    . "\r\n"
    . "This is a transport verification message from the BAMStay onboarding system.\r\n"
    . "If you received it, the SMTP sender is working.\r\n"
    . ".\r\n";
$transcript[] = $send($socket, $body);
$dataResponse = end($transcript);
echo "Server response: " . trim($dataResponse) . "\n";
if (!str_starts_with($dataResponse, '250')) {
    echo "RESULT: FAIL — server did not accept the message.\n";
    fclose($socket);
    exit(8);
}
$send($socket, 'QUIT');
fclose($socket);
echo "RESULT: OK — message accepted by the server with id {$messageId}. Delivery to your inbox is the final check.\n";
exit(0);
