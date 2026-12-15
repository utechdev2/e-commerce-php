<?php
declare(strict_types=1);

require __DIR__ . '/_init.php';

use App\\Core\\Security;

$user = Security::requireAdmin();
$orderNumber = trim((string) ($_GET['order'] ?? ''));
if (!preg_match('/^ORD-[0-9]{6}-[A-F0-9]{8}$/', $orderNumber)) {
    http_response_code(404);
    exit('Order not found.');
}

$allowedTransitions = [
    'pending' => ['confirmed', 'cancelled'],
    'confirmed' => ['processing', 'cancelled'],
    'processing' => ['shipped', 'cancelled'],
    'shipped' => ['delivered'],
    'delivered' => [],
    'cancelled' => [],
    'refunded' => [],
];

$notice = $_SESSION['admin_order_notice'] ?? null;
unset($_SESSION['admin_order_notice']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Security::requireCsrf();
    $targetStatus = strtolower(trim((string) ($_POST['status'] ?? '')));
    $error = null;

    try {
        $pdo->beginTransaction();

        $lockOrder = $pdo->prepare('SELECT id, status FROM orders WHERE order_number = :order_number FOR UPDATE');
        $lockOrder->execute(['order_number' => $orderNumber]);
        $lockedOrder = $lockOrder->fetch();

        if (!$lockedOrder) {
            throw new RuntimeException('This order could not be found.');
        }

        $currentStatus = (string) $lockedOrder['status'];
        if (!in_array($targetStatus, $allowedTransitions[$currentStatus] ?? [], true)) {
            throw new DomainException('That status change is not allowed. Refresh the order and try again.');
        }

        if ($targetStatus === 'cancelled') {
            // Checkout deducts stock for tracked products. Restore each surviving
            // product once, in the same transaction as the status change.
            $stockItems = $pdo->prepare(
                'SELECT product_id, SUM(quantity) AS quantity
                 FROM order_items
                 WHERE order_id = :order_id AND product_id IS NOT NULL AND inventory_deducted = 1
                 GROUP BY product_id
                 ORDER BY product_id'
            );
            $stockItems->execute(['order_id' => $lockedOrder['id']]);
            $restoreStock = $pdo->prepare(
                'UPDATE products SET stock_quantity = stock_quantity + :quantity WHERE id = :product_id'
            );
            foreach ($stockItems->fetchAll() as $stockItem) {
                $restoreStock->execute([
                    'quantity' => (int) $stockItem['quantity'],
                    'product_id' => (int) $stockItem['product_id'],
                ]);
            }
        }

        $updateOrder = $pdo->prepare(
            'UPDATE orders SET status = :status WHERE id = :id'
        );
        $updateOrder->execute([
            'status' => $targetStatus,
            'id' => $lockedOrder['id'],
        ]);

        $pdo->commit();
        $_SESSION['admin_order_notice'] = 'Order status updated to ' . ucfirst($targetStatus) . '.'
            . ($targetStatus === 'cancelled' ? ' Any stock deducted at checkout has been restored.' : '');
        header('Location: order-view.php?order=' . urlencode($orderNumber));
        exit;
    } catch (DomainException|RuntimeException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $exception->getMessage();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Order status update failed: ' . $exception->getMessage());
        $error = 'The order could not be updated. Please try again.';
    }

    $notice = ['type' => 'error', 'message' => $error];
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
$nextStatuses = $allowedTransitions[(string) $order['status']] ?? [];

admin_header('Order ' . $order['order_number'], $user);
?>
<section class="admin-panel">
    <div class="panel-heading">
        <div><p class="admin-eyebrow">ORDER DETAILS</p><h2><?= admin_e($order['order_number']) ?></h2></div>
        <a class="admin-button secondary" href="orders.php">Back to orders</a>
    </div>

    <?php if (is_array($notice) && !empty($notice['message'])): ?>
        <div class="<?= ($notice['type'] ?? 'success') === 'error' ? 'form-alert' : 'order-notice' ?>"><?= admin_e($notice['message']) ?></div>
    <?php elseif (is_string($notice) && $notice !== ''): ?>
        <div class="order-notice"><?= admin_e($notice) ?></div>
    <?php endif; ?>

    <div class="stats-grid">
        <article class="stat-card"><span>Order total</span><strong>GH₵ <?= number_format((float) $order['grand_total'], 2) ?></strong></article>
        <article class="stat-card"><span>Order status</span><strong><?= admin_e(ucfirst($order['status'])) ?></strong></article>
        <article class="stat-card"><span>Placed</span><strong><?= admin_e(date('d M Y H:i', strtotime($order['placed_at']))) ?></strong></article>
    </div>

    <section class="order-status-panel">
        <div>
            <p class="admin-eyebrow">ORDER WORKFLOW</p>
            <h3><?= admin_e(ucfirst($order['status'])) ?></h3>
            <?php if ($order['status'] === 'cancelled'): ?>
                <p>This order is cancelled. Its available product stock was restored when it was cancelled.</p>
            <?php elseif ($order['status'] === 'delivered' || $order['status'] === 'refunded'): ?>
                <p>This order has reached a final status. No further status changes are available.</p>
            <?php else: ?>
                <p>Move this order to the next stage when the action has actually been completed.</p>
            <?php endif; ?>
        </div>
        <?php if ($nextStatuses): ?>
            <form method="post" class="order-status-form" onsubmit="return confirm('Update this order status?');">
                <input type="hidden" name="_csrf" value="<?= admin_e(Security::csrfToken()) ?>">
                <label for="order-status">New status</label>
                <select id="order-status" name="status" required>
                    <?php foreach ($nextStatuses as $status): ?>
                        <option value="<?= admin_e($status) ?>"><?= admin_e(ucfirst($status)) ?></option>
                    <?php endforeach; ?>
                </select>
                <button class="admin-button" type="submit">Update order</button>
            </form>
        <?php else: ?>
            <span class="status-pill">No further actions</span>
        <?php endif; ?>
    </section>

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
