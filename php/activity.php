<?php
declare(strict_types=1);

/**
 * Append-only activity log. No function in this project updates or deletes a
 * row in activity_log.
 */
function log_event(string $eventType, ?string $usernameTyped, int|string|null $userId, string $details = ''): void
{
    try {
        $stmt = db()->prepare(
            'INSERT INTO activity_log
                (event_type, username_typed, user_id, ip_address, user_agent, details, created_at)
             VALUES (?, ?, ?, ?, ?, ?, NOW())'
        );

        $stmt->execute([
            truncate_text($eventType, 40),
            $usernameTyped === null ? null : truncate_text($usernameTyped, 100),
            $userId === null || $userId === '' ? null : (int) $userId,
            client_ip(),
            user_agent(),
            truncate_text($details, 4000),
        ]);
    } catch (Throwable $exception) {
        error_log('Could not write activity log: ' . $exception->getMessage());
    }
}

/**
 * Records one failed sign-in (wrong username OR wrong password), applies the
 * 3-attempt account lockout and the per-IP threshold, and sends the owner
 * alerts. The caller must show only "Invalid username or password." to the
 * person making the attempt.
 *
 * @return array{tier:int, attempts:int, locked_until:?string, lockout_remaining:int, ip_blocked:bool}
 */
function record_failed_login(?array $user, string $usernameTyped, string $reason = 'Invalid username or password.'): array
{
    $ip = client_ip();

    log_event('LOGIN_FAILED', $usernameTyped, $user['user_id'] ?? null, $reason);
    $ipWasBlocked = register_ip_failure($ip);

    if ($user === null) {
        return [
            'tier'              => 0,
            'attempts'          => 0,
            'locked_until'      => null,
            'lockout_remaining' => 0,
            'ip_blocked'        => $ipWasBlocked,
        ];
    }

    $userId = (string) $user['user_id'];

    $stmt = db()->prepare('UPDATE users SET failed_attempts = failed_attempts + 1 WHERE user_id = ?');
    $stmt->execute([$userId]);

    $stmt = db()->prepare('SELECT failed_attempts, alert_tier FROM users WHERE user_id = ?');
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    $attempts = (int) ($row['failed_attempts'] ?? 0);
    $alertTier = (int) ($row['alert_tier'] ?? 0);

    $tiers = seed_params()['lockout_tiers'];
    $tier = 0;
    $lockedUntil = null;

    // One policy only: after 3 failures the account is locked for 15 seconds.
    // Once the lockout expires, the counter is reset so the user gets three
    // fresh attempts.
    $threshold = (int) array_key_first($tiers);
    $seconds = (int) ($tiers[$threshold] ?? 0);

    if ($threshold > 0 && $attempts >= $threshold) {
        $tier = 1;
        $lockedUntil = date('Y-m-d H:i:s', time() + $seconds);

        $stmt = db()->prepare('UPDATE users SET locked_until = ? WHERE user_id = ?');
        $stmt->execute([$lockedUntil, $userId]);

        log_event(
            'LOCKOUT_TIER_1',
            $usernameTyped,
            $userId,
            sprintf('%d consecutive failures; account locked for %d seconds.', $attempts, $seconds)
        );

        if ($alertTier < 1) {
            $sent = send_lockout_alert($user, $attempts);
            if ($sent) {
                $stmt = db()->prepare('UPDATE users SET alert_tier = 1 WHERE user_id = ?');
                $stmt->execute([$userId]);
            }
        }
    }

    return [
        'tier'              => $tier,
        'attempts'          => $attempts,
        'locked_until'      => $lockedUntil,
        'lockout_remaining' => $lockedUntil === null ? 0 : max(0, strtotime($lockedUntil) - time()),
        'ip_blocked'        => $ipWasBlocked,
    ];
}

/**
 * Reset after a complete password + OTP login or a completed password reset.
 */
function reset_login_failures(string $userId): void
{
    $stmt = db()->prepare(
        'UPDATE users
         SET failed_attempts = 0, locked_until = NULL, alert_tier = 0
         WHERE user_id = ?'
    );
    $stmt->execute([$userId]);
}

/**
 * After the 15-second lockout expires, give the account three fresh attempts.
 * The alert tier is kept so the owner is not emailed again for the same tier.
 */
function reset_expired_lockout(string $userId): void
{
    $stmt = db()->prepare(
        'UPDATE users
         SET failed_attempts = 0, locked_until = NULL
         WHERE user_id = ?'
    );
    $stmt->execute([$userId]);
}

function account_lockout_remaining(array $user): int
{
    if (empty($user['locked_until'])) {
        return 0;
    }

    return max(0, (int) strtotime((string) $user['locked_until']) - time());
}

function send_lockout_alert(array $user, int $failures): bool
{
    $subject = 'Failed sign-in attempts on your account';
    $when = date('F j, Y g:i A') . ' PHT';
    $ip = client_ip();
    $agent = user_agent();
    $resetLink = APP_BASE_URL . '/forgot_password.php';

    $text = "Fieldnote security alert\n\n"
        . "Your account ({$user['username']}) reached the lockout limit after {$failures} consecutive failed sign-in attempts.\n\n"
        . "Date and time: {$when}\n"
        . "IP address: {$ip}\n"
        . "Browser/device: {$agent}\n\n"
        . "If this was not you, reset your password now: {$resetLink}\n\n"
        . "For your safety, this message never contains the attempted password or your real password.";

    $html = '<p><strong>Fieldnote security alert</strong></p>'
        . '<p>Your account (' . e((string) $user['username']) . ') reached <strong>the lockout limit</strong> after '
        . $failures . ' consecutive failed sign-in attempts.</p>'
        . '<ul>'
        . '<li>Date and time: ' . e($when) . '</li>'
        . '<li>IP address: ' . e($ip) . '</li>'
        . '<li>Browser/device: ' . e($agent) . '</li>'
        . '</ul>'
        . '<p><a href="' . e($resetLink) . '">If this was not you, reset your password now.</a></p>';

    $sent = send_email((string) $user['email'], $subject, $text, $html);

    if ($sent) {
        log_event(
            'ALERT_EMAIL_SENT',
            (string) $user['username'],
            (string) $user['user_id'],
            'Lockout alert emailed to the account owner.'
        );
    } else {
        error_log('Lockout alert email could not be sent for ' . $user['username']);
    }

    return $sent;
}

function send_password_changed_alert(array $user): bool
{
    $subject = 'Your password was changed';
    $when = date('F j, Y g:i A') . ' PHT';
    $ip = client_ip();
    $agent = user_agent();

    $text = "Fieldnote security notice\n\n"
        . "The password for your account ({$user['username']}) was changed successfully.\n\n"
        . "Date and time: {$when}\n"
        . "IP address: {$ip}\n"
        . "Browser/device: {$agent}\n\n"
        . "If this was not you, reset your password immediately.\n\n"
        . "This message never contains your real password.";

    $html = '<p><strong>Fieldnote security notice</strong></p>'
        . '<p>The password for your account (' . e((string) $user['username']) . ') was changed successfully.</p>'
        . '<ul>'
        . '<li>Date and time: ' . e($when) . '</li>'
        . '<li>IP address: ' . e($ip) . '</li>'
        . '<li>Browser/device: ' . e($agent) . '</li>'
        . '</ul>'
        . '<p>If this was not you, reset your password immediately.</p>';

    $sent = send_email((string) $user['email'], $subject, $text, $html);

    if ($sent) {
        log_event(
            'ALERT_EMAIL_SENT',
            (string) $user['username'],
            (string) $user['user_id'],
            'Password-changed alert emailed to the account owner.'
        );
    } else {
        error_log('Password-changed alert email could not be sent for ' . $user['username']);
    }

    return $sent;
}
