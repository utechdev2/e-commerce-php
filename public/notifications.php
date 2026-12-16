<?php
declare(strict_types=1);

use App\Core\Security;

$services = require dirname(__DIR__) . '/app/bootstrap.php';
$pdo = ($services['database'])();
$config = $services['config'];
Security::startSession();

$user = $_SESSION['customer_user'] ?? null;
if (!is_array($user) || empty($user['id'])) {
    header('Location: login.php');
    exit;
}
$uid = (int) $user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Security::requireCsrf();
    $id = filter_input(INPUT_POST, 'notification_id', FILTER_VALIDATE_INT);

    if ($id) {
        $statement = $pdo->prepare(
            "UPDATE in_app_notifications SET read_at = COALESCE(read_at, CURRENT_TIMESTAMP)
             WHERE id = :id AND audience = 'customer' AND user_id = :uid"
        );
        $statement->execute(['id' => $id, 'uid' => $uid]);
    } elseif (($_POST['action'] ?? '') === 'read_all') {
        $statement = $pdo->prepare(
            "UPDATE in_app_notifications SET read_at = CURRENT_TIMESTAMP
             WHERE audience = 'customer' AND user_id = :uid AND read_at IS NULL"
        );
        $statement->execute(['uid' => $uid]);
    }
    header('Location: notifications.php');
    exit;
}

$statement = $pdo->prepare(
    "SELECT id, notification_type, title, message, target_url, read_at, created_at
     FROM in_app_notifications WHERE audience = 'customer' AND user_id = :uid
     ORDER BY created_at DESC LIMIT 150"
);
$statement->execute(['uid' => $uid]);
$items = $statement->fetchAll();

$total = count($items);
$unread = count(array_filter($items, static fn (array $item): bool => $item['read_at'] === null));
$read = $total - $unread;
$latestNotificationId = $items ? (int) max(array_column($items, 'id')) : 0;

function note_e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function note_icon(string $type): string
{
    return match (true) {
        str_contains($type, 'order') => '▤',
        str_contains($type, 'stock') => '◈',
        str_contains($type, 'ship'), str_contains($type, 'deliver') => '↗',
        default => '✳',
    };
}

$base = rtrim((string) $config['app']['base_url'], '/');
?>
<!doctype html>
<html lang="en">
<head>
    <link rel="icon" type="image/svg+xml" href="<?= htmlspecialchars(rtrim((string) ($config['app']['base_url'] ?? ''), '/'), ENT_QUOTES, 'UTF-8') ?>/favicon.svg?v=20261216-premium">

    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Notifications — <?= note_e($config['app']['name']) ?></title>
    <link rel="stylesheet" href="<?= $base ?>/assets/css/app.css?v=20261216-premium">
    <link rel="stylesheet" href="<?= $base ?>/assets/css/shop.css?v=20261216-premium">
</head>
<body data-notifications-endpoint="notifications-feed.php" data-notification-unread="<?= $unread ?>" data-notification-last-id="<?= $latestNotificationId ?>">
<header class="site-header">
    <a class="brand" href="index.php"><?= note_e($config['app']['name']) ?></a>
    <nav class="main-nav" id="main-nav"><a href="account.php">My account</a><a href="cart.php">Your bag</a></nav>
    <a class="header-action" href="account.php">Back to account</a>
<button class="menu-toggle" type="button" aria-label="Open navigation menu" aria-controls="main-nav" aria-expanded="false"><span></span><span></span><span></span></button></header>

<main class="notifications-page">
    <section class="notifications-hero">
        <div>
            <p class="eyebrow">YOUR PERSONAL INBOX</p>
            <h1>Stay in the <em>know.</em></h1>
            <p>Order progress and important updates, all in one place.</p>
        </div>
        <div class="notifications-hero-mark" aria-hidden="true">✳</div>
    </section>

    <section class="notification-summary" aria-label="Notification summary">
        <div><span>All updates</span><strong><?= $total ?></strong></div>
        <div><span>Unread</span><strong data-live-unread data-live-unread-display="always"><?= $unread ?></strong></div>
        <div><span>Already read</span><strong><?= $read ?></strong></div>
    </section>

    <section class="notification-inbox">
        <div class="notification-toolbar">
            <div>
                <p class="eyebrow">INBOX</p>
                <h2>Your notifications</h2>
            </div>
            <?php if ($unread > 0): ?>
                <form method="post">
                    <input type="hidden" name="_csrf" value="<?= note_e(Security::csrfToken()) ?>">
                    <input type="hidden" name="action" value="read_all">
                    <button class="notification-read-all" type="submit">Mark all as read <span>↗</span></button>
                </form>
            <?php endif; ?>
        </div>

        <?php if ($total > 0): ?>
            <div class="notification-controls">
                <div class="notification-tabs" role="group" aria-label="Filter notifications">
                    <button type="button" class="is-active" data-notification-filter="all">All <span><?= $total ?></span></button>
                    <button type="button" data-notification-filter="unread">Unread <strong data-live-unread><?= $unread ?></strong></button>
                    <button type="button" data-notification-filter="read">Read <span><?= $read ?></span></button>
                </div>
                <label class="notification-search">
                    <span aria-hidden="true">⌕</span>
                    <input type="search" id="notification-search" placeholder="Search your updates…" autocomplete="off">
                </label>
            </div>

            <div class="notification-feed" id="notification-feed">
                <?php foreach ($items as $item):
                    $isUnread = $item['read_at'] === null;
                    $type = (string) $item['notification_type'];
                    $searchText = strtolower($item['title'] . ' ' . $item['message'] . ' ' . $type);
                ?>
                    <article class="notification-card <?= $isUnread ? 'is-unread' : 'is-read' ?>"
                        data-notification-state="<?= $isUnread ? 'unread' : 'read' ?>"
                        data-notification-search="<?= note_e($searchText) ?>">
                        <div class="notification-card-icon"><?= note_e(note_icon($type)) ?></div>
                        <div class="notification-card-content">
                            <div class="notification-card-meta">
                                <span class="notification-type"><?= note_e(str_replace(['_', '-'], ' ', $type)) ?></span>
                                <time datetime="<?= note_e(date(DATE_ATOM, strtotime($item['created_at']))) ?>"><?= note_e(date('d M Y · H:i', strtotime($item['created_at']))) ?></time>
                            </div>
                            <h3><?= note_e($item['title']) ?></h3>
                            <p><?= note_e($item['message']) ?></p>
                            <div class="notification-card-actions">
                                <?php if (!empty($item['target_url'])): ?>
                                    <a class="notification-open-link" href="<?= note_e($item['target_url']) ?>">View details <span>↗</span></a>
                                <?php endif; ?>
                                <?php if ($isUnread): ?>
                                    <form method="post">
                                        <input type="hidden" name="_csrf" value="<?= note_e(Security::csrfToken()) ?>">
                                        <input type="hidden" name="notification_id" value="<?= (int) $item['id'] ?>">
                                        <button class="notification-mark-read" type="submit">Mark as read</button>
                                    </form>
                                <?php else: ?>
                                    <span class="notification-read-label">✓ Read</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php if ($isUnread): ?><span class="notification-unread-dot" aria-label="Unread"></span><?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
            <p class="notification-no-results" id="notification-no-results" hidden>No notifications match that search.</p>
            <p class="notification-feed-footnote">Showing your latest <?= $total ?> notifications.</p>
        <?php else: ?>
            <div class="notification-empty">
                <span>✳</span>
                <h2>Your inbox is clear.</h2>
                <p>When something important happens with your orders, you’ll find the update here.</p>
                <a class="primary-action" href="index.php">Explore the store <span>↗</span></a>
            </div>
        <?php endif; ?>
    </section>
</main>

<footer>
    <span><?= note_e($config['app']['name']) ?></span>
    <span>Thoughtfully selected. Made for everyday.</span>
</footer>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const feed = document.getElementById('notification-feed');
    if (!feed) return;
    const cards = [...feed.querySelectorAll('.notification-card')];
    const tabs = [...document.querySelectorAll('[data-notification-filter]')];
    const search = document.getElementById('notification-search');
    const empty = document.getElementById('notification-no-results');
    let filter = 'all';

    const applyFilters = () => {
        const query = (search?.value || '').trim().toLowerCase();
        let visible = 0;
        cards.forEach(card => {
            const stateMatches = filter === 'all' || card.dataset.notificationState === filter;
            const searchMatches = !query || (card.dataset.notificationSearch || '').includes(query);
            const show = stateMatches && searchMatches;
            card.hidden = !show;
            if (show) visible++;
        });
        empty.hidden = visible !== 0;
    };

    tabs.forEach(tab => tab.addEventListener('click', () => {
        filter = tab.dataset.notificationFilter;
        tabs.forEach(item => item.classList.toggle('is-active', item === tab));
        applyFilters();
    }));
    search?.addEventListener('input', applyFilters);
});
</script>
<script src="assets/js/app.js" defer></script>
</body>
</html>
