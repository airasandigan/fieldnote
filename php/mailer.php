<?php
declare(strict_types=1);

/**
 * Sends an email through PHPMailer (SMTP or PHP mail) when configured.
 * The local demo driver writes a real .eml file to the private mail folder so
 * the complete flow works without an external inbox. This is the Mailpit/MailHog
 * style fallback allowed by section 6.4.
 */
function send_email(string $to, string $subject, string $text, string $html = ''): bool
{
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        error_log('Refusing to send email to an invalid address.');
        return false;
    }

    $driver = (string) config('mail.driver', 'file');

    if ($driver === 'smtp' || $driver === 'mail') {
        $result = send_email_with_phpmailer($driver, $to, $subject, $text, $html);
        if ($result) {
            return true;
        }
        error_log('PHPMailer delivery failed; falling back to the local .eml mailbox.');
    }

    return write_mail_file($to, $subject, $text, $html);
}

function send_email_with_phpmailer(string $driver, string $to, string $subject, string $text, string $html): bool
{
    $base = APP_ROOT . '/vendor/phpmailer';

    if (!class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
        foreach (['Exception.php', 'PHPMailer.php', 'SMTP.php'] as $file) {
            $path = $base . '/' . $file;
            if (is_file($path)) {
                require_once $path;
            }
        }
    }

    if (!class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
        error_log('PHPMailer is not installed in vendor/phpmailer.');
        return false;
    }

    try {
        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
        $mail->CharSet = 'UTF-8';

        if ($driver === 'smtp') {
            $mail->isSMTP();
            $mail->Host = (string) config('mail.smtp.host', '127.0.0.1');
            $mail->Port = (int) config('mail.smtp.port', 1025);
            $mail->SMTPAuth = (string) config('mail.smtp.username', '') !== '';
            $mail->Username = (string) config('mail.smtp.username', '');
            $mail->Password = (string) config('mail.smtp.password', '');
            $mail->SMTPSecure = (string) config('mail.smtp.secure', '');
            $mail->Timeout = 15;
        } else {
            $mail->isMail();
        }

        $mail->setFrom(
            (string) config('mail.from_email', 'no-reply@fieldnote.local'),
            (string) config('mail.from_name', APP_NAME)
        );
        $mail->addAddress($to);
        $mail->Subject = $subject;
        $mail->Body = $html !== '' ? $html : $text;
        $mail->AltBody = $text;
        $mail->isHTML($html !== '');

        $mail->send();
        return true;
    } catch (Throwable $exception) {
        error_log('PHPMailer error: ' . $exception->getMessage());
        return false;
    }
}

function write_mail_file(string $to, string $subject, string $text, string $html = ''): bool
{
    $directory = (string) config('paths.mail', dirname((string) config('paths.logs', sys_get_temp_dir())) . '/mail');

    if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
        error_log('Mail folder could not be created: ' . $directory);
        return false;
    }

    $fromEmail = (string) config('mail.from_email', 'no-reply@fieldnote.local');
    $fromName = (string) config('mail.from_name', APP_NAME);
    $boundary = 'fieldnote-' . bin2hex(random_bytes(8));

    $headers = [];
    $headers[] = 'From: ' . encode_mail_header($fromName) . ' <' . $fromEmail . '>';
    $headers[] = 'To: <' . $to . '>';
    $headers[] = 'Subject: ' . encode_mail_header($subject);
    $headers[] = 'Date: ' . date('r');
    $headers[] = 'MIME-Version: 1.0';
    $headers[] = 'X-Mailer: Fieldnote Local Mailer';

    if ($html !== '') {
        $headers[] = 'Content-Type: multipart/alternative; boundary="' . $boundary . '"';

        $body = "--{$boundary}\r\n";
        $body .= "Content-Type: text/plain; charset=UTF-8\r\n";
        $body .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
        $body .= normalize_mail_newlines($text) . "\r\n\r\n";
        $body .= "--{$boundary}\r\n";
        $body .= "Content-Type: text/html; charset=UTF-8\r\n";
        $body .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
        $body .= normalize_mail_newlines($html) . "\r\n\r\n";
        $body .= "--{$boundary}--\r\n";
    } else {
        $headers[] = 'Content-Type: text/plain; charset=UTF-8';
        $headers[] = 'Content-Transfer-Encoding: 8bit';
        $body = normalize_mail_newlines($text);
    }

    $message = implode("\r\n", $headers) . "\r\n\r\n" . $body;
    $filename = date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.eml';
    $path = $directory . DIRECTORY_SEPARATOR . $filename;

    if (@file_put_contents($path, $message) === false) {
        error_log('Mail file could not be written: ' . $path);
        return false;
    }

    $log = (string) config('paths.logs', $directory) . DIRECTORY_SEPARATOR . 'mail.log';
    @file_put_contents(
        $log,
        sprintf("%s\t%s\t%s\t%s\n", date('Y-m-d H:i:s'), $to, $subject, $filename),
        FILE_APPEND
    );

    return true;
}

function normalize_mail_newlines(string $value): string
{
    return preg_replace("/\r\n|\r|\n/", "\r\n", $value) ?? $value;
}

function encode_mail_header(string $value): string
{
    if (preg_match('/[^\x20-\x7E]/', $value)) {
        return '=?UTF-8?B?' . base64_encode($value) . '?=';
    }
    return $value;
}

/**
 * URL of the token-protected local mailbox viewer.
 */
function local_mailbox_url(bool $latest = false, string $to = ''): string
{
    $token = (string) config('mailbox.token', '');
    $url = APP_BASE_URL . '/mailbox.php?token=' . urlencode($token);

    if ($to !== '') {
        $url .= '&to=' . urlencode($to);
    }

    if ($latest) {
        $url .= '&view=latest';
    }

    return $url;
}

/**
 * Helper for scripts/mailbox.php.
 *
 * @return array<int, array{file:string, path:string, modified:int, to:string, subject:string}>
 */
function list_local_mail(int $limit = 20): array
{
    $directory = (string) config('paths.mail', '');
    if (!is_dir($directory)) {
        return [];
    }

    $files = glob($directory . DIRECTORY_SEPARATOR . '*.eml') ?: [];
    usort($files, static fn (string $a, string $b): int => filemtime($b) <=> filemtime($a));

    $out = [];
    foreach (array_slice($files, 0, $limit) as $path) {
        $raw = (string) @file_get_contents($path);
        $to = '';
        $subject = '';

        if (preg_match('/^To:\s*<([^>]+)>/mi', $raw, $m)) {
            $to = $m[1];
        }
        if (preg_match('/^Subject:\s*(.+)$/mi', $raw, $m)) {
            $subject = trim($m[1]);
            if (preg_match('/^=\?UTF-8\?B\?(.+)\?=$/i', $subject, $sm)) {
                $subject = (string) base64_decode($sm[1], true);
            }
        }

        $out[] = [
            'file'     => basename($path),
            'path'     => $path,
            'modified' => (int) filemtime($path),
            'to'       => $to,
            'subject'  => $subject,
        ];
    }

    return $out;
}
