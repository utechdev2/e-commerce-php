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
        $validUploads[] = ['tmp' => $tmp, 'extension' => $allowed[$mime], 'alt' => $name];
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

    $uploadDir = dirname(__DIR__) . '/uploads/products';
    if ($validUploads && !is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
        throw new RuntimeException('Could not create the product image directory.');
    }
    $existingCountStmt = $pdo->prepare('SELECT COUNT(*) FROM product_images WHERE product_id = :id');
    $existingCountStmt->execute(['id' => $productId]);
    $imageCount = (int) $existingCountStmt->fetchColumn();

    foreach ($validUploads as $upload) {
        $filename = bin2hex(random_bytes(16)) . '.' . $upload['extension'];
        $destination = $uploadDir . '/' . $filename;
        if (!move_uploaded_file($upload['tmp'], $destination)) {
            throw new RuntimeException('An uploaded image could not be saved.');
        }
        $relativePath = 'uploads/products/' . $filename;
        $imageInsert = $pdo->prepare(
            'INSERT INTO product_images (product_id,image_path,alt_text,sort_order,is_primary)
             VALUES (:product_id,:image_path,:alt_text,:sort_order,:is_primary)'
        );
        $imageInsert->execute([
            'product_id' => $productId,
            'image_path' => $relativePath,
            'alt_text' => $upload['alt'],
            'sort_order' => $imageCount,
            'is_primary' => $imageCount === 0 ? 1 : 0,
        ]);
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
