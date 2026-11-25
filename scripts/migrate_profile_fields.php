<?php
declare(strict_types=1);

/**
 * Add the personal-detail columns to an existing Fieldnote database without
 * deleting accounts, notes or logs.
 *
 * Usage: php scripts/migrate_profile_fields.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Page Not Found';
    exit;
}

require_once dirname(__DIR__) . '/php/bootstrap.php';

$pdo = db();

function has_column(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) AS total
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
    );
    $stmt->execute([$table, $column]);
    return (int) ($stmt->fetch()['total'] ?? 0) > 0;
}

$columns = [
    'first_name' => "ALTER TABLE users ADD COLUMN first_name VARCHAR(50) NOT NULL DEFAULT '' AFTER user_id",
    'last_name'  => "ALTER TABLE users ADD COLUMN last_name VARCHAR(50) NOT NULL DEFAULT '' AFTER first_name",
    'birthdate'  => "ALTER TABLE users ADD COLUMN birthdate DATE NULL AFTER last_name",
    'age'        => "ALTER TABLE users ADD COLUMN age TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER birthdate",
];

foreach ($columns as $name => $sql) {
    if (!has_column($pdo, 'users', $name)) {
        $pdo->exec($sql);
        echo "Added column: {$name}\n";
    } else {
        echo "Already present: {$name}\n";
    }
}

$demoUsers = [
    'jdelacruz' => ['Juan', 'Dela Cruz', '1990-05-14'],
    'mreyes01'  => ['Maria', 'Reyes', '1995-08-20'],
];

$update = $pdo->prepare(
    'UPDATE users SET first_name = ?, last_name = ?, birthdate = ?, age = ?
     WHERE username = ? AND first_name = ""'
);

foreach ($demoUsers as $username => [$firstName, $lastName, $birthdate]) {
    $age = (new DateTimeImmutable($birthdate))->diff(new DateTimeImmutable('today'))->y;
    $update->execute([$firstName, $lastName, $birthdate, $age, $username]);
    echo "Updated demo profile: {$username}\n";
}

echo "\nMigration complete. Existing accounts and notes were preserved.\n";
