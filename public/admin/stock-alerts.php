<?php
declare(strict_types=1);

require __DIR__ . '/_init.php';

use App\Core\Security;

$user = Security::requireAdmin();

$thresholdInput = filter_input(INPUT_GET, 'threshold', FILTER_VALIDATE_INT);
$threshold = ($thresholdInput !== false && $thresholdInput !== null && $thresholdInput >= 1 && $thresholdInput <= 1000)
    ? $thresholdInput
    : 5;

$sql = "
    SELECT * FROM (
        SELECT p.id AS product_id, NULL AS variant_id, p.name AS product_name,
               p.sku, 'Product stock' AS stock_label, p.stock_quantity AS quantity,
               p.status AS product_status
        FROM products p
        WHERE p.track_inventory = 1
          AND p.status = 'active'
          AND NOT EXISTS (
              SELECT 1 FROM product_variants pv
              WHERE pv.product_id = p.id AND pv.is_active = 1
          )
        UNION ALL
        SELECT p.id AS product_id, pv.id AS variant_id, p.name AS product_name,
               pv.sku, CAST(pv.option_values AS CHAR) AS stock_label,
               pv.stock_quantity AS quantity, p.status AS product_status
        FROM product_variants pv
        INNER JOIN products p ON p.id = pv.product_id
        WHERE pv.is_active = 1
          AND p.track_inventory = 1
          AND p.status = 'active'
    ) stock_levels
    WHERE quantity <= :threshold
    ORDER BY quantity ASC, product_name ASC, sku ASC
";
$stmt = $pdo->prepare($sql);
$stmt->execute(['threshold' => $threshold]);
$alerts = $stmt->fetchAll();

$outOfStock = array_values(array_filter($alerts, static fn (array $row): bool => (int) $row['quantity'] === 0));
$lowStock = array_values(array_filter($alerts, static fn (array $row): bool => (int) $row['quantity'] > 0));
$totalTracked = (int) $pdo->query(
    "SELECT
       (SELECT COUNT(*) FROM products p
        WHERE p.track_inventory=1 AND p.status='active'
          AND NOT EXISTS (SELECT 1 FROM product_variants pv WHERE pv.product_id=p.id AND pv.is_active=1))
       +
       (SELECT COUNT(*) FROM product_variants pv
        INNER JOIN products p ON p.id=pv.product_id
        WHERE pv.is_active=1 AND p.track_inventory=1 AND p.status='active')"
)->fetchColumn();

admin_header('Stock alerts', $user);
?>
<section class="admin-panel stock-alert-intro">
    <div><p class="admin-eyebrow">INVENTORY WATCH</p><h2>Catch stock problems before they affect orders.</h2><p>Active products and active variants are monitored separately. Products with active variants use variant stock levels instead of the parent product quantity.</p></div>
    <form method="get" class="stock-threshold-form">
        <label>Low-stock threshold
            <input type="number" name="threshold" min="1" max="1000" value="<?= (int) $threshold ?>">
        </label>
        <button class="admin-button" type="submit">Update</button>
    </form>
</section>
<div class="stats-grid stock-alert-stats">
    <article class="stat-card"><span>Out of stock</span><strong><?= number_format(count($outOfStock)) ?></strong><small>Items with no available units</small></article>
    <article class="stat-card"><span>Low stock</span><strong><?= number_format(count($lowStock)) ?></strong><small>Between 1 and <?= (int) $threshold ?> units</small></article>
    <article class="stat-card"><span>Items monitored</span><strong><?= number_format($totalTracked) ?></strong><small>Active inventory-managed products and variants</small></article>
    <article class="stat-card"><span>Alert threshold</span><strong><?= (int) $threshold ?></strong><small>Units or fewer</small></article>
</div>
<section class="admin-panel stock-alert-list">
    <div class="panel-heading"><div><p class="admin-eyebrow">ACTION REQUIRED</p><h2>Stock needing attention</h2></div><a href="<?= admin_e(admin_url('inventory.php')) ?>">Open inventory →</a></div>
    <?php if (!$alerts): ?><div class="empty-admin"><h3>Stock levels look healthy</h3><p>No active tracked product or variant is at or below <?= (int) $threshold ?> units.</p></div>
    <?php else: ?><div class="table-wrap"><table><thead><tr><th>Product</th><th>SKU</th><th>Stock item</th><th>Available</th><th>Condition</th><th></th></tr></thead><tbody>
        <?php foreach ($alerts as $alert): ?>
            <?php
            $options = $alert['variant_id'] ? json_decode((string) $alert['stock_label'], true) : null;
            $optionLabel = is_array($options) ? implode(' · ', array_map(static fn ($key, $value): string => (string) $key . ': ' . (string) $value, array_keys($options), array_values($options))) : (string) $alert['stock_label'];
            $quantity = (int) $alert['quantity'];
            ?>
            <tr>
                <td><strong><?= admin_e($alert['product_name']) ?></strong></td>
                <td><?= admin_e($alert['sku']) ?></td>
                <td><?= admin_e($optionLabel) ?></td>
                <td><strong><?= $quantity ?></strong></td>
                <td><span class="stock-alert-pill <?= $quantity === 0 ? 'is-empty' : 'is-low' ?>"><?= $quantity === 0 ? 'Out of stock' : 'Low stock' ?></span></td>
                <td><a class="table-action" href="<?= admin_e(admin_url('product-form.php?id=' . (int) $alert['product_id'])) ?>">Manage</a></td>
            </tr>
        <?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
</section>
<p class="stock-alert-footnote">These alerts are calculated from current database stock whenever this page loads. The threshold is a view filter and does not change product stock or trigger customer notifications.</p>
<?php admin_footer(); ?>
