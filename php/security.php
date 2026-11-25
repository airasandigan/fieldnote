<?php
declare(strict_types=1);

// ---------------------------------------------------------------------------
// CSRF protection
// ---------------------------------------------------------------------------

function csrf_token(): string
{
    if (empty($_SESSION['_csrf']) || !is_string($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function rotate_csrf(): string
{
    $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(?string $usernameTyped = null, bool $json = false): void
{
    $sent = post('csrf_token');
    if ($sent === '' && isset($_SERVER['HTTP_X_CSRF_TOKEN'])) {
        $sent = (string) $_SERVER['HTTP_X_CSRF_TOKEN'];
    }

    $expected = $_SESSION['_csrf'] ?? '';

    if (!is_string($expected) || $expected === '' || !hash_equals($expected, $sent)) {
        log_event('CSRF_REJECTED', $usernameTyped, null, 'CSRF token missing or invalid.');

        if ($json) {
            json_response(['success' => false, 'message' => 'Session expired. Please refresh the page.'], 403);
        }

        http_response_code(403);
        render_error_page(
            'Session expired',
            'The security token for this form is missing or invalid. Refresh the page and try again.',
            403
        );
    }
}

// ---------------------------------------------------------------------------
// Sessions and authorization
// ---------------------------------------------------------------------------

function find_user_by_id(int $userId): ?array
{
    $stmt = db()->prepare('SELECT * FROM users WHERE user_id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function find_user_by_username(string $username): ?array
{
    $stmt = db()->prepare('SELECT * FROM users WHERE username = ? LIMIT 1');
    $stmt->execute([$username]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function find_user_by_email(string $email): ?array
{
    $stmt = db()->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([strtolower($email)]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function current_user(): ?array
{
    static $cachedId = null;
    static $cachedUser = null;

    if (empty($_SESSION['user_id'])) {
        return null;
    }

    $id = (int) $_SESSION['user_id'];
    if ($cachedId === $id) {
        return $cachedUser;
    }

    $cachedId = $id;
    $cachedUser = find_user_by_id($id);
    return $cachedUser;
}

function is_logged_in(): bool
{
    return !empty($_SESSION['user_id']);
}

function session_remaining_seconds(): int
{
    $timeout = (int) seed_param('idle_timeout_seconds');
    $last = (int) ($_SESSION['last_activity'] ?? time());
    return max(0, $timeout - (time() - $last));
}

function destroy_session(): void
{
    $_SESSION = [];

    if (PHP_SAPI !== 'cli' && ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 42000,
            'path'     => $params['path'] ?? '/',
            'domain'   => $params['domain'] ?? '',
            'secure'   => (bool) ($params['secure'] ?? false),
            'httponly' => (bool) ($params['httponly'] ?? true),
            'samesite' => $params['samesite'] ?? 'Lax',
        ]);
    }

    if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

function require_login(bool $json = false, bool $touch = true): void
{
    if (PHP_SAPI === 'cli') {
        return;
    }

    if (empty($_SESSION['user_id'])) {
        if ($json) {
            json_response(['success' => false, 'message' => 'Please log in again.'], 401);
        }
        redirect('login.php');
    }

    if (session_remaining_seconds() <= 0) {
        destroy_session();
        if ($json) {
            json_response(['success' => false, 'message' => 'Your session expired.', 'timeout' => true], 401);
        }
        redirect('login.php?timeout=1');
    }

    if (current_user() === null) {
        destroy_session();
        if ($json) {
            json_response(['success' => false, 'message' => 'Please log in again.'], 401);
        }
        redirect('login.php');
    }

    if ($touch) {
        $_SESSION['last_activity'] = time();
    }
}

function login_user(array $user): void
{
    session_regenerate_id(true);

    $fullName = trim((string) ($user['first_name'] ?? '') . ' ' . (string) ($user['last_name'] ?? ''));

    $_SESSION['user_id']      = (int) $user['user_id'];
    $_SESSION['display_name'] = $fullName !== '' ? $fullName : (string) $user['username'];
    $_SESSION['email']        = (string) $user['email'];
    $_SESSION['last_activity'] = time();

    rotate_csrf();

    unset(
        $_SESSION['_pending_login_id'],
        $_SESSION['_pending_login_username'],
        $_SESSION['_pending_login_email'],
        $_SESSION['_login_failures_ui']
    );
}

function clear_login_ui_state(): void
{
    unset(
        $_SESSION['_login_failures_ui'],
        $_SESSION['_login_lockout_until'],
        $_SESSION['_login_lockout_username']
    );
}

// ---------------------------------------------------------------------------
// Password strength
// ---------------------------------------------------------------------------

/**
 * @return array{level:string, score:int, categories:int, length:int, label:string}
 */
function password_strength(string $password): array
{
    $length = mb_strlen($password);
    $categories = 0;

    if (preg_match('/[a-z]/', $password)) {
        $categories++;
    }
    if (preg_match('/[A-Z]/', $password)) {
        $categories++;
    }
    if (preg_match('/[0-9]/', $password)) {
        $categories++;
    }
    if (preg_match('/[^A-Za-z0-9]/', $password)) {
        $categories++;
    }

    $min = (int) seed_param('min_password');
    $hasSpecial = preg_match('/[^A-Za-z0-9]/', $password) === 1;
    $level = 'weak';

    if ($hasSpecial && $length >= 14 && $categories === 4) {
        $level = 'strong';
    } elseif (
        $hasSpecial &&
        (
            ($length >= $min && $categories >= 3) ||
            ($length >= 16 && $categories >= 2)
        )
    ) {
        $level = 'medium';
    }

    $score = 1;
    if ($level === 'medium') {
        $score = 2;
    } elseif ($level === 'strong') {
        $score = 3;
    }

    return [
        'level'      => $level,
        'score'      => $score,
        'categories'  => $categories,
        'length'      => $length,
        'has_special' => $hasSpecial,
        'label'       => ucfirst($level),
    ];
}

// ---------------------------------------------------------------------------
// AES-256-GCM encryption for the sensitive system field
// ---------------------------------------------------------------------------

function encryption_key(): string
{
    static $key = null;

    if ($key !== null) {
        return $key;
    }

    $encoded = (string) config('encryption_key', '');
    $decoded = base64_decode($encoded, true);

    if ($decoded === false || strlen($decoded) !== 32) {
        throw new RuntimeException('The encryption key must be the base64 encoding of exactly 32 bytes.');
    }

    $key = $decoded;
    return $key;
}

function encrypt_sensitive(string $plainText): string
{
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt(
        $plainText,
        'aes-256-gcm',
        encryption_key(),
        OPENSSL_RAW_DATA,
        $iv,
        $tag,
        '',
        16
    );

    if ($cipher === false || $tag === '') {
        throw new RuntimeException('Encryption failed.');
    }

    return 'v1:' . base64_encode($iv . $tag . $cipher);
}

function decrypt_sensitive(string $stored): string
{
    if (!str_starts_with($stored, 'v1:')) {
        return '';
    }

    $raw = base64_decode(substr($stored, 3), true);
    if ($raw === false || strlen($raw) < 29) {
        return '';
    }

    $iv = substr($raw, 0, 12);
    $tag = substr($raw, 12, 16);
    $cipher = substr($raw, 28);

    $plain = openssl_decrypt(
        $cipher,
        'aes-256-gcm',
        encryption_key(),
        OPENSSL_RAW_DATA,
        $iv,
        $tag
    );

    if ($plain === false) {
        error_log('A sensitive field could not be decrypted.');
        return '';
    }

    return $plain;
}

// ---------------------------------------------------------------------------
// IP block
// ---------------------------------------------------------------------------

function ip_block_remaining(string $ip): int
{
    $stmt = db()->prepare(
        'SELECT UNIX_TIMESTAMP(blocked_until) - UNIX_TIMESTAMP() AS remaining
         FROM ip_blocks WHERE ip_address = ? LIMIT 1'
    );
    $stmt->execute([$ip]);
    $row = $stmt->fetch();

    if (!$row) {
        return 0;
    }

    return max(0, (int) $row['remaining']);
}

function register_ip_failure(string $ip): bool
{
    $threshold = (int) seed_param('ip_block_threshold');
    $windowMinutes = 10;

    $stmt = db()->prepare(
        "SELECT COUNT(*) AS failures
         FROM activity_log
         WHERE ip_address = ?
           AND event_type = 'LOGIN_FAILED'
           AND created_at >= DATE_SUB(NOW(), INTERVAL {$windowMinutes} MINUTE)"
    );
    $stmt->execute([$ip]);
    $failures = (int) ($stmt->fetch()['failures'] ?? 0);

    if ($failures < $threshold) {
        return false;
    }

    $existing = ip_block_remaining($ip);
    if ($existing > 0) {
        return false;
    }

    $minutes = (int) seed_param('ip_block_minutes');
    $stmt = db()->prepare(
        'INSERT INTO ip_blocks (ip_address, failure_count, blocked_until, created_at, updated_at)
         VALUES (?, ?, DATE_ADD(NOW(), INTERVAL ? MINUTE), NOW(), NOW())
         ON DUPLICATE KEY UPDATE
            failure_count = VALUES(failure_count),
            blocked_until = VALUES(blocked_until),
            updated_at = NOW()'
    );
    $stmt->execute([$ip, $failures, $minutes]);

    log_event(
        'IP_BLOCKED',
        null,
        null,
        sprintf('%s failures from this IP in %d minutes; blocked for %d minutes.', $failures, $windowMinutes, $minutes)
    );

    return true;
}

// ---------------------------------------------------------------------------
// Image CAPTCHA (PHP GD)
// ---------------------------------------------------------------------------

function captcha_generate_code(): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $max = strlen($alphabet) - 1;
    $code = '';

    for ($i = 0; $i < 6; $i++) {
        $code .= $alphabet[random_int(0, $max)];
    }

    $_SESSION['_captcha'] = [
        'answer' => strtolower($code),
        'at'     => time(),
    ];

    return $code;
}

function captcha_answer_exists(): bool
{
    return !empty($_SESSION['_captcha']['answer']);
}

/**
 * Consumes the CAPTCHA no matter what, so the same answer cannot be replayed.
 */
function captcha_validate(string $input, ?string $usernameTyped = null): bool
{
    $stored = $_SESSION['_captcha'] ?? null;
    unset($_SESSION['_captcha']);

    if (!is_array($stored) || empty($stored['answer']) || (time() - (int) ($stored['at'] ?? 0)) > 600) {
        log_event('CAPTCHA_FAILED', $usernameTyped, null, 'CAPTCHA missing or expired.');
        return false;
    }

    $valid = hash_equals((string) $stored['answer'], strtolower(trim($input)));

    if (!$valid) {
        log_event('CAPTCHA_FAILED', $usernameTyped, null, 'Incorrect CAPTCHA answer.');
    }

    return $valid;
}

function render_captcha_image(): void
{
    $code = captcha_generate_code();
    $width = 230;
    $height = 76;

    $image = imagecreatetruecolor($width, $height);
    $paper = imagecolorallocate($image, 246, 241, 231);
    imagefilledrectangle($image, 0, 0, $width, $height, $paper);

    // Noise dots
    for ($i = 0; $i < 150; $i++) {
        $color = imagecolorallocate(
            $image,
            random_int(150, 215),
            random_int(150, 205),
            random_int(140, 195)
        );
        imagesetpixel($image, random_int(0, $width - 1), random_int(0, $height - 1), $color);
    }

    // Noise lines
    for ($i = 0; $i < 7; $i++) {
        $color = imagecolorallocate(
            $image,
            random_int(90, 170),
            random_int(100, 170),
            random_int(90, 160)
        );
        imageline(
            $image,
            random_int(0, $width),
            random_int(0, $height),
            random_int(0, $width),
            random_int(0, $height),
            $color
        );
    }

    // Characters
    $x = 15;
    for ($i = 0; $i < strlen($code); $i++) {
        $color = imagecolorallocate(
            $image,
            random_int(25, 70),
            random_int(45, 90),
            random_int(40, 80)
        );

        $y = random_int(14, 34);
        imagestring($image, 5, $x, $y, $code[$i], $color);
        $x += random_int(30, 35);
    }

    // A light strike-through line adds distortion without hiding the text.
    $lineColor = imagecolorallocate($image, 120, 145, 130);
    imageline($image, 8, random_int(28, 50), $width - 8, random_int(28, 50), $lineColor);

    header('Content-Type: image/png');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    imagepng($image);
    imagedestroy($image);
}
