<?php
declare(strict_types=1);

require __DIR__ . '/_init.php';

use App\Core\Security;

$user = Security::requireAdmin();
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: null;
$product = [
    'category_id' => '', 'name' => '', 'slug' => '', 'sku' => '',
    'short_description' => '', 'description' => '', 'price' => '',
    'compare_at_price' => '', 'stock_quantity' => 0, 'track_inventory' => 1,
    'status' => 'draft', 'is_featured' => 0,
];
if ($id) {
    $stmt = $pdo->prepare('SELECT * FROM products WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $id]);
    $existing = $stmt->fetch();
    if (!$existing) {
        http_response_code(404);
        exit('Product not found.');
    }
    $product = $existing;
}
$categories = $pdo->query('SELECT id, name FROM categories WHERE is_active = 1 ORDER BY name')->fetchAll();
$variants = [];
if ($id) { $variantQuery = $pdo->prepare('SELECT id, sku, option_values, price_adjustment, stock_quantity, is_active FROM product_variants WHERE product_id = :id ORDER BY id'); $variantQuery->execute(['id' => $id]); $variants = $variantQuery->fetchAll(); }
$imageStmt = $id ? $pdo->prepare('SELECT image_path, alt_text FROM product_images WHERE product_id = :id ORDER BY is_primary DESC, sort_order') : null;
$images = [];
if ($imageStmt) {
    $imageStmt->execute(['id' => $id]);
    $images = $imageStmt->fetchAll();
}
$errors = $_SESSION['product_errors'] ?? [];
$oldInput = $_SESSION['product_old'] ?? [];
unset($_SESSION['product_errors'], $_SESSION['product_old']);
if ($oldInput) {
    $product = array_merge($product, $oldInput);
}

admin_header($id ? 'Edit product' : 'Add product', $user);
?>
<form class="admin-form" method="post" action="<?= admin_e(admin_url('product-save.php')) ?>" enctype="multipart/form-data">
    <input type="hidden" name="_csrf" value="<?= admin_e(Security::csrfToken()) ?>">
    <input type="hidden" name="id" value="<?= (int) ($id ?? 0) ?>">
    <?php if ($errors): ?><div class="form-alert"><?php foreach ($errors as $error): ?><p><?= admin_e($error) ?></p><?php endforeach; ?></div><?php endif; ?>
    <div class="form-layout">
        <section class="admin-panel form-main">
            <h2>Product information</h2>
            <label>Product name<input name="name" required maxlength="190" value="<?= admin_e($product['name']) ?>" placeholder="e.g. Hydrating Glow Serum"></label>
            <div class="two-fields"><label>SKU<input name="sku" required maxlength="80" value="<?= admin_e($product['sku']) ?>" placeholder="e.g. BEAUTY-001"></label><label>URL slug<input name="slug" maxlength="210" value="<?= admin_e($product['slug']) ?>" placeholder="generated from product name if blank"></label></div>
            <label>Short description<textarea name="short_description" rows="2" maxlength="500"><?= admin_e($product['short_description']) ?></textarea></label>
            <label>Full description<textarea name="description" rows="7"><?= admin_e($product['description']) ?></textarea></label>
            <h2>Pricing and inventory</h2>
            <div class="two-fields"><label>Price (GH₵)<input type="number" name="price" min="0" step="0.01" required value="<?= admin_e($product['price']) ?>"></label><label>Compare-at price (GH₵)<input type="number" name="compare_at_price" min="0" step="0.01" value="<?= admin_e($product['compare_at_price']) ?>"></label></div>
            <label>Stock quantity<input type="number" name="stock_quantity" min="0" step="1" value="<?= admin_e($product['stock_quantity']) ?>"></label>
            <label class="check-label"><input type="checkbox" name="track_inventory" value="1" <?= (int) $product['track_inventory'] === 1 ? 'checked' : '' ?>> Track inventory for this product</label>
            <label class="check-label"><input type="checkbox" name="is_featured" value="1" <?= (int) $product['is_featured'] === 1 ? 'checked' : '' ?>> Feature this product on the storefront</label>
            <h2>Product variants</h2>
            <p class="field-help">Add sizes, colours or other options. Enter option values as <strong>Size=Medium, Colour=Black</strong>. Each variant has its own SKU, price adjustment and stock.</p>
            <div id="variant-rows">
                <?php foreach ($variants as $variant): $optionPairs = json_decode((string) $variant['option_values'], true) ?: []; $optionText = []; foreach ($optionPairs as $key => $value) $optionText[] = $key . '=' . $value; ?>
                <div class="variant-edit-row">
                    <input type="hidden" name="variant_id[]" value="<?= (int) $variant['id'] ?>">
                    <label>Variant SKU<input name="variant_sku[]" maxlength="80" value="<?= admin_e($variant['sku']) ?>" required></label>
                    <label>Options<input name="variant_options[]" value="<?= admin_e(implode(', ', $optionText)) ?>" placeholder="Size=Medium, Colour=Black" required></label>
                    <div class="two-fields"><label>Price adjustment (GH₵)<input type="number" name="variant_price_adjustment[]" step="0.01" value="<?= admin_e($variant['price_adjustment']) ?>"></label><label>Stock<input type="number" name="variant_stock[]" min="0" step="1" value="<?= (int) $variant['stock_quantity'] ?>"></label></div>
                    <label>Status<select name="variant_active[]"><option value="1" <?= (int) $variant['is_active'] === 1 ? 'selected' : '' ?>>Active</option><option value="0" <?= (int) $variant['is_active'] !== 1 ? 'selected' : '' ?>>Inactive</option></select></label>
                    <button type="button" class="variant-remove" onclick="this.closest('.variant-edit-row').remove()">Remove variant</button>
                </div>
                <?php endforeach; ?>
            </div>
            <button type="button" class="admin-button secondary" id="add-variant">Add a variant</button>
            <template id="variant-template"><div class="variant-edit-row">
                <input type="hidden" name="variant_id[]" value="0">
                <label>Variant SKU<input name="variant_sku[]" maxlength="80" required></label>
                <label>Options<input name="variant_options[]" placeholder="Size=Medium, Colour=Black" required></label>
                <div class="two-fields"><label>Price adjustment (GH₵)<input type="number" name="variant_price_adjustment[]" step="0.01" value="0"></label><label>Stock<input type="number" name="variant_stock[]" min="0" step="1" value="0"></label></div>
                <label>Status<select name="variant_active[]"><option value="1" selected>Active</option><option value="0">Inactive</option></select></label>
                <button type="button" class="variant-remove" onclick="this.closest('.variant-edit-row').remove()">Remove variant</button>
            </div></template>
            <script>
            document.getElementById('add-variant').addEventListener('click',()=>document.getElementById('variant-rows').append(document.getElementById('variant-template').content.cloneNode(true)));
            </script>
        </section>
        <aside class="form-side">
            <section class="admin-panel">
                <h2>Organization</h2>
                <label>Category<select name="category_id" required><option value="">Choose category</option><?php foreach ($categories as $category): ?><option value="<?= (int) $category['id'] ?>" <?= (int) $product['category_id'] === (int) $category['id'] ? 'selected' : '' ?>><?= admin_e($category['name']) ?></option><?php endforeach; ?></select></label>
                <label>Publication status<select name="status"><?php foreach (['draft'=>'Draft','active'=>'Active — visible in store','archived'=>'Archived'] as $value=>$label): ?><option value="<?= $value ?>" <?= $product['status'] === $value ? 'selected' : '' ?>><?= admin_e($label) ?></option><?php endforeach; ?></select></label>
            </section>
            <section class="admin-panel">
                <h2>Product images</h2>
                <?php foreach ($images as $image): ?><img class="existing-image" src="<?= admin_e(rtrim((string) $config['app']['base_url'], '/') . '/' . ltrim($image['image_path'], '/')) ?>" alt="<?= admin_e($image['alt_text']) ?>"><?php endforeach; ?>
                <label>Upload images<input type="file" name="images[]" accept="image/jpeg,image/png,image/webp" multiple></label>
                <small class="field-help">JPG, PNG or WebP. Maximum 5 MB per image. First uploaded image becomes the primary image for a new product.</small>
            </section>
            <button class="admin-button full-width" type="submit">Save product</button>
            <a class="cancel-link" href="<?= admin_e(admin_url('products.php')) ?>">Cancel</a>
        </aside>
    </div>
</form>
<?php admin_footer(); ?>
