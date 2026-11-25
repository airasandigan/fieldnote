<?php
declare(strict_types=1);

/**
 * IT 107 Monitoring Script
 *
 * Usage: php scripts/monitor.php
 *
 * Reads the last 24 hours of the append-only activity log, detects four
 * attack patterns, writes deduplicated findings to security_flags, and prints
 * a summary to the console.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo "Page Not Found";
    exit;
}

require_once dirname(__DIR__) . '/php/bootstrap.php';

$pdo = db();
$threshold = (int) seed_param('ip_block_threshold');

$since = date('Y-m-d H:i:s', time() - (24 * 3600));

$countStmt = $pdo->prepare('SELECT COUNT(*) AS total FROM activity_log WHERE created_at >= ?');
$countStmt->execute([$since]);
$scanned = (int) ($countStmt->fetch()['total'] ?? 0);

$stmt = $pdo->prepare(
    'SELECT id, event_type, username_typed, user_id, ip_address, details, created_at
     FROM activity_log
     WHERE created_at >= ?
     ORDER BY created_at ASC, id ASC'
);
$stmt->execute([$since]);
$events = $stmt->fetchAll();

$findings = [];

// ---------------------------------------------------------------------------
// Pattern 1 — one IP at or above the fixed threshold, across any usernames
// ---------------------------------------------------------------------------
$byIp = [];
foreach ($events as $event) {
    if ($event['event_type'] !== 'LOGIN_FAILED') {
        continue;
    }

    $ip = (string) $event['ip_address'];
    if (!isset($byIp[$ip])) {
        $byIp[$ip] = ['failures' => 0, 'usernames' => []];
    }

    $byIp[$ip]['failures']++;
    if ($event['username_typed'] !== null && $event['username_typed'] !== '') {
        $byIp[$ip]['usernames'][(string) $event['username_typed']] = true;
    }
}

foreach ($byIp as $ip => $info) {
    if ($info['failures'] < $threshold) {
        continue;
    }

    $userCount = count($info['usernames']);
    $findings[] = [
        'pattern'  => 'IP over threshold',
        'target'   => $ip,
        'severity' => 'HIGH',
        'details'  => sprintf('%d failures, %d username%s', $info['failures'], $userCount, $userCount === 1 ? '' : 's'),
        'report'   => sprintf('[HIGH] %-20s %-15s %d failures, %d usernames', 'IP over threshold', $ip, $info['failures'], $userCount),
    ];
}

// ---------------------------------------------------------------------------
// Pattern 2 — one account attacked from 3 or more different IPs
// ---------------------------------------------------------------------------
$byUser = [];
foreach ($events as $event) {
    if ($event['event_type'] !== 'LOGIN_FAILED') {
        continue;
    }

    $username = trim((string) ($event['username_typed'] ?? ''));
    if ($username === '') {
        continue;
    }

    if (!isset($byUser[$username])) {
        $byUser[$username] = ['ips' => [], 'failures' => 0];
    }

    $byUser[$username]['ips'][(string) $event['ip_address']] = true;
    $byUser[$username]['failures']++;
}

foreach ($byUser as $username => $info) {
    $ipCount = count($info['ips']);

    if ($ipCount < 3) {
        continue;
    }

    $findings[] = [
        'pattern'  => 'Account targeted',
        'target'   => $username,
        'severity' => 'MEDIUM',
        'details'  => sprintf('failures from %d IPs', $ipCount),
        'report'   => sprintf('[MED ] %-20s %-15s failures from %d IPs', 'Account targeted', $username, $ipCount),
    ];
}

// ---------------------------------------------------------------------------
// Pattern 3 — 5 or more OTP_FAILED for one account inside 10 minutes
// ---------------------------------------------------------------------------
$otpRows = [];
foreach ($events as $event) {
    if ($event['event_type'] !== 'OTP_FAILED') {
        continue;
    }

    $key = $event['user_id'] !== null && $event['user_id'] !== ''
        ? 'id:' . $event['user_id']
        : 'name:' . (string) $event['username_typed'];

    if (!isset($otpRows[$key])) {
        $otpRows[$key] = [
            'username' => (string) ($event['username_typed'] ?? $event['user_id'] ?? 'unknown'),
            'times'    => [],
        ];
    }

    $otpRows[$key]['times'][] = (int) strtotime((string) $event['created_at']);
    if ($event['username_typed'] !== null && $event['username_typed'] !== '') {
        $otpRows[$key]['username'] = (string) $event['username_typed'];
    }
}

foreach ($otpRows as $row) {
    $times = $row['times'];
    sort($times);
    $best = 0;
    $start = 0;

    for ($end = 0; $end < count($times); $end++) {
        while ($times[$end] - $times[$start] > 600) {
            $start++;
        }

        $windowCount = $end - $start + 1;
        if ($windowCount > $best) {
            $best = $windowCount;
        }
    }

    if ($best < 5) {
        continue;
    }

    $findings[] = [
        'pattern'  => 'OTP guessing',
        'target'   => $row['username'],
        'severity' => 'MEDIUM',
        'details'  => sprintf('%d wrong OTPs in 10 min', $best),
        'report'   => sprintf('[MED ] %-20s %-15s %d wrong OTPs in 10 min', 'OTP guessing', $row['username'], $best),
    ];
}

// ---------------------------------------------------------------------------
// Pattern 4 — a successful log-in between 12:00 AM and 5:00 AM PHT
// ---------------------------------------------------------------------------
$offHours = [];
foreach ($events as $event) {
    if ($event['event_type'] !== 'LOGIN_SUCCESS') {
        continue;
    }

    $timestamp = strtotime((string) $event['created_at']);
    if ($timestamp === false || (int) date('G', $timestamp) >= 5) {
        continue;
    }

    $username = (string) ($event['username_typed'] ?? $event['user_id'] ?? 'unknown');
    $key = $username . '|' . date('Y-m-d', $timestamp);

    if (!isset($offHours[$key])) {
        $offHours[$key] = [
            'username' => $username,
            'time'     => pht((string) $event['created_at'], 'M j, Y g:i A'),
        ];
    }
}

foreach ($offHours as $row) {
    $findings[] = [
        'pattern'  => 'Off-hours log-in',
        'target'   => $row['username'],
        'severity' => 'MEDIUM',
        'details'  => 'LOGIN_SUCCESS at ' . $row['time'] . ' PHT',
        'report'   => sprintf('[MED ] %-20s %-15s LOGIN_SUCCESS at %s PHT', 'Off-hours log-in', $row['username'], $row['time']),
    ];
}

// ---------------------------------------------------------------------------
// Write flags without duplicating the same pattern + target on the same day
// ---------------------------------------------------------------------------
$insert = $pdo->prepare(
    'INSERT IGNORE INTO security_flags (flag_date, pattern, target, severity, details, created_at)
     VALUES (CURDATE(), ?, ?, ?, ?, NOW())'
);

$newFlags = 0;
$existingFlags = 0;

foreach ($findings as $finding) {
    $insert->execute([
        $finding['pattern'],
        truncate_text($finding['target'], 100),
        $finding['severity'],
        $finding['details'],
    ]);

    if ($insert->rowCount() > 0) {
        $newFlags++;
    } else {
        $existingFlags++;
    }
}

// ---------------------------------------------------------------------------
// Console report
// ---------------------------------------------------------------------------
echo "IT 107 Monitoring Report  -  " . date('Y-m-d H:i') . " PHT\n";
echo "Scanned: " . number_format($scanned) . " events (last 24 hours)\n";

foreach ($findings as $finding) {
    echo $finding['report'] . "\n";
}

if ($findings === []) {
    echo "No attack patterns detected.\n";
}

echo "New flags written: " . $newFlags . "      Already flagged today: " . $existingFlags . "\n";
