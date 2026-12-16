<?php
declare(strict_types=1);

$services = require dirname(__DIR__) . '/app/bootstrap.php';
$pdo = ($services['database'])();
$config = $services['config'];

use App\Core\Security;

Security::startSession();
$base = rtrim((string) $config['app']['base_url'], '/');
$orderNumber = (string) ($_SESSION['recent_order_number'] ?? '');
if ($orderNumber === '' || !preg_match('/^ORD-[0-9]{6}-[A-F0-9]{8}$/', $orderNumber)) {
    header('Location: index.php');
    exit;
}

$statement = $pdo->prepare(
    'SELECT order_number, user_id, customer_name, customer_email, customer_phone,
            shipping_address, subtotal, discount_total, shipping_total, grand_total, currency, status, placed_at
     FROM orders WHERE order_number = :order_number LIMIT 1'
);
$statement->execute(['order_number' => $orderNumber]);
$order = $statement->fetch();
if (!$order) {
    unset($_SESSION['recent_order_number']);
    header('Location: index.php');
    exit;
}
$itemsQuery = $pdo->prepare(
    'SELECT product_name, quantity, unit_price, line_total
     FROM order_items WHERE order_id = (SELECT id FROM orders WHERE order_number = :order_number) ORDER BY id'
);
$itemsQuery->execute(['order_number' => $orderNumber]);
$items = $itemsQuery->fetchAll();
$address = json_decode((string) $order['shipping_address'], true) ?: [];
$guestTrackingToken = (string) ($_SESSION['recent_guest_tracking_token'] ?? '');
$guestTrackingUrl = empty($order['user_id']) && preg_match('/^[a-f0-9]{64}$/', $guestTrackingToken)
    ? 'order-tracking.php?order=' . rawurlencode($orderNumber) . '&token=' . rawurlencode($guestTrackingToken)
    : '';

function confirmation_e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!doctype html>
<html lang="en">
<head>
    <link rel="icon" type="image/svg+xml" href="<?= htmlspecialchars(rtrim((string) ($config['app']['base_url'] ?? ''), '/'), ENT_QUOTES, 'UTF-8') ?>/favicon.svg?v=20261216-premium">

    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="theme-color" content="#eeefed">
    <title>Order received — <?= confirmation_e((string) $config['app']['name']) ?></title>
    <link rel="stylesheet" href="<?= confirmation_e($base) ?>/assets/css/app.css?v=20261216-premium">
    <link rel="stylesheet" href="<?= confirmation_e($base) ?>/assets/css/shop.css?v=20261216-premium">
</head>
<body>
<header class="site-header">
    <a class="brand" href="index.php"><?= confirmation_e((string) $config['app']['name']) ?></a>
    <nav aria-label="Main navigation" class="main-nav" id="main-nav"><a href="category.php?slug=beauty-cosmetics">Beauty</a><a href="category.php?slug=fashion-clothing">Fashion</a><a href="account.php">Account</a></nav>
    <a class="header-action" href="index.php#departments">Continue shopping</a>
<button class="menu-toggle" type="button" aria-label="Open navigation menu" aria-controls="main-nav" aria-expanded="false"><span></span><span></span><span></span></button></header>
<main class="confirmation-page">
    <section class="confirmation-hero">
        <span class="confirmation-mark">✓</span>
        <p class="eyebrow">THANK YOU FOR SHOPPING WITH US</p>
        <h1>Your order is in<span>.</span></h1>
        <p>Thanks, <?= confirmation_e((string) $order['customer_name']) ?>. We’ve received your order and will be in touch to confirm delivery arrangements.</p>
        <div class="confirmation-number"><span>ORDER NUMBER</span><strong><?= confirmation_e($order['order_number']) ?></strong></div>
    </section>
    <div class="confirmation-layout">
        <section class="confirmation-panel">
            <p class="eyebrow">ORDER DETAILS</p><h2>What you ordered</h2>
            <?php foreach ($items as $item): ?>
                <div class="confirmation-item"><span><?= confirmation_e($item['product_name']) ?> <small>× <?= (int) $item['quantity'] ?></small></span><strong>GH₵ <?= number_format((float) $item['line_total'], 2) ?></strong></div>
            <?php endforeach; ?>
            <div class="summary-line"><span>Subtotal</span><strong>GH₵ <?= number_format((float) $order['subtotal'], 2) ?></strong></div>
            <?php if ((float) $order['discount_total'] > 0): ?><div class="summary-line coupon-discount-line"><span>Promotional discount</span><strong>− GH₵ <?= number_format((float) $order['discount_total'], 2) ?></strong></div><?php endif; ?>
            <div class="summary-line"><span>Delivery</span><span>To be confirmed</span></div>
            <div class="summary-total"><span>Order total</span><strong>GH₵ <?= number_format((float) $order['grand_total'], 2) ?></strong></div>
            <p class="confirmation-payment">Payment: Cash on delivery · Pending</p>
        </section>
        <aside class="confirmation-panel">
            <p class="eyebrow">DELIVERY DETAILS</p><h2>Where it’s going</h2>
            <p class="confirmation-address"><strong><?= confirmation_e((string) ($address['recipient_name'] ?? '')) ?></strong><br><?= confirmation_e((string) ($address['address_line_1'] ?? '')) ?><br><?php if (!empty($address['address_line_2'])): ?><?= confirmation_e((string) $address['address_line_2']) ?><br><?php endif; ?><?= confirmation_e((string) ($address['city'] ?? '')) ?>, <?= confirmation_e((string) ($address['region'] ?? '')) ?><br>Ghana<br><?= confirmation_e((string) ($address['phone'] ?? '')) ?></p>
            <p class="confirmation-contact"><?= confirmation_e((string) $order['customer_email']) ?></p>
        </aside>
    </div>
    <div class="confirmation-actions"><a class="primary-action" href="index.php#departments">Continue exploring <span>↗</span></a><?php if (!empty($order['user_id'])): ?><a class="confirmation-secondary" href="order-tracking.php?order=<?= rawurlencode($orderNumber) ?>">Track your order</a><?php elseif ($guestTrackingUrl !== ''): ?><a class="confirmation-secondary" href="<?= confirmation_e($guestTrackingUrl) ?>">Save your secure tracking link</a><?php endif; ?><?php if (!empty($_SESSION['customer_user'])): ?><a class="confirmation-secondary" href="account.php">Go to your account</a><?php endif; ?></div>
    <?php if ($guestTrackingUrl !== ''): ?><p class="guest-tracking-note">Keep this secure tracking link. You can use it later without creating an account. Anyone with the link can view this order, so do not share it publicly.</p><?php endif; ?>
</main>
<footer><span><?= confirmation_e((string) $config['app']['name']) ?></span><span>Beauty · Fashion · More to come</span></footer>
<script src="assets/js/app.js" defer></script></body>
</html>
