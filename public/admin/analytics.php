<?php
declare(strict_types=1);

require __DIR__ . '/_init.php';

use App\Core\Security;

$user = Security::requireAdmin();

$range = (string) ($_GET['range'] ?? '30');
$allowedRanges = ['7', '30', '90', '365', 'custom'];
if (!in_array($range, $allowedRanges, true)) {
    $range = '30';
}

$today = new DateTimeImmutable('today');
$startInput = trim((string) ($_GET['from'] ?? ''));
$endInput = trim((string) ($_GET['to'] ?? ''));
$dateError = '';

$validDate = static function (string $value): bool {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return false;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $errors = DateTimeImmutable::getLastErrors();
    return $date !== false
        && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
        && $date->format('Y-m-d') === $value;
};

if ($range === 'custom') {
    if (!$validDate($startInput) || !$validDate($endInput)) {
        $dateError = 'Enter a valid start date and end date.';
        $startDate = $today->modify('-29 days');
        $endDate = $today;
    } else {
        $startDate = new DateTimeImmutable($startInput);
        $endDate = new DateTimeImmutable($endInput);
        if ($startDate > $endDate || $startDate->diff($endDate)->days > 730) {
            $dateError = 'The date range must be in order and cannot exceed two years.';
            $startDate = $today->modify('-29 days');
            $endDate = $today;
        }
    }
} else {
    $days = (int) $range;
    $startDate = $today->modify('-' . ($days - 1) . ' days');
    $endDate = $today;
    $startInput = $startDate->format('Y-m-d');
    $endInput = $endDate->format('Y-m-d');
}

$from = $startDate->format('Y-m-d 00:00:00');
$until = $endDate->modify('+1 day')->format('Y-m-d 00:00:00');
$params = [':from_date' => $from, ':until_date' => $until];
$eligible = "placed_at >= :from_date AND placed_at < :until_date AND status NOT IN ('cancelled', 'refunded')";

$currencyRows = $pdo->prepare(
    "SELECT currency, COUNT(*) AS order_count, SUM(grand_total) AS order_value,
            SUM(subtotal) AS product_value, SUM(discount_total) AS discounts,
            SUM(shipping_total) AS delivery_value
     FROM orders
     WHERE {$eligible}
     GROUP BY currency ORDER BY currency"
);
$currencyRows->execute($params);
$currencyTotals = $currencyRows->fetchAll();

$comparisonStart = $startDate->modify('-' . max(1, $startDate->diff($endDate)->days + 1) . ' days')->format('Y-m-d 00:00:00');
$comparison = $pdo->prepare(
    "SELECT currency, COUNT(*) AS order_count, SUM(grand_total) AS order_value
     FROM orders
     WHERE placed_at >= :comparison_from AND placed_at < :comparison_until
       AND status NOT IN ('cancelled', 'refunded')
     GROUP BY currency ORDER BY currency"
);
$comparison->execute([':comparison_from' => $comparisonStart, ':comparison_until' => $from]);
$comparisonRows = $comparison->fetchAll();

$trendFormat = match (true) {
    (int) ($range === 'custom' ? $startDate->diff($endDate)->days : $range) <= 31 => '%Y-%m-%d',
    (int) ($range === 'custom' ? $startDate->diff($endDate)->days : $range) <= 120 => '%x-W%v',
    default => '%Y-%m',
};
$trend = $pdo->prepare(
    "SELECT DATE_FORMAT(placed_at, :date_format) AS period, currency,
            COUNT(*) AS order_count, SUM(grand_total) AS order_value
     FROM orders
     WHERE {$eligible}
     GROUP BY period, currency ORDER BY MIN(placed_at), currency"
);
$trend->execute([':date_format' => $trendFormat] + $params);
$trendRows = $trend->fetchAll();

$bestSellers = $pdo->prepare(
    "SELECT oi.product_name, oi.sku, SUM(oi.quantity) AS units_sold,
            SUM(oi.line_total) AS item_value, COUNT(DISTINCT oi.order_id) AS orders_count, o.currency
     FROM order_items oi
     INNER JOIN orders o ON o.id = oi.order_id
     WHERE o.placed_at >= :from_date AND o.placed_at < :until_date
       AND o.status NOT IN ('cancelled', 'refunded')
     GROUP BY oi.product_id, oi.product_name, oi.sku, o.currency
     ORDER BY units_sold DESC, item_value DESC LIMIT 10"
);
$bestSellers->execute($params);
$bestSellerRows = $bestSellers->fetchAll();

$categorySales = $pdo->prepare(
    "SELECT c.name AS category_name, SUM(oi.quantity) AS units_sold,
            SUM(oi.line_total) AS item_value, COUNT(DISTINCT oi.order_id) AS orders_count, o.currency
     FROM order_items oi
     INNER JOIN orders o ON o.id = oi.order_id
     INNER JOIN products p ON p.id = oi.product_id
     INNER JOIN categories c ON c.id = p.category_id
     WHERE o.placed_at >= :from_date AND o.placed_at < :until_date
       AND o.status NOT IN ('cancelled', 'refunded')
     GROUP BY c.id, c.name, o.currency ORDER BY item_value DESC LIMIT 10"
);
$categorySales->execute($params);
$categoryRows = $categorySales->fetchAll();

$statusQuery = $pdo->prepare(
    'SELECT status, COUNT(*) AS order_count
     FROM orders WHERE placed_at >= :from_date AND placed_at < :until_date
     GROUP BY status ORDER BY order_count DESC'
);
$statusQuery->execute($params);
$statusRows = $statusQuery->fetchAll();

$customerQuery = $pdo->prepare(
    "SELECT customer_name, customer_email, COUNT(*) AS order_count,
            SUM(grand_total) AS order_value, MAX(placed_at) AS latest_order, currency
     FROM orders
     WHERE placed_at >= :from_date AND placed_at < :until_date
       AND status NOT IN ('cancelled', 'refunded')
     GROUP BY customer_email, customer_name, currency
     ORDER BY order_count DESC, order_value DESC LIMIT 10"
);
$customerQuery->execute($params);
$customerRows = $customerQuery->fetchAll();

$repeatQuery = $pdo->prepare(
    "SELECT COUNT(*) FROM (
        SELECT customer_email FROM orders
        WHERE placed_at >= :from_date AND placed_at < :until_date
          AND status NOT IN ('cancelled', 'refunded')
        GROUP BY customer_email HAVING COUNT(*) > 1
     ) repeat_customers"
);
$repeatQuery->execute($params);
$repeatCustomers = (int) $repeatQuery->fetchColumn();

$totalOrders = array_sum(array_map(static fn (array $row): int => (int) $row['order_count'], $currencyTotals));
$totalOrderValue = [];
foreach ($currencyTotals as $row) {
    $totalOrderValue[] = $row['currency'] . ' ' . number_format((float) $row['order_value'], 2);
}
$averageOrderValues = [];
foreach ($currencyTotals as $row) {
    $averageOrderValues[] = $row['currency'] . ' ' . number_format((float) $row['order_value'] / max(1, (int) $row['order_count']), 2);
}
$comparisonByCurrency = [];
foreach ($comparisonRows as $row) {
    $comparisonByCurrency[$row['currency']] = $row;
}
$periodLabel = $startDate->format('d M Y') . ' – ' . $endDate->format('d M Y');

admin_header('Store analytics', $user);
?>
<section class="admin-panel analytics-intro">
    <div><p class="admin-eyebrow">BUSINESS PERFORMANCE</p><h2>Understand how your store is performing.</h2><p>Sales value is based on placed orders and excludes cancelled or refunded orders. It is not the same as cash collected.</p></div>
    <form method="get" class="analytics-filter">
        <label>Period
            <select name="range" id="analytics-range">
                <option value="7" <?= $range === '7' ? 'selected' : '' ?>>Last 7 days</option>
                <option value="30" <?= $range === '30' ? 'selected' : '' ?>>Last 30 days</option>
                <option value="90" <?= $range === '90' ? 'selected' : '' ?>>Last 90 days</option>
                <option value="365" <?= $range === '365' ? 'selected' : '' ?>>Last 12 months</option>
                <option value="custom" <?= $range === 'custom' ? 'selected' : '' ?>>Custom dates</option>
            </select>
        </label>
        <label class="analytics-custom-date">From <input type="date" name="from" value="<?= admin_e($startDate->format('Y-m-d')) ?>"></label>
        <label class="analytics-custom-date">To <input type="date" name="to" value="<?= admin_e($endDate->format('Y-m-d')) ?>"></label>
        <button class="admin-button" type="submit">Apply</button>
    </form>
    <p class="analytics-period"><?= admin_e($periodLabel) ?></p>
    <?php if ($dateError !== ''): ?><p class="analytics-error"><?= admin_e($dateError) ?></p><?php endif; ?>
</section>

<div class="stats-grid analytics-stats">
    <article class="stat-card"><span>Valid orders</span><strong><?= number_format($totalOrders) ?></strong><small>Excludes cancelled and refunded</small></article>
    <article class="stat-card"><span>Sales value by currency</span><strong class="analytics-multivalue"><?= $totalOrderValue ? implode('<br>', array_map('admin_e', $totalOrderValue)) : '—' ?></strong><small>Order grand totals</small></article>
    <article class="stat-card"><span>Average order value</span><strong class="analytics-multivalue"><?= $averageOrderValues ? implode('<br>', array_map('admin_e', $averageOrderValues)) : '—' ?></strong><small>Sales value ÷ valid orders</small></article>
    <article class="stat-card"><span>Repeat customers</span><strong><?= number_format($repeatCustomers) ?></strong><small>More than one valid order in period</small></article>
</div>

<section class="admin-panel analytics-section">
    <div class="panel-heading"><div><p class="admin-eyebrow">SALES TREND</p><h2>Order value over time</h2></div></div>
    <?php if (!$trendRows): ?><div class="empty-admin"><h3>No sales in this period</h3><p>Sales trends will appear here when valid orders are placed.</p></div>
    <?php else: ?><div class="table-wrap"><table><thead><tr><th>Period</th><th>Currency</th><th>Orders</th><th>Order value</th></tr></thead><tbody>
        <?php foreach ($trendRows as $row): ?><tr><td><?= admin_e($row['period']) ?></td><td><?= admin_e($row['currency']) ?></td><td><?= number_format((int) $row['order_count']) ?></td><td><?= admin_e($row['currency']) ?> <?= number_format((float) $row['order_value'], 2) ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
    <?php if ($comparisonRows): ?><p class="analytics-note">Previous equal-length period:
        <?php foreach ($comparisonRows as $i => $row): ?><?= $i ? ' · ' : '' ?><?= admin_e($row['currency']) ?> <?= number_format((float) $row['order_value'], 2) ?> (<?= (int) $row['order_count'] ?> orders)<?php endforeach; ?>
    </p><?php endif; ?>
</section>

<div class="analytics-two-column">
    <section class="admin-panel analytics-section"><div class="panel-heading"><div><p class="admin-eyebrow">PRODUCT PERFORMANCE</p><h2>Best-selling products</h2></div></div>
        <?php if (!$bestSellerRows): ?><div class="empty-admin"><p>No product sales in this period.</p></div><?php else: ?><div class="table-wrap"><table><thead><tr><th>Product</th><th>Units</th><th>Orders</th><th>Item value</th></tr></thead><tbody>
        <?php foreach ($bestSellerRows as $row): ?><tr><td><strong><?= admin_e($row['product_name']) ?></strong><small class="analytics-subline"><?= admin_e($row['sku']) ?></small></td><td><?= number_format((int) $row['units_sold']) ?></td><td><?= number_format((int) $row['orders_count']) ?></td><td><?= admin_e($row['currency']) ?> <?= number_format((float) $row['item_value'], 2) ?></td></tr><?php endforeach; ?>
        </tbody></table></div><?php endif; ?>
    </section>
    <section class="admin-panel analytics-section"><div class="panel-heading"><div><p class="admin-eyebrow">DEPARTMENT PERFORMANCE</p><h2>Sales by category</h2></div></div>
        <?php if (!$categoryRows): ?><div class="empty-admin"><p>No category sales in this period.</p></div><?php else: ?><div class="table-wrap"><table><thead><tr><th>Category</th><th>Units</th><th>Item value</th></tr></thead><tbody>
        <?php foreach ($categoryRows as $row): ?><tr><td><?= admin_e($row['category_name']) ?></td><td><?= number_format((int) $row['units_sold']) ?></td><td><?= admin_e($row['currency']) ?> <?= number_format((float) $row['item_value'], 2) ?></td></tr><?php endforeach; ?>
        </tbody></table></div><?php endif; ?>
    </section>
</div>

<div class="analytics-two-column">
    <section class="admin-panel analytics-section"><div class="panel-heading"><div><p class="admin-eyebrow">ORDER PIPELINE</p><h2>Order statuses</h2></div></div>
        <?php if (!$statusRows): ?><div class="empty-admin"><p>No orders in this period.</p></div><?php else: ?><div class="analytics-status-list">
        <?php foreach ($statusRows as $row): ?><div><span class="status-pill status-<?= admin_e($row['status']) ?>"><?= admin_e(ucfirst($row['status'])) ?></span><strong><?= number_format((int) $row['order_count']) ?></strong></div><?php endforeach; ?>
        </div><?php endif; ?>
    </section>
    <section class="admin-panel analytics-section"><div class="panel-heading"><div><p class="admin-eyebrow">CUSTOMER RELATIONSHIPS</p><h2>Top customers</h2></div></div>
        <?php if (!$customerRows): ?><div class="empty-admin"><p>No customer activity in this period.</p></div><?php else: ?><div class="table-wrap"><table><thead><tr><th>Customer</th><th>Orders</th><th>Order value</th></tr></thead><tbody>
        <?php foreach ($customerRows as $row): ?><tr><td><strong><?= admin_e($row['customer_name']) ?></strong><small class="analytics-subline"><?= admin_e($row['customer_email']) ?></small></td><td><?= number_format((int) $row['order_count']) ?></td><td><?= admin_e($row['currency']) ?> <?= number_format((float) $row['order_value'], 2) ?></td></tr><?php endforeach; ?>
        </tbody></table></div><?php endif; ?>
    </section>
</div>
<script>
(() => {
    const range = document.getElementById('analytics-range');
    const dates = document.querySelectorAll('.analytics-custom-date');
    const update = () => dates.forEach(label => { label.hidden = range.value !== 'custom'; });
    range.addEventListener('change', update);
    update();
})();
</script>
<?php admin_footer(); ?>
