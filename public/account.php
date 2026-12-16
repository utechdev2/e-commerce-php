<?php
declare(strict_types=1);

$services = require dirname(__DIR__) . '/app/bootstrap.php';
$pdo = ($services['database'])();
$config = $services['config'];

use App\Core\Security;

Security::startSession();
$base = rtrim((string) $config['app']['base_url'], '/');
$user = $_SESSION['customer_user'] ?? null;

if (!is_array($user) || empty($user['id'])) {
    header('Location: login.php');
    exit;
}

$statement = $pdo->prepare(
    "SELECT id, email, first_name, last_name, phone, created_at
     FROM users
     WHERE id = :id AND role = 'customer' AND is_active = 1
     LIMIT 1"
);
$statement->execute(['id' => $user['id']]);
$customer = $statement->fetch();

if (!$customer) {
    unset($_SESSION['customer_user']);
    session_regenerate_id(true);
    header('Location: login.php');
    exit;
}

$_SESSION['customer_user']['first_name'] = $customer['first_name'];
$_SESSION['customer_user']['last_name'] = $customer['last_name'];

$statsQuery = $pdo->prepare(
    "SELECT
        COUNT(*) AS total_orders,
        COALESCE(SUM(CASE WHEN status IN ('pending','confirmed','processing','shipped') THEN 1 ELSE 0 END), 0) AS active_orders,
        COALESCE(SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END), 0) AS delivered_orders,
        COALESCE(SUM(CASE WHEN status NOT IN ('cancelled','refunded') THEN grand_total ELSE 0 END), 0) AS total_spent
     FROM orders
     WHERE user_id = :user_id"
);
$statsQuery->execute(['user_id' => $customer['id']]);
$stats = $statsQuery->fetch() ?: [
    'total_orders' => 0,
    'active_orders' => 0,
    'delivered_orders' => 0,
    'total_spent' => 0,
];

$orderQuery = $pdo->prepare(
    "SELECT o.order_number, o.grand_total, o.currency, o.status, o.placed_at,
            (SELECT COUNT(*) FROM order_items oi WHERE oi.order_id = o.id) AS item_count
     FROM orders o
     WHERE o.user_id = :user_id
     ORDER BY o.placed_at DESC
     LIMIT 5"
);
$orderQuery->execute(['user_id' => $customer['id']]);
$orders = $orderQuery->fetchAll();

$countQuery = $pdo->prepare(
    "SELECT COUNT(*) FROM in_app_notifications
     WHERE audience = 'customer' AND user_id = :id AND read_at IS NULL"
);
$countQuery->execute(['id' => $customer['id']]);
$unreadNotifications = (int) $countQuery->fetchColumn();
$wishlistCountQuery = $pdo->prepare('SELECT COUNT(*) FROM customer_wishlists WHERE user_id = :user_id');
$wishlistCountQuery->execute(['user_id' => (int) $customer['id']]);
$wishlistCount = (int) $wishlistCountQuery->fetchColumn();
$latestNotificationId = (int) $pdo->query("SELECT COALESCE(MAX(id),0) FROM in_app_notifications WHERE audience='customer' AND user_id=" . (int) $customer['id'])->fetchColumn();

function account_e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function account_money(float|int|string $amount, string $currency = 'GHS'): string
{
    $symbol = $currency === 'GHS' ? 'GH₵' : $currency;
    return $symbol . ' ' . number_format((float) $amount, 2);
}

$firstName = (string) $customer['first_name'];
$fullName = trim($firstName . ' ' . (string) $customer['last_name']);
$memberSince = date('F Y', strtotime((string) $customer['created_at']));
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="theme-color" content="#eeefed">
    <title>My account — <?= account_e((string) $config['app']['name']) ?></title>
    <link rel="stylesheet" href="<?= account_e($base) ?>/assets/css/app.css">
    <link rel="stylesheet" href="<?= account_e($base) ?>/assets/css/shop.css">
</head>
<body data-notifications-endpoint="notifications-feed.php" data-notification-unread="<?= $unreadNotifications ?>" data-notification-last-id="<?= $latestNotificationId ?>">
<header class="site-header account-site-header">
    <a class="brand" href="index.php"><?= account_e((string) $config['app']['name']) ?></a>
    <button class="menu-toggle account-menu-toggle" type="button" aria-expanded="false" aria-label="Open navigation menu"><span></span><span></span><span></span></button>
    <nav class="main-nav" aria-label="Main navigation">
        <a href="category.php?slug=beauty-cosmetics">Beauty</a>
        <a href="category.php?slug=fashion-clothing">Fashion</a>
        <a href="category.php?slug=bags-accessories">Bags &amp; Accessories</a>
        <a href="category.php?slug=home-living">Home &amp; Living</a>
    </nav>
    <div class="account-header-actions">
        <a class="account-header-notifications" href="notifications.php" aria-label="Notifications">
            Updates <span data-live-unread <?= $unreadNotifications > 0 ? '' : 'hidden' ?>><?= $unreadNotifications > 99 ? '99+' : $unreadNotifications ?></span>
        </a>
        <a class="header-action" href="cart.php">Your bag</a>
    </div>
</header>

<main class="account-dashboard">
    <section class="account-welcome">
        <div>
            <p class="eyebrow">YOUR PERSONAL SPACE</p>
            <h1>Welcome back, <?= account_e($firstName) ?><span>.</span></h1>
            <p>Keep an eye on your orders, stay up to date and manage your details.</p>
        </div>
        <div class="account-member-mark">
            <span class="account-member-icon">✳</span>
            <span>MEMBER SINCE</span>
            <strong><?= account_e($memberSince) ?></strong>
        </div>
    </section>

    <section class="account-stat-grid" aria-label="Your shopping summary">
        <article class="account-stat-card">
            <span class="account-stat-icon">▤</span>
            <p>Total orders</p>
            <strong><?= number_format((int) $stats['total_orders']) ?></strong>
            <small>All your purchases</small>
        </article>
        <article class="account-stat-card">
            <span class="account-stat-icon">◷</span>
            <p>In progress</p>
            <strong><?= number_format((int) $stats['active_orders']) ?></strong>
            <small>Orders being prepared or delivered</small>
        </article>
        <article class="account-stat-card">
            <span class="account-stat-icon">✓</span>
            <p>Delivered</p>
            <strong><?= number_format((int) $stats['delivered_orders']) ?></strong>
            <small>Successfully completed orders</small>
        </article>
        <article class="account-stat-card account-stat-spend">
            <span class="account-stat-icon">GH₵</span>
            <p>Total spent</p>
            <strong><?= account_e(account_money($stats['total_spent'])) ?></strong>
            <small>Excludes cancelled and refunded orders</small>
        </article>
    </section>

    <div class="account-dashboard-grid">
        <section class="account-dashboard-panel account-recent-orders">
            <div class="account-dashboard-panel-heading">
                <div>
                    <p class="eyebrow">YOUR PURCHASES</p>
                    <h2>Recent orders</h2>
                </div>
                <span class="account-panel-count"><?= count($orders) ?> of <?= (int) $stats['total_orders'] ?></span>
            </div>

            <?php if (!$orders): ?>
                <div class="account-orders-empty">
                    <span>✳</span>
                    <h3>Your next favourite is waiting.</h3>
                    <p>You haven't placed an order yet. Explore the collections and your purchases will appear here.</p>
                    <a class="primary-action" href="index.php#departments">Explore collections <span>↗</span></a>
                </div>
            <?php else: ?>
                <div class="account-dashboard-order-list">
                    <?php foreach ($orders as $order): ?>
                        <?php $status = (string) $order['status']; ?>
                        <article class="account-dashboard-order">
                            <div class="account-order-main">
                                <span class="account-order-symbol">#</span>
                                <div>
                                    <strong><?= account_e((string) $order['order_number']) ?></strong>
                                    <span><?= account_e(date('d M Y', strtotime((string) $order['placed_at']))) ?> · <?= (int) $order['item_count'] ?> item<?= (int) $order['item_count'] === 1 ? '' : 's' ?></span>
                                </div>
                            </div>
                            <div class="account-order-side">
                                <strong><?= account_e(account_money($order['grand_total'], (string) $order['currency'])) ?></strong>
                                <span class="account-order-pill status-<?= account_e($status) ?>"><?= account_e(ucfirst($status)) ?></span>
                            </div>
                            <a class="account-order-open" href="order-tracking.php?order=<?= rawurlencode((string) $order['order_number']) ?>" aria-label="View order <?= account_e((string) $order['order_number']) ?>">View order <span>↗</span></a>
                        </article>
                    <?php endforeach; ?>
                </div>
                <p class="account-order-footnote">Your latest five orders are shown here. Select an order to view its full details and delivery progress.</p>
            <?php endif; ?>
        </section>

        <aside class="account-dashboard-aside">
            <section class="account-dashboard-panel account-profile-panel">
                <div class="account-dashboard-panel-heading">
                    <div>
                        <p class="eyebrow">YOUR DETAILS</p>
                        <h2>Profile</h2>
                    </div>
                    <span class="account-profile-avatar"><?= account_e(strtoupper(substr($firstName, 0, 1))) ?></span>
                </div>
                <div class="account-profile-details">
                    <div><span>Full name</span><strong><?= account_e($fullName) ?></strong></div>
                    <div><span>Email address</span><strong><?= account_e((string) $customer['email']) ?></strong></div>
                    <div><span>Phone number</span><strong><?= account_e((string) ($customer['phone'] ?: 'Not added yet')) ?></strong></div>
                </div>
                <p class="account-profile-note">These details are used to help identify your orders and keep you updated.</p>
                <a class="account-profile-edit" href="profile.php">Manage profile &amp; delivery addresses <span>↗</span></a>
            </section>

            <a class="account-notification-card" href="wishlist.php">
                <span class="account-notification-symbol">♡</span>
                <span class="account-notification-copy">
                    <strong>Your wishlist</strong>
                    <small><?= number_format($wishlistCount) ?> saved item<?= $wishlistCount === 1 ? '' : 's' ?></small>
                </span>
                <span class="account-notification-arrow">↗</span>
            </a>

            <a class="account-notification-card" href="notifications.php">
                <span class="account-notification-symbol">✳</span>
                <span class="account-notification-copy">
                    <strong>Your notifications</strong>
                    <small><?= $unreadNotifications > 0 ? number_format($unreadNotifications) . ' unread update' . ($unreadNotifications === 1 ? '' : 's') : 'You’re all caught up' ?></small>
                </span>
                <span class="account-notification-arrow">↗</span>
            </a>

            <section class="account-help-card">
                <p class="eyebrow">NEED SOMETHING?</p>
                <h3>We're here to help.</h3>
                <p>Have a question about an order? Open its tracking page to check the latest details.</p>
                <a href="<?= account_e($base) ?>/index.php#departments">Continue shopping <span>↗</span></a>
            </section>
        </aside>
    </div>

    <div class="account-dashboard-bottom">
        <a href="index.php">← Back to the store</a>
        <form method="post" action="logout.php">
            <input type="hidden" name="_csrf" value="<?= account_e(Security::csrfToken()) ?>">
            <button type="submit">Sign out of your account</button>
        </form>
    </div>
</main>

<footer><span><?= account_e((string) $config['app']['name']) ?></span><span>Thoughtfully selected. Made for everyday.</span></footer>
<script>
(() => {
    const button = document.querySelector(".account-menu-toggle");
    const nav = document.querySelector(".account-site-header .main-nav");
    if (!button || !nav) return;
    button.addEventListener("click", () => {
        const open = nav.classList.toggle("is-open");
        button.setAttribute("aria-expanded", String(open));
        button.setAttribute("aria-label", open ? "Close navigation menu" : "Open navigation menu");
    });
    nav.querySelectorAll("a").forEach(link => link.addEventListener("click", () => {
        nav.classList.remove("is-open");
        button.setAttribute("aria-expanded", "false");
        button.setAttribute("aria-label", "Open navigation menu");
    }));
})();
</script>
<script src="assets/js/app.js" defer></script>
</body>
</html>
