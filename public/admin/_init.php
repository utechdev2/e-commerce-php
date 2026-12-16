<?php
declare(strict_types=1);

$services = require dirname(__DIR__, 2) . '/app/bootstrap.php';
$config = $services['config'];
$pdo = ($services['database'])();

use App\Core\Security;

Security::startSession();

function admin_url(string $path = ''): string
{
    global $config;
    return rtrim((string) ($config['app']['base_url'] ?? ''), '/') . '/admin/' . ltrim($path, '/');
}

function admin_e(string|int|float|null $value): string
{
    return Security::escape($value);
}

function admin_header(string $title, array $user): void
{
    global $config, $pdo;
    $unreadNotifications = (int) $pdo->query("SELECT COUNT(*) FROM in_app_notifications WHERE audience='admin' AND read_at IS NULL")->fetchColumn();
    $latestNotificationId = (int) $pdo->query("SELECT COALESCE(MAX(id),0) FROM in_app_notifications WHERE audience='admin'")->fetchColumn();
    ?>
    <!doctype html>
    <html lang="en">
    <head>
    <link rel="icon" type="image/svg+xml" href="<?= htmlspecialchars(rtrim((string) ($config['app']['base_url'] ?? ''), '/'), ENT_QUOTES, 'UTF-8') ?>/favicon.svg?v=20261216-premium">

        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title><?= admin_e($title) ?> — Store Admin</title>
        <link rel="stylesheet" href="<?= admin_e(admin_url('assets/admin.css?v=20261216-premium')) ?>">
    </head>
    <body class="admin-body" data-notifications-endpoint="<?= admin_e(admin_url('notifications-feed.php')) ?>" data-notification-unread="<?= $unreadNotifications ?>" data-notification-last-id="<?= $latestNotificationId ?>">
    <aside class="admin-sidebar" id="admin-sidebar">
        <a class="admin-brand" href="<?= admin_e(admin_url('index.php')) ?>">STORE<span>ADMIN</span></a>
        <p class="sidebar-label">WORKSPACE</p>
        <a href="<?= admin_e(admin_url('index.php')) ?>">Overview</a>
        <a href="<?= admin_e(admin_url('products.php')) ?>">Products</a>
        <a href="<?= admin_e(admin_url('inventory.php')) ?>">Inventory</a>
        <a href="<?= admin_e(admin_url('suppliers.php')) ?>">Suppliers</a>
        <a href="<?= admin_e(admin_url('purchase-orders.php')) ?>">Purchase orders</a>
        <a href="<?= admin_e(admin_url('stock-alerts.php')) ?>">Stock alerts</a>
        <a href="<?= admin_e(admin_url('categories.php')) ?>">Categories</a>
        <a href="<?= admin_e(admin_url('orders.php')) ?>">Orders</a>
        <a href="<?= admin_e(admin_url('analytics.php')) ?>">Store analytics</a>
        <a href="<?= admin_e(admin_url('reviews.php')) ?>">Product reviews</a>
        <a href="<?= admin_e(admin_url('promotions.php')) ?>">Promotional codes</a>
        <a href="<?= admin_e(admin_url('notifications.php')) ?>">Notifications <span class="admin-notification-badge" data-live-unread <?= $unreadNotifications > 0 ? '' : 'hidden' ?>><?= $unreadNotifications > 99 ? '99+' : $unreadNotifications ?></span></a>
        <a href="<?= admin_e(admin_url('email-history.php')) ?>">Email history</a>
        <div class="sidebar-bottom">
            <span><?= admin_e(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')) ?></span>
            <form method="post" action="<?= admin_e(admin_url('logout.php')) ?>">
                <input type="hidden" name="_csrf" value="<?= admin_e(Security::csrfToken()) ?>">
                <button class="sidebar-signout" type="submit">Sign out</button>
            </form>
            <a href="<?= admin_e(rtrim((string) ($GLOBALS['config']['app']['base_url'] ?? ''), '/') . '/') ?>" target="_blank" rel="noopener">View storefront ↗</a>
        </div>
    </aside>
    <button class="admin-menu-backdrop" type="button" aria-label="Close navigation menu" tabindex="-1"></button>
    <main class="admin-main">
        <header class="admin-topbar"><button class="admin-menu-toggle" type="button" aria-expanded="false" aria-controls="admin-sidebar" aria-label="Open navigation menu"><span class="admin-menu-icon" aria-hidden="true">☰</span><span>Menu</span></button><span class="admin-topbar-title">Store management</span><span class="admin-topbar-email"><?= admin_e($user['email'] ?? '') ?></span></header>
        <div class="admin-content">
            <div class="page-heading"><div><p class="admin-eyebrow">CONTROL CENTRE</p><h1><?= admin_e($title) ?></h1></div></div>
    <?php
}

function admin_footer(): void
{
    ?>
        </div>
    </main>
        <script>
        (() => {
            const sidebar = document.getElementById('admin-sidebar');
            const toggle = document.querySelector('.admin-menu-toggle');
            const backdrop = document.querySelector('.admin-menu-backdrop');
            if (!sidebar || !toggle || !backdrop) return;
            const setOpen = (open) => {
                sidebar.classList.toggle('is-open', open);
                backdrop.classList.toggle('is-visible', open);
                toggle.setAttribute('aria-expanded', String(open));
                toggle.setAttribute('aria-label', open ? 'Close navigation menu' : 'Open navigation menu');
                document.body.classList.toggle('admin-menu-open', open);
            };
            toggle.addEventListener('click', () => setOpen(!sidebar.classList.contains('is-open')));
            backdrop.addEventListener('click', () => setOpen(false));
            document.addEventListener('keydown', event => {
                if (event.key === 'Escape') setOpen(false);
            });
            sidebar.querySelectorAll('a').forEach(link => link.addEventListener('click', () => setOpen(false)));
            window.addEventListener('resize', () => {
                if (window.innerWidth > 700) setOpen(false);
            });
        })();
        </script>
        <script src="../assets/js/app.js" defer></script>
    </body>
    </html>
    <?php
}
