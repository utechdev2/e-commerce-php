<?php
declare(strict_types=1);

require __DIR__ . '/_init.php';

use App\Core\Security;

$user = Security::requireAdmin();
$categories = $pdo->query(
    'SELECT c.id, c.name, c.slug, c.is_active, parent.name AS parent_name,
            (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id) AS product_count
     FROM categories c LEFT JOIN categories parent ON parent.id = c.parent_id
     ORDER BY COALESCE(parent.sort_order, c.sort_order), parent.name, c.sort_order, c.name'
)->fetchAll();

admin_header('Categories', $user);
?>
<section class="admin-panel">
    <div class="panel-heading"><div><p class="admin-eyebrow">PRODUCT ORGANIZATION</p><h2>Your store categories</h2></div><span class="status-pill">Manage through database for now</span></div>
    <div class="table-wrap"><table><thead><tr><th>Category</th><th>Department</th><th>Products</th><th>Status</th></tr></thead><tbody>
    <?php foreach ($categories as $category): ?><tr><td><strong><?= admin_e($category['name']) ?></strong><small class="table-subtext"><?= admin_e($category['slug']) ?></small></td><td><?= admin_e($category['parent_name'] ?: 'Main department') ?></td><td><?= (int) $category['product_count'] ?></td><td><span class="status-pill"><?= (int) $category['is_active'] === 1 ? 'Active' : 'Hidden' ?></span></td></tr><?php endforeach; ?>
    </tbody></table></div>
</section>
<?php admin_footer(); ?>
