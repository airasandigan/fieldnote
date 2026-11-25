<?php
declare(strict_types=1);

require_once __DIR__ . '/php/bootstrap.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

$errors = [];
$formError = '';
$silentSuccess = false;

if (is_post()) {
    // Honeypot: a real person never sees or fills this field.
    if (trim(post('company_website')) !== '') {
        log_event('HONEYPOT_TRIGGERED', truncate_text(trim(post('username')), 100), null, 'Hidden registration field was filled; registration silently refused.');
        $silentSuccess = true;
    } else {
        verify_csrf(trim(post('username')));

        $validation = validate_registration($_POST);
        $errors = $validation['errors'];
        $data = $validation['data'];

        if (!captcha_validate(post('captcha'), trim(post('username')))) {
            $errors['captcha'] = 'The CAPTCHA answer is incorrect. Please try again.';
        }

        if (!errors_exist($errors)) {
            $pdo = db();

            try {
                $pdo->beginTransaction();

                $passwordHash = password_hash($data['password'], PASSWORD_DEFAULT);

                $stmt = $pdo->prepare(
                    "INSERT INTO users
                        (first_name, last_name, birthdate, age, email, username, password_hash,
                         consent_at, is_verified, verified_at, failed_attempts, locked_until, alert_tier)
                     VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), 0, NULL, 0, NULL, 0)"
                );
                $stmt->execute([
                    $data['first_name'],
                    $data['last_name'],
                    $data['birthdate'],
                    $data['age'],
                    $data['email'],
                    $data['username'],
                    $passwordHash,
                ]);

                $userId = (int) $pdo->lastInsertId();

                $answerStmt = $pdo->prepare(
                    'INSERT INTO security_answers (user_id, question_code, question_text, answer_hash)
                     VALUES (?, ?, ?, ?)'
                );

                foreach ($data['questions'] as $slot => $question) {
                    $answerStmt->execute([
                        $userId,
                        $question['code'],
                        $question['text'],
                        password_hash($data['answers'][$slot], PASSWORD_DEFAULT),
                    ]);
                }

                $history = $pdo->prepare('INSERT INTO password_history (user_id, password_hash) VALUES (?, ?)');
                $history->execute([$userId, $passwordHash]);

                $pdo->commit();
            } catch (PDOException $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                $message = $exception->getMessage();

                if ((int) ($exception->errorInfo[1] ?? 0) === 1062) {
                    if (str_contains($message, 'uq_users_email')) {
                        $errors['email'] = 'This email is already registered.';
                    } elseif (str_contains($message, 'uq_users_username')) {
                        $errors['username'] = 'This username is already taken.';
                    } else {
                        $formError = 'Some of those details are already registered. Please check the email and username.';
                    }
                } else {
                    error_log('Registration failed: ' . $message);
                    $formError = 'Something went wrong while creating the account. Please try again.';
                }
            }

            if (!errors_exist($errors) && $formError === '') {
                $userId = $userId ?? (int) ($data['user_id'] ?? 0);
                $user = find_user_by_id($userId);

                if ($user !== null) {
                    log_event('REGISTERED', (string) $user['username'], (string) $user['user_id'], 'New account saved; awaiting email verification.');

                    $otp = otp_issue($user, 'register');

                    $_SESSION['_pending_verify_id'] = (int) $user['user_id'];
                    $_SESSION['_pending_verify_username'] = $user['username'];
                    $_SESSION['_pending_verify_email'] = $user['email'];
                    $_SESSION['_pending_verify_at'] = time();

                    if (!$otp['sent']) {
                        flash('info', 'Your account was created, but the email could not be sent. Use Resend OTP on the next page.');
                    }

                    redirect('verify.php');
                }
            }
        }
    }
}

$v = static fn (string $key, string $default = ''): string => e(old_value($_POST, $key, $default));
$minUser = (int) seed_param('min_username');
$maxUser = (int) seed_param('max_username');
$minPass = (int) seed_param('min_password');
$maxName = (int) seed_param('max_name');
$questionBank = question_bank();
$pendingVerify = !empty($_SESSION['_pending_verify_id']);

// Re-open the step that contains the first server-side error.
$stepFields = [
    1 => ['first_name', 'last_name', 'birthdate'],
    2 => ['email', 'username', 'password', 'confirm_password'],
    3 => ['question_A', 'question_B', 'question_C', 'answer_A', 'answer_B', 'answer_C'],
    4 => ['captcha', 'privacy_consent'],
];
$initialStep = 1;
$stepFound = false;

foreach ($stepFields as $step => $keys) {
    foreach ($keys as $key) {
        if (($errors[$key] ?? '') !== '') {
            $initialStep = $step;
            $stepFound = true;
            break 2;
        }
    }
}

if (!$stepFound && $formError !== '') {
    $initialStep = 4;
}

render_page_start('Register', 'register', [
    'body_class' => 'page-register',
    'scripts'    => ['js/common.js', 'js/strength.js', 'js/register.js'],
]);
?>

<section class="auth-layout">
    <aside class="auth-intro">
        <p class="eyebrow">Create your private journal</p>
        <h1>Every journal starts with a <em>verified</em> identity.</h1>
        <p class="quote">
            "A few honest lines about today are enough to begin."
        </p>
        <p class="meta">Fieldnote · Secure Registration</p>
    </aside>

    <section class="auth-form-panel">
        <div class="form-heading">
            <p class="eyebrow">Registration</p>
            <h2>Start your journal.</h2>
            <p>Fields marked <span class="required-mark">*</span> are required. Errors appear under their own field.</p>
        </div>

        <?php if ($pendingVerify): ?>
            <div class="notice notice-info mb-18">
                A verification code is already waiting for an unverified account.
                <a class="text-link" href="<?php echo e(APP_BASE_URL . '/verify.php'); ?>">Enter the code</a>.
            </div>
        <?php endif; ?>

        <?php if ($silentSuccess): ?>
            <div class="notice notice-success">
                <strong>Registration received.</strong>
                If the details are valid, check your email for a verification code.
            </div>
            <p class="auth-switch"><a href="<?php echo e(APP_BASE_URL . '/login.php'); ?>">Go to sign in</a></p>
        <?php else: ?>

            <?php if ($formError !== ''): ?>
                <div class="notice notice-danger"><?php echo e($formError); ?></div>
            <?php endif; ?>

            <form method="post" action="<?php echo e(APP_BASE_URL . '/register.php'); ?>" id="registerForm"
                  data-register-wizard data-initial-step="<?php echo (int) $initialStep; ?>" novalidate>
                <?php echo csrf_field(); ?>

                <div class="hp-field" aria-hidden="true">
                    <label for="companyWebsite">Company website</label>
                    <input type="text" id="companyWebsite" name="company_website" tabindex="-1" autocomplete="off" placeholder="Company website">
                </div>

                <ol class="step-list register-steps" aria-label="Registration steps">
                    <li data-step-label="1">1 &middot; Personal</li>
                    <li data-step-label="2">2 &middot; Account</li>
                    <li data-step-label="3">3 &middot; Questions</li>
                    <li data-step-label="4">4 &middot; Finish</li>
                </ol>

                <div class="form-grid">
                    <fieldset class="reg-step" data-step="1" aria-labelledby="regStep1Heading">
                        <div class="section-divider">
                            <h2 id="regStep1Heading" tabindex="-1">Personal details</h2>
                            <p>Your name, birthdate and age.</p>
                        </div>

                    <div class="field-group">
                        <label class="field-label" for="firstName">First Name <span class="required-mark">*</span></label>
                        <input class="<?php echo e(input_class($errors, 'first_name')); ?>" type="text" id="firstName" name="first_name"
                               value="<?php echo $v('first_name'); ?>" maxlength="<?php echo $maxName; ?>" autocomplete="given-name"
                               placeholder="Your first name" required>
                        <?php echo field_error($errors, 'first_name'); ?>
                    </div>

                    <div class="field-group">
                        <label class="field-label" for="lastName">Last Name <span class="required-mark">*</span></label>
                        <input class="<?php echo e(input_class($errors, 'last_name')); ?>" type="text" id="lastName" name="last_name"
                               value="<?php echo $v('last_name'); ?>" maxlength="<?php echo $maxName; ?>" autocomplete="family-name"
                               placeholder="Your last name" required>
                        <?php echo field_error($errors, 'last_name'); ?>
                    </div>

                    <div class="field-group">
                        <label class="field-label" for="birthdate">Birthdate <span class="required-mark">*</span></label>
                        <input class="<?php echo e(input_class($errors, 'birthdate')); ?>" type="date" id="birthdate" name="birthdate"
                               value="<?php echo $v('birthdate'); ?>" placeholder="Select your birthdate" required>
                        <?php echo field_error($errors, 'birthdate'); ?>
                    </div>

                    <div class="field-group">
                        <label class="field-label" for="age">Age <span class="optional-mark">read-only</span></label>
                        <input class="input" type="text" id="age" value="" readonly tabindex="-1" aria-readonly="true" placeholder="Auto-calculated">
                        <small class="field-hint">Calculated automatically from your birthdate.</small>
                    </div>

                        <div class="reg-step-nav">
                            <button class="button button-secondary" type="button" data-step-back hidden>Back</button>
                            <span class="reg-step-count">Step 1 of 4</span>
                            <button class="button" type="button" data-step-next>Continue</button>
                        </div>
                    </fieldset>

                    <fieldset class="reg-step" data-step="2" aria-labelledby="regStep2Heading">
                        <div class="section-divider">
                            <h2 id="regStep2Heading" tabindex="-1">Account</h2>
                            <p>Your email receives verification codes and security alerts.</p>
                        </div>

                    <div class="field-group">
                        <label class="field-label" for="email">Email <span class="required-mark">*</span></label>
                        <input class="<?php echo e(input_class($errors, 'email')); ?>" type="email" id="email" name="email"
                               value="<?php echo $v('email'); ?>" maxlength="100" autocomplete="email"
                               placeholder="you@example.com" required>
                        <small class="field-hint">Stored in lowercase. Use a real inbox you can open on demo day.</small>
                        <?php echo field_error($errors, 'email'); ?>
                    </div>

                    <div class="field-group">
                        <label class="field-label" for="username">Username <span class="required-mark">*</span></label>
                        <input class="<?php echo e(input_class($errors, 'username')); ?>" type="text" id="username" name="username"
                               value="<?php echo $v('username'); ?>" minlength="<?php echo $minUser; ?>" maxlength="<?php echo $maxUser; ?>"
                               autocomplete="username" placeholder="Choose a username" required>
                        <small class="field-hint"><?php echo $minUser; ?>–<?php echo $maxUser; ?> characters: letters and digits, starting with a letter.</small>
                        <p class="field-hint" id="usernameStatus" aria-live="polite"></p>
                        <?php echo field_error($errors, 'username'); ?>
                    </div>

                    <div class="field-group">
                        <div class="field-label">
                            <label for="password">Password <span class="required-mark">*</span></label>
                            <button class="inline-toggle" type="button" data-toggle-password="password"
                                    aria-controls="password" aria-pressed="false">Show Password</button>
                        </div>
                        <input class="<?php echo e(input_class($errors, 'password')); ?>" type="password" id="password" name="password"
                               minlength="<?php echo $minPass; ?>" maxlength="64" autocomplete="new-password"
                               placeholder="At least <?php echo $minPass; ?> characters" required>
                        <div class="strength" data-strength data-level="">
                            <div class="strength-bars">
                                <span></span><span></span><span></span>
                            </div>
                            <p class="strength-label" data-strength-label>
                                Use at least <?php echo $minPass; ?> characters with uppercase, lowercase, a number and a special character.
                            </p>
                        </div>
                        <?php echo field_error($errors, 'password'); ?>
                    </div>

                    <div class="field-group">
                        <div class="field-label">
                            <label for="confirmPassword">Re-enter Password <span class="required-mark">*</span></label>
                            <button class="inline-toggle" type="button" data-toggle-password="confirmPassword"
                                    aria-controls="confirmPassword" aria-pressed="false">Show Password</button>
                        </div>
                        <input class="<?php echo e(input_class($errors, 'confirm_password')); ?>" type="password" id="confirmPassword" name="confirm_password"
                               maxlength="64" autocomplete="new-password" placeholder="Re-enter your password" required>
                        <?php echo field_error($errors, 'confirm_password'); ?>
                    </div>

                        <div class="reg-step-nav">
                            <button class="button button-secondary" type="button" data-step-back>Back</button>
                            <span class="reg-step-count">Step 2 of 4</span>
                            <button class="button" type="button" data-step-next>Continue</button>
                        </div>
                    </fieldset>

                    <fieldset class="reg-step" data-step="3" aria-labelledby="regStep3Heading">
                        <div class="section-divider">
                            <h2 id="regStep3Heading" tabindex="-1">Security questions</h2>
                            <p>Choose three different questions from the question bank. Answers are hashed and converted to lowercase.</p>
                        </div>

                    <?php foreach (['A', 'B', 'C'] as $index => $slot): ?>
                        <div class="field-group">
                            <label class="field-label" for="question<?php echo e($slot); ?>">
                                Security question <?php echo $index + 1; ?> <span class="required-mark">*</span>
                            </label>
                            <select class="<?php echo e(input_class($errors, 'question_' . $slot)); ?>"
                                    id="question<?php echo e($slot); ?>" name="question_<?php echo e($slot); ?>" required>
                                <option value="">Select a question</option>
                                <?php foreach ($questionBank as $code => $text): ?>
                                    <option value="<?php echo e($code); ?>"<?php echo selected($v('question_' . $slot), $code); ?>><?php echo e($text); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php echo field_error($errors, 'question_' . $slot); ?>
                        </div>

                        <div class="field-group">
                            <label class="field-label" for="answer<?php echo e($slot); ?>">
                                Answer <?php echo $index + 1; ?> <span class="required-mark">*</span>
                            </label>
                            <input class="<?php echo e(input_class($errors, 'answer_' . $slot)); ?>"
                                   type="text" id="answer<?php echo e($slot); ?>" name="answer_<?php echo e($slot); ?>"
                                   maxlength="50" autocomplete="off" placeholder="Your answer" required>
                            <small class="field-hint">2–50 letters and spaces. “Bantay” and “bantay” are treated the same.</small>
                            <?php echo field_error($errors, 'answer_' . $slot); ?>
                        </div>
                    <?php endforeach; ?>

                        <div class="reg-step-nav">
                            <button class="button button-secondary" type="button" data-step-back>Back</button>
                            <span class="reg-step-count">Step 3 of 4</span>
                            <button class="button" type="button" data-step-next>Continue</button>
                        </div>
                    </fieldset>

                    <fieldset class="reg-step" data-step="4" aria-labelledby="regStep4Heading">
                        <div class="section-divider">
                            <h2 id="regStep4Heading" tabindex="-1">Finish your registration</h2>
                            <p>Solve the CAPTCHA and accept the Privacy Notice to create your account.</p>
                        </div>

                        <div class="field-group span-2">
                            <label class="field-label" for="captcha">CAPTCHA <span class="required-mark">*</span></label>
                            <div class="captcha-row">
                                <img class="captcha-image" id="captchaImage"
                                     src="<?php echo e(APP_BASE_URL . '/captcha.php?t=' . time()); ?>"
                                     alt="CAPTCHA image. Use the refresh button if it is unclear." width="230" height="76">
                                <button class="captcha-refresh" type="button" id="captchaRefresh">Refresh image</button>
                                <input class="<?php echo e(input_class($errors, 'captcha', 'captcha-input')); ?>" type="text" id="captcha" name="captcha"
                                       maxlength="6" autocomplete="off" placeholder="6 characters" required>
                            </div>
                            <small class="field-hint">Case-insensitive. A new image appears after every failed attempt.</small>
                            <?php echo field_error($errors, 'captcha'); ?>
                        </div>

                        <div class="field-group span-2">
                            <label class="checkbox-line" for="privacyConsent">
                                <input type="checkbox" id="privacyConsent" name="privacy_consent" value="1"<?php echo checked(!empty($_POST['privacy_consent'])); ?> required>
                                <span>
                                    I have read the <a href="<?php echo e(APP_BASE_URL . '/privacy.php'); ?>" target="_blank" rel="noopener">Privacy Notice</a>
                                    and agree to the collection and processing of my personal data in accordance with the
                                    Data Privacy Act of 2012 (RA 10173). <span class="required-mark">*</span>
                                </span>
                            </label>
                            <?php echo field_error($errors, 'privacy_consent'); ?>
                        </div>

                        <div class="reg-step-nav">
                            <button class="button button-secondary" type="button" data-step-back>Back</button>
                            <span class="reg-step-count">Step 4 of 4</span>
                            <button class="button" type="submit">Create account and send code</button>
                        </div>
                    </fieldset>

                    <noscript>
                        <div class="field-group span-2">
                            <button class="button button-full" type="submit">Create account and send code</button>
                        </div>
                    </noscript>
                </div>
            </form>

            <p class="auth-switch">
                Already keeping a notebook?
                <a href="<?php echo e(APP_BASE_URL . '/login.php'); ?>">Sign in</a>
            </p>
        <?php endif; ?>
    </section>
</section>

<?php render_page_end(); ?>
