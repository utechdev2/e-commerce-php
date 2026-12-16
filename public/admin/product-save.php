<?php
declare(strict_types=1);

require __DIR__ . '/_init.php';

use App\Core\Security;

$user = Security::requireAdmin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: products.php');
    exit;
}
Security::requireCsrf();

$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?: null;
$name = trim((string) ($_POST['name'] ?? ''));
$sku = strtoupper(trim((string) ($_POST['sku'] ?? '')));
$slugInput = strtolower(trim((string) ($_POST['slug'] ?? '')));
$slug = trim(preg_replace('/[^a-z0-9]+/', '-', $slugInput !== '' ? $slugInput : $name), '-');
$categoryId = filter_input(INPUT_POST, 'category_id', FILTER_VALIDATE_INT);
$price = filter_var($_POST['price'] ?? null, FILTER_VALIDATE_FLOAT);
$compareRaw = trim((string) ($_POST['compare_at_price'] ?? ''));
$compareAt = $compareRaw === '' ? null : filter_var($compareRaw, FILTER_VALIDATE_FLOAT);
$stock = filter_var($_POST['stock_quantity'] ?? 0, FILTER_VALIDATE_INT);
$status = (string) ($_POST['status'] ?? 'draft');
$short = trim((string) ($_POST['short_description'] ?? ''));
$description = trim((string) ($_POST['description'] ?? ''));
$errors = [];
$variantRows = [];
$variantSkus = [];
$variantInputs = $_POST['variant_sku'] ?? [];
foreach ($variantInputs as $index => $rawVariantSku) {
    $variantSku = strtoupper(trim((string) $rawVariantSku));
    $optionRaw = trim((string) (($_POST['variant_options'] ?? [])[$index] ?? ''));
    $adjustment = filter_var(($_POST['variant_price_adjustment'] ?? [])[$index] ?? '0', FILTER_VALIDATE_FLOAT);
    $variantStock = filter_var(($_POST['variant_stock'] ?? [])[$index] ?? '0', FILTER_VALIDATE_INT);
    $variantId = filter_var(($_POST['variant_id'] ?? [])[$index] ?? '0', FILTER_VALIDATE_INT);
    $variantActive = (int) (($_POST['variant_active'] ?? [])[$index] ?? 1) === 1 ? 1 : 0;
    if ($variantSku === '' && $optionRaw === '') continue;
    if ($variantSku === '' || mb_strlen($variantSku) > 80) { $errors[] = 'Every variant needs a SKU of 80 characters or fewer.'; continue; }
    if ($adjustment === false || $variantStock === false || $variantStock < 0) { $errors[] = 'Check the price adjustment and stock for each variant.'; continue; }
    if ($price !== false && $price + $adjustment < 0) { $errors[] = 'A variant price cannot be negative after its price adjustment.'; continue; }
    $optionValues = [];
    foreach (explode(',', $optionRaw) as $pair) {
        $parts = explode('=', trim($pair), 2);
        if (count($parts) !== 2 || trim($parts[0]) === '' || trim($parts[1]) === '') { $errors[] = 'Use option format such as Size=Medium, Colour=Black.'; $optionValues = []; break; }
        $optionValues[trim($parts[0])] = trim($parts[1]);
    }
    if (!$optionValues) continue;
    if (isset($variantSkus[$variantSku])) $errors[] = 'Variant SKUs must be unique within this product.';
    $variantSkus[$variantSku] = true;
    $variantRows[] = ['id' => max(0, (int) $variantId), 'sku' => $variantSku, 'options' => $optionValues, 'adjustment' => $adjustment, 'stock' => $variantStock, 'active' => $variantActive];
}


if ($name === '' || mb_strlen($name) > 190) $errors[] = 'Enter a product name (maximum 190 characters).';
if ($sku === '' || mb_strlen($sku) > 80) $errors[] = 'Enter a valid SKU (maximum 80 characters).';
if ($slug === '' || mb_strlen($slug) > 210) $errors[] = 'Enter a valid URL slug.';
if (!$categoryId) $errors[] = 'Choose a category.';
if ($price === false || $price < 0) $errors[] = 'Enter a valid non-negative price.';
if ($compareRaw !== '' && ($compareAt === false || $compareAt < 0)) $errors[] = 'Enter a valid compare-at price.';
if ($stock === false || $stock < 0) $errors[] = 'Stock quantity must be zero or greater.';
if (!in_array($status, ['draft', 'active', 'archived'], true)) $errors[] = 'Choose a valid publication status.';
if (mb_strlen($short) > 500) $errors[] = 'Short description must be 500 characters or fewer.';

$categoryCheck = $pdo->prepare('SELECT id FROM categories WHERE id = :id AND is_active = 1');
$categoryCheck->execute(['id' => $categoryId]);
if (!$categoryCheck->fetch()) $errors[] = 'The selected category is not available.';

$existing = null;
if ($id) {
    $check = $pdo->prepare('SELECT id, published_at FROM products WHERE id = :id LIMIT 1');
    $check->execute(['id' => $id]);
    $existing = $check->fetch();
    if (!$existing) $errors[] = 'The product you are editing no longer exists.';
}

$duplicate = $pdo->prepare('SELECT id FROM products WHERE (sku = :sku OR slug = :slug) AND (:id IS NULL OR id <> :exclude_id) LIMIT 1');
$duplicate->execute(['sku' => $sku, 'slug' => $slug, 'id' => $id, 'exclude_id' => $id]);
if ($duplicate->fetch()) $errors[] = 'That SKU or URL slug is already in use.';

if ($errors) {
    $_SESSION['product_errors'] = $errors;
    $_SESSION['product_old'] = $_POST;
    header('Location: product-form.php' . ($id ? '?id=' . $id : ''));
    exit;
}

$uploadFiles = $_FILES['images'] ?? null;
$validUploads = [];
if ($uploadFiles && is_array($uploadFiles['name'] ?? null)) {
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    foreach ($uploadFiles['name'] as $index => $originalName) {
        $error = $uploadFiles['error'][$index] ?? UPLOAD_ERR_NO_FILE;
        if ($error === UPLOAD_ERR_NO_FILE) continue;
        if ($error !== UPLOAD_ERR_OK) { $errors[] = 'One of the images could not be uploaded.'; break; }
        $tmp = $uploadFiles['tmp_name'][$index] ?? '';
        $size = (int) ($uploadFiles['size'][$index] ?? 0);
        if ($size < 1 || $size > 5 * 1024 * 1024 || !is_uploaded_file($tmp)) { $errors[] = 'Each image must be a valid upload no larger than 5 MB.'; break; }
        $mime = $finfo->file($tmp);
        if (!isset($allowed[$mime])) { $errors[] = 'Only JPG, PNG and WebP images are accepted.'; break; }
        $validUploads[] = ['tmp' => $tmp, 'extension' => $allowed[$mime], 'mime' => $mime, 'alt' => $name];
    }
}
if ($errors) {
    $_SESSION['product_errors'] = $errors;
    $_SESSION['product_old'] = $_POST;
    header('Location: product-form.php' . ($id ? '?id=' . $id : ''));
    exit;
}

try {
    $pdo->beginTransaction();
    $publishedAt = $status === 'active' ? ($existing['published_at'] ?? date('Y-m-d H:i:s')) : null;
    $values = [
        'category_id' => $categoryId, 'name' => $name, 'slug' => $slug, 'sku' => $sku,
        'short_description' => $short ?: null, 'description' => $description ?: null,
        'price' => $price, 'compare_at_price' => $compareAt, 'stock_quantity' => $stock,
        'track_inventory' => isset($_POST['track_inventory']) ? 1 : 0,
        'status' => $status, 'is_featured' => isset($_POST['is_featured']) ? 1 : 0,
        'published_at' => $publishedAt,
    ];
    if ($id) {
        $values['id'] = $id;
        $sql = 'UPDATE products SET category_id=:category_id, name=:name, slug=:slug, sku=:sku,
                short_description=:short_description, description=:description, price=:price,
                compare_at_price=:compare_at_price, stock_quantity=:stock_quantity,
                track_inventory=:track_inventory, status=:status, is_featured=:is_featured,
                published_at=:published_at WHERE id=:id';
    } else {
        $sql = 'INSERT INTO products (category_id,name,slug,sku,short_description,description,price,compare_at_price,
                stock_quantity,track_inventory,status,is_featured,published_at)
                VALUES (:category_id,:name,:slug,:sku,:short_description,:description,:price,:compare_at_price,
                :stock_quantity,:track_inventory,:status,:is_featured,:published_at)';
    }
    $save = $pdo->prepare($sql);
    $save->execute($values);
    $productId = $id ?: (int) $pdo->lastInsertId();


    $deactivateVariants = $pdo->prepare('UPDATE product_variants SET is_active = 0 WHERE product_id = :product_id');
    $deactivateVariants->execute(['product_id' => $productId]);
    foreach ($variantRows as $variant) {
        if ($variant['id'] > 0) {
            $variantSave = $pdo->prepare(
                'UPDATE product_variants SET sku=:sku, option_values=:options, price_adjustment=:adjustment,
                 stock_quantity=:stock, is_active=:active WHERE id=:id AND product_id=:product_id'
            );
            $variantSave->execute([
                'sku' => $variant['sku'], 'options' => json_encode($variant['options'], JSON_THROW_ON_ERROR),
                'adjustment' => $variant['adjustment'], 'stock' => $variant['stock'],
                'active' => $variant['active'], 'id' => $variant['id'], 'product_id' => $productId,
            ]);
        } else {
            $variantSave = $pdo->prepare(
                'INSERT INTO product_variants (product_id,sku,option_values,price_adjustment,stock_quantity,is_active)
                 VALUES (:product_id,:sku,:options,:adjustment,:stock,:active)'
            );
            $variantSave->execute([
                'product_id' => $productId, 'sku' => $variant['sku'],
                'options' => json_encode($variant['options'], JSON_THROW_ON_ERROR),
                'adjustment' => $variant['adjustment'], 'stock' => $variant['stock'], 'active' => $variant['active'],
            ]);
        }
    }

    $existingCountStmt = $pdo->prepare('SELECT COUNT(*) FROM product_images WHERE product_id = :id');
    $existingCountStmt->execute(['id' => $productId]);
    $imageCount = (int) $existingCountStmt->fetchColumn();

    foreach ($validUploads as $upload) {
        $imageData = file_get_contents($upload['tmp']);
        if ($imageData === false || $imageData === '') {
            throw new RuntimeException('An uploaded image could not be read.');
        }

        $imageInsert = $pdo->prepare(
            'INSERT INTO product_images
                (product_id, image_path, image_data, mime_type, alt_text, sort_order, is_primary)
             VALUES
                (:product_id, :image_path, :image_data, :mime_type, :alt_text, :sort_order, :is_primary)'
        );
        $imageInsert->bindValue(':product_id', $productId, PDO::PARAM_INT);
        $imageInsert->bindValue(':image_path', '', PDO::PARAM_STR);
        $imageInsert->bindValue(':image_data', $imageData, PDO::PARAM_LOB);
        $imageInsert->bindValue(':mime_type', $upload['mime'], PDO::PARAM_STR);
        $imageInsert->bindValue(':alt_text', $upload['alt'], PDO::PARAM_STR);
        $imageInsert->bindValue(':sort_order', $imageCount, PDO::PARAM_INT);
        $imageInsert->bindValue(':is_primary', $imageCount === 0 ? 1 : 0, PDO::PARAM_INT);
        $imageInsert->execute();

        $imageId = (int) $pdo->lastInsertId();
        $imagePath = 'image.php?id=' . $imageId;
        $pathUpdate = $pdo->prepare('UPDATE product_images SET image_path = :image_path WHERE id = :id');
        $pathUpdate->execute(['image_path' => $imagePath, 'id' => $imageId]);
        $imageCount++;
    }

    $pdo->commit();
    $_SESSION['admin_flash'] = 'Product saved successfully.';
    header('Location: products.php');
    exit;
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Product save failed: ' . $exception->getMessage());
    $_SESSION['product_errors'] = ['The product could not be saved. Check the server error log and try again.'];
    $_SESSION['product_old'] = $_POST;
    header('Location: product-form.php' . ($id ? '?id=' . $id : ''));
    exit;
}
