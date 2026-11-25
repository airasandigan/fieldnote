<?php
declare(strict_types=1);

require_once __DIR__ . '/php/bootstrap.php';

if (!function_exists('imagecreatetruecolor')) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'CAPTCHA is unavailable because the PHP GD extension is not enabled.';
    exit;
}

render_captcha_image();
