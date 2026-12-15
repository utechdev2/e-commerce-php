<?php
declare(strict_types=1);

require __DIR__ . '/_init.php';

use App\Core\Security;

$user = Security::requireAdmin();
$orders = $pdo->query(
    'SELECT order_number, customer_name, grand_total, currency, status, placed_at
     FROM orders ORDER BY placed_at DESC LIMIT 100'
)->fetchAll();

admin_header('Orders', $user);
?>
<section class="admin-panel">
    <div class="panel-heading"><div><p class="admin-eyebrow">CUSTOMER PURCHASES</p><h2>Orders</h2></div></div>
    <?php if (!$orders): ?><div class="empty-admin"><h3>No orders yet</h3><p>New customer purchases will appear here.</p></div>
    <?php else: ?><div class="table-wrap"><table><thead><tr><th>Order</th><th>Customer</th><th>Total</th><th>Status</th><th>Placed</th></tr></thead><tbody>
    <?php foreach ($orders as $order): ?><tr><td><a href="order-view.php?order=<?= urlencode($order[&quot;order_number&quot;]) ?>"><?= admin_e($order[&quot;order_number&quot;]) ?></a></td><td><?= admin_e($order['customer_name']) ?></td><td><?= admin_e($order['currency']) ?> <?= number_format((float) $order['grand_total'], 2) ?></td><td><span class="status-pill"><?= admin_e(ucfirst($order['status'])) ?></span></td><td><?= admin_e(date('d M Y H:i', strtotime($order['placed_at']))) ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
</section>
<?php admin_footer(); ?>
