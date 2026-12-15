<?php
declare(strict_types=1);

require __DIR__ . '/_init.php';

use App\Core\Security;

$user = Security::requireAdmin();
$orderNumber = trim((string) ($_GET['order'] ?? ''));
if (!preg_match('/^ORD-[0-9]{6}-[A-F0-9]{8}$/', $orderNumber)) {
    http_response_code(404);
    exit('Order not found.');
}

$statement = $pdo->prepare('SELECT * FROM orders WHERE order_number = :order_number LIMIT 1');
$statement->execute(['order_number' => $orderNumber]);
$order = $statement->fetch();
if (!$order) {
    http_response_code(404);
    exit('Order not found.');
}

$itemQuery = $pdo->prepare('SELECT product_name, sku, unit_price, quantity, line_total FROM order_items WHERE order_id = :order_id ORDER BY id');
$itemQuery->execute(['order_id' => $order['id']]);
$items = $itemQuery->fetchAll();

$paymentQuery = $pdo->prepare('SELECT provider, amount, currency, status, created_at FROM payments WHERE order_id = :order_id ORDER BY id DESC');
$paymentQuery->execute(['order_id' => $order['id']]);
$payments = $paymentQuery->fetchAll();
$address = json_decode((string) $order['shipping_address'], true) ?: [];

admin_header('Order ' . $order['order_number'], $user);
?>
<section class="admin-panel">
    <div class="panel-heading">
        <div><p class="admin-eyebrow">ORDER DETAILS</p><h2><?= admin_e($order['order_number']) ?></h2></div>
        <a class="admin-button" href="orders.php">Back to orders</a>
    </div>
    <div class="stats-grid">
        <article class="stat-card"><span>Order total</span><strong>GH₵ <?= number_format((float) $order['grand_total'], 2) ?></strong></article>
        <article class="stat-card"><span>Order status</span><strong><?= admin_e(ucfirst($order['status'])) ?></strong></article>
        <article class="stat-card"><span>Placed</span><strong><?= admin_e(date('d M Y H:i', strtotime($order['placed_at']))) ?></strong></article>
    </div>
    <div class="order-detail-grid">
        <section class="order-detail-card">
            <p class="admin-eyebrow">CUSTOMER</p>
            <h3><?= admin_e($order['customer_name']) ?></h3>
            <p><?= admin_e($order['customer_email']) ?><br><?= admin_e($order['customer_phone']) ?></p>
            <p class="admin-eyebrow">DELIVERY ADDRESS</p>
            <p><?= admin_e($address['address_line_1'] ?? '') ?><br>
                <?= !empty($address['address_line_2']) ? admin_e($address['address_line_2']) . '<br>' : '' ?>
                <?= admin_e($address['city'] ?? '') ?>, <?= admin_e($address['region'] ?? '') ?><br>
                <?= admin_e($address['country'] ?? 'Ghana') ?></p>
            <?php if (!empty($order['customer_note'])): ?><p class="admin-eyebrow">CUSTOMER NOTE</p><p><?= nl2br(admin_e($order['customer_note'])) ?></p><?php endif; ?>
        </section>
        <section class="order-detail-card">
            <p class="admin-eyebrow">PAYMENT</p>
            <?php if (!$payments): ?><p>No payment record.</p><?php else: ?>
                <?php foreach ($payments as $payment): ?>
                    <p><strong><?= admin_e(ucwords(str_replace('_', ' ', $payment['provider']))) ?></strong><br>
                    <?= admin_e(ucfirst($payment['status'])) ?> · <?= admin_e($payment['currency']) ?> <?= number_format((float) $payment['amount'], 2) ?></p>
                <?php endforeach; ?>
            <?php endif; ?>
            <p class="admin-eyebrow">ORDER TOTALS</p>
            <p>Subtotal: GH₵ <?= number_format((float) $order['subtotal'], 2) ?><br>
            Delivery: GH₵ <?= number_format((float) $order['shipping_total'], 2) ?><br>
            <strong>Total: GH₵ <?= number_format((float) $order['grand_total'], 2) ?></strong></p>
        </section>
    </div>
    <div class="table-wrap">
        <table><thead><tr><th>Product</th><th>SKU</th><th>Unit price</th><th>Quantity</th><th>Line total</th></tr></thead><tbody>
        <?php foreach ($items as $item): ?><tr>
            <td><?= admin_e($item['product_name']) ?></td>
            <td><?= admin_e($item['sku']) ?></td>
            <td>GH₵ <?= number_format((float) $item['unit_price'], 2) ?></td>
            <td><?= (int) $item['quantity'] ?></td>
            <td>GH₵ <?= number_format((float) $item['line_total'], 2) ?></td>
        </tr><?php endforeach; ?>
        </tbody></table>
    </div>
</section>
<?php admin_footer(); ?>
