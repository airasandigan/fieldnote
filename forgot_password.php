<?php
declare(strict_types=1);

require_once __DIR__ . '/php/bootstrap.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

$stage = (string) ($_SESSION['_reset_stage'] ?? 'identify');
$resetUsername = (string) ($_SESSION['_reset_username'] ?? '');
$resetUserId = (string) ($_SESSION['_reset_user_id'] ?? '');
$selectedQuestion = (string) ($_SESSION['_reset_question'] ?? '');
$error = '';
$ipRemaining = ip_block_remaining(client_ip());
$lockoutRemaining = 0;
$resetUser = $resetUserId !== '' ? find_user_by_id((int) $resetUserId) : null;

// Real accounts see only the three questions they chose at registration.
// A nonexistent username gets a deterministic plausible set so the screen
// does not reveal whether the account exists.
$resetQuestions = [];
if ($resetUser !== null) {
    $resetQuestions = security_questions_for_user((string) $resetUser['user_id']);
} elseif ($resetUsername !== '') {
    $resetQuestions = fake_security_questions($resetUsername);
}

if (is_post() && $ipRemaining <= 0) {
    verify_csrf(trim(post('username')) !== '' ? trim(post('username')) : $resetUsername);

    $action = post('action', 'identify');

    if ($action === 'restart') {
        unset(
            $_SESSION['_reset_stage'],
            $_SESSION['_reset_username'],
            $_SESSION['_reset_user_id'],
            $_SESSION['_reset_question'],
            $_SESSION['_reset_otp_started'],
            $_SESSION['_reset_authorized_user_id'],
            $_SESSION['_reset_authorized_username'],
            $_SESSION['_reset_authorized_at'],
            $_SESSION['_reset_token']
        );
        redirect('forgot_password.php');
    }

    if ($action === 'identify') {
        $stage = 'identify';
        $resetUsername = trim(post('username'));

        if ($resetUsername === '') {
            $error = 'Please enter your username.';
        } elseif (!captcha_validate(post('captcha'), $resetUsername)) {
            $error = 'The CAPTCHA answer is incorrect. Please try again.';
        } else {
            $user = find_user_by_username($resetUsername);

            $_SESSION['_reset_stage'] = 'answer';
            $_SESSION['_reset_username'] = $resetUsername;
            $_SESSION['_reset_user_id'] = $user !== null ? (string) $user['user_id'] : '';
            $_SESSION['_reset_question'] = '';

            log_event('RESET_REQUESTED', $resetUsername, $user['user_id'] ?? null, 'Forgot Password started.');

            redirect('forgot_password.php');
        }
    } elseif ($action === 'answer') {
        $stage = 'answer';
        $selectedQuestion = trim(post('question'));

        $validQuestions = array_column($resetQuestions, 'code');
        $answer = trim(post('answer'));
        $confirmAnswer = trim(post('confirm_answer'));

        $answerError = validate_security_answer($answer);
        $confirmError = validate_security_answer($confirmAnswer);

        if (!in_array($selectedQuestion, $validQuestions, true)) {
            $error = 'Please choose one of your security questions.';
        } elseif ($answerError !== '') {
            $error = $answerError;
        } elseif ($confirmError !== '') {
            $error = $confirmError;
        } elseif ($answer !== $confirmAnswer) {
            $error = 'Answers do not match.';
        } elseif ($resetUser === null) {
            // The username did not exist. Behave exactly like a wrong answer,
            // after the same format and match checks a real account receives.
            record_failed_login(null, $resetUsername, 'Wrong security answer in Forgot Password.');
            $error = 'The answer you entered is incorrect.';
        } else {
            $lockoutRemaining = account_lockout_remaining($resetUser);

            if ($lockoutRemaining <= 0 && !empty($resetUser['locked_until'])) {
                reset_expired_lockout((string) $resetUser['user_id']);
                $resetUser['failed_attempts'] = 0;
                $resetUser['locked_until'] = null;
            }

            if ($lockoutRemaining > 0) {
                $error = 'Too many failed attempts. Try again in ' . $lockoutRemaining . ' seconds.';
            } else {
                $stmt = db()->prepare(
                    'SELECT answer_hash FROM security_answers WHERE user_id = ? AND question_code = ? LIMIT 1'
                );
                $stmt->execute([$resetUser['user_id'], $selectedQuestion]);
                $storedAnswer = $stmt->fetch();

                $answerOk = $storedAnswer !== false
                    && password_verify(strtolower($answer), (string) $storedAnswer['answer_hash']);

                if (!$answerOk) {
                    $result = record_failed_login($resetUser, (string) $resetUser['username'], 'Wrong security answer in Forgot Password.');
                    $lockoutRemaining = (int) $result['lockout_remaining'];
                    $error = 'The answer you entered is incorrect.';
                } else {
                    $_SESSION['_reset_question'] = $selectedQuestion;
                    $_SESSION['_reset_stage'] = 'otp';
                    $_SESSION['_reset_user_id'] = (string) $resetUser['user_id'];
                    $_SESSION['_reset_username'] = (string) $resetUser['username'];

                    $state = otp_resend_state((string) $resetUser['user_id'], 'reset');
                    if ($state['cooldown'] <= 0) {
                        $otp = otp_issue($resetUser, 'reset');
                        if (!$otp['sent']) {
                            flash('error', 'The answer was correct, but the reset code could not be emailed. Use Resend OTP.');
                        }
                    }

                    redirect('forgot_password.php');
                }
            }
        }
    } elseif ($action === 'verify_otp') {
        $stage = 'otp';

        if ($resetUser === null) {
            unset($_SESSION['_reset_stage'], $_SESSION['_reset_user_id'], $_SESSION['_reset_username']);
            flash('error', 'The reset request expired. Please start again.');
            redirect('forgot_password.php');
        }

        $code = preg_replace('/\D/', '', post('otp')) ?? '';

        if (strlen($code) !== 6) {
            $error = 'Enter the 6-digit code from the email.';
        } else {
            $result = otp_verify((string) $resetUser['user_id'], 'reset', $code, (string) $resetUser['username']);

            if ($result['ok']) {
                $_SESSION['_reset_authorized_user_id'] = (string) $resetUser['user_id'];
                $_SESSION['_reset_authorized_username'] = (string) $resetUser['username'];
                $_SESSION['_reset_authorized_at'] = time();
                $_SESSION['_reset_token'] = bin2hex(random_bytes(32));

                unset(
                    $_SESSION['_reset_stage'],
                    $_SESSION['_reset_user_id'],
                    $_SESSION['_reset_username'],
                    $_SESSION['_reset_question'],
                    $_SESSION['_reset_otp_started']
                );

                redirect('change_password.php');
            }

            $error = $result['message'];
        }
    } elseif ($action === 'resend_otp') {
        $stage = 'otp';

        if ($resetUser === null) {
            unset($_SESSION['_reset_stage'], $_SESSION['_reset_user_id'], $_SESSION['_reset_username']);
            flash('error', 'The reset request expired. Please start again.');
            redirect('forgot_password.php');
        }

        $state = otp_resend_state((string) $resetUser['user_id'], 'reset');

        if ($state['limited']) {
            $error = 'You have reached the limit of 3 resends in 15 minutes.';
        } elseif ($state['cooldown'] > 0) {
            $error = 'Please wait ' . $state['cooldown'] . ' seconds before requesting another code.';
        } else {
            $otp = otp_issue($resetUser, 'reset');
            if ($otp['sent']) {
                flash('success', 'A new password reset code was sent to ' . mask_email((string) $resetUser['email']) . '.');
            } else {
                flash('error', 'The code could not be emailed. Please try again.');
            }
            redirect('forgot_password.php');
        }
    }
}

if ($stage === 'answer') {
    $resetUser = $resetUserId !== '' ? find_user_by_id((int) $resetUserId) : null;

    if ($resetUser !== null) {
        $lockoutRemaining = account_lockout_remaining($resetUser);
    }
} elseif ($stage === 'otp') {
    $resetUser = $resetUserId !== '' ? find_user_by_id((int) $resetUserId) : null;

    if ($resetUser === null) {
        unset($_SESSION['_reset_stage'], $_SESSION['_reset_user_id'], $_SESSION['_reset_username']);
        flash('error', 'The reset request expired. Please start again.');
        redirect('forgot_password.php');
    }
}

$resendState = ['cooldown' => 0, 'resends_left' => 3, 'limited' => false];
$expiryLabel = '';

if ($stage === 'otp' && $resetUser !== null) {
    $resendState = otp_resend_state((string) $resetUser['user_id'], 'reset');

    $stmt = db()->prepare(
        "SELECT expires_at, consumed_at FROM otps
         WHERE user_id = ? AND purpose = 'reset'
         ORDER BY id DESC LIMIT 1"
    );
    $stmt->execute([$resetUser['user_id']]);
    $latestOtp = $stmt->fetch();

    if ($latestOtp && empty($latestOtp['consumed_at'])) {
        $expiryLabel = pht((string) $latestOtp['expires_at'], 'g:i A');
    }
}

$formDisabled = $lockoutRemaining > 0 || $ipRemaining > 0;

render_page_start('Forgot Password', 'forgot', [
    'body_class' => 'page-forgot',
    'scripts'    => ['js/common.js', 'js/forgot.js'],
    'body_data'  => [
        'lockout-remaining' => $lockoutRemaining,
        'ip-remaining'      => $ipRemaining,
        'resend-cooldown'   => $resendState['cooldown'],
    ],
]);
?>

<section class="auth-layout">
    <aside class="auth-intro">
        <p class="eyebrow">Account recovery</p>
        <h1>Recover access without <em>weakening</em> the account.</h1>
        <p class="quote">
            One question, one email code, one new password. Every step is checked on the server.
        </p>
        <p class="meta">Fieldnote Ã‚Â· Forgot Password</p>
    </aside>

    <section class="auth-form-panel">
        <ol class="step-list" aria-label="Recovery steps">
            <li class="<?php echo $stage === 'identify' ? 'active' : 'done'; ?>">1 Ã‚Â· Identify</li>
            <li class="<?php echo $stage === 'answer' ? 'active' : ($stage === 'otp' ? 'done' : ''); ?>">2 Ã‚Â· Answer</li>
            <li class="<?php echo $stage === 'otp' ? 'active' : ''; ?>">3 Ã‚Â· OTP</li>
        </ol>

        <?php if ($ipRemaining > 0): ?>
            <div class="notice notice-danger lockout-box" id="ipBlockBox" data-remaining="<?php echo (int) $ipRemaining; ?>">
                Too many failed attempts from this network. Try again in
                <span class="lockout-countdown" id="ipBlockCountdown"><?php echo (int) $ipRemaining; ?></span> seconds.
            </div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="notice notice-danger"><?php echo e($error); ?></div>
        <?php endif; ?>

        <?php if ($stage === 'identify'): ?>
            <div class="form-heading">
                <p class="eyebrow">Step 1</p>
                <h2>Find your account.</h2>
                <p>Enter your username and solve the CAPTCHA. We never say whether a username exists.</p>
            </div>

            <form method="post" action="<?php echo e(APP_BASE_URL . '/forgot_password.php'); ?>" novalidate>
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="identify">

                <div class="field-group">
                    <label class="field-label" for="forgotUsername">Username <span class="required-mark">*</span></label>
                    <input class="input" type="text" id="forgotUsername" name="username"
                           value="<?php echo e($resetUsername); ?>" maxlength="<?php echo (int) seed_param('max_username'); ?>"
                           autocomplete="username" placeholder="Your username"
                           <?php echo $formDisabled ? 'disabled' : ''; ?> required>
                </div>

                <div class="field-group">
                    <label class="field-label" for="forgotCaptcha">CAPTCHA <span class="required-mark">*</span></label>
                    <div class="captcha-row">
                        <img class="captcha-image" id="captchaImage"
                             src="<?php echo e(APP_BASE_URL . '/captcha.php?t=' . time()); ?>"
                             alt="CAPTCHA image. Use the refresh button if it is unclear." width="230" height="76">
                        <button class="captcha-refresh" type="button" id="captchaRefresh" <?php echo $formDisabled ? 'disabled' : ''; ?>>Refresh image</button>
                        <input class="input captcha-input" type="text" id="forgotCaptcha" name="captcha"
                               maxlength="6" autocomplete="off" placeholder="6 characters"
                               <?php echo $formDisabled ? 'disabled' : ''; ?> required>
                    </div>
                </div>

                <button class="button button-full" type="submit" <?php echo $formDisabled ? 'disabled' : ''; ?>>Continue</button>
            </form>


        <?php elseif ($stage === 'answer'): ?>
            <div class="form-heading">
                <p class="eyebrow">Step 2</p>
                <h2>Choose the following question.</h2>
                <p>
                    Account: <strong><?php echo e($resetUsername); ?></strong>.
                    All three questions below belong to this sign-in flow.
                </p>
            </div>

            <?php if ($lockoutRemaining > 0): ?>
                <div class="notice notice-danger lockout-box" id="lockoutBox" data-remaining="<?php echo (int) $lockoutRemaining; ?>">
                    Too many failed attempts. Try again in
                    <span class="lockout-countdown" id="lockoutCountdown"><?php echo (int) $lockoutRemaining; ?></span> seconds.
                </div>
            <?php endif; ?>

            <form method="post" action="<?php echo e(APP_BASE_URL . '/forgot_password.php'); ?>" novalidate>
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="answer">

                <div class="question-choice" role="radiogroup" aria-label="Choose a security question">
                    <?php foreach ($resetQuestions as $index => $question): ?>
                        <label class="question-option">
                            <input type="radio" name="question" value="<?php echo e($question['code']); ?>"
                                <?php echo ($selectedQuestion === $question['code']) ? 'checked' : ''; ?>
                                <?php echo ($index === 0 && $selectedQuestion === '') ? 'checked' : ''; ?>
                                <?php echo $formDisabled ? 'disabled' : ''; ?>>
                            <span><?php echo e($question['text']); ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>

                <div class="field-group">
                    <label class="field-label" for="resetAnswer">Your Answer <span class="required-mark">*</span></label>
                    <input class="input" type="text" id="resetAnswer" name="answer" maxlength="50"
                           autocomplete="off" placeholder="Your answer"
                           <?php echo $formDisabled ? 'disabled' : ''; ?> required>
                    <small class="field-hint">2–50 letters and spaces. Case is ignored.</small>
                </div>

                <div class="field-group">
                    <label class="field-label" for="resetConfirmAnswer">Re-enter Answer <span class="required-mark">*</span></label>
                    <input class="input" type="text" id="resetConfirmAnswer" name="confirm_answer" maxlength="50"
                           autocomplete="off" placeholder="Re-enter your answer"
                           <?php echo $formDisabled ? 'disabled' : ''; ?> required>
                </div>

                <button class="button button-full" type="submit" <?php echo $formDisabled ? 'disabled' : ''; ?>>Check answer and send OTP</button>
            </form>

            <form method="post" action="<?php echo e(APP_BASE_URL . '/forgot_password.php'); ?>" class="mt-12">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="restart">
                <button class="inline-toggle" type="submit">Use a different account</button>
            </form>

        <?php elseif ($stage === 'otp' && $resetUser !== null): ?>
            <div class="form-heading">
                <p class="eyebrow">Step 3</p>
                <h2>Enter the reset code.</h2>
                <p>
                    We sent a 6-digit code to <strong><?php echo e(mask_email((string) $resetUser['email'])); ?></strong>.
                    <?php if ($expiryLabel !== ''): ?>
                        It expires at <?php echo e($expiryLabel); ?> PHT.
                    <?php endif; ?>
                </p>
            </div>

            <?php if (config('mail.driver') === 'file'): ?>
                <div class="notice notice-info">
                    Local demo mail is enabled. The code was saved to the local mailbox.
                    <a class="text-link" href="<?php echo e(local_mailbox_url(true, (string) $resetUser['email'])); ?>" target="_blank" rel="noopener">Open the local mailbox</a>.
                </div>
            <?php endif; ?>

            <?php if ($resendState['limited']): ?>
                <div class="notice notice-warning">Resend limit reached (3 resends in 15 minutes).</div>
            <?php endif; ?>

            <form method="post" action="<?php echo e(APP_BASE_URL . '/forgot_password.php'); ?>" novalidate>
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="verify_otp">

                <div class="field-group">
                    <label class="field-label" for="resetOtp">6-digit code <span class="required-mark">*</span></label>
                    <input class="input otp-input" type="text" id="resetOtp" name="otp" maxlength="6" inputmode="numeric"
                           autocomplete="one-time-code" placeholder="000000" required autofocus>
                </div>

                <button class="button button-full" type="submit">Verify and open Change Password</button>
            </form>

            <form method="post" action="<?php echo e(APP_BASE_URL . '/forgot_password.php'); ?>" class="resend-row" novalidate>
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

            <form method="post" action="<?php echo e(APP_BASE_URL . '/forgot_password.php'); ?>">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="restart">
                <button class="inline-toggle" type="submit">Start over</button>
            </form>
        <?php endif; ?>

        <p class="auth-switch">
            Remembered your password?
            <a href="<?php echo e(APP_BASE_URL . '/login.php'); ?>">Back to sign in</a>
        </p>
    </section>
</section>

<?php render_page_end(); ?>
