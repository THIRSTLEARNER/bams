<?php
declare(strict_types=1);

require_once __DIR__ . '/registration_deposits.php';

function bamstay_mail_environment_value(string $key): ?string
{
    $value = function_exists('env') ? env($key, null) : getenv($key);
    return is_string($value) ? trim($value) : null;
}

function bamstay_notification_sender(?array $notification): string
{
    $configuredSender = bamstay_mail_environment_value('MAIL_FROM_ADDRESS');
    if ($configuredSender !== null && $configuredSender !== '') {
        return $configuredSender;
    }

    $sender = is_array($notification) ? ($notification['from'] ?? '') : '';
    return is_string($sender) ? $sender : '';
}

function bamstay_mail_transport_settings(string $sender): ?array
{
    $mailer = strtolower((string) (bamstay_mail_environment_value('MAIL_MAILER') ?? ''));
    if ($mailer === 'smtp') {
        $host = bamstay_mail_environment_value('MAIL_HOST');
        $port = bamstay_mail_environment_value('MAIL_PORT');
        $username = bamstay_mail_environment_value('MAIL_USERNAME');
        $password = bamstay_mail_environment_value('MAIL_PASSWORD');
        $encryption = strtolower((string) (bamstay_mail_environment_value('MAIL_ENCRYPTION') ?? ''));

        if (
            $host === null
            || $host === ''
            || $port !== '587'
            || $encryption !== 'tls'
            || !is_string($username)
            || filter_var($username, FILTER_VALIDATE_EMAIL) === false
            || strtolower($username) !== strtolower($sender)
            || !is_string($password)
            || $password === ''
        ) {
            error_log('BAMStay SMTP settings are incomplete or invalid; verify the host, TLS port, sender, and local app-password settings.');
            return null;
        }

        return [
            'host' => $host,
            'port' => (int) $port,
            'username' => $username,
            'password' => $password,
        ];
    }

    $sendmailPath = ini_get('sendmail_path');
    if (
        !is_string($sendmailPath)
        || !preg_match('/"([^"]*sendmail\.exe)"|([^\s]*sendmail\.exe)/i', $sendmailPath, $matches)
    ) {
        error_log('BAMStay PHPMailer could not locate the configured XAMPP sendmail.ini.');
        return null;
    }

    $sendmailExecutable = ($matches[1] ?? '') !== '' ? $matches[1] : $matches[2];
    $sendmailConfigPath = dirname($sendmailExecutable) . DIRECTORY_SEPARATOR . 'sendmail.ini';
    $sendmailConfig = is_file($sendmailConfigPath)
        ? @parse_ini_file($sendmailConfigPath, false, INI_SCANNER_RAW)
        : false;
    if (
        !is_array($sendmailConfig)
        || ($sendmailConfig['smtp_server'] ?? '') !== 'smtp.gmail.com'
        || ($sendmailConfig['smtp_port'] ?? '') !== '587'
        || strtolower((string) ($sendmailConfig['smtp_ssl'] ?? '')) !== 'tls'
        || !is_string($sendmailConfig['auth_username'] ?? null)
        || strtolower($sendmailConfig['auth_username']) !== strtolower($sender)
        || !is_string($sendmailConfig['auth_password'] ?? null)
        || trim($sendmailConfig['auth_password']) === ''
    ) {
        error_log('BAMStay Gmail SMTP settings are incomplete; check the host, TLS, sender, and local app-password settings.');
        return null;
    }

    return [
        'host' => $sendmailConfig['smtp_server'],
        'port' => (int) $sendmailConfig['smtp_port'],
        'username' => $sendmailConfig['auth_username'],
        'password' => $sendmailConfig['auth_password'],
    ];
}

function bamstay_deliver_email(
    string $recipient,
    string $sender,
    string $subject,
    string $body,
    ?string $replyTo = null,
    ?string $htmlBody = null
): bool
{
    if (
        filter_var($recipient, FILTER_VALIDATE_EMAIL) === false
        || filter_var($sender, FILTER_VALIDATE_EMAIL) === false
    ) {
        error_log('BAMStay PHPMailer rejected an invalid sender or recipient address.');
        return false;
    }

    $settings = bamstay_mail_transport_settings($sender);
    if ($settings === null) {
        return false;
    }

    $autoloadPath = dirname(__DIR__) . '/vendor/autoload.php';
    if (!is_file($autoloadPath)) {
        error_log('BAMStay PHPMailer dependency is missing; run Composer install in the project directory.');
        return false;
    }
    require_once $autoloadPath;

    $mailer = new PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $mailer->isSMTP();
        $mailer->Host = $settings['host'];
        $mailer->SMTPAuth = true;
        $mailer->Username = $settings['username'];
        $mailer->Password = $settings['password'];
        $mailer->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mailer->Port = $settings['port'];
        $mailer->Timeout = 20;
        $mailer->CharSet = PHPMailer\PHPMailer\PHPMailer::CHARSET_UTF8;
        $mailer->setFrom($sender, 'BAMStay');
        $mailer->addAddress($recipient);
        if (is_string($replyTo) && filter_var($replyTo, FILTER_VALIDATE_EMAIL) !== false) {
            $mailer->addReplyTo($replyTo);
        }
        $mailer->Subject = $subject;
        if (is_string($htmlBody) && $htmlBody !== '') {
            $mailer->isHTML(true);
            $mailer->Body = $htmlBody;
            $mailer->AltBody = $body;
        } else {
            $mailer->isHTML(false);
            $mailer->Body = $body;
        }
        $mailer->send();
        return true;
    } catch (PHPMailer\PHPMailer\Exception $exception) {
        $error = str_replace(
            [$settings['username'], $settings['password']],
            '[redacted]',
            $exception->getMessage()
        );
        error_log('BAMStay PHPMailer delivery failed: ' . $error);
        return false;
    }
}

function bamstay_send_registration_decline_email(array $request): bool
{
    $config = require dirname(__DIR__) . '/config.php';
    $notification = is_array($config) ? ($config['notifications'] ?? null) : null;
    $sender = bamstay_notification_sender(is_array($notification) ? $notification : null);
    $recipient = $request['email'] ?? '';
    $requestId = (int) ($request['id'] ?? 0);

    if (
        !is_string($sender)
        || filter_var($sender, FILTER_VALIDATE_EMAIL) === false
        || !is_string($recipient)
        || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false
        || $requestId < 1
        || ($request['status'] ?? '') !== 'declined'
    ) {
        error_log('BAMStay registration decline email has an invalid sender, recipient, request ID, or status.');
        return false;
    }

    $escape = static fn (mixed $value): string => htmlspecialchars(
        is_scalar($value) ? (string) $value : '',
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
    $name = trim((string) ($request['full_name'] ?? ''));
    $receiptNumber = trim((string) ($request['refund_receipt_number'] ?? ''));
    $refundAmount = trim((string) ($request['refund_amount'] ?? ''));
    $hasRefund = preg_match('/^[0-9]+(?:\.[0-9]{2})?$/D', $refundAmount) === 1
        && preg_match('/[1-9]/', $refundAmount) === 1;
    $htmlBody = '<!doctype html><html lang="en"><body style="margin:0;padding:24px;background:#f8f4f4;color:#262224;font-family:Arial,sans-serif">'
        . '<p style="margin:0 0 16px">Hello ' . $escape($name !== '' ? $name : 'applicant') . ',</p>'
        . '<p style="margin:0 0 16px">Your BAMStay registration application #' . $requestId . ' has been declined.</p>';
    $textLines = [
        $name !== '' ? 'Hello ' . $name . ',' : 'Hello,',
        '',
        'Your BAMStay registration application #' . $requestId . ' has been declined.',
    ];

    if ($hasRefund) {
        [$refundWhole, $refundFraction] = array_pad(explode('.', $refundAmount, 2), 2, '00');
        $amount = number_format((int) $refundWhole, 0, '.', ',') . '.' . str_pad(substr($refundFraction, 0, 2), 2, '0', STR_PAD_RIGHT);
        $refundDate = (string) ($request['refund_at'] ?? '');
        $tenantTransaction = 'REG-' . str_pad((string) $requestId, 8, '0', STR_PAD_LEFT);
        $roomLabel = trim((string) ($request['preferred_room_name'] ?? ''));
        if ($roomLabel === '') {
            $roomLabel = trim((string) ($request['preferred_room'] ?? 'Not specified'));
        }
        $bedLabel = trim((string) ($request['preferred_bed_label'] ?? ''));
        if ($bedLabel !== '') {
            $roomLabel .= ' · ' . $bedLabel;
        }
        $gcashName = (string) ($request['gcash_account_name'] ?? '');
        $gcashNumber = (string) ($request['gcash_number'] ?? '');
        $refundReference = (string) ($request['refund_reference'] ?? '');
        $processedBy = (string) ($request['refund_processed_by_email'] ?? 'BAMStay administrator');
        $rows = [
            ['Receipt no.', $receiptNumber],
            ['Transaction no.', $tenantTransaction],
            ['Date', $refundDate],
            ['Tenant', $name],
            ['Room / bedspace', $roomLabel],
            ['Amount refunded', 'PHP ' . $amount],
            ['Payment method', 'GCash'],
            ['GCash account', $gcashName],
            ['GCash number', $gcashNumber],
            ['Refund reference no.', $refundReference],
            ['Payment status', 'Refunded'],
        ];
        $rowMarkup = '';
        foreach ($rows as [$label, $value]) {
            $rowMarkup .= '<tr><td style="padding:3px 4px 3px 0;vertical-align:top">' . $escape($label)
                . '</td><td style="padding:3px 0 3px 4px;text-align:right;overflow-wrap:anywhere;font-weight:600">'
                . $escape($value) . '</td></tr>';
        }
        $htmlBody .= '<p style="margin:0 0 16px">The refund was sent to the GCash account you provided. Keep this terminal-style receipt as proof of the recorded refund. Use your email app’s Print command to print it.</p>'
            . '<article style="box-sizing:border-box;width:72mm;max-width:100%;margin:16px auto;padding:16px 14px;border:1px dashed #777;background:#fff;color:#262224;font:10px/1.45 \'Courier New\',monospace">'
            . '<header style="text-align:center"><p style="margin:0;font-size:19px;font-weight:700;letter-spacing:.12em">BAMSTAY</p>'
            . '<p style="margin:0 0 8px;font-size:8px;letter-spacing:.12em">RESIDENT PORTAL</p>'
            . '<hr style="border:0;border-top:1px dashed #777;margin:9px 0"><h2 style="margin:9px 0;font:700 14px/1.3 \'Courier New\',monospace">DEPOSIT REFUND RECEIPT</h2>'
            . '<hr style="border:0;border-top:1px dashed #777;margin:9px 0"></header><table style="width:100%;border-collapse:collapse;font:inherit"><tbody>'
            . $rowMarkup . '</tbody></table><hr style="border:0;border-top:1px dashed #777;margin:9px 0">'
            . '<p style="margin:10px 0;text-align:center;font-weight:700">STATUS: REFUNDED</p>'
            . '<hr style="border:0;border-top:1px dashed #777;margin:9px 0">'
            . '<p style="margin:10px 0;text-align:center;font-weight:700;letter-spacing:.08em">THANK YOU</p>'
            . '<small style="display:block;text-align:center;font-size:8px;overflow-wrap:anywhere">Processed by ' . $escape($processedBy)
            . '<br>Generated ' . $escape($refundDate) . '</small></article>';
        $textLines = array_merge($textLines, [
            '',
            'The refund was sent to the GCash account you provided.',
            '',
            'BAMSTAY — RESIDENT PORTAL',
            'DEPOSIT REFUND RECEIPT',
            'Receipt no.: ' . $receiptNumber,
            'Transaction no.: ' . $tenantTransaction,
            'Date: ' . $refundDate,
            'Tenant: ' . $name,
            'Room / bedspace: ' . $roomLabel,
            'Amount refunded: PHP ' . $amount,
            'Payment method: GCash',
            'GCash account: ' . $gcashName,
            'GCash number: ' . $gcashNumber,
            'Refund reference no.: ' . $refundReference,
            'Payment status: Refunded',
            '',
            'Use your email app’s Print command to print this receipt.',
        ]);
    }

    $htmlBody .= '<p style="margin:16px 0 0">BAMStay Ladies’ Dormitory</p></body></html>';
    $textLines[] = '';
    $textLines[] = 'BAMStay Ladies’ Dormitory';

    return bamstay_deliver_email(
        $recipient,
        $sender,
        $hasRefund ? 'BAMStay Registration Declined – Deposit Refund Receipt' : 'BAMStay Registration Application Update',
        implode("\r\n", $textLines),
        null,
        $htmlBody
    );
}

function bamstay_send_inquiry_notification(array $request): bool
{
    $config = require dirname(__DIR__) . '/config.php';
    $notification = is_array($config) ? ($config['notifications'] ?? null) : null;
    $recipient = is_array($notification) ? ($notification['to'] ?? '') : '';
    $sender = bamstay_notification_sender(is_array($notification) ? $notification : null);

    if (
        !is_string($recipient)
        || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false
        || !is_string($sender)
        || filter_var($sender, FILTER_VALIDATE_EMAIL) === false
    ) {
        error_log('BAMStay admin email notification is not configured with valid recipient and sender addresses.');
        return false;
    }

    $requestId = (int) ($request['id'] ?? 0);
    $requestType = ($request['request_type'] ?? '') === 'registration' ? 'Registration request' : 'Inquiry';
    if ($requestId < 1) {
        error_log('BAMStay admin email notification was skipped because the request ID is invalid.');
        return false;
    }
    $bodyLines = [
        'A new BAMStay ' . $requestType . ' has been submitted.',
        '',
        'Request number: ' . $requestId,
        'Name: ' . (string) ($request['full_name'] ?? ''),
        'Email: ' . (string) ($request['email'] ?? ''),
        'Mobile: ' . (string) ($request['phone'] ?? ''),
    ];
    $message = $request['message'] ?? '';
    if (is_string($message) && trim($message) !== '') {
        $bodyLines[] = '';
        $bodyLines[] = 'Message:';
        $bodyLines[] = trim($message);
    }
    if ($requestType === 'Registration request') {
        $bodyLines[] = '';
        $bodyLines[] = 'Deposit payment code: ' . (string) ($request['deposit_payment_code'] ?? '');
        $bodyLines[] = 'GCash transaction reference: ' . (string) ($request['deposit_payment_reference'] ?? '');
    }
    $bodyLines[] = '';
    $bodyLines[] = 'Sign in to the BAMStay admin dashboard to review the request.';

    return bamstay_deliver_email(
        $recipient,
        $sender,
        'New BAMStay ' . strtolower($requestType) . ' #' . $requestId,
        implode("\r\n", $bodyLines),
        is_string($request['email'] ?? null) ? $request['email'] : null
    );
}

function bamstay_send_submitter_confirmation(array $request): bool
{
    $config = require dirname(__DIR__) . '/config.php';
    $notification = is_array($config) ? ($config['notifications'] ?? null) : null;
    $sender = bamstay_notification_sender(is_array($notification) ? $notification : null);
    $recipient = $request['email'] ?? '';

    if (
        !is_string($sender)
        || filter_var($sender, FILTER_VALIDATE_EMAIL) === false
        || !is_string($recipient)
        || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false
    ) {
        error_log('BAMStay submitter confirmation email has an invalid sender or recipient address.');
        return false;
    }

    $requestId = (int) ($request['id'] ?? 0);
    if ($requestId < 1) {
        error_log('BAMStay submitter confirmation email was skipped because the request ID is invalid.');
        return false;
    }
    $name = trim((string) ($request['full_name'] ?? ''));
    $requestType = ($request['request_type'] ?? '') === 'registration' ? 'registration request' : 'inquiry';
    $body = implode("\r\n", [
        $name !== '' ? 'Hello ' . $name . ',' : 'Hello,',
        '',
        'We received your BAMStay ' . $requestType . '.',
        'Your request number is ' . $requestId . '.',
        '',
        'The BAMStay team will review it and contact you if more information is needed.',
        '',
        'This is an automatic confirmation; no portal account has been created.',
        '',
        'BAMStay Ladies’ Dormitory',
    ]);

    return bamstay_deliver_email(
        $recipient,
        $sender,
        'We received your BAMStay ' . $requestType,
        $body
    );
}

/**
 * Send an administrator's reply directly to the person who submitted an inquiry.
 */
function bamstay_send_inquiry_reply_email(string $recipient, string $name, string $message): bool
{
    $config = require dirname(__DIR__) . '/config.php';
    $notification = is_array($config) ? ($config['notifications'] ?? null) : null;
    $sender = bamstay_notification_sender(is_array($notification) ? $notification : null);
    $recipient = trim($recipient);
    $message = trim($message);

    if (
        !is_string($sender)
        || filter_var($sender, FILTER_VALIDATE_EMAIL) === false
        || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false
        || $message === ''
    ) {
        error_log('BAMStay inquiry reply email has an invalid sender, recipient, or an empty message.');
        return false;
    }

    $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $name = trim($name);
    $greeting = $name !== '' ? 'Hi ' . $name . ',' : 'Hello,';
    $text = implode("\r\n", [
        $greeting,
        '',
        'Thank you for reaching out to BAMStay. Here is our reply to your inquiry:',
        '',
        $message,
        '',
        'If you have any other questions, just reply to this email.',
        '',
        'BAMStay Ladies’ Dormitory',
    ]);
    $html = '<div style="font-family:Poppins,Arial,sans-serif;color:#3b2f34;line-height:1.6">'
        . '<p>' . $escape($greeting) . '</p>'
        . '<p>Thank you for reaching out to BAMStay. Here is our reply to your inquiry:</p>'
        . '<p style="background:#f7f2f4;border-left:3px solid #762a42;padding:12px 14px;margin:16px 0">'
        . nl2br($escape($message)) . '</p>'
        . '<p>If you have any other questions, just reply to this email.</p>'
        . '<p>BAMStay Ladies’ Dormitory</p>'
        . '</div>';

    return bamstay_deliver_email(
        $recipient,
        $sender,
        'Reply to your BAMStay inquiry',
        $text,
        $sender,
        $html
    );
}

function bamstay_send_registration_deposit_receipt(array $request): bool
{
    $config = require dirname(__DIR__) . '/config.php';
    $notification = is_array($config) ? ($config['notifications'] ?? null) : null;
    $sender = bamstay_notification_sender(is_array($notification) ? $notification : null);
    $recipient = $request['email'] ?? '';
    $requestId = (int) ($request['id'] ?? 0);
    $receiptNumber = trim((string) ($request['deposit_receipt_number'] ?? ''));
    $paymentCode = trim((string) ($request['deposit_payment_code'] ?? ''));
    $paymentReference = trim((string) ($request['deposit_payment_reference'] ?? ''));
    $verifiedAt = trim((string) ($request['deposit_verified_at'] ?? ''));
    if (
        !is_string($sender)
        || filter_var($sender, FILTER_VALIDATE_EMAIL) === false
        || !is_string($recipient)
        || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false
        || $requestId < 1
        || ($request['request_type'] ?? '') !== 'registration'
        || ($request['status'] ?? '') !== 'pending'
        || $receiptNumber === ''
        || !function_exists('bamstay_valid_registration_deposit_payment_code')
        || !bamstay_valid_registration_deposit_payment_code($requestId, $paymentCode)
        || !function_exists('bamstay_valid_registration_deposit_reference')
        || !bamstay_valid_registration_deposit_reference($paymentReference)
        || $verifiedAt === ''
    ) {
        error_log('BAMStay deposit receipt email has invalid application, reference, or verification details.');
        return false;
    }

    $escape = static fn (mixed $value): string => htmlspecialchars(
        is_scalar($value) ? (string) $value : '',
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
    $name = trim((string) ($request['full_name'] ?? ''));
    $room = trim((string) ($request['preferred_room_name'] ?? ''));
    $bed = trim((string) ($request['preferred_bed_label'] ?? ''));
    $roomLabel = $room !== '' ? $room : 'Not specified';
    if ($bed !== '') {
        $roomLabel .= ' · ' . $bed;
    }
    $depositAmount = number_format(BAMSTAY_REGISTRATION_DEPOSIT_AMOUNT, 2, '.', ',');
    $rows = [
        ['Receipt no.', $receiptNumber],
        ['Payment code', $paymentCode],
        ['Application no.', (string) $requestId],
        ['Date verified', $verifiedAt . ' UTC'],
        ['Applicant', $name],
        ['Room / bedspace', $roomLabel],
        ['Deposit paid', 'PHP ' . $depositAmount],
        ['Payment method', 'GCash'],
        ['GCash transaction reference', $paymentReference],
        ['Payment status', 'Verified'],
    ];
    $rowMarkup = '';
    $textLines = ['BAMSTAY — RESIDENT PORTAL', 'DEPOSIT PAYMENT RECEIPT', ''];
    foreach ($rows as [$label, $value]) {
        $rowMarkup .= '<tr><td style="padding:3px 4px 3px 0;vertical-align:top">' . $escape($label)
            . '</td><td style="padding:3px 0 3px 4px;text-align:right;overflow-wrap:anywhere;font-weight:600">'
            . $escape($value) . '</td></tr>';
        $textLines[] = $label . ': ' . $value;
    }
    $htmlBody = '<!doctype html><html lang="en"><body style="margin:0;padding:24px;background:#f8f4f4;color:#262224;font-family:Arial,sans-serif">'
        . '<p>Hello ' . $escape($name !== '' ? $name : 'applicant') . ',</p>'
        . '<p>Your PHP ' . $escape($depositAmount) . ' BAMStay registration deposit has been verified. Keep this terminal-style receipt as proof of payment.</p>'
        . '<article style="box-sizing:border-box;width:72mm;max-width:100%;margin:16px auto;padding:16px 14px;border:1px dashed #777;background:#fff;color:#262224;font:10px/1.45 \'Courier New\',monospace">'
        . '<header style="text-align:center"><p style="margin:0;font-size:19px;font-weight:700;letter-spacing:.12em">BAMSTAY</p>'
        . '<p style="margin:0 0 8px;font-size:8px;letter-spacing:.12em">RESIDENT PORTAL</p>'
        . '<hr style="border:0;border-top:1px dashed #777;margin:9px 0"><h2 style="margin:9px 0;font:700 14px/1.3 \'Courier New\',monospace">DEPOSIT PAYMENT RECEIPT</h2>'
        . '<hr style="border:0;border-top:1px dashed #777;margin:9px 0"></header><table style="width:100%;border-collapse:collapse;font:inherit"><tbody>'
        . $rowMarkup . '</tbody></table><hr style="border:0;border-top:1px dashed #777;margin:9px 0">'
        . '<p style="margin:10px 0;text-align:center;font-weight:700">STATUS: VERIFIED</p>'
        . '<hr style="border:0;border-top:1px dashed #777;margin:9px 0">'
        . '<p style="margin:10px 0;text-align:center;font-weight:700;letter-spacing:.08em">THANK YOU</p>'
        . '<small style="display:block;text-align:center;font-size:8px">BAMStay Ladies’ Dormitory</small></article>'
        . '<p>Use your email app’s Print command to print this receipt.</p></body></html>';
    array_unshift($textLines, 'Hello ' . ($name !== '' ? $name : 'applicant') . ',', '');
    $textLines[] = '';
    $textLines[] = 'Your deposit payment has been verified. Use your email app’s Print command to print this receipt.';

    return bamstay_deliver_email(
        $recipient,
        $sender,
        'BAMStay verified deposit receipt ' . $receiptNumber,
        implode("\r\n", $textLines),
        null,
        $htmlBody
    );
}

function bamstay_application_url(string $path): ?string
{
    $config = require dirname(__DIR__) . '/config.php';
    $baseUrl = function_exists('env') ? env('APP_URL', '') : '';
    if (!is_string($baseUrl) || trim($baseUrl) === '') {
        // Direct PHP execution: fall back to the .env values hydrated by security.php.
        $candidate = getenv('APP_URL');
        $baseUrl = is_string($candidate) ? $candidate : '';
    }
    if ((!is_string($baseUrl) || trim($baseUrl) === '') && is_array($config)) {
        $baseUrl = $config['app_url'] ?? '';
    }
    if (!is_string($baseUrl)) {
        error_log('BAMStay email link was not created because the application URL is invalid.');
        return null;
    }

    $baseUrl = rtrim(trim($baseUrl), '/');
    $parts = parse_url($baseUrl);
    $scheme = is_array($parts) && isset($parts['scheme']) ? strtolower((string) $parts['scheme']) : '';
    $host = is_array($parts) && isset($parts['host']) ? strtolower((string) $parts['host']) : '';
    $isLocalHttpHost = $host === 'localhost'
        || $host === '127.0.0.1'
        || $host === '[::1]'
        || str_ends_with($host, '.localhost');

    if (
        !is_array($parts)
        || !isset($parts['scheme'], $parts['host'])
        || !in_array($scheme, ['http', 'https'], true)
        || ($scheme !== 'https' && !$isLocalHttpHost)
        || isset($parts['user'])
        || isset($parts['pass'])
        || isset($parts['query'])
        || isset($parts['fragment'])
    ) {
        error_log('BAMStay email link was not created because the application URL must be a trusted HTTPS URL (or localhost).');
        return null;
    }

    return $baseUrl . '/' . ltrim($path, '/');
}

function bamstay_send_tenant_credentials(
    string $recipient,
    string $name,
    string $username,
    string $userNumber,
    string $temporaryPassword,
    string $roomLabel,
    string $expiresAt
): bool
{
    $config = require dirname(__DIR__) . '/config.php';
    $notification = is_array($config) ? ($config['notifications'] ?? null) : null;
    $sender = bamstay_notification_sender(is_array($notification) ? $notification : null);
    $loginUrl = bamstay_application_url('login.php');
    if (
        !is_string($sender)
        || filter_var($sender, FILTER_VALIDATE_EMAIL) === false
        || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false
        || trim($temporaryPassword) === ''
        || $loginUrl === null
    ) {
        error_log('BAMStay tenant credential email has an invalid sender, recipient, login URL, or credential.');
        return false;
    }

    $name = trim($name);
    $body = implode("\r\n", [
        $name !== '' ? 'Dear ' . $name . ',' : 'Dear tenant,',
        '',
        'Congratulations! Your BAMStay tenant registration has been approved.',
        '',
        'Your tenant account has been created and activated. Your login credentials are:',
        'Username: ' . $username,
        'Temporary Password: ' . $temporaryPassword,
        'Assigned Room: ' . $roomLabel,
        'User Number: ' . $userNumber,
        'Login here: ' . $loginUrl,
        '',
        'This temporary password expires at ' . $expiresAt . ' UTC.',
        'After your first sign-in, you must change your temporary password before you can continue.',
        'Do not share this temporary password with anyone.',
        '',
        'Welcome to BAMStay!',
    ]);

    return bamstay_deliver_email(
        $recipient,
        $sender,
        'BAMStay Account Approved – Your Login Credentials',
        $body
    );
}

function bamstay_send_password_reset_code(string $recipient, string $name, string $code): bool
{
    $config = require dirname(__DIR__) . '/config.php';
    $notification = is_array($config) ? ($config['notifications'] ?? null) : null;
    $sender = bamstay_notification_sender(is_array($notification) ? $notification : null);
    if (
        !is_string($sender)
        || filter_var($sender, FILTER_VALIDATE_EMAIL) === false
        || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false
        || preg_match('/^[0-9]{4}$/D', $code) !== 1
    ) {
        error_log('BAMStay password reset code email has an invalid sender, recipient, or code.');
        return false;
    }

    $name = trim($name);
    return bamstay_deliver_email(
        $recipient,
        $sender,
        'Your BAMStay password reset code',
        implode("\r\n", [
            $name !== '' ? 'Hello ' . $name . ',' : 'Hello,',
            '',
            'A password reset was requested for your BAMStay tenant account.',
            'Enter this one-time code on the page where you requested it:',
            $code,
            '',
            'This code expires in 15 minutes and can only be used once. If you did not request this, you can ignore this email.',
            '',
            'BAMStay Ladies’ Dormitory',
        ])
    );
}

function bamstay_send_monthly_due_invoice_email(
    string $recipient,
    string $name,
    string $roomLabel,
    string $billingPeriod,
    string $dueDate,
    string $rentDue,
    string $previousBalance,
    string $totalDue,
    string $amountPaid,
    string $remainingBalance,
    string $status
): bool {
    $config = require dirname(__DIR__) . '/config.php';
    $notification = is_array($config) ? ($config['notifications'] ?? null) : null;
    $sender = bamstay_notification_sender(is_array($notification) ? $notification : null);
    if (
        !is_string($sender)
        || filter_var($sender, FILTER_VALIDATE_EMAIL) === false
        || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false
    ) {
        error_log('BAMStay monthly due invoice email has an invalid sender or recipient address.');
        return false;
    }

    $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $name = trim($name);
    $greeting = $name !== '' ? 'Hello ' . $name . ',' : 'Hello,';
    $periodLabel = $billingPeriod !== '' ? $billingPeriod : 'Current billing period';
    $roomLabel = trim($roomLabel) !== '' ? trim($roomLabel) : '-';

    $rows = [
        ['Billing period', $periodLabel],
        ['Due date', $dueDate],
        ['Room / Bedspace', $roomLabel],
        ['Rent due', $rentDue],
        ['Previous balance', $previousBalance],
        ['Total due', $totalDue],
        ['Amount paid', $amountPaid],
        ['Remaining balance', $remainingBalance],
        ['Status', $status],
    ];

    $textLines = [
        $greeting,
        '',
        'This is your BAMStay monthly due invoice summary.',
        '',
    ];
    $htmlRows = '';
    foreach ($rows as [$label, $value]) {
        $textLines[] = $label . ': ' . $value;
        $htmlRows .= '<tr><td style="padding:8px 10px;border:1px solid #e7dde1;font-weight:600;color:#5a4b50;">' . $escape($label) . '</td>'
            . '<td style="padding:8px 10px;border:1px solid #e7dde1;color:#2f272a;">' . $escape($value) . '</td></tr>';
    }
    $textLines[] = '';
    $textLines[] = 'Please settle the remaining balance on or before the due date, if applicable.';
    $textLines[] = 'If you have already paid, kindly disregard this notice if your payment has been verified.';
    $textLines[] = '';
    $textLines[] = 'BAMStay Ladies’ Dormitory';

    $htmlBody = '<!doctype html><html lang="en"><body style="margin:0;padding:24px;background:#f8f4f4;color:#2f272a;font-family:Arial,sans-serif;line-height:1.5;">'
        . '<div style="max-width:640px;margin:0 auto;background:#ffffff;border:1px solid #eadfe3;border-radius:12px;overflow:hidden;">'
        . '<div style="padding:20px 24px;background:#7a2744;color:#ffffff;"><h1 style="margin:0;font-size:20px;">BAMStay Monthly Due Invoice</h1></div>'
        . '<div style="padding:20px 24px;">'
        . '<p style="margin:0 0 12px;">' . $escape($greeting) . '</p>'
        . '<p style="margin:0 0 16px;">This is your monthly due invoice summary for the billing period below.</p>'
        . '<table style="width:100%;border-collapse:collapse;margin:0 0 16px;">' . $htmlRows . '</table>'
        . '<p style="margin:0 0 8px;">Please settle the remaining balance on or before the due date, if applicable.</p>'
        . '<p style="margin:0;color:#6e6367;">If you have already paid, kindly disregard this notice if your payment has been verified.</p>'
        . '</div></div></body></html>';

    return bamstay_deliver_email(
        $recipient,
        $sender,
        'BAMStay Monthly Due Invoice - ' . $periodLabel,
        implode("\r\n", $textLines),
        null,
        $htmlBody
    );
}
