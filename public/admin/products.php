<?php
declare(strict_types=1);

require __DIR__ . '/_init.php';

use App\Core\Security;

$user = Security::requireAdmin();
$search = trim((string) ($_GET['q'] ?? ''));
$status = (string) ($_GET['status'] ?? '');
$sql = 'SELECT p.id, p.name, p.sku, p.price, p.stock_quantity, p.status, c.name AS category_name,
               (SELECT image_path FROM product_images WHERE product_id = p.id ORDER BY is_primary DESC, sort_order LIMIT 1) AS image_path
        FROM products p JOIN categories c ON c.id = p.category_id WHERE 1=1';
$params = [];
if ($search !== '') {
    $sql .= ' AND (p.name LIKE :search_name OR p.sku LIKE :search_sku)';
    $params['search_name'] = '%' . $search . '%';
    $params['search_sku'] = '%' . $search . '%';
}
if (in_array($status, ['draft', 'active', 'archived'], true)) {
    $sql .= ' AND p.status = :status';
    $params['status'] = $status;
}
$sql .= ' ORDER BY p.created_at DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

admin_header('Products', $user);
?>
<div class="toolbar-row">
    <form class="filter-form" method="get"><input type="search" name="q" value="<?= admin_e($search) ?>" placeholder="Search product or SKU"><select name="status"><option value="">All statuses</option><?php foreach (['active'=>'Active','draft'=>'Draft','archived'=>'Archived'] as $key=>$label): ?><option value="<?= $key ?>" <?= $status === $key ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select><button class="admin-button secondary" type="submit">Filter</button></form>
    <a class="admin-button" href="<?= admin_e(admin_url('product-form.php')) ?>">＋ Add product</a>
</div>
<section class="admin-panel">
<?php if (!$products): ?><div class="empty-admin"><h3>No products found</h3><p>Add your first product or adjust your search.</p><a class="admin-button" href="<?= admin_e(admin_url('product-form.php')) ?>">Add your first product</a></div>
<?php else: ?><div class="table-wrap"><table><thead><tr><th>Product</th><th>Category</th><th>Price</th><th>Stock</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach ($products as $product): ?><tr><td><div class="product-cell"><?php if ($product['image_path']): ?><img src="<?= admin_e(rtrim((string) $config['app']['base_url'], '/') . '/' . ltrim($product['image_path'], '/')) ?>" alt=""><?php else: ?><span class="mini-placeholder">—</span><?php endif; ?><div><strong><?= admin_e($product['name']) ?></strong><small><?= admin_e($product['sku']) ?></small></div></div></td><td><?= admin_e($product['category_name']) ?></td><td>GH₵ <?= number_format((float) $product['price'], 2) ?></td><td><?= (int) $product['stock_quantity'] ?></td><td><span class="status-pill"><?= admin_e(ucfirst($product['status'])) ?></span></td><td><a class="table-action" href="<?= admin_e(admin_url('product-form.php?id=' . (int) $product['id'])) ?>">Edit</a></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?>
</section>
<?php admin_footer(); ?>
