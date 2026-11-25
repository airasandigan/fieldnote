<?php
declare(strict_types=1);

require_once __DIR__ . '/php/bootstrap.php';

const JOURNAL_TAGS = ['General', 'Daily', 'Reflection', 'Gratitude'];

if (is_post()) {
    require_login(true);
    verify_csrf(null, true);

    $data = read_json_body();
    $action = (string) ($data['action'] ?? '');
    $id = safe_int($data['id'] ?? 0);
    $pdo = db();
    $userId = (string) $_SESSION['user_id'];

    $fetchNote = static function (PDO $pdo, int $noteId, string $ownerId): ?array {
        $stmt = $pdo->prepare(
            'SELECT id, title, body, tag, is_pinned,
                    UNIX_TIMESTAMP(created_at) AS created_ts,
                    UNIX_TIMESTAMP(updated_at) AS updated_ts
             FROM notes WHERE id = ? AND user_id = ?'
        );
        $stmt->execute([$noteId, $ownerId]);
        $row = $stmt->fetch();

        if (!$row) {
            return null;
        }

        return [
            'id'         => (int) $row['id'],
            'title'      => (string) $row['title'],
            'body'       => decrypt_sensitive((string) $row['body']),
            'tag'        => (string) $row['tag'],
            'is_pinned'  => (bool) $row['is_pinned'],
            'created_ts' => (int) $row['created_ts'],
            'updated_ts' => (int) $row['updated_ts'],
        ];
    };

    if ($action === 'create' || $action === 'update') {
        $title = trim((string) ($data['title'] ?? ''));
        $body = trim((string) ($data['body'] ?? ''));
        $tag = (string) ($data['tag'] ?? 'General');

        if (!in_array($tag, JOURNAL_TAGS, true)) {
            $tag = 'General';
        }
        if ($title === '' && $body === '') {
            json_response(['success' => false, 'message' => 'Write a title or something in the entry first.'], 400);
        }
        if (mb_strlen($title) > 150) {
            json_response(['success' => false, 'message' => 'The title is too long (150 characters max).'], 400);
        }
        if (mb_strlen($body) > 20000) {
            json_response(['success' => false, 'message' => 'The entry is too long (20,000 characters max).'], 400);
        }

        $storedBody = $body === '' ? '' : encrypt_sensitive($body);

        if ($action === 'create') {
            $stmt = $pdo->prepare('INSERT INTO notes (user_id, title, body, tag) VALUES (?, ?, ?, ?)');
            $stmt->execute([$userId, $title, $storedBody, $tag]);
            $id = (int) $pdo->lastInsertId();
        } else {
            $stmt = $pdo->prepare('UPDATE notes SET title = ?, body = ?, tag = ? WHERE id = ? AND user_id = ?');
            $stmt->execute([$title, $storedBody, $tag, $id, $userId]);
        }

        $note = $fetchNote($pdo, $id, $userId);
        if ($note === null) {
            json_response(['success' => false, 'message' => 'Entry not found.'], 404);
        }

        json_response(['success' => true, 'note' => $note]);
    }

    if ($action === 'pin') {
        $stmt = $pdo->prepare(
            'UPDATE notes SET is_pinned = 1 - is_pinned, updated_at = updated_at
             WHERE id = ? AND user_id = ?'
        );
        $stmt->execute([$id, $userId]);

        $note = $fetchNote($pdo, $id, $userId);
        if ($note === null) {
            json_response(['success' => false, 'message' => 'Entry not found.'], 404);
        }

        json_response(['success' => true, 'note' => $note]);
    }

    if ($action === 'delete') {
        $stmt = $pdo->prepare('DELETE FROM notes WHERE id = ? AND user_id = ?');
        $stmt->execute([$id, $userId]);
        json_response(['success' => true]);
    }

    json_response(['success' => false, 'message' => 'Unknown action.'], 400);
}

require_login();

$pdo = db();
$userId = (string) $_SESSION['user_id'];
$user = current_user();

if ($user === null) {
    destroy_session();
    redirect('login.php');
}

$stmt = $pdo->prepare(
    'SELECT id, title, body, tag, is_pinned,
            UNIX_TIMESTAMP(created_at) AS created_ts,
            UNIX_TIMESTAMP(updated_at) AS updated_ts
     FROM notes WHERE user_id = ?
     ORDER BY is_pinned DESC, updated_at DESC'
);
$stmt->execute([$userId]);
$notes = [];

foreach ($stmt->fetchAll() as $row) {
    $notes[] = [
        'id'         => (int) $row['id'],
        'title'      => (string) $row['title'],
        'body'       => decrypt_sensitive((string) $row['body']),
        'tag'        => (string) $row['tag'],
        'is_pinned'  => (bool) $row['is_pinned'],
        'created_ts' => (int) $row['created_ts'],
        'updated_ts' => (int) $row['updated_ts'],
    ];
}

$firstName = trim((string) ($user['first_name'] ?? ''));
$lastName = trim((string) ($user['last_name'] ?? ''));
$displayName = trim($firstName . ' ' . $lastName);
if ($displayName === '') {
    $displayName = (string) $user['username'];
}

$email = (string) $user['email'];
$initials = mb_strtoupper(mb_substr($firstName !== '' ? $firstName : (string) $user['username'], 0, 1));

$birthdateValue = (string) ($user['birthdate'] ?? '');
$birthdateLabel = $birthdateValue !== '' ? pht($birthdateValue, 'M j, Y') : 'Not provided';
$liveAge = 0;
if ($birthdateValue !== '') {
    try {
        $liveAge = (new DateTimeImmutable($birthdateValue))->diff(new DateTimeImmutable('today'))->y;
    } catch (Throwable $exception) {
        $liveAge = (int) $user['age'];
    }
}

$wordCount = static function (string $text): int {
    $trimmed = trim($text);
    return $trimmed === '' ? 0 : count(preg_split('/\s+/', $trimmed) ?: []);
};

$weekAgo = time() - (7 * 86400);
$weekCount = 0;
$words = 0;
$days = [];

foreach ($notes as $note) {
    if ($note['created_ts'] >= $weekAgo) {
        $weekCount++;
    }
    $words += $wordCount($note['body']);
    $days[date('Y-m-d', $note['created_ts'])] = true;
}

$streak = 0;
$cursor = new DateTimeImmutable('today');
if (!isset($days[$cursor->format('Y-m-d')])) {
    $cursor = $cursor->modify('-1 day');
}
while (isset($days[$cursor->format('Y-m-d')])) {
    $streak++;
    $cursor = $cursor->modify('-1 day');
}

$tagCounts = ['All' => count($notes)];
foreach (JOURNAL_TAGS as $tag) {
    $tagCounts[$tag] = 0;
}
foreach ($notes as $note) {
    if (isset($tagCounts[$note['tag']])) {
        $tagCounts[$note['tag']]++;
    }
}

$notesJson = json_encode($notes, json_flags());
$initials = e($initials);
$displayName = e($displayName);
$email = e($email);

render_page_start('Dashboard', 'dashboard', [
    'body_class' => 'page-dashboard',
    'scripts'    => ['js/common.js', 'js/dashboard.js'],
    'body_data'  => [
        'csrf'            => csrf_token(),
        'idle-seconds'    => (int) seed_param('idle_timeout_seconds'),
        'last-activity'   => time(),
        'ping-url'        => APP_BASE_URL . '/session_ping.php',
        'logout-url'      => APP_BASE_URL . '/logout.php',
        'login-url'       => APP_BASE_URL . '/login.php',
    ],
]);
?>

<div class="dash-shell">
    <aside class="panel dash-sidebar">
        <button class="button button-full" id="newNoteButton" type="button">+ New entry</button>

        <p class="side-label">Journal sections</p>
        <div class="filter-list" id="filterList">
            <?php foreach ($tagCounts as $tagName => $tagCount): ?>
                <button class="filter-button<?php echo $tagName === 'All' ? ' active' : ''; ?>" type="button" data-filter="<?php echo e($tagName); ?>">
                    <span class="filter-name">
                        <span class="dot dot-<?php echo e(strtolower($tagName === 'All' ? 'all' : $tagName)); ?>"></span>
                        <?php echo e($tagName === 'All' ? 'All entries' : $tagName); ?>
                    </span>
                    <span class="count"><?php echo (int) $tagCount; ?></span>
                </button>
            <?php endforeach; ?>
        </div>

        <div class="side-account">
            <p><?php echo $email; ?></p>
            <span class="signed">Signed in</span>
        </div>
    </aside>

    <main class="panel dash-main">
        <div class="dash-top">
            <div>
                <p class="eyebrow">Your journal</p>
                <h1>Good to see you, <?php echo $displayName; ?>.</h1>
                <p class="lede" id="dashboardLede">
                    <?php echo $notes === []
                        ? 'Your notebook is open and ready. Start a fresh entry whenever a thought is worth keeping.'
                        : 'Pick up where you left off, or start a fresh entry whenever a thought is worth keeping.'; ?>
                </p>
            </div>
            <div class="button-row">
                <span class="user-chip"><span class="avatar"><?php echo $initials; ?></span><?php echo $displayName; ?></span>
            </div>
        </div>

        <div class="stats-grid">
            <div class="stat-card">
                <p class="stat-label">Entries</p>
                <p class="stat-value" id="statTotal"><?php echo count($notes); ?></p>
            </div>
            <div class="stat-card">
                <p class="stat-label">This week</p>
                <p class="stat-value" id="statWeek"><?php echo $weekCount; ?></p>
            </div>
            <div class="stat-card">
                <p class="stat-label">Words written</p>
                <p class="stat-value" id="statWords"><?php echo number_format($words); ?></p>
            </div>
            <div class="stat-card">
                <p class="stat-label">Day streak</p>
                <p class="stat-value" id="statStreak"><?php echo $streak; ?></p>
            </div>
        </div>

        <div class="profile-strip" aria-label="Your account">
            <div class="profile-item"><span>Full name</span><strong><?php echo e($displayName); ?></strong></div>
            <div class="profile-item"><span>Birthdate</span><strong><?php echo e($birthdateLabel); ?></strong></div>
            <div class="profile-item"><span>Age</span><strong><?php echo $liveAge > 0 ? (int) $liveAge : 'Not provided'; ?></strong></div>
            <div class="profile-item"><span>Username</span><strong><?php echo e((string) $user['username']); ?></strong></div>
            <div class="profile-item"><span>Email</span><strong><?php echo $email; ?></strong></div>
            <div class="profile-item"><span>Member since</span><strong><?php echo e(pht((string) $user['created_at'], 'M j, Y')); ?></strong></div>
            <div class="profile-item"><span>Consent recorded</span><strong><?php echo e(pht((string) $user['consent_at'], 'M j, Y')); ?></strong></div>
        </div>

        <div class="toolbar">
            <input class="input" id="noteSearch" type="search" placeholder="Search your journal…" autocomplete="off">
            <select class="input" id="noteSort" aria-label="Sort entries">
                <option value="updated">Recently edited</option>
                <option value="created">Newest first</option>
                <option value="oldest">Oldest first</option>
                <option value="title">Title A–Z</option>
            </select>
        </div>

        <p class="section-title" id="sectionTitle">All entries</p>

        <div id="noteList">
            <?php if ($notes === []): ?>
                <div class="empty-state">
                    <h3>A blank page, ready when you are</h3>
                    <p>Write your first entry — what happened today, a thought, or something you want to remember.</p>
                    <button class="button" type="button" data-new-note>+ Write your first entry</button>
                </div>
            <?php else: ?>
                <div class="note-grid" id="serverNoteGrid">
                    <?php foreach ($notes as $note): ?>
                        <article class="note-card<?php echo $note['is_pinned'] ? ' pinned' : ''; ?>" data-note-id="<?php echo (int) $note['id']; ?>">
                            <div class="note-top">
                                <span class="tag">
                                    <span class="dot dot-<?php echo e(strtolower($note['tag'])); ?>"></span>
                                    <?php echo e($note['tag']); ?>
                                </span>
                            </div>
                            <h3 class="note-title"><?php echo e($note['title'] !== '' ? $note['title'] : 'Untitled'); ?></h3>
                            <?php if ($note['body'] !== ''): ?>
                                <p class="note-body"><?php echo e($note['body']); ?></p>
                            <?php endif; ?>
                            <div class="note-foot">
                                <span><?php echo e(date('M j', $note['updated_ts'])); ?> · <?php echo $wordCount($note['body']); ?> words</span>
                                <span class="icon-buttons" aria-hidden="true">
                                    <button class="icon-button<?php echo $note['is_pinned'] ? ' on' : ''; ?>" type="button" data-action="pin" data-id="<?php echo (int) $note['id']; ?>" aria-label="Pin entry">
                                        <svg viewBox="0 0 24 24"><path d="M12 17v5"/><path d="M9 3h6l-1 6 3 4H7l3-4z"/></svg>
                                    </button>
                                    <button class="icon-button" type="button" data-action="edit" data-id="<?php echo (int) $note['id']; ?>" aria-label="Edit entry">
                                        <svg viewBox="0 0 24 24"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg>
                                    </button>
                                    <button class="icon-button danger" type="button" data-action="delete" data-id="<?php echo (int) $note['id']; ?>" aria-label="Delete entry">
                                        <svg viewBox="0 0 24 24"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M6 6l1 14h10l1-14"/></svg>
                                    </button>
                                </span>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </main>
</div>

<div id="notesData" hidden data-notes="<?php echo e((string) $notesJson); ?>"></div>

<div class="modal-overlay" id="editorOverlay">
    <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="editorHeading">
        <h2 id="editorHeading">New entry</h2>
        <input class="input" id="editorTitle" type="text" maxlength="150" placeholder="Give it a title">
        <select class="input" id="editorTag" aria-label="Journal section">
            <?php foreach (JOURNAL_TAGS as $tag): ?>
                <option value="<?php echo e($tag); ?>"><?php echo e($tag); ?></option>
            <?php endforeach; ?>
        </select>
        <textarea class="input" id="editorBody" placeholder="Write what happened today…"></textarea>
        <div class="modal-meta">
            <span id="editorWordCount">0 words</span>
            <span>Tip: Ctrl + Enter to save</span>
        </div>
        <p class="field-error" id="editorError" role="alert"></p>
        <div class="modal-meta">
            <button class="button button-secondary" id="editorCancel" type="button">Cancel</button>
            <button class="button" id="editorSave" type="button">Save entry</button>
        </div>
    </div>
</div>

<div class="modal-overlay" id="deleteOverlay">
    <div class="modal-card small" role="dialog" aria-modal="true" aria-labelledby="deleteHeading">
        <h2 id="deleteHeading">Delete this entry?</h2>
        <p class="muted">This cannot be undone.</p>
        <div class="modal-meta">
            <button class="button button-secondary" id="deleteCancel" type="button">Keep it</button>
            <button class="button button-danger" id="deleteConfirm" type="button">Delete</button>
        </div>
    </div>
</div>

<div class="toast" id="toast" role="status" aria-live="polite"></div>

<div class="idle-warning" id="idleWarning" role="alert">
    <h2>Still there?</h2>
    <p>You will be signed out in <strong class="lockout-countdown" id="idleCountdown">10</strong> seconds because the page has been idle.</p>
    <button class="button button-gold" id="idleStay" type="button">Stay signed in</button>
</div>

<?php render_page_end(); ?>
