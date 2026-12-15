<?php
declare(strict_types=1);

require __DIR__ . '/_init.php';

use App\Core\Security;

$user = Security::requireAdmin();
$errors = [];
$success = (string) ($_SESSION['inventory_flash'] ?? '');
unset($_SESSION['inventory_flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Security::requireCsrf();
    $productId = filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT);
    $change = filter_input(INPUT_POST, 'quantity_change', FILTER_VALIDATE_INT);
    $reason = trim((string) ($_POST['reason'] ?? ''));

    if (!$productId || $productId < 1) $errors[] = 'Choose a valid product.';
    if ($change === false || $change === null || $change === 0 || abs($change) > 100000) $errors[] = 'Enter a stock change between -100,000 and 100,000, excluding zero.';
    if ($reason === '' || mb_strlen($reason) > 255) $errors[] = 'Enter a reason (maximum 255 characters).';

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            $lock = $pdo->prepare('SELECT id, name, stock_quantity FROM products WHERE id = :id FOR UPDATE');
            $lock->execute(['id' => $productId]);
            $product = $lock->fetch();
            if (!$product) {
                throw new DomainException('The selected product no longer exists.');
            }

            $before = (int) $product['stock_quantity'];
            $after = $before + (int) $change;
            if ($after < 0) {
                throw new DomainException('This adjustment would make stock negative. Current stock: ' . $before . '.');
            }

            $update = $pdo->prepare('UPDATE products SET stock_quantity = :quantity WHERE id = :id');
            $update->execute(['quantity' => $after, 'id' => $productId]);

            $movement = $pdo->prepare(
                'INSERT INTO product_inventory_movements
                 (product_id, admin_user_id, movement_type, quantity_change, quantity_before, quantity_after, reason)
                 VALUES (:product_id, :admin_user_id, \'adjustment\', :quantity_change, :quantity_before, :quantity_after, :reason)'
            );
            $movement->execute([
                'product_id' => $productId,
                'admin_user_id' => $user['id'] ?? null,
                'quantity_change' => $change,
                'quantity_before' => $before,
                'quantity_after' => $after,
                'reason' => $reason,
            ]);
            $pdo->commit();
            $_SESSION['inventory_flash'] = 'Stock updated for ' . $product['name'] . '.';
            header('Location: inventory.php');
            exit;
        } catch (DomainException $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = $exception->getMessage();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Inventory adjustment failed: ' . $exception->getMessage());
            $errors[] = 'The stock adjustment could not be saved. Please try again.';
        }
    }
}

$products = $pdo->query(
    'SELECT id, name, sku, stock_quantity FROM products ORDER BY name'
)->fetchAll();
$movements = $pdo->query(
    'SELECT m.id, m.quantity_change, m.quantity_before, m.quantity_after, m.reason, m.created_at,
            p.name AS product_name, p.sku,
            CONCAT(COALESCE(u.first_name, \'Former\'), \' \', COALESCE(u.last_name, \'admin\')) AS admin_name
     FROM product_inventory_movements m
     JOIN products p ON p.id = m.product_id
     LEFT JOIN users u ON u.id = m.admin_user_id
     ORDER BY m.created_at DESC, m.id DESC
     LIMIT 100'
)->fetchAll();

admin_header('Inventory', $user);
?>
<?php if ($success): ?><div class="form-success"><?= admin_e($success) ?></div><?php endif; ?>
<?php if ($errors): ?><div class="form-alert"><?php foreach ($errors as $error): ?><p><?= admin_e($error) ?></p><?php endforeach; ?></div><?php endif; ?>
<div class="form-layout inventory-layout">
    <section class="admin-panel">
        <div class="panel-heading"><div><p class="admin-eyebrow">STOCK CONTROL</p><h2>Adjust inventory</h2></div></div>
        <p class="field-help">Record incoming stock, damaged items, corrections or other stock changes. Every adjustment is recorded below.</p>
        <form class="admin-form inventory-adjust-form" method="post">
            <input type="hidden" name="_csrf" value="<?= admin_e(Security::csrfToken()) ?>">
            <label>Product<select name="product_id" required><option value="">Choose product</option><?php foreach ($products as $product): ?><option value="<?= (int) $product['id'] ?>" <?= (int) ($_POST['product_id'] ?? 0) === (int) $product['id'] ? 'selected' : '' ?>><?= admin_e($product['name'] . ' · ' . $product['sku'] . ' · ' . $product['stock_quantity'] . ' in stock') ?></option><?php endforeach; ?></select></label>
            <label>Stock change<input type="number" name="quantity_change" required step="1" min="-100000" max="100000" value="<?= admin_e($_POST['quantity_change'] ?? '') ?>" placeholder="e.g. 25 to add, -3 to remove"><small class="field-help">Use a positive number to add stock or a negative number to remove stock.</small></label>
            <label>Reason<input type="text" name="reason" required maxlength="255" value="<?= admin_e($_POST['reason'] ?? '') ?>" placeholder="e.g. New supplier delivery"></label>
            <button class="admin-button" type="submit">Save stock adjustment</button>
        </form>
    </section>
    <section class="admin-panel inventory-summary-panel">
        <p class="admin-eyebrow">INVENTORY RECORDS</p><h2><?= count($movements) ?> recent adjustments</h2>
        <p class="field-help">The latest 100 stock changes are shown. Each record includes the quantity before and after the adjustment.</p>
    </section>
</div>
<section class="admin-panel">
    <div class="panel-heading"><div><p class="admin-eyebrow">AUDIT TRAIL</p><h2>Stock movement history</h2></div></div>
    <?php if (!$movements): ?><div class="empty-admin"><h3>No stock adjustments yet</h3><p>When you adjust product stock, the activity will be recorded here.</p></div>
    <?php else: ?><div class="table-wrap"><table><thead><tr><th>Product</th><th>Change</th><th>Before</th><th>After</th><th>Reason</th><th>Updated by</th><th>Date</th></tr></thead><tbody>
    <?php foreach ($movements as $movement): ?><tr><td><strong><?= admin_e($movement['product_name']) ?></strong><small><?= admin_e($movement['sku']) ?></small></td><td><?= (int) $movement['quantity_change'] > 0 ? '+' : '' ?><?= (int) $movement['quantity_change'] ?></td><td><?= (int) $movement['quantity_before'] ?></td><td><strong><?= (int) $movement['quantity_after'] ?></strong></td><td><?= admin_e($movement['reason']) ?></td><td><?= admin_e($movement['admin_name']) ?></td><td><?= admin_e(date('d M Y H:i', strtotime($movement['created_at']))) ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
</section>
<?php admin_footer(); ?>
