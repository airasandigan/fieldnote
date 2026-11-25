<?php
declare(strict_types=1);

require_once __DIR__ . '/php/bootstrap.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

$pendingId = (string) ($_SESSION['_pending_verify_id'] ?? '');

if ($pendingId === '') {
    flash('info', 'Start a registration or sign in to request a verification code.');
    redirect('login.php');
}

$user = find_user_by_id((int) $pendingId);

if ($user === null || (int) $user['is_verified'] === 1) {
    unset(
        $_SESSION['_pending_verify_id'],
        $_SESSION['_pending_verify_username'],
        $_SESSION['_pending_verify_email'],
        $_SESSION['_pending_verify_at']
    );

    if ($user !== null) {
        flash('info', 'That email is already verified. You can sign in.');
    }
    redirect('login.php');
}

$error = '';

if (is_post()) {
    verify_csrf((string) $user['username']);
    $action = post('action', 'verify');

    if ($action === 'resend') {
        $state = otp_resend_state((string) $user['user_id'], 'register');

        if ($state['limited']) {
            $error = 'You have reached the limit of 3 resends in 15 minutes. Please wait before requesting another code.';
        } elseif ($state['cooldown'] > 0) {
            $error = 'Please wait ' . $state['cooldown'] . ' seconds before requesting another code.';
        } else {
            $otp = otp_issue($user, 'register');

            if ($otp['sent']) {
                flash('success', 'A new verification code was sent to ' . mask_email((string) $user['email']) . '.');
            } else {
                flash('error', 'The code could not be emailed. Please try again.');
            }

            redirect('verify.php');
        }
    } else {
        $code = preg_replace('/\D/', '', post('otp')) ?? '';

        if (strlen($code) !== 6) {
            $error = 'Enter the 6-digit code from the email.';
        } else {
            $result = otp_verify((string) $user['user_id'], 'register', $code, (string) $user['username']);

            if ($result['ok']) {
                $stmt = db()->prepare('UPDATE users SET is_verified = 1, verified_at = NOW() WHERE user_id = ?');
                $stmt->execute([$user['user_id']]);

                log_event('ACCOUNT_VERIFIED', (string) $user['username'], (string) $user['user_id'], 'Registration OTP accepted.');

                unset(
                    $_SESSION['_pending_verify_id'],
                    $_SESSION['_pending_verify_username'],
                    $_SESSION['_pending_verify_email'],
                    $_SESSION['_pending_verify_at']
                );

                flash('success', 'Email verified. You can now sign in.');
                redirect('login.php');
            }

            $error = $result['message'];
        }
    }
}

$resendState = otp_resend_state((string) $user['user_id'], 'register');

$stmt = db()->prepare(
    "SELECT expires_at, consumed_at FROM otps
     WHERE user_id = ? AND purpose = 'register'
     ORDER BY id DESC LIMIT 1"
);
$stmt->execute([$user['user_id']]);
$latestOtp = $stmt->fetch();
$expiryLabel = $latestOtp && empty($latestOtp['consumed_at'])
    ? pht((string) $latestOtp['expires_at'], 'g:i A')
    : '';

render_page_start('Verify your account', 'verify', [
    'body_class' => 'page-verify',
    'scripts'    => ['js/common.js', 'js/otp.js'],
    'body_data'  => ['resend-cooldown' => $resendState['cooldown']],
]);
?>

<section class="auth-layout">
    <aside class="auth-intro">
        <p class="eyebrow">One last step</p>
        <h1>Prove that the inbox is <em>yours</em>.</h1>
        <p class="quote">
            The code is single-use, expires quickly, and cannot be skipped by typing another address.
        </p>
        <p class="meta">Fieldnote Ã‚Â· Email verification</p>
    </aside>

    <section class="auth-form-panel">
        <div class="form-heading">
            <p class="eyebrow">Registration OTP</p>
            <h2>Verify your email.</h2>
            <p>
                We sent a 6-digit code to <strong><?php echo e(mask_email((string) $user['email'])); ?></strong>.
                <?php if ($expiryLabel !== ''): ?>
                    It expires at <?php echo e($expiryLabel); ?> PHT.
                <?php endif; ?>
            </p>
        </div>

        <?php if (config('mail.driver') === 'file'): ?>
            <div class="notice notice-info">
                Local demo mail is enabled. The code was saved to the local mailbox.
                <a class="text-link" href="<?php echo e(local_mailbox_url(true, (string) $user['email'])); ?>" target="_blank" rel="noopener">Open the local mailbox</a>.
            </div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="notice notice-danger"><?php echo e($error); ?></div>
        <?php endif; ?>

        <?php if ($resendState['limited']): ?>
            <div class="notice notice-warning">
                Resend limit reached (3 resends in 15 minutes). Your current code is still valid until it expires.
            </div>
        <?php endif; ?>

        <form method="post" action="<?php echo e(APP_BASE_URL . '/verify.php'); ?>" novalidate>
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="verify">

            <div class="field-group">
                <label class="field-label" for="otp">6-digit code <span class="required-mark">*</span></label>
                <input class="input otp-input" type="text" id="otp" name="otp" maxlength="6" inputmode="numeric"
                       autocomplete="one-time-code" placeholder="000000" required autofocus>
                <small class="field-hint">Three wrong entries cancel this code. You must request a new one.</small>
            </div>

            <button class="button button-full" type="submit">Verify account</button>
        </form>

        <form method="post" action="<?php echo e(APP_BASE_URL . '/verify.php'); ?>" class="resend-row" novalidate>
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="resend">
            <button class="button button-secondary" type="submit" id="resendButton"
                    <?php echo ($resendState['cooldown'] > 0 || $resendState['limited']) ? 'disabled' : ''; ?>>
                Resend OTP
            </button>
            <span class="resend-timer" id="resendTimer">
                <?php if ($resendState['limited']): ?>
                    Limit reached
                <?php elseif ($resendState['cooldown'] > 0): ?>
                    Available in <?php echo (int) $resendState['cooldown']; ?>s
                <?php else: ?>
                    You can request a new code now.
                <?php endif; ?>
            </span>
        </form>

        <p class="auth-switch">
            Wrong email or want to start over?
            <a href="<?php echo e(APP_BASE_URL . '/register.php'); ?>">Back to registration</a>
        </p>

        <?php if ($resendState['resends_left'] > 0): ?>
            <p class="small muted">Resends left in this 15-minute window: <?php echo (int) $resendState['resends_left']; ?>.</p>
        <?php endif; ?>
    </section>
</section>

<?php render_page_end(); ?>
