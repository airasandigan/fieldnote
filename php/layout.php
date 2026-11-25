<?php
declare(strict_types=1);

/**
 * @param array{
 *   body_class?:string,
 *   body_data?:array<string,string|int>,
 *   scripts?:array<int,string>
 * } $options
 */
function render_page_start(string $title, string $active = '', array $options = []): void
{
    $bodyClass = (string) ($options['body_class'] ?? '');
    $bodyData = $options['body_data'] ?? [];
    $scripts = $options['scripts'] ?? [];

    $GLOBALS['_page_scripts'] = $scripts;

    $dataAttributes = '';
    foreach ($bodyData as $key => $value) {
        $dataAttributes .= ' data-' . e((string) $key) . '="' . e((string) $value) . '"';
    }

    echo '<!DOCTYPE html>';
    echo '<html lang="en">';
    echo '<head>';
    echo '<meta charset="UTF-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1.0">';
    echo '<title>' . e($title) . ' — ' . e(APP_NAME) . '</title>';
    echo '<link rel="preconnect" href="https://fonts.googleapis.com">';
    echo '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>';
    echo '<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Newsreader:opsz,wght@6..72,400;6..72,500;6..72,600&display=swap" rel="stylesheet">';
    $introVersion = @filemtime(APP_ROOT . '/js/notebook-intro.js') ?: APP_VERSION;
    echo '<script src="' . e(APP_BASE_URL . '/js/notebook-intro.js?v=' . $introVersion) . '"></script>';
    $cssVersion = @filemtime(APP_ROOT . '/css/style.css') ?: APP_VERSION;
    echo '<link rel="stylesheet" href="' . e(APP_BASE_URL . '/css/style.css?v=' . $cssVersion) . '">';
    echo '</head>';
    echo '<body class="' . e($bodyClass) . '"' . $dataAttributes . '>';

    echo '<div class="notebook-cover" id="notebookCover" aria-hidden="true">';
    echo '<div class="book-scene">';
    echo '<div class="book-positioner">';
    echo '<div class="book">';
    echo '<div class="book-back"></div>';
    echo '<div class="book-page book-page-static"></div>';
    echo '<div class="book-page book-page-3"></div>';
    echo '<div class="book-page book-page-2"></div>';
    echo '<div class="book-page book-page-1"></div>';
    echo '<div class="book-cover-front">';
    echo '<span class="book-mark">FN</span>';
    echo '<strong class="book-title">Fieldnote</strong>';
    echo '<span class="book-sub">Personal Daily Journal</span>';
    echo '</div>';
    echo '<span class="book-spine"></span>';
    echo '</div>';
    echo '</div>';
    echo '<p class="book-caption">Opening your notebook…</p>';
    echo '</div>';
    echo '</div>';

    echo '<div class="system-strip">' . e(PROSPECT_NAME) . '</div>';

    render_site_header($active);
    render_flashes();

    echo '<main class="page-shell">';
}

function render_site_header(string $active): void
{
    $loggedIn = is_logged_in();

    echo '<header class="site-header">';
    echo '<a class="site-brand" href="' . e(APP_BASE_URL . '/index.php') . '">';
    echo '<span class="site-brand-mark">FN</span>';
    echo '<span>' . e(APP_NAME) . '</span>';
    echo '</a>';

    echo '<nav class="site-nav" aria-label="Main navigation">';

    if ($loggedIn) {
        echo nav_link('Home', APP_BASE_URL . '/index.php', $active === 'home');
        echo nav_link('Log-out', APP_BASE_URL . '/logout.php', false);
    } else {
        echo nav_link('Home', APP_BASE_URL . '/index.php', $active === 'home');

        if ($active !== 'register') {
            echo nav_link('Register', APP_BASE_URL . '/register.php', $active === 'register');
        }

        if ($active !== 'login') {
            echo nav_link('Log-in', APP_BASE_URL . '/login.php', $active === 'login');
        }
    }

    echo '</nav>';
    echo '</header>';
}

function nav_link(string $label, string $href, bool $active): string
{
    return '<a class="nav-link' . ($active ? ' active' : '') . '" href="' . e($href) . '"'
        . ($active ? ' aria-current="page"' : '') . '>' . e($label) . '</a>';
}

function render_flashes(): void
{
    foreach (take_flashes() as $flash) {
        $type = in_array($flash['type'], ['success', 'error', 'info'], true) ? $flash['type'] : 'info';
        echo '<div class="flash flash-' . e($type) . '" role="status">' . e((string) $flash['message']) . '</div>';
    }
}

function render_page_end(): void
{
    echo '</main>';

    echo '<footer class="site-footer">';
    echo '<p>' . e((string) config('app.copyright', '© 2026 Fieldnote. All rights reserved.')) . '</p>';
    echo '<p><a href="' . e(APP_BASE_URL . '/privacy.php') . '">Privacy Notice</a> · RA 10173</p>';
    echo '</footer>';

    $scripts = $GLOBALS['_page_scripts'] ?? [];
    if (is_array($scripts)) {
        foreach ($scripts as $script) {
            $relative = ltrim((string) $script, '/');
            $version = @filemtime(APP_ROOT . '/' . $relative) ?: APP_VERSION;
            echo '<script src="' . e(APP_BASE_URL . '/' . $relative . '?v=' . $version) . '" defer></script>';
        }
    }

    echo '</body>';
    echo '</html>';
}

function render_error_page(string $title, string $message, int $status = 400): never
{
    if (!headers_sent()) {
        http_response_code($status);
    }

    render_page_start($title, '', ['body_class' => 'error-page', 'scripts' => []]);
    echo '<section class="error-card">';
    echo '<p class="eyebrow">Fieldnote</p>';
    echo '<h1>' . e($title) . '</h1>';
    echo '<p>' . e($message) . '</p>';
    echo '<p><a class="button" href="' . e(APP_BASE_URL . '/index.php') . '">Back to home</a></p>';
    echo '</section>';
    render_page_end();
    exit;
}

function field_error(array $errors, string $key): string
{
    $error = (string) ($errors[$key] ?? '');
    if ($error === '') {
        return '';
    }
    return '<p class="field-error" role="alert">' . e($error) . '</p>';
}

function has_error(array $errors, string $key): bool
{
    return (string) ($errors[$key] ?? '') !== '';
}

function input_class(array $errors, string $key, string $extra = ''): string
{
    return trim('input ' . $extra . (has_error($errors, $key) ? ' input-invalid' : ''));
}

function render_password_meter(int $score = 0, string $label = ''): void
{
    $score = max(0, min(3, $score));
    echo '<div class="strength" data-strength>';
    echo '<div class="strength-bars">';
    for ($i = 1; $i <= 3; $i++) {
        $class = $i <= $score ? ' active' : '';
        echo '<span class="' . trim($class) . '"></span>';
    }
    echo '</div>';
    echo '<p class="strength-label" data-strength-label>' . e($label !== '' ? $label : 'Use at least 8 characters with uppercase, lowercase, a number and a special character.') . '</p>';
    echo '</div>';
}
