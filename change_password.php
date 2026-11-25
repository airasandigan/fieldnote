<?php
declare(strict_types=1);

require_once __DIR__ . '/php/bootstrap.php';

$authorizedId = (int) ($_SESSION['_reset_authorized_user_id'] ?? 0);
$authorizedAt = (int) ($_SESSION['_reset_authorized_at'] ?? 0);
$token = (string) ($_SESSION['_reset_token'] ?? '');

$authorizationExpired = $authorizedAt > 0 && (time() - $authorizedAt) > 600;

if ($authorizedId <= 0 || $token === '' || $authorizationExpired) {
    if ($authorizationExpired) {
        unset(
            $_SESSION['_reset_authorized_user_id'],
            $_SESSION['_reset_authorized_username'],
            $_SESSION['_reset_authorized_at'],
            $_SESSION['_reset_token']
        );
    }

    http_response_code(403);
    render_error_page(
        'Access denied',
        'Change Password can only be opened after a correct security answer and reset OTP.',
        403
    );
}

$user = find_user_by_id($authorizedId);

if ($user === null) {
    unset(
        $_SESSION['_reset_authorized_user_id'],
        $_SESSION['_reset_authorized_username'],
        $_SESSION['_reset_authorized_at'],
        $_SESSION['_reset_token']
    );
    http_response_code(403);
    render_error_page('Access denied', 'This password reset is no longer valid.', 403);
}

$errors = [];
$formError = '';

if (is_post()) {
    verify_csrf((string) $user['username']);

    $postedToken = post('reset_token');
    if (!hash_equals($token, $postedToken)) {
        http_response_code(403);
        render_error_page('Access denied', 'This password reset token is invalid or has already been used.', 403);
    }

    $password = post('password');
    $confirm = post('confirm_password');
    $minPassword = (int) seed_param('min_password');

    if ($password === '') {
        $errors['password'] = 'Password is required.';
    } elseif (mb_strlen($password) < $minPassword) {
        $errors['password'] = "Password must be at least {$minPassword} characters.";
    } elseif (mb_strlen($password) > 64) {
        $errors['password'] = 'Password must be at most 64 characters.';
    } elseif (!preg_match('/[^A-Za-z0-9]/', $password)) {
        $errors['password'] = 'Password must include at least one special character.';
    } elseif (password_strength($password)['level'] === 'weak') {
        $errors['password'] = 'Password is too weak. Use a longer password with uppercase, lowercase, numbers and special characters.';
    }

    if ($confirm !== $password) {
        $errors['confirm_password'] = 'Mismatch Password.';
    }

    if ($errors === []) {
        $stmt = db()->prepare(
            'SELECT password_hash FROM password_history
             WHERE user_id = ? ORDER BY id DESC LIMIT 3'
        );
        $stmt->execute([$user['user_id']]);
        $recent = $stmt->fetchAll();

        foreach ($recent as $oldPassword) {
            if (password_verify($password, (string) $oldPassword['password_hash'])) {
                $errors['password'] = 'You cannot reuse a recent password.';
                break;
            }
        }
    }

    if ($errors === []) {
        $pdo = db();

        try {
            $pdo->beginTransaction();

            $newHash = password_hash($password, PASSWORD_DEFAULT);

            $stmt = $pdo->prepare(
                'UPDATE users
                 SET password_hash = ?, failed_attempts = 0, locked_until = NULL, alert_tier = 0
                 WHERE user_id = ?'
            );
            $stmt->execute([$newHash, $user['user_id']]);

            $stmt = $pdo->prepare('INSERT INTO password_history (user_id, password_hash) VALUES (?, ?)');
            $stmt->execute([$user['user_id'], $newHash]);

            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Password change failed: ' . $exception->getMessage());
            $formError = 'The password could not be changed. Please try again.';
        }

        if ($formError === '') {
            log_event('PASSWORD_CHANGED', (string) $user['username'], (string) $user['user_id'], 'Password reset completed.');
            send_password_changed_alert($user);

            // The reset is single-use: reloading or going back cannot use it again.
            unset(
                $_SESSION['_reset_authorized_user_id'],
                $_SESSION['_reset_authorized_username'],
                $_SESSION['_reset_authorized_at'],
                $_SESSION['_reset_token']
            );

            flash('success', 'Successfully Change Password.');
            redirect('login.php');
        }
    }
}

render_page_start('Change Password', 'change', [
    'body_class' => 'page-change',
    'scripts'    => ['js/common.js', 'js/strength.js', 'js/change.js'],
]);
?>

<section class="auth-layout">
    <aside class="auth-intro">
        <p class="eyebrow">Verified reset</p>
        <h1>Choose a password you have not used <em>recently</em>.</h1>
        <p class="quote">
            The reset token is single-use. A direct visit without the verified session is refused.
        </p>
        <p class="meta">Fieldnote · Change Password</p>
    </aside>

    <section class="auth-form-panel">
        <div class="form-heading">
            <p class="eyebrow">Final step</p>
            <h2>Change your password.</h2>
            <p>Account: <strong><?php echo e((string) $user['username']); ?></strong>. The last three passwords cannot be reused.</p>
        </div>

        <?php if ($formError !== ''): ?>
            <div class="notice notice-danger"><?php echo e($formError); ?></div>
        <?php endif; ?>

        <form method="post" action="<?php echo e(APP_BASE_URL . '/change_password.php'); ?>" id="changeForm" novalidate>
            <?php echo csrf_field(); ?>
            <input type="hidden" name="reset_token" value="<?php echo e($token); ?>">

            <div class="field-group">
                <div class="field-label">
                    <label for="newPassword">Enter Password <span class="required-mark">*</span></label>
                    <button class="inline-toggle" type="button" data-toggle-password="newPassword"
                            aria-controls="newPassword" aria-pressed="false">Show Password</button>
                </div>
                <input class="<?php echo e(has_error($errors, 'password') ? 'input input-invalid' : 'input'); ?>"
                       type="password" id="newPassword" name="password" maxlength="64" autocomplete="new-password"
                       placeholder="At least <?php echo (int) seed_param('min_password'); ?> characters" required>
                <div class="strength" data-strength data-level="">
                    <div class="strength-bars"><span></span><span></span><span></span></div>
                    <p class="strength-label" data-strength-label>
                        Use at least <?php echo (int) seed_param('min_password'); ?> characters with uppercase, lowercase, a number and a special character.
                    </p>
                </div>
                <?php if (has_error($errors, 'password')): ?>
                    <p class="field-error" role="alert"><?php echo e($errors['password']); ?></p>
                <?php endif; ?>
            </div>

            <div class="field-group">
                <label class="field-label" for="confirmNewPassword">Re-enter Password <span class="required-mark">*</span></label>
                <input class="<?php echo e(has_error($errors, 'confirm_password') ? 'input input-invalid' : 'input'); ?>"
                       type="password" id="confirmNewPassword" name="confirm_password" maxlength="64" autocomplete="new-password"
                       placeholder="Re-enter your new password" required>
                <?php if (has_error($errors, 'confirm_password')): ?>
                    <p class="field-error" role="alert"><?php echo e($errors['confirm_password']); ?></p>
                <?php endif; ?>
            </div>

            <button class="button button-full" type="submit">Save new password</button>
        </form>
    </section>
</section>

<?php render_page_end(); ?>
