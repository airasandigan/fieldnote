<?php
declare(strict_types=1);

/**
 * Fieldnote bootstrap.
 * Loads the private configuration from outside the web root, starts a hardened
 * session, installs error handling and loads every shared helper.
 */

define('APP_ROOT', dirname(__DIR__));

$configCandidates = [];

$envConfig = getenv('FIELDNOTE_CONFIG');
if (is_string($envConfig) && $envConfig !== '') {
    $configCandidates[] = $envConfig;
}

// C:\xampp\fieldnote-config\config.php (outside C:\xampp\htdocs)
$configCandidates[] = dirname(APP_ROOT, 2) . DIRECTORY_SEPARATOR . 'fieldnote-config' . DIRECTORY_SEPARATOR . 'config.php';

// Fallback for a portable copy. Keep this file blocked by .htaccess and .gitignore.
$configCandidates[] = APP_ROOT . DIRECTORY_SEPARATOR . 'config.php';

$config = null;
$configFile = null;

foreach ($configCandidates as $candidate) {
    if (is_file($candidate)) {
        $loaded = require $candidate;
        if (is_array($loaded)) {
            $config = $loaded;
            $configFile = $candidate;
            break;
        }
    }
}

if (!is_array($config)) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    echo "Fieldnote is not configured.\n\n";
    echo "Create C:\\xampp\\fieldnote-config\\config.php from config.sample.php,\n";
    echo "or set the FIELDNOTE_CONFIG environment variable.\n";
    exit;
}

$GLOBALS['fieldnote_config'] = $config;
$GLOBALS['fieldnote_config_file'] = $configFile;

define('APP_NAME', (string) ($config['app']['name'] ?? 'Fieldnote'));
define('PROSPECT_NAME', (string) ($config['app']['prospect_name'] ?? APP_NAME));
define('APP_BASE_URL', rtrim((string) ($config['app']['base_url'] ?? ''), '/'));
define('APP_ENV', (string) ($config['app']['env'] ?? 'production'));
define('APP_VERSION', '1.0.0');

/**
 * Dot-notation configuration lookup.
 */
function config(string $key, mixed $default = null): mixed
{
    $value = $GLOBALS['fieldnote_config'] ?? [];
    foreach (explode('.', $key) as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return $default;
        }
        $value = $value[$part];
    }
    return $value;
}

/**
 * Fixed class-wide security settings.
 *
 * The old student-number D1/D2 formulas have been removed by the instructor.
 * The names "seed_params" and "seed_param" are kept so the rest of the code
 * does not need to change; the values are now fixed.
 */
function seed_params(): array
{
    static $params = null;

    if ($params !== null) {
        return $params;
    }

    $tier1 = (int) config('security.lockout_tier_1', 15);
    $tier2 = (int) config('security.lockout_tier_2', 30);
    $tier3 = (int) config('security.lockout_tier_3', 60);

    $params = [
        'min_username'         => (int) config('security.min_username', 6),
        'max_username'         => (int) config('security.max_username', 20),
        'min_password'         => (int) config('security.min_password', 8),
        'max_password'         => (int) config('security.max_password', 64),
        'max_name'             => (int) config('security.max_name', 50),
        'forgot_after'         => (int) config('security.forgot_after', 2),
        'lockout_tier_1'       => $tier1,
        'lockout_tier_2'       => $tier2,
        'lockout_tier_3'       => $tier3,
        'lockout_tiers'        => [
            3 => $tier1,
            6 => $tier2,
            9 => $tier3,
        ],
        'otp_expiry_minutes'   => (int) config('security.otp_expiry_minutes', 5),
        'idle_timeout_seconds' => (int) config('security.idle_timeout_seconds', 10),
        'ip_block_threshold'   => (int) config('security.ip_block_threshold', 10),
        'ip_block_minutes'     => (int) config('security.ip_block_minutes', 10),
    ];

    return $params;
}

function seed_param(string $key): mixed
{
    $params = seed_params();
    return $params[$key] ?? null;
}

function question_bank(): array
{
    return [
        'Q1' => 'What was the name of your first pet?',
        'Q2' => 'Who was your best friend in elementary school?',
        'Q3' => 'Who was your favorite teacher in high school?',
        'Q4' => 'What is your mother’s maiden first name?',
        'Q5' => 'What street did you live on in Grade 1?',
        'Q6' => 'What was the first song you learned by heart?',
        'Q7' => 'What was the name of your elementary school?',
        'Q8' => 'What dish did you cook for the first time?',
    ];
}

/**
 * The three questions this user actually chose at registration.
 *
 * @return array<int, array{code:string, text:string}>
 */
function security_questions_for_user(string $userId): array
{
    $stmt = db()->prepare(
        'SELECT question_code AS code, question_text AS text
         FROM security_answers
         WHERE user_id = ?
         ORDER BY id ASC'
    );
    $stmt->execute([$userId]);

    $questions = [];
    foreach ($stmt->fetchAll() as $row) {
        $questions[] = [
            'code' => (string) $row['code'],
            'text' => (string) $row['text'],
        ];
    }

    return $questions;
}

/**
 * For a username that does not exist, show a deterministic, plausible set of
 * three questions. This keeps the Forgot Password screen from revealing
 * whether the username exists.
 *
 * @return array<int, array{code:string, text:string}>
 */
function fake_security_questions(string $username): array
{
    $bank = question_bank();
    $codes = array_keys($bank);
    $count = count($codes);
    $start = abs((int) crc32(strtolower($username))) % $count;
    $questions = [];

    for ($i = 0; $i < 3; $i++) {
        $code = $codes[($start + $i) % $count];
        $questions[] = ['code' => $code, 'text' => $bank[$code]];
    }

    return $questions;
}

function is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    return isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443;
}

// ---------------------------------------------------------------------------
// Time and storage
// ---------------------------------------------------------------------------

date_default_timezone_set('Asia/Manila');

$storagePath = (string) config('paths.storage', APP_ROOT . DIRECTORY_SEPARATOR . 'storage');
$logPath     = (string) config('paths.logs', $storagePath . DIRECTORY_SEPARATOR . 'logs');
$mailPath    = (string) config('paths.mail', $storagePath . DIRECTORY_SEPARATOR . 'mail');

foreach ([$storagePath, $logPath, $mailPath] as $directory) {
    if (!is_dir($directory)) {
        @mkdir($directory, 0700, true);
    }
}

// Errors are written outside the web root and never shown to visitors.
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', $logPath . DIRECTORY_SEPARATOR . 'php-error.log');

foreach ([
    'php/db.php',
    'php/helpers.php',
    'php/security.php',
    'php/validation.php',
    'php/activity.php',
    'php/mailer.php',
    'php/otp.php',
    'php/layout.php',
] as $required) {
    require_once APP_ROOT . DIRECTORY_SEPARATOR . $required;
}

// ---------------------------------------------------------------------------
// Hardened session
// ---------------------------------------------------------------------------

if (PHP_SAPI !== 'cli') {
    if (session_status() === PHP_SESSION_NONE) {
        session_name('FIELDNOTESESSID');
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.gc_maxlifetime', '3600');

        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'domain'   => '',
            'secure'   => is_https(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        session_start();
    }

    if (!headers_sent()) {
        // X-Frame-Options, X-Content-Type-Options, Referrer-Policy and
        // Permissions-Policy are set for every response by .htaccess. Sending
        // them here as well would duplicate the values in the response.
        header(
            "Content-Security-Policy: default-src 'self'; " .
            "img-src 'self' data:; " .
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; " .
            "font-src 'self' https://fonts.gstatic.com; " .
            "script-src 'self'; connect-src 'self'; " .
            "frame-ancestors 'none'; base-uri 'self'; form-action 'self'"
        );
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
    }
}

// ---------------------------------------------------------------------------
// Last-resort error handler
// ---------------------------------------------------------------------------

set_exception_handler(function (Throwable $exception): void {
    $message = sprintf(
        "[%s] %s in %s:%d\n%s",
        date('Y-m-d H:i:s'),
        $exception->getMessage(),
        $exception->getFile(),
        $exception->getLine(),
        $exception->getTraceAsString()
    );
    error_log($message);

    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "Error: " . $exception->getMessage() . PHP_EOL);
        exit(1);
    }

    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=UTF-8');
    }

    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1.0">';
    echo '<title>Something went wrong</title>';
    echo '<link rel="stylesheet" href="' . htmlspecialchars(APP_BASE_URL . '/css/style.css', ENT_QUOTES, 'UTF-8') . '">';
    echo '</head><body class="error-page"><main class="error-card">';
    echo '<p class="eyebrow">Fieldnote</p>';
    echo '<h1>Something went wrong.</h1>';
    echo '<p>Please try again in a moment. The details were written to the server log.</p>';
    echo '<p><a class="button" href="' . htmlspecialchars(APP_BASE_URL . '/index.php', ENT_QUOTES, 'UTF-8') . '">Back to home</a></p>';
    echo '</main></body></html>';
    exit;
});
