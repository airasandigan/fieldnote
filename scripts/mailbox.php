<?php
declare(strict_types=1);

/**
 * Local mailbox reader for the file mail driver.
 *
 * Usage:
 *   php scripts/mailbox.php
 *   php scripts/mailbox.php --show=latest
 *   php scripts/mailbox.php --show=20261116-120000-abcd1234.eml
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo "Page Not Found";
    exit;
}

require_once dirname(__DIR__) . '/php/bootstrap.php';

$arguments = array_slice($argv, 1);
$show = null;
$limit = 15;

foreach ($arguments as $argument) {
    if (str_starts_with($argument, '--show=')) {
        $show = substr($argument, 7);
    } elseif ($argument === '--latest') {
        $show = 'latest';
    } elseif (str_starts_with($argument, '--limit=')) {
        $limit = max(1, min(100, (int) substr($argument, 8)));
    }
}

$messages = list_local_mail($limit);

if ($show !== null) {
    $path = null;

    if ($show === 'latest') {
        $path = $messages[0]['path'] ?? null;
    } else {
        $candidate = (string) config('paths.mail') . DIRECTORY_SEPARATOR . basename($show);
        $path = is_file($candidate) ? $candidate : null;
    }

    if ($path === null) {
        fwrite(STDERR, "No matching email found.\n");
        exit(1);
    }

    $raw = (string) file_get_contents($path);
    $parts = preg_split("/\r\n\r\n/", $raw, 2);

    echo "FILE: " . basename($path) . "\n";
    echo str_repeat("-", 70) . "\n";
    echo $parts[1] ?? $raw;
    echo "\n";
    exit(0);
}

echo "Fieldnote local mailbox\n";
echo "Folder: " . config('paths.mail') . "\n";
echo str_repeat("-", 70) . "\n";

if ($messages === []) {
    echo "No messages yet.\n";
    exit(0);
}

foreach ($messages as $index => $message) {
    echo sprintf(
        "%2d. %s  %-28s  %s\n",
        $index + 1,
        date('Y-m-d H:i', $message['modified']),
        $message['to'],
        $message['subject']
    );
}

echo "\nRead the latest message with:\n";
echo "  php scripts/mailbox.php --show=latest\n";
