<?php
declare(strict_types=1);

/**
 * SMTP test sender.
 *
 * Usage: php scripts/test_mail.php you@gmail.com
 *
 * This does NOT fall back to the local .eml mailbox. It reports whether the
 * configured SMTP server actually accepted the message.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Page Not Found';
    exit;
}

require_once dirname(__DIR__) . '/php/bootstrap.php';

$to = $argv[1] ?? (string) config('mail.from_email', '');

if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Usage: php scripts/test_mail.php you@gmail.com\n");
    exit(1);
}

$driver = (string) config('mail.driver', 'file');

echo "Fieldnote SMTP test\n";
echo "Driver : {$driver}\n";
echo "Host   : " . config('mail.smtp.host', '') . "\n";
echo "Port   : " . config('mail.smtp.port', '') . "\n";
echo "User   : " . config('mail.smtp.username', '') . "\n";
echo "To     : {$to}\n\n";

if ($driver !== 'smtp') {
    fwrite(STDERR, "mail.driver is '{$driver}', not 'smtp'. Update the private config first.\n");
    exit(1);
}

$text = "This is a Fieldnote SMTP test.\n\nIf you can read this in Gmail, real OTP delivery is working.";
$html = '<p>This is a <strong>Fieldnote SMTP test</strong>.</p><p>If you can read this in Gmail, real OTP delivery is working.</p>';

$ok = send_email_with_phpmailer('smtp', $to, 'Fieldnote SMTP test', $text, $html);

if ($ok) {
    echo "SUCCESS: the SMTP server accepted the message.\n";
    echo "Check the Gmail inbox and spam folder.\n";
    exit(0);
}

fwrite(STDERR, "FAILED: the SMTP server rejected the message.\n");
fwrite(STDERR, "Check the error log: " . config('paths.logs') . DIRECTORY_SEPARATOR . "php-error.log\n");
exit(1);
