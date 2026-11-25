<?php
declare(strict_types=1);

/**
 * PDO connection. Every query in this project uses a prepared statement.
 */
function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        (string) config('db.host', '127.0.0.1'),
        (string) config('db.port', '3306'),
        (string) config('db.name', 'notefield')
    );

    try {
        $pdo = new PDO(
            $dsn,
            (string) config('db.user', 'root'),
            (string) config('db.pass', ''),
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::ATTR_STRINGIFY_FETCHES  => false,
            ]
        );

        // Store and read all DATETIME values in Philippine time.
        $pdo->exec("SET time_zone = '+08:00'");
    } catch (PDOException $exception) {
        error_log('Database connection failed: ' . $exception->getMessage());
        throw new RuntimeException('Database connection failed.');
    }

    return $pdo;
}
