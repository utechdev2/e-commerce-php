<?php
declare(strict_types=1);

require __DIR__ . '/_init.php';

use App\Core\Security;

$user = Security::requireAdmin();
$stats = [
    'products' => (int) $pdo->query("SELECT COUNT(*) FROM products WHERE status <> 'archived'")->fetchColumn(),
    'active' => (int) $pdo->query("SELECT COUNT(*) FROM products WHERE status = 'active'")->fetchColumn(),
    'low_stock' => (int) $pdo->query("SELECT COUNT(*) FROM products WHERE status = 'active' AND track_inventory = 1 AND stock_quantity <= 5")->fetchColumn(),
    'orders' => (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE status NOT IN ('cancelled', 'refunded')")->fetchColumn(),
];
$recent = $pdo->query(
    'SELECT id, order_number, customer_name, grand_total, currency, status, placed_at
     FROM orders ORDER BY placed_at DESC LIMIT 6'
)->fetchAll();

admin_header('Overview', $user);
?>
<section class="welcome-panel">
    <div><p class="admin-eyebrow">YOUR BUSINESS AT A GLANCE</p><h2>Good to see you, <?= admin_e($user['first_name'] ?? 'there') ?>.</h2><p>Here's what's happening in your store.</p></div>
    <a class="admin-button" href="<?= admin_e(admin_url('product-form.php')) ?>">＋ Add a product</a>
</section>
<div class="stats-grid">
    <article class="stat-card"><span>Total products</span><strong><?= $stats['products'] ?></strong><small>Across all categories</small></article>
    <article class="stat-card"><span>Published products</span><strong><?= $stats['active'] ?></strong><small>Visible in the catalogue</small></article>
    <article class="stat-card"><span>Low stock</span><strong><?= $stats['low_stock'] ?></strong><small>Five units or fewer</small></article>
    <article class="stat-card"><span>Orders</span><strong><?= $stats['orders'] ?></strong><small>Excluding cancelled/refunded</small></article>
</div>
<section class="admin-panel">
    <div class="panel-heading"><div><p class="admin-eyebrow">LATEST ACTIVITY</p><h2>Recent orders</h2></div><a href="<?= admin_e(admin_url('orders.php')) ?>">View all →</a></div>
    <?php if (!$recent): ?><div class="empty-admin"><h3>No orders yet</h3><p>Customer orders will appear here when checkout is enabled.</p></div>
    <?php else: ?>
    <div class="table-wrap"><table><thead><tr><th>Order</th><th>Customer</th><th>Total</th><th>Status</th><th>Date</th></tr></thead><tbody>
    <?php foreach ($recent as $order): ?><tr><td><?= admin_e($order['order_number']) ?></td><td><?= admin_e($order['customer_name']) ?></td><td><?= admin_e($order['currency']) ?> <?= number_format((float) $order['grand_total'], 2) ?></td><td><span class="status-pill"><?= admin_e(ucfirst($order['status'])) ?></span></td><td><?= admin_e(date('d M Y', strtotime($order['placed_at']))) ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
</section>
<?php admin_footer(); ?>
