<?php
declare(strict_types=1);

require __DIR__ . '/_init.php';

use App\Core\Security;
use App\Core\EmailNotificationQueue;
use App\Core\InAppNotification;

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
    $action = (string) ($_POST['action'] ?? 'order_status');

    try {
        if ($action === 'payment_status') {
            $paymentId = filter_var($_POST['payment_id'] ?? null, FILTER_VALIDATE_INT);
            $targetPaymentStatus = strtolower(trim((string) ($_POST['payment_status'] ?? '')));
            if (!$paymentId || !in_array($targetPaymentStatus, ['successful', 'cancelled', 'refunded'], true)) {
                throw new DomainException('Choose a valid payment action.');
            }

            $pdo->beginTransaction();
            $lockPayment = $pdo->prepare(
                'SELECT p.id, p.status, p.provider
                 FROM payments p
                 INNER JOIN orders o ON o.id = p.order_id
                 WHERE p.id = :payment_id AND o.order_number = :order_number
                 FOR UPDATE'
            );
            $lockPayment->execute(['payment_id' => $paymentId, 'order_number' => $orderNumber]);
            $payment = $lockPayment->fetch();
            if (!$payment) {
                throw new RuntimeException('Payment record not found.');
            }

            $currentPaymentStatus = (string) $payment['status'];
            $paymentTransitions = [
                'pending' => ['successful', 'cancelled'],
                'successful' => ['refunded'],
                'failed' => [],
                'cancelled' => [],
                'refunded' => [],
            ];
            if (!in_array($targetPaymentStatus, $paymentTransitions[$currentPaymentStatus] ?? [], true)) {
                throw new DomainException('That payment status change is not allowed.');
            }

            $updatePayment = $pdo->prepare(
                'UPDATE payments
                 SET status = :status,
                     paid_at = CASE
                         WHEN :paid_status = "successful" THEN COALESCE(paid_at, CURRENT_TIMESTAMP)
                         ELSE paid_at
                     END
                 WHERE id = :id'
            );
            $updatePayment->execute([
                'status' => $targetPaymentStatus,
                'paid_status' => $targetPaymentStatus,
                'id' => $paymentId,
            ]);
            $pdo->commit();
            $_SESSION['admin_order_notice'] = 'Payment marked ' . ucfirst($targetPaymentStatus) . '.';
            header('Location: order-view.php?order=' . urlencode($orderNumber));
            exit;
        }

        if ($action === 'delivery_details') {
            $provider = trim((string) ($_POST['delivery_provider'] ?? ''));
            $tracking = trim((string) ($_POST['tracking_reference'] ?? ''));
            if (mb_strlen($provider) > 120 || mb_strlen($tracking) > 120) {
                throw new DomainException('Delivery provider and tracking reference must be 120 characters or fewer.');
            }
            $deliveryUpdate = $pdo->prepare(
                'UPDATE orders
                 SET delivery_provider = :provider,
                     tracking_reference = :tracking
                 WHERE order_number = :order_number'
            );
            $deliveryUpdate->execute([
                'provider' => $provider !== '' ? $provider : null,
                'tracking' => $tracking !== '' ? $tracking : null,
                'order_number' => $orderNumber,
            ]);
            $_SESSION['admin_order_notice'] = 'Delivery details saved.';
            header('Location: order-view.php?order=' . urlencode($orderNumber));
            exit;
        }

        if ($action !== 'order_status') {
            throw new DomainException('Unknown order action.');
        }

        $targetStatus = strtolower(trim((string) ($_POST['status'] ?? '')));
        $statusNote = trim((string) ($_POST['status_note'] ?? ''));
        if (mb_strlen($statusNote) > 500) throw new DomainException('The order update note must be 500 characters or fewer.');
        $pdo->beginTransaction();

        $lockOrder = $pdo->prepare('SELECT id, status FROM orders WHERE order_number = :order_number FOR UPDATE');
        $lockOrder->execute(['order_number' => $orderNumber]);
        $lockedOrder = $lockOrder->fetch();
        if (!$lockedOrder) {
            throw new RuntimeException('This order could not be found.');
        }

        $currentStatus = (string) $lockedOrder['status'];
        if (!in_array($targetStatus, $allowedTransitions[$currentStatus] ?? [], true)) {
            throw new DomainException('That order status change is not allowed. Refresh the page and try again.');
        }

        if ($targetStatus === 'cancelled') {
            $stockItems = $pdo->prepare(
                'SELECT product_id, SUM(quantity) AS quantity
                 FROM order_items
                 WHERE order_id = :order_id AND product_id IS NOT NULL AND variant_id IS NULL AND inventory_deducted = 1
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
            $variantStockItems=$pdo->prepare('SELECT variant_id,SUM(quantity) quantity FROM order_items WHERE order_id=:order_id AND variant_id IS NOT NULL AND inventory_deducted=1 GROUP BY variant_id ORDER BY variant_id');
            $variantStockItems->execute(['order_id'=>$lockedOrder['id']]);
            $restoreVariantStock=$pdo->prepare('UPDATE product_variants SET stock_quantity=stock_quantity+:quantity WHERE id=:variant_id');
            foreach($variantStockItems->fetchAll() as $stockItem){$restoreVariantStock->execute(['quantity'=>(int)$stockItem['quantity'],'variant_id'=>(int)$stockItem['variant_id']]);}
            $cancelPendingPayments = $pdo->prepare(
                "UPDATE payments SET status = 'cancelled'
                 WHERE order_id = :order_id AND status = 'pending'"
            );
            $cancelPendingPayments->execute(['order_id' => $lockedOrder['id']]);
        }

        $updateOrder = $pdo->prepare(
            'UPDATE orders
             SET status = :status,
                 shipped_at = CASE WHEN :shipped_status = "shipped" THEN COALESCE(shipped_at, CURRENT_TIMESTAMP) ELSE shipped_at END,
                 delivered_at = CASE WHEN :delivered_status = "delivered" THEN COALESCE(delivered_at, CURRENT_TIMESTAMP) ELSE delivered_at END
             WHERE id = :id'
        );
        $updateOrder->execute([
            'status' => $targetStatus,
            'shipped_status' => $targetStatus,
            'delivered_status' => $targetStatus,
            'id' => $lockedOrder['id'],
        ]);

        $historyInsert = $pdo->prepare(
            'INSERT INTO order_status_history (order_id, previous_status, new_status, changed_by, note)
             VALUES (:order_id, :previous_status, :new_status, :changed_by, :note)'
        );
        $historyInsert->execute([
            'order_id' => $lockedOrder['id'],
            'previous_status' => $currentStatus,
            'new_status' => $targetStatus,
            'changed_by' => (int) $user['id'],
            'note' => $statusNote !== '' ? $statusNote : null,
        ]);

        $pdo->commit();

        // Notify after the database update is committed. Notification failures
        // are recorded in the email outbox and do not affect the order workflow.
        if (in_array($targetStatus, ['confirmed', 'processing', 'shipped', 'delivered', 'cancelled'], true)) {
            $notificationQuery = $pdo->prepare(
                'SELECT order_number, user_id, customer_name, customer_email, delivery_provider, tracking_reference
                 FROM orders WHERE id = :id LIMIT 1'
            );
            $notificationQuery->execute(['id' => $lockedOrder['id']]);
            $notificationOrder = $notificationQuery->fetch();
            if ($notificationOrder) {
                (new EmailNotificationQueue($pdo, $config))->queueStatusUpdate((int) $lockedOrder['id'], $notificationOrder, $targetStatus);
                $copy = [
                    'confirmed' => ['Order confirmed', 'Your order ' . $orderNumber . ' has been confirmed.'],
                    'processing' => ['Order being prepared', 'Your order ' . $orderNumber . ' is being prepared.'],
                    'shipped' => ['Your order is on its way', 'Your order ' . $orderNumber . ' has been shipped.'],
                    'delivered' => ['Order delivered', 'Your order ' . $orderNumber . ' has been marked delivered.'],
                    'cancelled' => ['Order cancelled', 'Your order ' . $orderNumber . ' has been cancelled.'],
                ];
                if (isset($copy[$targetStatus])) {
                    try {
                    (new InAppNotification($pdo))->customer(
                        isset($notificationOrder['user_id']) ? (int) $notificationOrder['user_id'] : null,
                        'order_' . $targetStatus,
                        $copy[$targetStatus][0],
                        $copy[$targetStatus][1],
                        rtrim((string) $config['app']['base_url'], '/') . '/order-tracking.php?order=' . rawurlencode($orderNumber),
                        (int) $lockedOrder['id']
                    );
                    } catch (Throwable $notificationError) { error_log('In-app order notification failed: ' . $notificationError->getMessage()); }
                }
            }
        }

        $_SESSION['admin_order_notice'] = 'Order status updated to ' . ucfirst($targetStatus) . '.'
            . ($targetStatus === 'cancelled' ? ' Any stock deducted at checkout has been restored and pending payments cancelled.' : '');
        header('Location: order-view.php?order=' . urlencode($orderNumber));
        exit;
    } catch (DomainException|RuntimeException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $notice = ['type' => 'error', 'message' => $exception->getMessage()];
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Order administration update failed: ' . $exception->getMessage());
        $notice = ['type' => 'error', 'message' => 'The change could not be saved. Please try again.'];
    }
}

$statement = $pdo->prepare('SELECT * FROM orders WHERE order_number = :order_number LIMIT 1');
$statement->execute(['order_number' => $orderNumber]);
$order = $statement->fetch();
if (!$order) {
    http_response_code(404);
    exit('Order not found.');
}

$itemQuery = $pdo->prepare('SELECT product_name, sku, selected_options, unit_price, quantity, line_total FROM order_items WHERE order_id = :order_id ORDER BY id');
$itemQuery->execute(['order_id' => $order['id']]);
$items = $itemQuery->fetchAll();

$paymentQuery = $pdo->prepare('SELECT id, provider, amount, currency, status, created_at, paid_at FROM payments WHERE order_id = :order_id ORDER BY id DESC');
$paymentQuery->execute(['order_id' => $order['id']]);
$payments = $paymentQuery->fetchAll();
$address = json_decode((string) $order['shipping_address'], true) ?: [];
$nextStatuses = $allowedTransitions[(string) $order['status']] ?? [];
$historyQuery = $pdo->prepare('SELECT h.previous_status,h.new_status,h.note,h.created_at,u.first_name,u.last_name FROM order_status_history h LEFT JOIN users u ON u.id=h.changed_by WHERE h.order_id=:order_id ORDER BY h.created_at DESC,h.id DESC');
$historyQuery->execute(['order_id'=>$order['id']]);
$statusHistory = $historyQuery->fetchAll();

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
                <p>This order is cancelled. Any inventory deducted at checkout has been restored.</p>
            <?php elseif ($order['status'] === 'delivered' || $order['status'] === 'refunded'): ?>
                <p>This order has reached a final status. No further order-status changes are available.</p>
            <?php else: ?>
                <p>Move this order to the next stage when the action has actually been completed.</p>
            <?php endif; ?>
        </div>
        <?php if ($nextStatuses): ?>
            <form method="post" class="order-status-form" onsubmit="return confirm('Update this order status?');">
                <input type="hidden" name="_csrf" value="<?= admin_e(Security::csrfToken()) ?>">
                <input type="hidden" name="action" value="order_status">
                <label for="order-status">New status</label>
                <select id="order-status" name="status" required>
                    <?php foreach ($nextStatuses as $status): ?>
                        <option value="<?= admin_e($status) ?>"><?= admin_e(ucfirst($status)) ?></option>
                    <?php endforeach; ?>
                </select>
                <label for="status-note">Internal update note (optional)</label>
                <textarea id="status-note" name="status_note" maxlength="500" rows="2" placeholder="e.g. Customer confirmed delivery details"></textarea>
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
            <p class="admin-eyebrow">PAYMENT MANAGEMENT</p>
            <?php if (!$payments): ?><p>No payment record.</p><?php else: ?>
                <?php foreach ($payments as $payment): ?>
                    <div class="payment-admin-row">
                        <p><strong><?= admin_e(ucwords(str_replace('_', ' ', $payment['provider']))) ?></strong><br>
                        <?= admin_e(ucfirst($payment['status'])) ?> · <?= admin_e($payment['currency']) ?> <?= number_format((float) $payment['amount'], 2) ?>
                        <?php if (!empty($payment['paid_at'])): ?><br><span class="table-subtext">Paid <?= admin_e(date('d M Y H:i', strtotime($payment['paid_at']))) ?></span><?php endif; ?></p>
                        <?php
                        $paymentActions = [
                            'pending' => ['successful' => 'Mark received', 'cancelled' => 'Cancel payment'],
                            'successful' => ['refunded' => 'Mark refunded'],
                        ];
                        $availablePaymentActions = $paymentActions[$payment['status']] ?? [];
                        ?>
                        <?php if ($availablePaymentActions): ?>
                            <form method="post" class="payment-action-form" onsubmit="return confirm('Confirm this payment update?');">
                                <input type="hidden" name="_csrf" value="<?= admin_e(Security::csrfToken()) ?>">
                                <input type="hidden" name="action" value="payment_status">
                                <input type="hidden" name="payment_id" value="<?= (int) $payment['id'] ?>">
                                <select name="payment_status" aria-label="Payment action">
                                    <?php foreach ($availablePaymentActions as $paymentValue => $paymentLabel): ?>
                                        <option value="<?= admin_e($paymentValue) ?>"><?= admin_e($paymentLabel) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button class="admin-button secondary" type="submit">Save payment</button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
            <p class="admin-eyebrow">ORDER TOTALS</p>
            <p>Subtotal: GH₵ <?= number_format((float) $order['subtotal'], 2) ?><br>
            Discount: − GH₵ <?= number_format((float) $order['discount_total'], 2) ?><br>
            Delivery: GH₵ <?= number_format((float) $order['shipping_total'], 2) ?><br>
            <strong>Total: GH₵ <?= number_format((float) $order['grand_total'], 2) ?></strong></p>
        </section>
    </div>

    <section class="admin-panel order-history-panel">
        <div class="panel-heading"><div><p class="admin-eyebrow">AUDIT TRAIL</p><h2>Order activity</h2></div></div>
        <ol class="order-history-list">
            <li><span class="order-history-dot"></span><div><strong>Order placed</strong><p>Customer submitted this order.</p><small><?= admin_e(date('d M Y H:i', strtotime($order['placed_at']))) ?></small></div></li>
            <?php foreach($statusHistory as $entry): ?>
            <li><span class="order-history-dot"></span><div><strong><?= admin_e(ucfirst($entry['new_status'])) ?></strong><p><?= $entry['previous_status'] ? 'Changed from '.admin_e(ucfirst($entry['previous_status'])) : 'Status recorded' ?><?= !empty($entry['first_name']) ? ' by '.admin_e(trim($entry['first_name'].' '.$entry['last_name'])) : '' ?></p><?php if(!empty($entry['note'])): ?><blockquote><?= nl2br(admin_e($entry['note'])) ?></blockquote><?php endif; ?><small><?= admin_e(date('d M Y H:i',strtotime($entry['created_at']))) ?></small></div></li>
            <?php endforeach; ?>
        </ol>
    </section>

    <section class="admin-panel delivery-admin-panel">
        <div class="panel-heading"><div><p class="admin-eyebrow">FULFILMENT</p><h2>Delivery tracking</h2></div></div>
        <p class="field-help">Add the delivery company and tracking reference when you arrange dispatch. The shipped and delivered dates are recorded automatically when the order status changes.</p>
        <form method="post" class="delivery-details-form">
            <input type="hidden" name="_csrf" value="<?= admin_e(Security::csrfToken()) ?>">
            <input type="hidden" name="action" value="delivery_details">
            <label>Delivery company / method
                <input type="text" name="delivery_provider" maxlength="120" value="<?= admin_e($order['delivery_provider'] ?? '') ?>" placeholder="e.g. Local dispatch rider">
            </label>
            <label>Tracking reference
                <input type="text" name="tracking_reference" maxlength="120" value="<?= admin_e($order['tracking_reference'] ?? '') ?>" placeholder="Enter tracking code (if available)">
            </label>
            <button class="admin-button" type="submit">Save delivery details</button>
        </form>
        <div class="delivery-timestamps">
            <span>Shipped: <strong><?= !empty($order['shipped_at']) ? admin_e(date('d M Y H:i', strtotime($order['shipped_at']))) : 'Not yet shipped' ?></strong></span>
            <span>Delivered: <strong><?= !empty($order['delivered_at']) ? admin_e(date('d M Y H:i', strtotime($order['delivered_at']))) : 'Not yet delivered' ?></strong></span>
        </div>
    </section>

    <section class="admin-panel">
        <div class="panel-heading"><div><p class="admin-eyebrow">ORDER CONTENTS</p><h2>Items purchased</h2></div></div>
        <div class="table-wrap">
            <table><thead><tr><th>Product</th><th>SKU</th><th>Unit price</th><th>Quantity</th><th>Line total</th></tr></thead><tbody>
            <?php foreach ($items as $item): ?><tr>
                <td><?= admin_e($item['product_name']) ?><?php $selectedOptions = json_decode((string) ($item['selected_options'] ?? ''), true) ?: []; if ($selectedOptions): ?><small class="table-subtext"><?= admin_e(implode(' · ', array_map(fn($key, $value) => $key . ': ' . $value, array_keys($selectedOptions), array_values($selectedOptions)))) ?></small><?php endif; ?></td>
                <td><?= admin_e($item['sku']) ?></td>
                <td>GH₵ <?= number_format((float) $item['unit_price'], 2) ?></td>
                <td><?= (int) $item['quantity'] ?></td>
                <td>GH₵ <?= number_format((float) $item['line_total'], 2) ?></td>
            </tr><?php endforeach; ?>
            </tbody></table>
        </div>
    </section>
</section>
<?php admin_footer(); ?>
