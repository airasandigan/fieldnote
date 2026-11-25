<?php
declare(strict_types=1);

/**
 * Fieldnote installer.
 *
 * Usage:  php scripts/install.php
 *
 * This DROPS and recreates every Fieldnote table, then inserts demo accounts,
 * notes and attack-log examples. Run it only on a local/demo database.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit('Page Not Found');
}

require_once dirname(__DIR__) . '/php/bootstrap.php';

$dbConfig = [
    'host' => (string) config('db.host', '127.0.0.1'),
    'port' => (string) config('db.port', '3306'),
    'name' => (string) config('db.name', 'notefield'),
    'user' => (string) config('db.user', 'root'),
    'pass' => (string) config('db.pass', ''),
];

if (!preg_match('/^[A-Za-z0-9_]+$/', $dbConfig['name'])) {
    fwrite(STDERR, "Unsafe database name in configuration.\n");
    exit(1);
}

try {
    $server = new PDO(
        "mysql:host={$dbConfig['host']};port={$dbConfig['port']};charset=utf8mb4",
        $dbConfig['user'],
        $dbConfig['pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $server->exec(
        "CREATE DATABASE IF NOT EXISTS `{$dbConfig['name']}`
         CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
    );
} catch (PDOException $exception) {
    fwrite(STDERR, "Could not connect/create the database: " . $exception->getMessage() . "\n");
    exit(1);
}

$pdo = db();

echo "Fieldnote installer\n";
echo "Database: {$dbConfig['name']}\n\n";

// ---------------------------------------------------------------------------
// Recreate schema
// ---------------------------------------------------------------------------

$pdo->exec('DROP TRIGGER IF EXISTS activity_log_no_update');
$pdo->exec('DROP TRIGGER IF EXISTS activity_log_no_delete');
$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

foreach ([
    'notes',
    'security_answers',
    'password_history',
    'otps',
    'activity_log',
    'security_flags',
    'ip_blocks',
    'users',
] as $table) {
    $pdo->exec("DROP TABLE IF EXISTS `{$table}`");
}

$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

$schema = [
    "CREATE TABLE users (
        user_id          INT UNSIGNED     NOT NULL AUTO_INCREMENT PRIMARY KEY,
        first_name       VARCHAR(50)      NOT NULL DEFAULT '',
        last_name        VARCHAR(50)      NOT NULL DEFAULT '',
        birthdate        DATE             NULL,
        age              TINYINT UNSIGNED NOT NULL DEFAULT 0,
        email            VARCHAR(100)     NOT NULL,
        username         VARCHAR(20)      NOT NULL,
        password_hash    VARCHAR(255)     NOT NULL,
        consent_at       DATETIME         NOT NULL,
        is_verified      TINYINT(1)       NOT NULL DEFAULT 0,
        verified_at      DATETIME         NULL,
        failed_attempts  INT UNSIGNED     NOT NULL DEFAULT 0,
        locked_until     DATETIME         NULL,
        alert_tier       TINYINT UNSIGNED NOT NULL DEFAULT 0,
        created_at       TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at       TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_users_email (email),
        UNIQUE KEY uq_users_username (username),
        KEY idx_users_locked (locked_until)
    ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci",

    "CREATE TABLE security_answers (
        id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        user_id       INT UNSIGNED    NOT NULL,
        question_code CHAR(2)         NOT NULL,
        question_text VARCHAR(150)    NOT NULL,
        answer_hash   VARCHAR(255)    NOT NULL,
        created_at    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_answer (user_id, question_code),
        CONSTRAINT fk_answers_user FOREIGN KEY (user_id)
            REFERENCES users(user_id) ON DELETE CASCADE
    ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci",

    "CREATE TABLE password_history (
        id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        user_id       INT UNSIGNED    NOT NULL,
        password_hash VARCHAR(255)    NOT NULL,
        created_at    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_history_user (user_id),
        CONSTRAINT fk_history_user FOREIGN KEY (user_id)
            REFERENCES users(user_id) ON DELETE CASCADE
    ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci",

    "CREATE TABLE otps (
        id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        user_id     INT UNSIGNED    NOT NULL,
        purpose     ENUM('register','login','reset') NOT NULL,
        code_hash   VARCHAR(255)    NOT NULL,
        expires_at  DATETIME        NOT NULL,
        attempts    TINYINT UNSIGNED NOT NULL DEFAULT 0,
        consumed_at DATETIME        NULL,
        ip_address  VARCHAR(45)     NOT NULL,
        created_at  TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_otp_lookup (user_id, purpose, created_at),
        CONSTRAINT fk_otp_user FOREIGN KEY (user_id)
            REFERENCES users(user_id) ON DELETE CASCADE
    ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci",

    "CREATE TABLE activity_log (
        id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        event_type     VARCHAR(40)     NOT NULL,
        username_typed VARCHAR(100)    NULL,
        user_id        INT UNSIGNED    NULL,
        ip_address     VARCHAR(45)     NOT NULL,
        user_agent     VARCHAR(255)    NOT NULL,
        details        TEXT            NULL,
        created_at     TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_log_event (event_type),
        KEY idx_log_created (created_at),
        KEY idx_log_ip (ip_address),
        KEY idx_log_user (username_typed)
    ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci",

    "CREATE TABLE security_flags (
        id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        flag_date  DATE            NOT NULL,
        pattern    VARCHAR(50)     NOT NULL,
        target     VARCHAR(100)    NOT NULL,
        severity   ENUM('LOW','MEDIUM','HIGH') NOT NULL,
        details    TEXT            NULL,
        created_at TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_flag_day (flag_date, pattern, target),
        KEY idx_flag_created (created_at)
    ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci",

    "CREATE TABLE ip_blocks (
        ip_address    VARCHAR(45) NOT NULL PRIMARY KEY,
        failure_count INT UNSIGNED NOT NULL DEFAULT 0,
        blocked_until DATETIME    NOT NULL,
        created_at    TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at    TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        KEY idx_block_until (blocked_until)
    ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci",

    "CREATE TABLE notes (
        id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        user_id    INT UNSIGNED    NOT NULL,
        title      VARCHAR(150)    NOT NULL DEFAULT '',
        body       MEDIUMTEXT      NOT NULL,
        tag        VARCHAR(30)     NOT NULL DEFAULT 'General',
        is_pinned  TINYINT(1)      NOT NULL DEFAULT 0,
        created_at TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        KEY idx_notes_user (user_id),
        CONSTRAINT fk_notes_user FOREIGN KEY (user_id)
            REFERENCES users(user_id) ON DELETE CASCADE
    ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci",
];

foreach ($schema as $statement) {
    $pdo->exec($statement);
}

// The log is append-only at the database level too.
$pdo->exec(
    "CREATE TRIGGER activity_log_no_update
     BEFORE UPDATE ON activity_log
     FOR EACH ROW
     SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'activity_log is append-only'"
);
$pdo->exec(
    "CREATE TRIGGER activity_log_no_delete
     BEFORE DELETE ON activity_log
     FOR EACH ROW
     SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'activity_log is append-only'"
);

echo "Schema created.\n";

// ---------------------------------------------------------------------------
// Demo accounts
// ---------------------------------------------------------------------------

function install_user(
    PDO $pdo,
    string $firstName,
    string $lastName,
    string $birthdate,
    string $email,
    string $username,
    string $password,
    int $failed = 0,
    ?string $lockedUntil = null,
    int $alertTier = 0
): int {
    $age = (new DateTimeImmutable($birthdate))->diff(new DateTimeImmutable('today'))->y;

    $stmt = $pdo->prepare(
        'INSERT INTO users
            (first_name, last_name, birthdate, age, email, username, password_hash,
             consent_at, is_verified, verified_at, failed_attempts, locked_until, alert_tier)
         VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), 1, NOW(), ?, ?, ?)'
    );

    $stmt->execute([
        $firstName,
        $lastName,
        $birthdate,
        $age,
        $email,
        $username,
        password_hash($password, PASSWORD_DEFAULT),
        $failed,
        $lockedUntil,
        $alertTier,
    ]);

    $userId = (int) $pdo->lastInsertId();

    $answerStmt = $pdo->prepare(
        'INSERT INTO security_answers (user_id, question_code, question_text, answer_hash)
         VALUES (?, ?, ?, ?)'
    );

    // Demo accounts use Q8, Q3 and Q5; real accounts choose their own three.
    $bank = question_bank();
    $demoAnswers = ['Q8' => 'bantay', 'Q3' => 'carlos', 'Q5' => 'sampaguita'];
    foreach ($demoAnswers as $code => $answer) {
        $answerStmt->execute([
            $userId,
            $code,
            $bank[$code],
            password_hash($answer, PASSWORD_DEFAULT),
        ]);
    }

    $history = $pdo->prepare('INSERT INTO password_history (user_id, password_hash) VALUES (?, ?)');
    $history->execute([$userId, password_hash($password, PASSWORD_DEFAULT)]);

    return $userId;
}

$lockedUntil = date('Y-m-d H:i:s', time() + (30 * 60));

$juanId = install_user($pdo, 'Juan', 'Dela Cruz', '1990-05-14', 'juan.delacruz@example.com', 'jdelacruz', 'Fieldnote#2026');
$mariaId = install_user($pdo, 'Maria', 'Reyes', '1995-08-20', 'maria.reyes@example.com', 'mreyes01', 'Patient#2026', 3, $lockedUntil, 1);

echo "Demo accounts created.\n";

// Demo notes. The body is encrypted at rest, just like a real journal entry.
$notes = [
    [$juanId, 'A slow morning', "Woke up early, made coffee, and wrote for twenty quiet minutes before the rest of the house woke up.", 'General', 1],
    [$juanId, 'Something I noticed', "The rain started just after lunch. I sat by the window and listened to it instead of scrolling my phone.", 'Reflection', 0],
    [$juanId, 'Tomorrow’s plan', "Finish the reading, walk around the block, and call home before dinner.", 'Daily', 0],
    [$mariaId, 'Three good things', "A warm breakfast, a message from an old friend, and a sky full of stars on the walk home.", 'Gratitude', 1],
    [$mariaId, 'A quiet evening', "Read two chapters and went to bed early. Nothing remarkable, and that was enough.", 'Daily', 0],
];

$noteStmt = $pdo->prepare(
    'INSERT INTO notes (user_id, title, body, tag, is_pinned, created_at, updated_at)
     VALUES (?, ?, ?, ?, ?, DATE_SUB(NOW(), INTERVAL ? MINUTE), DATE_SUB(NOW(), INTERVAL ? MINUTE))'
);

foreach ($notes as $index => $note) {
    $minutes = ($index + 1) * 47;
    $noteStmt->execute([
        $note[0],
        $note[1],
        encrypt_sensitive($note[2]),
        $note[3],
        $note[4],
        $minutes,
        $minutes,
    ]);
}

// Today's locked account / blocked IP for dashboard demonstration.
$stmt = $pdo->prepare(
    'INSERT INTO ip_blocks (ip_address, failure_count, blocked_until, created_at, updated_at)
     VALUES (?, ?, ?, NOW(), NOW())
     ON DUPLICATE KEY UPDATE failure_count = VALUES(failure_count), blocked_until = VALUES(blocked_until)'
);
$stmt->execute(['192.168.1.45', (int) seed_param('ip_block_threshold') + 1, $lockedUntil]);

// ---------------------------------------------------------------------------
// Attack-log examples (let monitor.php detect all four patterns)
// ---------------------------------------------------------------------------

$now = new DateTimeImmutable('now');

$at = static fn (string $modify): string => $now->modify($modify)->format('Y-m-d H:i:s');

$seedEvent = static function (
    string $event,
    ?string $username,
    int|string|null $userId,
    string $ip,
    string $details,
    string $createdAt,
    string $agent = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Demo Seed'
) use ($pdo): void {
    $stmt = $pdo->prepare(
        'INSERT INTO activity_log
            (event_type, username_typed, user_id, ip_address, user_agent, details, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $event,
        $username,
        $userId === null || $userId === '' ? null : (int) $userId,
        $ip,
        $agent,
        $details,
        $createdAt,
    ]);
};

// Pattern 1: one IP over the fixed threshold, across four usernames.
$names = ['alpha', 'bravo', 'charlie', 'jdelacruz'];
for ($i = 0; $i < (int) seed_param('ip_block_threshold') + 1; $i++) {
    $seedEvent(
        'LOGIN_FAILED',
        $names[$i % count($names)],
        $i % count($names) === 3 ? $juanId : null,
        '192.168.1.45',
        'Invalid username or password.',
        $at('-' . (120 - $i) . ' minutes')
    );
}

// Pattern 2: one account attacked from three different IPs.
foreach (['10.0.0.11', '10.0.0.12', '10.0.0.13'] as $index => $ip) {
    $seedEvent(
        'LOGIN_FAILED',
        'jdelacruz',
        $juanId,
        $ip,
        'Invalid username or password.',
        $at('-' . (180 - $index * 5) . ' minutes')
    );
}

// Pattern 3: five wrong OTPs for one account inside ten minutes.
for ($i = 0; $i < 5; $i++) {
    $seedEvent(
        'OTP_FAILED',
        'mreyes01',
        $mariaId,
        '172.16.5.9',
        'Login OTP failed: incorrect code.',
        $at('-' . (40 - $i) . ' minutes')
    );
}

// Pattern 4: an off-hours successful log-in (00:00–05:00 PHT).
$offHours = $now->format('G') < 5
    ? $now->modify('-1 day')->setTime(2, 15)
    : $now->setTime(2, 15);
$seedEvent(
    'LOGIN_SUCCESS',
    'jdelacruz',
    $juanId,
    '203.0.113.10',
    'Password and OTP both correct.',
    $offHours->format('Y-m-d H:i:s')
);

// Today's dashboard summary data.
$seedEvent('REGISTERED', 'jdelacruz', $juanId, '203.0.113.10', 'New account saved; awaiting verification.', $at('-35 minutes'));
$seedEvent('ACCOUNT_VERIFIED', 'jdelacruz', $juanId, '203.0.113.10', 'Registration OTP accepted.', $at('-34 minutes'));
$seedEvent('LOGIN_SUCCESS', 'jdelacruz', $juanId, '203.0.113.10', 'Password and OTP both correct; session created.', $at('-10 minutes'));
$seedEvent('LOGIN_FAILED', 'jdelacruz', $juanId, '198.51.100.7', 'Invalid username or password.', $at('-20 minutes'));
$seedEvent('LOCKOUT_TIER_1', 'jdelacruz', $juanId, '198.51.100.7', '3 consecutive failures; account locked for ' . seed_param('lockout_tier_1') . ' seconds.', $at('-19 minutes'));
$seedEvent('ALERT_EMAIL_SENT', 'jdelacruz', $juanId, '198.51.100.7', 'Lockout tier 1 alert emailed to the account owner.', $at('-19 minutes'));
$seedEvent('OTP_SENT', 'jdelacruz', $juanId, '203.0.113.10', 'Your log-in code sent; expires in ' . seed_param('otp_expiry_minutes') . ' minutes.', $at('-16 minutes'));
$seedEvent('OTP_FAILED', 'mreyes01', $mariaId, '172.16.5.9', 'Login OTP failed: incorrect code.', $at('-15 minutes'));
$seedEvent('RESET_REQUESTED', 'jdelacruz', $juanId, '203.0.113.10', 'Forgot Password started.', $at('-12 minutes'));
$seedEvent('PASSWORD_CHANGED', 'jdelacruz', $juanId, '203.0.113.10', 'Password reset completed.', $at('-11 minutes'));
$seedEvent('CAPTCHA_FAILED', 'unknown_user', null, '198.51.100.7', 'Incorrect CAPTCHA answer.', $at('-9 minutes'));
$seedEvent('CSRF_REJECTED', 'unknown_user', null, '198.51.100.7', 'CSRF token missing or invalid.', $at('-8 minutes'));
$seedEvent('LOGIN_FAILED', '<script>alert(1)</script>', null, '198.51.100.66', 'Invalid username or password. The dashboard must escape this value.', $at('-6 minutes'));
$seedEvent('LOGIN_FAILED', "' OR '1'='1", null, '198.51.100.66', 'Invalid username or password. Prepared statements prevented SQL injection.', $at('-5 minutes'));
$seedEvent('IP_BLOCKED', null, null, '192.168.1.45', 'IP crossed the fixed threshold and was blocked for 10 minutes.', $at('-7 minutes'));
$seedEvent('HONEYPOT_TRIGGERED', 'bot_test', null, '198.51.100.7', 'Hidden registration field was filled.', $at('-2 minutes'));

echo "Demo activity log created.\n\n";

echo "Installation complete.\n\n";
echo "Test accounts (all accounts still require the email OTP):\n";
echo "  User 1: jdelacruz / Fieldnote#2026 / juan.delacruz@example.com\n";
echo "  User 2: mreyes01  / Patient#2026   / maria.reyes@example.com (currently locked)\n\n";
echo "Demo security answers: bantay (A), carlos (B), sampaguita (C)\n\n";
echo "Local email driver writes .eml files to:\n  " . config('paths.mail') . "\n";
echo "Read them with: php scripts/mailbox.php\n\n";
echo "Run the monitoring script with: php scripts/monitor.php\n";
