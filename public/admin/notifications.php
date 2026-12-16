<?php
declare(strict_types=1);

use App\Core\Security;

require __DIR__ . '/_init.php';
$user = Security::requireAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Security::requireCsrf();
    $id = filter_input(INPUT_POST, 'notification_id', FILTER_VALIDATE_INT);

    if ($id) {
        $statement = $pdo->prepare(
            "UPDATE in_app_notifications SET read_at = COALESCE(read_at, CURRENT_TIMESTAMP)
             WHERE id = :id AND audience = 'admin'"
        );
        $statement->execute(['id' => $id]);
    } elseif (($_POST['action'] ?? '') === 'read_all') {
        $pdo->exec("UPDATE in_app_notifications SET read_at = CURRENT_TIMESTAMP WHERE audience = 'admin' AND read_at IS NULL");
    }
    header('Location: notifications.php');
    exit;
}

$items = $pdo->query(
    "SELECT n.id, n.notification_type, n.title, n.message, n.target_url, n.read_at, n.created_at,
            o.order_number
     FROM in_app_notifications n
     LEFT JOIN orders o ON o.id = n.related_order_id
     WHERE n.audience = 'admin'
     ORDER BY n.created_at DESC LIMIT 150"
)->fetchAll();
$total = count($items);
$unread = (int) $pdo->query("SELECT COUNT(*) FROM in_app_notifications WHERE audience = 'admin' AND read_at IS NULL")->fetchColumn();
$read = $total - min($total, $unread);

admin_header('Notifications', $user);
?>
<section class="admin-panel admin-notifications-page">
    <div class="panel-heading">
        <div>
            <p class="eyebrow">STORE ACTIVITY</p>
            <h2>Notifications</h2>
            <p class="table-subtext"><?= $unread ?> unread · Showing latest <?= $total ?></p>
        </div>
        <?php if ($unread > 0): ?>
            <form method="post">
                <input type="hidden" name="_csrf" value="<?= admin_e(Security::csrfToken()) ?>">
                <input type="hidden" name="action" value="read_all">
                <button class="admin-button secondary" type="submit">Mark all as read</button>
            </form>
        <?php endif; ?>
    </div>

    <div class="admin-notification-summary">
        <div><span>Total shown</span><strong><?= $total ?></strong></div>
        <div><span>Unread</span><strong><?= $unread ?></strong></div>
        <div><span>Read</span><strong><?= $read ?></strong></div>
    </div>

    <?php if (!$items): ?>
        <div class="empty-admin"><h3>All caught up</h3><p>New orders and important store activity will appear here.</p></div>
    <?php else: ?>
        <div class="admin-notification-controls">
            <div class="notification-tabs" role="group" aria-label="Filter notifications">
                <button type="button" class="is-active" data-admin-filter="all">All</button>
                <button type="button" data-admin-filter="unread">Unread</button>
                <button type="button" data-admin-filter="read">Read</button>
            </div>
            <input type="search" id="admin-notification-search" placeholder="Search store activity…" aria-label="Search store activity">
        </div>
        <div class="admin-notification-list" id="admin-notification-list">
            <?php foreach ($items as $item):
                $isUnread = $item['read_at'] === null;
                $haystack = strtolower($item['title'] . ' ' . $item['message'] . ' ' . $item['notification_type'] . ' ' . ($item['order_number'] ?? ''));
            ?>
                <article class="admin-notification <?= $isUnread ? 'is-unread' : '' ?>"
                    data-admin-state="<?= $isUnread ? 'unread' : 'read' ?>"
                    data-admin-search="<?= admin_e($haystack) ?>">
                    <div class="admin-notification-body">
                        <span class="admin-notification-type"><?= admin_e(str_replace(['_', '-'], ' ', $item['notification_type'])) ?></span>
                        <strong><?= admin_e($item['title']) ?></strong>
                        <p><?= admin_e($item['message']) ?></p>
                        <small><?= admin_e(date('d M Y · H:i', strtotime($item['created_at']))) ?><?= !empty($item['order_number']) ? ' · Order ' . admin_e($item['order_number']) : '' ?></small>
                    </div>
                    <div class="admin-notification-actions">
                        <?php if (!empty($item['target_url'])): ?><a class="table-action" href="<?= admin_e($item['target_url']) ?>">Open</a><?php endif; ?>
                        <?php if ($isUnread): ?>
                            <form method="post">
                                <input type="hidden" name="_csrf" value="<?= admin_e(Security::csrfToken()) ?>">
                                <input type="hidden" name="notification_id" value="<?= (int) $item['id'] ?>">
                                <button class="table-action" type="submit">Mark read</button>
                            </form>
                        <?php else: ?>
                            <span class="admin-read-label">✓ Read</span>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
        <p class="admin-notification-no-results" id="admin-notification-empty" hidden>No notifications match your search.</p>
    <?php endif; ?>
</section>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const list = document.getElementById('admin-notification-list');
    if (!list) return;
    const cards = [...list.querySelectorAll('.admin-notification')];
    const tabs = [...document.querySelectorAll('[data-admin-filter]')];
    const search = document.getElementById('admin-notification-search');
    const empty = document.getElementById('admin-notification-empty');
    let filter = 'all';
    const apply = () => {
        const query = (search?.value || '').trim().toLowerCase();
        let count = 0;
        cards.forEach(card => {
            const show = (filter === 'all' || card.dataset.adminState === filter)
                && (!query || (card.dataset.adminSearch || '').includes(query));
            card.hidden = !show;
            if (show) count++;
        });
        empty.hidden = count > 0;
    };
    tabs.forEach(tab => tab.addEventListener('click', () => {
        filter = tab.dataset.adminFilter;
        tabs.forEach(item => item.classList.toggle('is-active', item === tab));
        apply();
    }));
    search?.addEventListener('input', apply);
});
</script>
<?php admin_footer(); ?>