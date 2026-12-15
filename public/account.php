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
     FROM users WHERE id = :id AND role = 'customer' AND is_active = 1 LIMIT 1"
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

$orderQuery = $pdo->prepare(
    'SELECT order_number, grand_total, currency, status, placed_at FROM orders WHERE user_id = :user_id ORDER BY placed_at DESC LIMIT 10'
);
$orderQuery->execute(['user_id' => $customer['id']]);
$orders = $orderQuery->fetchAll();
$unreadNotifications = (int) $pdo->prepare("SELECT COUNT(*) FROM in_app_notifications WHERE audience='customer' AND user_id=:id AND read_at IS NULL")->execute(['id' => $customer['id']]);
$countQuery = $pdo->prepare("SELECT COUNT(*) FROM in_app_notifications WHERE audience='customer' AND user_id=:id AND read_at IS NULL");
$countQuery->execute(['id' => $customer['id']]);
$unreadNotifications = (int) $countQuery->fetchColumn();

function account_e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="theme-color" content="#eeefed">
    <title>Your account — <?= account_e((string) $config['app']['name']) ?></title>
    <link rel="stylesheet" href="<?= account_e($base) ?>/assets/css/app.css">
    <link rel="stylesheet" href="<?= account_e($base) ?>/assets/css/shop.css">
</head>
<body>
<header class="site-header">
    <a class="brand" href="index.php"><?= account_e((string) $config['app']['name']) ?></a>
    <nav aria-label="Main navigation"><a href="category.php?slug=beauty-cosmetics">Beauty</a><a href="category.php?slug=fashion-clothing">Fashion</a></nav>
    <a class="header-action" href="cart.php">Your bag</a>
</header>
<main class="account-page">
    <div class="account-heading"><p class="eyebrow">YOUR SPACE</p><h1>Hello, <?= account_e((string) $customer['first_name']) ?><span>.</span></h1><p>Your account details, all in one place.</p></div>
    <section class="account-panel">
        <div class="account-panel-heading"><div><p class="eyebrow">PERSONAL DETAILS</p><h2>Account information</h2></div><a class="account-status" href="notifications.php">NOTIFICATIONS<?= $unreadNotifications > 0 ? " · " . $unreadNotifications . " NEW" : "" ?></a></div>
        <dl class="account-details">
            <div><dt>Full name</dt><dd><?= account_e($customer['first_name'] . ' ' . $customer['last_name']) ?></dd></div>
            <div><dt>Email address</dt><dd><?= account_e($customer['email']) ?></dd></div>
            <div><dt>Phone number</dt><dd><?= account_e($customer['phone'] ?: 'Not added yet') ?></dd></div>
            <div><dt>Member since</dt><dd><?= account_e(date('F Y', strtotime((string) $customer['created_at']))) ?></dd></div>
        </dl>
        <div class="account-order-history">
            <div class="account-panel-heading"><div><p class="eyebrow">YOUR PURCHASES</p><h2>Recent orders</h2></div></div>
            <?php if (!$orders): ?>
                <p class="account-note">You haven’t placed an order yet. Your purchases will appear here.</p>
            <?php else: ?>
                <div class="account-order-list">
                    <?php foreach ($orders as $order): ?>
                        <div class="account-order-row">
                            <div><strong><?= account_e($order['order_number']) ?></strong><span><?= account_e(date('d M Y', strtotime($order['placed_at']))) ?></span><a class="account-track-link" href="order-tracking.php?order=<?= rawurlencode($order['order_number']) ?>">View order details ↗</a></div>
                            <div><strong>GH₵ <?= number_format((float) $order['grand_total'], 2) ?></strong><span class="account-order-status"><?= account_e(ucfirst($order['status'])) ?></span></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        <div class="account-actions"><a class="primary-action" href="index.php#departments">Continue shopping <span>↗</span></a><form method="post" action="logout.php"><input type="hidden" name="_csrf" value="<?= account_e(Security::csrfToken()) ?>"><button class="account-logout" type="submit">Sign out</button></form></div>
    </section>
</main>
<footer><span><?= account_e((string) $config['app']['name']) ?></span><span>Beauty · Fashion · More to come</span></footer>
<script src="assets/js/app.js" defer></script></body>
</html>
