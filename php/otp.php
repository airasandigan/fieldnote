<?php
declare(strict_types=1);

const OTP_PURPOSES = ['register', 'login', 'reset'];
const OTP_MAX_ATTEMPTS = 3;
const OTP_RESEND_COOLDOWN = 60;
const OTP_RESEND_WINDOW_MINUTES = 15;
const OTP_MAX_RESENDS = 3;

function generate_otp_code(): string
{
    return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
}

function otp_purpose_label(string $purpose): string
{
    return match ($purpose) {
        'register' => 'Verify your account',
        'login'    => 'Your log-in code',
        'reset'    => 'Password reset code',
        default    => 'Your verification code',
    };
}

function invalidate_otps(string $userId, string $purpose): void
{
    $stmt = db()->prepare(
        'UPDATE otps SET consumed_at = NOW()
         WHERE user_id = ? AND purpose = ? AND consumed_at IS NULL'
    );
    $stmt->execute([$userId, $purpose]);
}

/**
 * @return array{cooldown:int, resends_used:int, resends_left:int, limited:bool}
 */
function otp_resend_state(string $userId, string $purpose): array
{
    $stmt = db()->prepare(
        'SELECT MAX(created_at) AS last_created
         FROM otps WHERE user_id = ? AND purpose = ?'
    );
    $stmt->execute([$userId, $purpose]);
    $lastCreated = $stmt->fetch()['last_created'] ?? null;

    $cooldown = 0;
    if ($lastCreated !== null) {
        $cooldown = max(0, OTP_RESEND_COOLDOWN - (time() - (int) strtotime((string) $lastCreated)));
    }

    $stmt = db()->prepare(
        'SELECT COUNT(*) AS sent
         FROM otps
         WHERE user_id = ? AND purpose = ?
           AND created_at >= DATE_SUB(NOW(), INTERVAL ' . OTP_RESEND_WINDOW_MINUTES . ' MINUTE)'
    );
    $stmt->execute([$userId, $purpose]);
    $sent = (int) ($stmt->fetch()['sent'] ?? 0);

    $resendsUsed = max(0, $sent - 1);
    $resendsLeft = max(0, OTP_MAX_RESENDS - $resendsUsed);

    return [
        'cooldown'      => $cooldown,
        'resends_used'  => $resendsUsed,
        'resends_left'  => $resendsLeft,
        'limited'       => $resendsUsed >= OTP_MAX_RESENDS,
    ];
}

/**
 * Creates and emails a fresh OTP. Any previous unconsumed code for the same
 * purpose is cancelled first, so only one code can ever be active.
 *
 * @return array{code:string, expiry:string, sent:bool, cooldown:int}
 */
function otp_issue(array $user, string $purpose): array
{
    if (!in_array($purpose, OTP_PURPOSES, true)) {
        throw new InvalidArgumentException('Invalid OTP purpose.');
    }

    $userId = (string) $user['user_id'];
    $minutes = (int) seed_param('otp_expiry_minutes');
    $code = generate_otp_code();
    $expiry = date('Y-m-d H:i:s', time() + ($minutes * 60));
    $hash = password_hash($code, PASSWORD_DEFAULT);

    invalidate_otps($userId, $purpose);

    $stmt = db()->prepare(
        'INSERT INTO otps
            (user_id, purpose, code_hash, expires_at, attempts, consumed_at, ip_address, created_at)
         VALUES (?, ?, ?, ?, 0, NULL, ?, NOW())'
    );
    $stmt->execute([$userId, $purpose, $hash, $expiry, client_ip()]);

    $sent = otp_send_email($user, $purpose, $code, $expiry);

    if ($sent) {
        log_event(
            'OTP_SENT',
            (string) $user['username'],
            $userId,
            otp_purpose_label($purpose) . ' code sent; expires at ' . pht($expiry)
        );
    }

    return [
        'code'     => $code,
        'expiry'   => $expiry,
        'sent'     => $sent,
        'cooldown' => OTP_RESEND_COOLDOWN,
    ];
}

/**
 * @return array{ok:bool, message:string, canceled:bool}
 */
function otp_verify(string $userId, string $purpose, string $code, string $usernameTyped): array
{
    $stmt = db()->prepare(
        'SELECT * FROM otps
         WHERE user_id = ? AND purpose = ?
         ORDER BY id DESC LIMIT 1'
    );
    $stmt->execute([$userId, $purpose]);
    $otp = $stmt->fetch();

    $fail = static function (string $message, bool $canceled = false) use ($usernameTyped, $userId, $purpose): array {
        log_event('OTP_FAILED', $usernameTyped, $userId, ucfirst($purpose) . ' OTP failed: ' . $message);
        return ['ok' => false, 'message' => $message, 'canceled' => $canceled];
    };

    if (!$otp) {
        return $fail('The code is incorrect or expired. Request a new one.');
    }

    if (!empty($otp['consumed_at'])) {
        return $fail('That code has already been used. Request a new one.', true);
    }

    if (strtotime((string) $otp['expires_at']) <= time()) {
        $stmt = db()->prepare('UPDATE otps SET consumed_at = NOW() WHERE id = ?');
        $stmt->execute([(int) $otp['id']]);
        return $fail('The code has expired. Request a new one.', true);
    }

    if ((int) $otp['attempts'] >= OTP_MAX_ATTEMPTS) {
        $stmt = db()->prepare('UPDATE otps SET consumed_at = NOW() WHERE id = ?');
        $stmt->execute([(int) $otp['id']]);
        return $fail('Too many wrong codes. Request a new one.', true);
    }

    if (!password_verify($code, (string) $otp['code_hash'])) {
        $attempts = (int) $otp['attempts'] + 1;
        $canceled = $attempts >= OTP_MAX_ATTEMPTS;

        $stmt = db()->prepare(
            'UPDATE otps SET attempts = ?, consumed_at = ? WHERE id = ?'
        );
        $stmt->execute([$attempts, $canceled ? now() : null, (int) $otp['id']]);

        if ($canceled) {
            return $fail('Too many wrong codes. Request a new one.', true);
        }

        $left = OTP_MAX_ATTEMPTS - $attempts;
        return $fail('The code is incorrect. ' . $left . ' attempt' . ($left === 1 ? '' : 's') . ' left.');
    }

    $stmt = db()->prepare('UPDATE otps SET consumed_at = NOW(), attempts = attempts + 1 WHERE id = ?');
    $stmt->execute([(int) $otp['id']]);

    return ['ok' => true, 'message' => 'Code accepted.', 'canceled' => false];
}

function otp_send_email(array $user, string $purpose, string $code, string $expiry): bool
{
    $label = otp_purpose_label($purpose);
    $expiryLabel = pht($expiry, 'F j, Y g:i A') . ' PHT';
    $subject = APP_NAME . ' — ' . $label;

    $text = APP_NAME . "\n"
        . $label . "\n\n"
        . "Hello " . (trim((string) ($user['first_name'] ?? '')) !== '' ? $user['first_name'] : $user['username']) . ",\n\n"
        . "Your 6-digit code is: " . $code . "\n\n"
        . "This code expires at " . $expiryLabel . ".\n\n"
        . "If you did not request this code, ignore this email and consider changing your password.\n\n"
        . "For your safety, this message never contains your password and never logs you in directly.";

    $html = '<p><strong>' . e(APP_NAME) . ' — ' . e($label) . '</strong></p>'
        . '<p>Hello ' . e(trim((string) ($user['first_name'] ?? '')) !== '' ? (string) $user['first_name'] : (string) $user['username']) . ',</p>'
        . '<p>Your 6-digit code is:</p>'
        . '<p style="font-size:28px;font-weight:700;letter-spacing:6px;">' . e($code) . '</p>'
        . '<p>This code expires at <strong>' . e($expiryLabel) . '</strong>.</p>'
        . '<p>If you did not request this code, ignore this email and consider changing your password.</p>'
        . '<p>For your safety, this message never contains your password and never logs you in directly.</p>';

    return send_email((string) $user['email'], $subject, $text, $html);
}
