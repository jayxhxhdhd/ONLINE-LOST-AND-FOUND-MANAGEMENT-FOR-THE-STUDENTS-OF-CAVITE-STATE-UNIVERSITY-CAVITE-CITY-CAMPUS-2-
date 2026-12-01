<?php
declare(strict_types=1);

function campus_email_is_configured(): bool
{
    $username = getenv('CAMPUS_FINDS_SMTP_USER');
    $password = getenv('CAMPUS_FINDS_SMTP_PASSWORD');
    return is_string($username) && $username !== '' && is_string($password) && $password !== '';
}

function campus_smtp_read_response($stream, array $expectedCodes): string
{
    $response = '';
    $code = '';
    for ($lineCount = 0; $lineCount < 100; $lineCount++) {
        $line = fgets($stream, 515);
        if ($line === false || !preg_match('/^(\d{3})([ -])/', $line, $matches)) {
            throw new RuntimeException('Invalid response from the email server.');
        }
        $code = $matches[1];
        $response .= $line;
        if ($matches[2] === ' ') {
            if (!in_array((int) $code, $expectedCodes, true)) {
                throw new RuntimeException('The email server rejected an SMTP command: ' . trim($response));
            }
            return $response;
        }
    }

    throw new RuntimeException('The email server returned an incomplete SMTP response.');
}

function campus_smtp_command($stream, string $command, array $expectedCodes): string
{
    $data = $command . "\r\n";
    $length = strlen($data);
    $written = 0;
    while ($written < $length) {
        $result = fwrite($stream, substr($data, $written));
        if ($result === false || $result === 0) {
            throw new RuntimeException('Could not write to the email server.');
        }
        $written += $result;
    }
    return campus_smtp_read_response($stream, $expectedCodes);
}

function campus_smtp_send_message($stream, string $message): void
{
    $length = strlen($message);
    $written = 0;
    while ($written < $length) {
        $result = fwrite($stream, substr($message, $written));
        if ($result === false || $result === 0) {
            throw new RuntimeException('Could not send the password reset email.');
        }
        $written += $result;
    }
}

function campus_send_code_email(string $recipient, string $code, string $subject): void
{
    $username = getenv('CAMPUS_FINDS_SMTP_USER');
    $password = getenv('CAMPUS_FINDS_SMTP_PASSWORD');
    $from = getenv('CAMPUS_FINDS_EMAIL_FROM');
    $from = is_string($from) && $from !== '' ? $from : $username;

    if (
        !is_string($username) || !filter_var($username, FILTER_VALIDATE_EMAIL)
        || !is_string($password) || $password === ''
        || !is_string($from) || !filter_var($from, FILTER_VALIDATE_EMAIL)
        || strcasecmp($from, $username) !== 0
        || !filter_var($recipient, FILTER_VALIDATE_EMAIL)
        || preg_match('/[\r\n]/', $subject)
    ) {
        throw new RuntimeException('Password reset email settings are missing or invalid.');
    }

    $password = preg_replace('/\s+/', '', $password);
    if (!is_string($password) || $password === '') {
        throw new RuntimeException('Password reset email settings are missing or invalid.');
    }

    $context = stream_context_create([
        'ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
            'peer_name' => 'smtp.gmail.com',
        ],
    ]);
    $errorNumber = 0;
    $errorMessage = '';
    $stream = stream_socket_client(
        'tcp://smtp.gmail.com:587',
        $errorNumber,
        $errorMessage,
        15,
        STREAM_CLIENT_CONNECT,
        $context
    );
    if ($stream === false) {
        throw new RuntimeException('Could not connect to Gmail SMTP: ' . $errorMessage, $errorNumber);
    }

    stream_set_timeout($stream, 15);
    try {
        campus_smtp_read_response($stream, [220]);
        campus_smtp_command($stream, 'EHLO campus-finds.local', [250]);
        campus_smtp_command($stream, 'STARTTLS', [220]);
        if (stream_socket_enable_crypto($stream, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) !== true) {
            throw new RuntimeException('Could not establish a secure connection to Gmail SMTP.');
        }
        campus_smtp_command($stream, 'EHLO campus-finds.local', [250]);
        campus_smtp_command($stream, 'AUTH LOGIN', [334]);
        campus_smtp_command($stream, base64_encode($username), [334]);
        campus_smtp_command($stream, base64_encode($password), [235]);
        campus_smtp_command($stream, 'MAIL FROM:<' . $from . '>', [250]);
        campus_smtp_command($stream, 'RCPT TO:<' . $recipient . '>', [250, 251]);
        campus_smtp_command($stream, 'DATA', [354]);

        $message = implode("\r\n", [
            'From: Campus Finds <' . $from . '>',
            'To: <' . $recipient . '>',
            'Subject: ' . $subject,
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            '',
            $code,
            '.',
        ]) . "\r\n";
        campus_smtp_send_message($stream, $message);
        campus_smtp_read_response($stream, [250]);
        campus_smtp_command($stream, 'QUIT', [221]);
    } finally {
        fclose($stream);
    }
}
