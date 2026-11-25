<?php
declare(strict_types=1);

require_once __DIR__ . '/php/bootstrap.php';

// Local-only, token-protected development inbox. It is not a real email account.
$ip = client_ip();
$isLocal = in_array($ip, ['127.0.0.1', '::1'], true);
$expectedToken = (string) config('mailbox.token', '');
$sentToken = query('token');

if (!$isLocal || $expectedToken === '' || !hash_equals($expectedToken, $sentToken)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Page Not Found';
    exit;
}

header('X-Robots-Tag: noindex, nofollow');

$messages = list_local_mail(30);
$toFilter = trim(query('to'));
$view = query('view');
$selected = null;

if ($toFilter !== '') {
    $messages = array_values(array_filter(
        $messages,
        static fn (array $message): bool => strcasecmp($message['to'], $toFilter) === 0
    ));
}

if ($view !== '') {
    if ($view === 'latest') {
        $selected = $messages[0] ?? null;
    } else {
        $wanted = basename($view);
        foreach ($messages as $message) {
            if ($message['file'] === $wanted) {
                $selected = $message;
                break;
            }
        }
    }

    if ($selected === null) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'Message not found';
        exit;
    }
}

$bodyText = '';

if ($selected !== null) {
    $raw = (string) @file_get_contents($selected['path']);

    if (preg_match('/Content-Type: text\/plain; charset=UTF-8\r?\nContent-Transfer-Encoding: 8bit\r?\n\r?\n(.*?)\r?\n--/s', $raw, $match)) {
        $bodyText = trim($match[1]);
    } else {
        $parts = preg_split("/\r?\n\r?\n/", $raw, 2);
        $bodyText = trim($parts[1] ?? $raw);
    }
}

render_page_start('Local mailbox', '');
?>

<article class="panel prose-panel">
    <p class="eyebrow">Development only</p>
    <h1>Local mailbox</h1>
    <p class="lede">
        This is the local demo inbox. It is not a real email account. It shows the
        messages the app saved while <code>mail.driver</code> is set to
        <code>file</code>.
    </p>

    <?php if ($selected !== null): ?>
        <p><a class="text-link" href="<?php echo e(local_mailbox_url(false, $toFilter)); ?>">← Back to the mailbox</a></p>
        <div class="notice notice-info">
            <strong>To:</strong> <?php echo e($selected['to']); ?><br>
            <strong>Subject:</strong> <?php echo e($selected['subject']); ?><br>
            <strong>Saved:</strong> <?php echo e(date('M j, Y g:i A', $selected['modified'])); ?> PHT
        </div>
        <pre class="mail-body"><?php echo e($bodyText); ?></pre>
        <p><a class="button button-secondary" href="<?php echo e(local_mailbox_url(false, $toFilter)); ?>">Back to mailbox</a></p>
    <?php else: ?>
        <div class="notice notice-info">
            The latest email is always available at
            <a class="text-link" href="<?php echo e(local_mailbox_url(true, $toFilter)); ?>">the newest message</a>.
            <?php if ($toFilter !== ''): ?>
                Showing messages for <strong><?php echo e($toFilter); ?></strong>.
            <?php endif; ?>
        </div>

        <?php if ($messages === []): ?>
            <p>No local emails yet.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr><th>Saved</th><th>To</th><th>Subject</th><th></th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($messages as $message): ?>
                            <tr>
                                <td><?php echo e(date('M j, g:i A', $message['modified'])); ?></td>
                                <td><?php echo e($message['to']); ?></td>
                                <td><?php echo e($message['subject']); ?></td>
                                <td>
                                    <a class="text-link" href="<?php echo e(APP_BASE_URL . '/mailbox.php?token=' . urlencode($expectedToken) . '&view=' . urlencode($message['file']) . ($toFilter !== '' ? '&to=' . urlencode($toFilter) : '')); ?>">
                                        Open
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <p class="small muted">
        For real email delivery, set <code>mail.driver</code> to <code>smtp</code>
        in the private config and add the SMTP host, username and App Password.
    </p>
</article>

<?php render_page_end(); ?>
