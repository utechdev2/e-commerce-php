<?php
declare(strict_types=1);

$services = require dirname(__DIR__) . '/app/bootstrap.php';
$pdo = ($services['database'])();
$config = $services['config'];
$baseUrl = rtrim((string) ($config['app']['base_url'] ?? ''), '/');

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

$slug = trim((string) ($_GET['slug'] ?? ''));
if ($slug === '' || !preg_match('/^[a-z0-9-]+$/', $slug)) {
    http_response_code(404);
    exit('Category not found.');
}

$categoryQuery = $pdo->prepare(
    'SELECT id, parent_id, name, slug, description
     FROM categories
     WHERE slug = :slug AND is_active = 1
     LIMIT 1'
);
$categoryQuery->execute(['slug' => $slug]);
$category = $categoryQuery->fetch();

if (!$category) {
    http_response_code(404);
    exit('Category not found.');
}

$departments = $pdo->query(
    'SELECT name, slug FROM categories
     WHERE parent_id IS NULL AND is_active = 1
     ORDER BY sort_order, name'
)->fetchAll();

$childrenQuery = $pdo->prepare(
    'SELECT name, slug FROM categories
     WHERE parent_id = :parent_id AND is_active = 1
     ORDER BY sort_order, name'
);
$childrenQuery->execute(['parent_id' => $category['id']]);
$children = $childrenQuery->fetchAll();

$productsQuery = $pdo->prepare(
    'SELECT p.id, p.name, p.slug, p.short_description, p.price, p.compare_at_price,
            p.stock_quantity, pi.image_path, pi.alt_text
     FROM products p
     LEFT JOIN product_images pi ON pi.product_id = p.id AND pi.is_primary = 1
     WHERE (p.category_id = :category_id OR p.category_id IN (
                SELECT child.id FROM categories child
                WHERE child.parent_id = :child_parent_id AND child.is_active = 1
           ))
       AND p.status = \'active\'
     ORDER BY p.is_featured DESC, p.published_at DESC, p.created_at DESC'
);
$productsQuery->execute([
    'category_id' => $category['id'],
    'child_parent_id' => $category['id'],
]);
$products = $productsQuery->fetchAll();

$parent = null;
if ($category['parent_id'] !== null) {
    $parentQuery = $pdo->prepare('SELECT name, slug FROM categories WHERE id = :id LIMIT 1');
    $parentQuery->execute(['id' => $category['parent_id']]);
    $parent = $parentQuery->fetch() ?: null;
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#eeefed">
    <title><?= e($category['name']) ?> — <?= e((string) ($config['app']['name'] ?? 'Online Store')) ?></title>
    <link rel="stylesheet" href="<?= e($baseUrl) ?>/assets/css/app.css">
</head>
<body>
<header class="site-header">
    <a class="brand" href="index.php"><?= e((string) ($config['app']['name'] ?? 'Online Store')) ?></a>
    <nav aria-label="Main navigation">
        <?php foreach ($departments as $department): ?>
            <a href="category.php?slug=<?= e($department['slug']) ?>"><?= e($department['name']) ?></a>
        <?php endforeach; ?>
        <a href="index.php#our-story">Our story</a>
    </nav>
    <a class="header-action" href="index.php#departments">Back to home</a>
</header>
<main class="catalogue">
    <div class="breadcrumbs"><a href="index.php">Home</a><?php if ($parent): ?> <span>/</span> <a href="category.php?slug=<?= e($parent['slug']) ?>"><?= e($parent['name']) ?></a><?php endif; ?> <span>/</span> <?= e($category['name']) ?></div>
    <section class="catalogue-heading">
        <p class="eyebrow">Curated for your everyday</p>
        <h1><?= e($category['name']) ?></h1>
        <p><?= e((string) ($category['description'] ?? 'Explore the collection.')) ?></p>
    </section>
    <?php if ($children): ?>
        <div class="subcategory-list" aria-label="Subcategories">
            <?php foreach ($children as $child): ?>
                <a href="category.php?slug=<?= e($child['slug']) ?>"><?= e($child['name']) ?> <span>↗</span></a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <div class="catalogue-toolbar">
        <span><?= count($products) ?> <?= count($products) === 1 ? 'product' : 'products' ?></span>
        <span>New discoveries, thoughtfully selected</span>
    </div>
    <?php if ($products): ?>
        <div class="product-grid">
            <?php foreach ($products as $product): ?>
                <article class="product-card">
                    <a class="product-image" href="product.php?slug=<?= e($product['slug']) ?>">
                        <?php if (!empty($product['image_path'])): ?>
                            <img src="<?= e($baseUrl . '/' . ltrim($product['image_path'], '/')) ?>" alt="<?= e((string) ($product['alt_text'] ?: $product['name'])) ?>" loading="lazy">
                        <?php else: ?>
                            <span class="image-placeholder">Product image<br>coming soon</span>
                        <?php endif; ?>
                        <?php if ((int) $product['stock_quantity'] < 1): ?><span class="stock-label">Sold out</span><?php endif; ?>
                    </a>
                    <div class="product-info">
                        <h2><a href="product.php?slug=<?= e($product['slug']) ?>"><?= e($product['name']) ?></a></h2>
                        <?php if (!empty($product['short_description'])): ?><p><?= e($product['short_description']) ?></p><?php endif; ?>
                        <div class="product-price">GH₵ <?= number_format((float) $product['price'], 2) ?><?php if ($product['compare_at_price'] !== null && (float) $product['compare_at_price'] > (float) $product['price']): ?> <del>GH₵ <?= number_format((float) $product['compare_at_price'], 2) ?></del><?php endif; ?></div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <section class="empty-catalogue">
            <span class="empty-icon">✳</span>
            <h2>Something lovely is on its way.</h2>
            <p>We're preparing this collection. Check back soon for the first arrivals.</p>
            <a class="primary-action" href="index.php#departments">Explore other departments</a>
        </section>
    <?php endif; ?>
</main>
<footer><span><?= e((string) ($config['app']['name'] ?? 'Online Store')) ?></span><span>Beauty · Fashion · Accessories · Home</span></footer>
</body>
</html>
