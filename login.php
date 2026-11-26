<?php
declare(strict_types=1);

require_once __DIR__ . '/php/bootstrap.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

$pendingId = (string) ($_SESSION['_pending_login_id'] ?? '');
$stage = $pendingId !== '' ? 'otp' : 'password';
$loginUsername = (string) ($_SESSION['_login_username'] ?? '');
$error = '';
$fieldErrors = [];
$ipRemaining = ip_block_remaining(client_ip());
$lockoutRemaining = 0;
$lockedUsername = '';
$attemptInfo = null;

if (is_post() && $ipRemaining <= 0) {
    verify_csrf(trim(post('username')) !== '' ? trim(post('username')) : (string) ($_SESSION['_pending_login_username'] ?? ''));

    $action = post('action', 'login');

    if ($action === 'resend_otp') {
        $stage = 'otp';
        $user = $pendingId !== '' ? find_user_by_id((int) $pendingId) : null;

        if ($user === null) {
            unset($_SESSION['_pending_login_id'], $_SESSION['_pending_login_username'], $_SESSION['_pending_login_email']);
            flash('error', 'Your sign-in attempt expired. Enter your password again.');
            redirect('login.php');
        }

        $state = otp_resend_state((string) $user['user_id'], 'login');

        if ($state['limited']) {
            $error = 'You have reached the limit of 3 resends in 15 minutes.';
        } elseif ($state['cooldown'] > 0) {
            $error = 'Please wait ' . $state['cooldown'] . ' seconds before requesting another code.';
        } else {
            $otp = otp_issue($user, 'login');
            if ($otp['sent']) {
                flash('success', 'A new sign-in code was sent to ' . mask_email((string) $user['email']) . '.');
            } else {
                flash('error', 'The code could not be emailed. Please try again.');
            }
            redirect('login.php');
        }
    } elseif ($action === 'cancel_otp') {
        unset(
            $_SESSION['_pending_login_id'],
            $_SESSION['_pending_login_username'],
            $_SESSION['_pending_login_email'],
            $_SESSION['_pending_login_at']
        );
        flash('info', 'Sign-in cancelled. Enter your password to start again.');
        redirect('login.php');
    } elseif ($action === 'verify_otp') {
        $stage = 'otp';
        $user = $pendingId !== '' ? find_user_by_id((int) $pendingId) : null;

        if ($user === null) {
            unset($_SESSION['_pending_login_id'], $_SESSION['_pending_login_username'], $_SESSION['_pending_login_email']);
            flash('error', 'Your sign-in attempt expired. Enter your password again.');
            redirect('login.php');
        }

        $code = preg_replace('/\D/', '', post('otp')) ?? '';

        if (strlen($code) !== 6) {
            $error = 'Enter the 6-digit code from the email.';
        } else {
            $result = otp_verify((string) $user['user_id'], 'login', $code, (string) $user['username']);

            if ($result['ok']) {
                login_user($user);
                reset_login_failures((string) $user['user_id']);
                log_event('LOGIN_SUCCESS', (string) $user['username'], (string) $user['user_id'], 'Password and OTP both correct; session created.');
                flash('success', 'Welcome back. Your notebook is open.');
                redirect('dashboard.php');
            }

            $error = $result['message'];
        }
    } else {
        // --- Step 1: password + CAPTCHA -----------------------------------
        $stage = 'password';
        $loginUsername = trim(post('username'));
        $password = post('password');
        $captcha = post('captcha');

        $_SESSION['_login_username'] = $loginUsername;

        if ($loginUsername === '') {
            $fieldErrors['username'] = 'Please enter your username.';
        }

        if ($password === '') {
            $fieldErrors['password'] = 'Please enter your password.';
        }

        if ($fieldErrors === [] && !captcha_validate($captcha, $loginUsername)) {
            $error = 'The CAPTCHA answer is incorrect. Please try again.';
        }

        if ($error === '' && $fieldErrors === []) {
            $user = null;

            if (username_format_error($loginUsername) === '') {
                $user = find_user_by_username($loginUsername);
            }

            if ($user !== null) {
                $lockoutRemaining = account_lockout_remaining($user);

                // The 15-second lockout has expired: allow three fresh attempts.
                if ($lockoutRemaining <= 0 && !empty($user['locked_until'])) {
                    reset_expired_lockout((string) $user['user_id']);
                    $user['failed_attempts'] = 0;
                    $user['locked_until'] = null;
                }

                if ($lockoutRemaining > 0) {
                    $lockedUsername = (string) $user['username'];
                    $loginUsername = (string) $user['username'];
                    $_SESSION['_login_lockout_until'] = time() + $lockoutRemaining;
                    $_SESSION['_login_lockout_username'] = $lockedUsername;
                    $error = 'Too many failed attempts. Try again in ' . $lockoutRemaining . ' seconds.';
                }
            }

            if ($error === '') {
                $passwordLength = mb_strlen($password);
                $passwordFormatOk = $passwordLength >= (int) seed_param('min_password') && $passwordLength <= 64;
                $validPassword = $user !== null
                    && $passwordFormatOk
                    && password_verify($password, (string) $user['password_hash']);

                if (!$validPassword) {
                    $result = record_failed_login($user, $loginUsername);

                    $uiFailures = $user !== null
                        ? (int) $result['attempts']
                        : ((int) ($_SESSION['_login_failures_ui'] ?? 0) + 1);
                    $_SESSION['_login_failures_ui'] = $uiFailures;

                    if ($result['lockout_remaining'] > 0) {
                        $lockoutRemaining = (int) $result['lockout_remaining'];
                        $lockedUsername = $user !== null ? (string) $user['username'] : $loginUsername;
                        $_SESSION['_login_lockout_until'] = time() + $lockoutRemaining;
                        $_SESSION['_login_lockout_username'] = $lockedUsername;
                    }

                    if ($result['ip_blocked']) {
                        $ipRemaining = ip_block_remaining(client_ip());
                    }

                    // Warn when this failure leaves only one attempt before the
                    // 3-attempt lockout.
                    if (
                        $user !== null
                        && $ipRemaining <= 0
                        && (int) $result['lockout_remaining'] <= 0
                    ) {
                        $tiers = seed_params()['lockout_tiers'];
                        ksort($tiers);
                        $attemptsNow = (int) $result['attempts'];

                        foreach ($tiers as $threshold => $seconds) {
                            if ($attemptsNow < (int) $threshold) {
                                $attemptInfo = [
                                    'attempts'  => $attemptsNow,
                                    'threshold' => (int) $threshold,
                                    'seconds'   => (int) $seconds,
                                    'left'      => (int) $threshold - $attemptsNow,
                                ];
                                break;
                            }
                        }
                    }

                    $error = 'Invalid username or password.';

                    if ($attemptInfo !== null) {
                        $left = (int) $attemptInfo['left'];
                        $error .= ' ' . $left . ($left === 1 ? ' attempt left' : ' attempts left')
                            . ' before a ' . (int) $attemptInfo['seconds'] . '-second lockout.';
                    }
                } elseif ((int) $user['is_verified'] !== 1) {
                    $_SESSION['_pending_verify_id'] = $user['user_id'];
                    $_SESSION['_pending_verify_username'] = $user['username'];
                    $_SESSION['_pending_verify_email'] = $user['email'];
                    $_SESSION['_pending_verify_at'] = time();

                    flash('info', 'Verify your email before signing in. Enter the code on the next page, or resend it there.');
                    redirect('verify.php');
                } else {
                    clear_login_ui_state();

                    $_SESSION['_pending_login_id'] = (string) $user['user_id'];
                    $_SESSION['_pending_login_username'] = (string) $user['username'];
                    $_SESSION['_pending_login_email'] = (string) $user['email'];
                    $_SESSION['_pending_login_at'] = time();

                    $resendState = otp_resend_state((string) $user['user_id'], 'login');

                    if ($resendState['cooldown'] <= 0) {
                        $otp = otp_issue($user, 'login');
                        if (!$otp['sent']) {
                            flash('error', 'Your password was correct, but the sign-in code could not be emailed. Use Resend OTP.');
                        }
                    }

                    redirect('login.php');
                }
            }
        }
    }

    // Keep the visible lockout state in sync after any POST path.
    if ($lockoutRemaining <= 0 && !empty($_SESSION['_login_lockout_until'])) {
        $lockoutRemaining = max(0, (int) $_SESSION['_login_lockout_until'] - time());
        $lockedUsername = (string) ($_SESSION['_login_lockout_username'] ?? '');
    }
}

// A user who reloads while locked still sees the countdown.
if ($lockoutRemaining <= 0 && !empty($_SESSION['_login_lockout_until'])) {
    $lockoutRemaining = max(0, (int) $_SESSION['_login_lockout_until'] - time());
    $lockedUsername = (string) ($_SESSION['_login_lockout_username'] ?? '');

    if ($lockoutRemaining <= 0) {
        unset($_SESSION['_login_lockout_until'], $_SESSION['_login_lockout_username']);
    }
}

if ($lockedUsername !== '' && $loginUsername === '') {
    $loginUsername = $lockedUsername;
}

$otpUser = null;
$resendState = ['cooldown' => 0, 'resends_left' => 3, 'limited' => false];
$expiryLabel = '';

if ($stage === 'otp') {
    $otpUser = find_user_by_id((int) $pendingId);

    if ($otpUser === null || (int) $otpUser['is_verified'] !== 1) {
        unset($_SESSION['_pending_login_id'], $_SESSION['_pending_login_username'], $_SESSION['_pending_login_email']);
        flash('error', 'Your sign-in attempt expired. Enter your password again.');
        redirect('login.php');
    }

    $resendState = otp_resend_state((string) $otpUser['user_id'], 'login');

    $stmt = db()->prepare(
        "SELECT expires_at, consumed_at FROM otps
         WHERE user_id = ? AND purpose = 'login'
         ORDER BY id DESC LIMIT 1"
    );
    $stmt->execute([$otpUser['user_id']]);
    $latestOtp = $stmt->fetch();

    if ($latestOtp && empty($latestOtp['consumed_at'])) {
        $expiryLabel = pht((string) $latestOtp['expires_at'], 'g:i A');
    }
}

$failedAttempts = (int) ($_SESSION['_login_failures_ui'] ?? 0);

if (!empty($loginUsername)) {
    $lookup = find_user_by_username($loginUsername);
    if ($lookup !== null) {
        $failedAttempts = max($failedAttempts, (int) $lookup['failed_attempts']);
    }
}

$forgotVisible = $failedAttempts >= (int) seed_param('forgot_after');
$forgotLabel = $forgotVisible ? 'Forgot Password? Reset Here' : 'I forgot my password';
$formDisabled = $lockoutRemaining > 0 || $ipRemaining > 0;

render_page_start('Sign in', 'login', [
    'body_class' => 'page-login',
    'scripts'    => ['js/common.js', 'js/login.js'],
    'body_data'  => [
        'lockout-remaining' => $lockoutRemaining,
        'ip-remaining'      => $ipRemaining,
        'resend-cooldown'   => $resendState['cooldown'],
    ],
]);
?>

<section class="auth-layout">
    <aside class="auth-intro">
        <p class="eyebrow">A quiet place for your daily notes</p>
        <h1>Sign in. Then prove it is <em>you</em>.</h1>
        <p class="quote">
            "The second step is deliberate: a stolen password alone cannot open this notebook."
        </p>
        <p class="meta">Fieldnote Ã‚Â· Two-step sign-in</p>
    </aside>

    <section class="auth-form-panel">
        <?php if ($stage === 'otp' && $otpUser !== null): ?>
            <div class="form-heading">
                <p class="eyebrow">Step 2 of 2</p>
                <h2>Enter your sign-in code.</h2>
                <p>
                    We sent a 6-digit code to <strong><?php echo e(mask_email((string) $otpUser['email'])); ?></strong>.
                    <?php if ($expiryLabel !== ''): ?>
                        It expires at <?php echo e($expiryLabel); ?> PHT.
                    <?php endif; ?>
                </p>
            </div>

            <?php if (config('mail.driver') === 'file'): ?>
                <div class="notice notice-info">
                    Local demo mail is enabled. The code was saved to the local mailbox.
                    <a class="text-link" href="<?php echo e(local_mailbox_url(true, (string) $otpUser['email'])); ?>" target="_blank" rel="noopener">Open the local mailbox</a>.
                </div>
            <?php endif; ?>

            <?php if ($ipRemaining > 0): ?>
                <div class="notice notice-danger lockout-box" id="ipBlockBox" data-remaining="<?php echo (int) $ipRemaining; ?>">
                    Too many failed attempts from this network. Try again in
                    <span class="lockout-countdown" id="ipBlockCountdown"><?php echo (int) $ipRemaining; ?></span> seconds.
                </div>
            <?php endif; ?>

            <?php if ($error !== ''): ?>
                <div class="notice notice-danger"><?php echo e($error); ?></div>
            <?php endif; ?>

            <?php if ($resendState['limited']): ?>
                <div class="notice notice-warning">Resend limit reached (3 resends in 15 minutes).</div>
            <?php endif; ?>

            <form method="post" action="<?php echo e(APP_BASE_URL . '/login.php'); ?>" novalidate>
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="verify_otp">

                <div class="field-group">
                    <label class="field-label" for="otp">6-digit code <span class="required-mark">*</span></label>
                    <input class="input otp-input" type="text" id="otp" name="otp" maxlength="6" inputmode="numeric"
                           autocomplete="one-time-code" placeholder="000000" required autofocus>
                    <small class="field-hint">Three wrong entries cancel the code. A session is created only after this step.</small>
                </div>

                <button class="button button-full" type="submit">Verify and open notebook</button>
            </form>

            <form method="post" action="<?php echo e(APP_BASE_URL . '/login.php'); ?>" class="resend-row" novalidate>
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="resend_otp">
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

            <form method="post" action="<?php echo e(APP_BASE_URL . '/login.php'); ?>">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="cancel_otp">
                <button class="inline-toggle" type="submit">Cancel and use a different account</button>
            </form>
        <?php else: ?>
            <div class="form-heading">
                <p class="eyebrow">Welcome back</p>
                <h2>Sign in to your notebook.</h2>
                <p>Enter your username, password and the characters in the image. A one-time email code follows.</p>
            </div>

            <?php if (query('logged_out') === '1'): ?>
                <div class="notice notice-success">You have signed out.</div>
            <?php endif; ?>

            <?php if (query('timeout') === '1'): ?>
                <div class="notice notice-warning">You were signed out automatically after the idle timeout.</div>
            <?php endif; ?>

            <?php if (query('changed') === '1'): ?>
                <div class="notice notice-success">Successfully Change Password.</div>
            <?php endif; ?>

            <?php if ($ipRemaining > 0): ?>
                <div class="notice notice-danger lockout-box" id="ipBlockBox" data-remaining="<?php echo (int) $ipRemaining; ?>">
                    Too many failed attempts from this network. Try again in
                    <span class="lockout-countdown" id="ipBlockCountdown"><?php echo (int) $ipRemaining; ?></span> seconds.
                </div>
            <?php endif; ?>

            <?php if ($lockoutRemaining > 0): ?>
                <div class="notice notice-danger lockout-box" id="lockoutBox" data-remaining="<?php echo (int) $lockoutRemaining; ?>">
                    Too many failed attempts. Try again in
                    <span class="lockout-countdown" id="lockoutCountdown"><?php echo (int) $lockoutRemaining; ?></span> seconds.
                </div>
            <?php endif; ?>

            <?php if ($error !== ''): ?>
                <div class="notice notice-danger"><?php echo e($error); ?></div>
            <?php endif; ?>

            <form method="post" action="<?php echo e(APP_BASE_URL . '/login.php'); ?>" id="loginForm" novalidate>
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="login">

                <div class="field-group">
                    <label class="field-label" for="loginUsername">Username <span class="required-mark">*</span></label>
                    <input class="<?php echo e(has_error($fieldErrors, 'username') ? 'input input-invalid' : 'input'); ?>"
                           type="text" id="loginUsername" name="username"
                           value="<?php echo e($loginUsername); ?>" maxlength="<?php echo (int) seed_param('max_username'); ?>"
                           autocomplete="username" placeholder="Your username"
                           <?php echo $formDisabled ? 'disabled' : ''; ?> required>
                    <?php if (has_error($fieldErrors, 'username')): ?>
                        <p class="field-error" role="alert"><?php echo e($fieldErrors['username']); ?></p>
                    <?php endif; ?>
                </div>

                <div class="field-group">
                    <div class="field-label">
                        <label for="loginPassword">Password <span class="required-mark">*</span></label>
                        <button class="inline-toggle" type="button" data-toggle-password="loginPassword">Show Password</button>
                    </div>
                    <input class="<?php echo e(has_error($fieldErrors, 'password') ? 'input input-invalid' : 'input'); ?>"
                           type="password" id="loginPassword" name="password" maxlength="64"
                           autocomplete="current-password" placeholder="Your password"
                           <?php echo $formDisabled ? 'disabled' : ''; ?> required>
                    <?php if (has_error($fieldErrors, 'password')): ?>
                        <p class="field-error" role="alert"><?php echo e($fieldErrors['password']); ?></p>
                    <?php endif; ?>
                </div>

                <div class="field-group">
                    <label class="field-label" for="loginCaptcha">CAPTCHA <span class="required-mark">*</span></label>
                    <div class="captcha-row">
                        <img class="captcha-image" id="captchaImage"
                             src="<?php echo e(APP_BASE_URL . '/captcha.php?t=' . time()); ?>"
                             alt="CAPTCHA image. Use the refresh button if it is unclear." width="230" height="76">
                        <button class="captcha-refresh" type="button" id="captchaRefresh" <?php echo $formDisabled ? 'disabled' : ''; ?>>Refresh image</button>
                        <input class="input captcha-input" type="text" id="loginCaptcha" name="captcha"
                               maxlength="6" autocomplete="off" placeholder="6 characters"
                               <?php echo $formDisabled ? 'disabled' : ''; ?> required>
                    </div>
                    <small class="field-hint">A failed CAPTCHA does not count as a failed password attempt.</small>
                </div>

                <div class="resend-row">
                    <button class="button button-full" type="submit" id="loginButton" <?php echo $formDisabled ? 'disabled' : ''; ?>>
                        Sign in and send OTP
                    </button>
                </div>

                <p class="small mt-12">
                    <a class="text-link" id="forgotLink" href="<?php echo e(APP_BASE_URL . '/forgot_password.php'); ?>">
                        <?php echo e($forgotLabel); ?>
                    </a>
                </p>
            </form>

            <p class="auth-switch">
                New here?
                <a class="text-link<?php echo $formDisabled ? ' disabled-link' : ''; ?>" id="registerLink"
                   href="<?php echo e(APP_BASE_URL . '/register.php'); ?>"
                   <?php echo $formDisabled ? 'aria-disabled="true" tabindex="-1"' : ''; ?>>
                    Please register here
                </a>
            </p>
        <?php endif; ?>
    </section>
</section>

<?php render_page_end(); ?>
