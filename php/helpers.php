<?php
declare(strict_types=1);

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function json_flags(): int
{
    return JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
}

function json_response(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($payload, json_flags());
    exit;
}

function redirect(string $path, int $status = 302): never
{
    if (!preg_match('#^https?://#i', $path)) {
        $path = APP_BASE_URL . '/' . ltrim($path, '/');
    }
    if (!headers_sent()) {
        header('Location: ' . $path, true, $status);
    }
    exit;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function post(string $key, string $default = ''): string
{
    $value = $_POST[$key] ?? $default;
    return is_string($value) ? $value : $default;
}

function query(string $key, string $default = ''): string
{
    $value = $_GET[$key] ?? $default;
    return is_string($value) ? $value : $default;
}

function client_ip(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');

    if ((bool) config('trust_proxy', false) && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $forwarded = trim(explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
        if (filter_var($forwarded, FILTER_VALIDATE_IP)) {
            $ip = $forwarded;
        }
    }

    return mb_substr($ip, 0, 45);
}

function user_agent(): string
{
    return mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown device'), 0, 255);
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

function pht(string $mysqlDate, string $format = 'M j, Y g:i A'): string
{
    $timestamp = strtotime($mysqlDate);
    return $timestamp === false ? $mysqlDate : date($format, $timestamp);
}

function pht_iso(string $mysqlDate): string
{
    $timestamp = strtotime($mysqlDate);
    return $timestamp === false ? '' : date('c', $timestamp);
}

function mask_email(string $email): string
{
    $parts = explode('@', $email, 2);
    if (count($parts) !== 2) {
        return '***';
    }

    $name = $parts[0];
    $domain = $parts[1];
    $visible = mb_substr($name, 0, 1);
    return $visible . str_repeat('•', max(2, mb_strlen($name) - 1)) . '@' . $domain;
}

function truncate_text(string $text, int $max): string
{
    return mb_strlen($text) > $max ? mb_substr($text, 0, $max) : $text;
}

function flash(string $type, string $message): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $flashes = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return is_array($flashes) ? $flashes : [];
}

function old_value(array $source, string $key, string $default = ''): string
{
    $value = $source[$key] ?? $default;
    return is_string($value) ? $value : $default;
}

function selected(string $value, string $current): string
{
    return $value === $current ? ' selected' : '';
}

function checked(bool $condition): string
{
    return $condition ? ' checked' : '';
}

function read_json_body(): array
{
    $raw = file_get_contents('php://input');
    if (!is_string($raw) || trim($raw) === '') {
        return [];
    }

    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function safe_int(mixed $value, int $default = 0): int
{
    return filter_var($value, FILTER_VALIDATE_INT) !== false ? (int) $value : $default;
}

/**
 * Returns a short, human-readable relative time for dashboard timestamps.
 */
function relative_time(string $mysqlDate): string
{
    $timestamp = strtotime($mysqlDate);
    if ($timestamp === false) {
        return $mysqlDate;
    }

    $diff = time() - $timestamp;

    if ($diff < 60) {
        return 'just now';
    }
    if ($diff < 3600) {
        return floor($diff / 60) . ' min ago';
    }
    if ($diff < 86400) {
        return floor($diff / 3600) . ' hr ago';
    }
    return date('M j, Y', $timestamp);
}
