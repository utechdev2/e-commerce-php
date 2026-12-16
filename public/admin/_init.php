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
    ?>
    <!doctype html>
    <html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title><?= admin_e($title) ?> — Store Admin</title>
        <link rel="stylesheet" href="<?= admin_e(admin_url('assets/admin.css')) ?>">
    </head>
    <body class="admin-body">
    <aside class="admin-sidebar" id="admin-sidebar">
        <a class="admin-brand" href="<?= admin_e(admin_url('index.php')) ?>">STORE<span>ADMIN</span></a>
        <p class="sidebar-label">WORKSPACE</p>
        <a href="<?= admin_e(admin_url('index.php')) ?>">Overview</a>
        <a href="<?= admin_e(admin_url('products.php')) ?>">Products</a>
        <a href="<?= admin_e(admin_url('inventory.php')) ?>">Inventory</a>
        <a href="<?= admin_e(admin_url('categories.php')) ?>">Categories</a>
        <a href="<?= admin_e(admin_url('orders.php')) ?>">Orders</a>
        <a href="<?= admin_e(admin_url('notifications.php')) ?>">Notifications<?php if ($unreadNotifications > 0): ?> <span class="admin-notification-badge"><?= $unreadNotifications > 99 ? '99+' : $unreadNotifications ?></span><?php endif; ?></a>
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
            if (!sidebar || !toggle) return;
            const closeMenu = () => {
                sidebar.classList.remove('is-open');
                toggle.setAttribute('aria-expanded', 'false');
                toggle.setAttribute('aria-label', 'Open navigation menu');
                document.body.classList.remove('admin-menu-open');
            };
            toggle.addEventListener('click', () => {
                const isOpen = sidebar.classList.toggle('is-open');
                toggle.setAttribute('aria-expanded', String(isOpen));
                toggle.setAttribute('aria-label', isOpen ? 'Close navigation menu' : 'Open navigation menu');
                document.body.classList.toggle('admin-menu-open', isOpen);
            });
            document.addEventListener('click', event => {
                if (document.body.classList.contains('admin-menu-open')
                    && !sidebar.contains(event.target) && !toggle.contains(event.target)) closeMenu();
            });
            document.addEventListener('keydown', event => {
                if (event.key === 'Escape') closeMenu();
            });
            sidebar.querySelectorAll('a').forEach(link => link.addEventListener('click', closeMenu));
        })();
        </script>
        <script src="../assets/js/app.js" defer></script>
    </body>
    </html>
    <?php
}
