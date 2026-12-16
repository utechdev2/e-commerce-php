<?php
declare(strict_types=1);

$services = require dirname(__DIR__) . '/app/bootstrap.php';
$pdo = ($services['database'])();
$config = $services['config'];

use App\Core\Security;

Security::startSession();
$base = rtrim((string) $config['app']['base_url'], '/');
$user = $_SESSION['customer_user'] ?? null;
$userId = is_array($user) && !empty($user['id']) ? (int) $user['id'] : 0;
$guestToken = strtolower(trim((string) ($_GET['token'] ?? '')));
$tokenHash = preg_match('/^[a-f0-9]{64}$/', $guestToken) ? hash('sha256', $guestToken) : '';

$orderNumber = strtoupper(trim((string) ($_GET['order'] ?? '')));
if (!preg_match('/^ORD-[0-9]{6}-[A-F0-9]{8}$/', $orderNumber)) {
    http_response_code(404);
    $notFound = true;
} else {
    $statement = $pdo->prepare(
        'SELECT id, order_number, customer_name, shipping_address, subtotal, shipping_total,
                grand_total, currency, status, delivery_provider, tracking_reference,
                shipped_at, delivered_at, placed_at
         FROM orders
         WHERE order_number = :order_number
           AND ((:user_id > 0 AND user_id = :account_user_id)
                OR (:token_hash <> \'\' AND tracking_access_token_hash = :token_hash_match))
         LIMIT 1'
    );
    $statement->execute([
        'order_number' => $orderNumber,
        'user_id' => $userId,
        'account_user_id' => $userId,
        'token_hash' => $tokenHash,
        'token_hash_match' => $tokenHash,
    ]);
    $order = $statement->fetch();
    $notFound = !$order;
}

if (!$notFound) {
    $itemsQuery = $pdo->prepare(
        'SELECT product_name, selected_options, quantity, unit_price, line_total
         FROM order_items WHERE order_id = :order_id ORDER BY id'
    );
    $itemsQuery->execute(['order_id' => $order['id']]);
    $items = $itemsQuery->fetchAll();

    $paymentQuery = $pdo->prepare(
        'SELECT provider, amount, currency, status, paid_at
         FROM payments WHERE order_id = :order_id ORDER BY id DESC LIMIT 1'
    );
    $paymentQuery->execute(['order_id' => $order['id']]);
    $payment = $paymentQuery->fetch() ?: null;
    $address = json_decode((string) $order['shipping_address'], true) ?: [];
    $status = (string) $order['status'];
    $steps = [
        'pending' => 'Order placed',
        'confirmed' => 'Order confirmed',
        'processing' => 'Being prepared',
        'shipped' => 'On its way',
        'delivered' => 'Delivered',
    ];
    $stepKeys = array_keys($steps);
    $currentIndex = array_search($status, $stepKeys, true);
    $isCancelled = $status === 'cancelled';
    $isRefunded = $status === 'refunded';
}

function tracking_e(string|int|float|null $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function tracking_date(?string $value): string
{
    return $value ? date('d M Y, g:i a', strtotime($value)) : 'Not yet updated';
}

function tracking_status_label(string $status): string
{
    return ucfirst(str_replace('_', ' ', $status));
}
?>
<!doctype html>
<html lang="en">
<head>
    <link rel="icon" type="image/svg+xml" href="<?= htmlspecialchars(rtrim((string) ($config['app']['base_url'] ?? ''), '/'), ENT_QUOTES, 'UTF-8') ?>/favicon.svg?v=20261216-premium">

    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="theme-color" content="#eeefed">
    <meta name="robots" content="noindex,nofollow">
    <meta name="referrer" content="no-referrer">
    <title>Track your order — <?= tracking_e($config['app']['name']) ?></title>
    <link rel="stylesheet" href="<?= tracking_e($base) ?>/assets/css/app.css?v=20261216-premium">
    <link rel="stylesheet" href="<?= tracking_e($base) ?>/assets/css/shop.css?v=20261216-premium">
</head>
<body>
<header class="site-header">
    <a class="brand" href="index.php"><?= tracking_e($config['app']['name']) ?></a>
    <nav aria-label="Main navigation" class="main-nav" id="main-nav"><a href="category.php?slug=beauty-cosmetics">Beauty</a><a href="category.php?slug=fashion-clothing">Fashion</a><a href="account.php">Account</a></nav>
    <a class="header-action" href="cart.php">Your bag</a>
<button class="menu-toggle" type="button" aria-label="Open navigation menu" aria-controls="main-nav" aria-expanded="false"><span></span><span></span><span></span></button></header>
<main class="tracking-page">
    <?php if ($notFound): ?>
        <section class="tracking-empty">
            <p class="eyebrow">ORDER NOT AVAILABLE</p>
            <h1>We couldn’t find that order<span>.</span></h1>
            <p>This order may not exist, or the secure tracking link may be incomplete or invalid.</p>
            <?php if ($userId > 0): ?><a class="primary-action" href="account.php">Back to your account <span>↗</span></a><?php else: ?><a class="primary-action" href="login.php">Sign in to your account <span>↗</span></a><?php endif; ?>
        </section>
    <?php else: ?>
        <div class="tracking-heading">
            <p class="eyebrow">YOUR PURCHASE, KEPT IN THE LOOP</p>
            <h1>Order tracking<span>.</span></h1>
            <p>Follow each update from placement through delivery.</p>
            <div class="tracking-order-number"><span>ORDER NUMBER</span><strong><?= tracking_e($order['order_number']) ?></strong></div>
        </div>

        <section class="tracking-panel">
            <div class="tracking-panel-heading">
                <div><p class="eyebrow">ORDER PROGRESS</p><h2><?= tracking_e(tracking_status_label($status)) ?></h2></div>
                <span class="tracking-status-pill"><?= tracking_e(tracking_status_label($status)) ?></span>
            </div>
            <?php if ($isCancelled || $isRefunded): ?>
                <div class="tracking-terminal <?= $isCancelled ? 'is-cancelled' : 'is-refunded' ?>">
                    <strong><?= $isCancelled ? 'This order was cancelled.' : 'This order has been refunded.' ?></strong>
                    <p><?= $isCancelled ? 'If you need help, please contact our team.' : 'The refund status shown below reflects the latest payment update.' ?></p>
                </div>
            <?php else: ?>
                <ol class="tracking-timeline">
                    <?php foreach ($steps as $key => $label):
                        $index = array_search($key, $stepKeys, true);
                        $complete = $currentIndex !== false && $index <= $currentIndex;
                        $active = $key === $status;
                        $dateValue = match ($key) {
                            'pending' => $order['placed_at'],
                            'shipped' => $order['shipped_at'],
                            'delivered' => $order['delivered_at'],
                            default => null,
                        };
                    ?>
                        <li class="<?= $complete ? 'is-complete' : '' ?> <?= $active ? 'is-current' : '' ?>">
                            <span class="tracking-step-marker"><?= $complete ? '✓' : '' ?></span>
                            <div><strong><?= tracking_e($label) ?></strong><span><?= $dateValue ? tracking_e(tracking_date((string) $dateValue)) : ($active ? 'Current status' : 'Awaiting update') ?></span></div>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
        </section>

        <div class="tracking-layout">
            <section class="tracking-panel">
                <p class="eyebrow">DELIVERY INFORMATION</p>
                <h2>Getting it to you</h2>
                <dl class="tracking-details">
                    <div><dt>Delivery company / method</dt><dd><?= tracking_e($order['delivery_provider'] ?: 'To be confirmed') ?></dd></div>
                    <div><dt>Tracking reference</dt><dd><?= tracking_e($order['tracking_reference'] ?: 'Not available yet') ?></dd></div>
                    <div><dt>Dispatched</dt><dd><?= tracking_e(tracking_date($order['shipped_at'])) ?></dd></div>
                    <div><dt>Delivered</dt><dd><?= tracking_e(tracking_date($order['delivered_at'])) ?></dd></div>
                </dl>
                <div class="tracking-address">
                    <strong>Delivery address</strong>
                    <p><?= tracking_e($address['recipient_name'] ?? $order['customer_name']) ?><br>
                    <?= tracking_e($address['address_line_1'] ?? '') ?>
                    <?php if (!empty($address['address_line_2'])): ?><br><?= tracking_e($address['address_line_2']) ?><?php endif; ?>
                    <br><?= tracking_e($address['city'] ?? '') ?>, <?= tracking_e($address['region'] ?? '') ?><br>Ghana</p>
                </div>
            </section>

            <section class="tracking-panel">
                <p class="eyebrow">PAYMENT</p>
                <h2>Payment details</h2>
                <?php if ($payment): ?>
                    <div class="tracking-payment-status"><span><?= tracking_e(str_replace('_', ' ', $payment['provider'])) ?></span><strong><?= tracking_e(tracking_status_label($payment['status'])) ?></strong></div>
                    <div class="tracking-total"><span>Payment amount</span><strong>GH₵ <?= number_format((float) $payment['amount'], 2) ?></strong></div>
                    <?php if ($payment['paid_at']): ?><p class="tracking-muted">Received <?= tracking_e(tracking_date($payment['paid_at'])) ?></p><?php endif; ?>
                <?php else: ?>
                    <p class="tracking-muted">Payment information is not available yet.</p>
                <?php endif; ?>
                <div class="tracking-order-items">
                    <p class="eyebrow">ORDER SUMMARY</p>
                    <?php foreach ($items as $item): ?>
                        <div><span><?= tracking_e($item['product_name']) ?><?php $selectedOptions = json_decode((string) ($item['selected_options'] ?? ''), true) ?: []; if ($selectedOptions): ?><small class="tracking-item-options"><?= tracking_e(implode(' · ', array_map(fn($key, $value) => $key . ': ' . $value, array_keys($selectedOptions), array_values($selectedOptions)))) ?></small><?php endif; ?> × <?= (int) $item['quantity'] ?></span><strong>GH₵ <?= number_format((float) $item['line_total'], 2) ?></strong></div>
                    <?php endforeach; ?>
                    <div><span>Subtotal</span><strong>GH₵ <?= number_format((float) $order['subtotal'], 2) ?></strong></div>
                    <div><span>Delivery</span><strong><?= (float) $order['shipping_total'] > 0 ? 'GH₵ ' . number_format((float) $order['shipping_total'], 2) : 'To be confirmed' ?></strong></div>
                    <div class="tracking-grand-total"><span>Order total</span><strong>GH₵ <?= number_format((float) $order['grand_total'], 2) ?></strong></div>
                </div>
            </section>
        </div>
        <div class="tracking-actions"><a class="primary-action" href="account.php">Back to your account <span>↗</span></a><a class="tracking-back-link" href="index.php#departments">Continue shopping</a></div>
    <?php endif; ?>
</main>
<footer><span><?= tracking_e($config['app']['name']) ?></span><span>Beauty · Fashion · More to come</span></footer>
<script src="assets/js/app.js" defer></script></body>
</html>
