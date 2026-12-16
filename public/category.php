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
    'SELECT id, name, slug FROM categories
     WHERE parent_id = :parent_id AND is_active = 1
     ORDER BY sort_order, name'
);
$childrenQuery->execute(['parent_id' => $category['id']]);
$children = $childrenQuery->fetchAll();

$search = trim((string) ($_GET['q'] ?? ''));
$search = mb_substr($search, 0, 100);
$sort = (string) ($_GET['sort'] ?? 'featured');
$sortOptions = [
    'featured' => 'p.is_featured DESC, p.published_at DESC, p.created_at DESC',
    'newest' => 'p.published_at DESC, p.created_at DESC',
    'price_asc' => 'p.price ASC, p.name ASC',
    'price_desc' => 'p.price DESC, p.name ASC',
    'name_asc' => 'p.name ASC',
];
if (!isset($sortOptions[$sort])) {
    $sort = 'featured';
}

$selectedChildId = filter_var($_GET['subcategory'] ?? '', FILTER_VALIDATE_INT);
$validChildIds = array_map(static fn(array $child): int => (int) $child['id'], $children);
if ($selectedChildId === false || !in_array((int) $selectedChildId, $validChildIds, true)) {
    $selectedChildId = null;
} else {
    $selectedChildId = (int) $selectedChildId;
}
$inStockOnly = ($_GET['availability'] ?? '') === 'in_stock';

$where = [];
$params = [];
if ($selectedChildId !== null) {
    $where[] = 'p.category_id = :selected_category_id';
    $params['selected_category_id'] = $selectedChildId;
} else {
    $where[] = '(p.category_id = :category_id OR p.category_id IN (
        SELECT child.id FROM categories child
        WHERE child.parent_id = :child_parent_id AND child.is_active = 1
    ))';
    $params['category_id'] = (int) $category['id'];
    $params['child_parent_id'] = (int) $category['id'];
}
$where[] = "p.status = 'active'";

if ($search !== '') {
    $where[] = '(p.name LIKE :search_name OR p.short_description LIKE :search_description)';
    $params['search_name'] = '%' . $search . '%';
    $params['search_description'] = '%' . $search . '%';
}
if ($inStockOnly) {
    $where[] = 'p.stock_quantity > 0';
}

$productsSql = 'SELECT p.id, p.name, p.slug, p.short_description, p.price, p.compare_at_price,
                       p.stock_quantity, pi.image_path, pi.alt_text
                FROM products p
                LEFT JOIN product_images pi ON pi.product_id = p.id AND pi.is_primary = 1
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY ' . $sortOptions[$sort];
$productsQuery = $pdo->prepare($productsSql);
$productsQuery->execute($params);
$products = $productsQuery->fetchAll();

$parent = null;
if ($category['parent_id'] !== null) {
    $parentQuery = $pdo->prepare('SELECT name, slug FROM categories WHERE id = :id LIMIT 1');
    $parentQuery->execute(['id' => $category['parent_id']]);
    $parent = $parentQuery->fetch() ?: null;
}

$filterActive = $search !== '' || $selectedChildId !== null || $inStockOnly || $sort !== 'featured';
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
    <nav class="main-nav" id="main-nav" aria-label="Main navigation">
        <?php foreach ($departments as $department): ?>
            <a href="category.php?slug=<?= e($department['slug']) ?>"><?= e($department['name']) ?></a>
        <?php endforeach; ?>
        <a href="index.php#our-story">Our story</a>
    </nav>
    <a class="header-action" href="index.php#departments">Back to home</a>
    <button class="menu-toggle" type="button" aria-label="Open navigation menu" aria-controls="main-nav" aria-expanded="false">
        <span></span><span></span><span></span>
    </button>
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

    <form class="catalogue-filters" method="get" action="category.php">
        <input type="hidden" name="slug" value="<?= e($category['slug']) ?>">
        <label class="catalogue-search">
            <span>Search this collection</span>
            <input type="search" name="q" value="<?= e($search) ?>" placeholder="Search products..." maxlength="100">
        </label>
        <?php if ($children): ?>
            <label>
                <span>Category</span>
                <select name="subcategory">
                    <option value="">All categories</option>
                    <?php foreach ($children as $child): ?>
                        <option value="<?= (int) $child['id'] ?>" <?= $selectedChildId === (int) $child['id'] ? 'selected' : '' ?>><?= e($child['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        <?php endif; ?>
        <label>
            <span>Sort by</span>
            <select name="sort">
                <option value="featured" <?= $sort === 'featured' ? 'selected' : '' ?>>Featured</option>
                <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest</option>
                <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>Price: low to high</option>
                <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Price: high to low</option>
                <option value="name_asc" <?= $sort === 'name_asc' ? 'selected' : '' ?>>Name: A–Z</option>
            </select>
        </label>
        <label class="catalogue-stock-filter">
            <input type="checkbox" name="availability" value="in_stock" <?= $inStockOnly ? 'checked' : '' ?>>
            <span>In stock only</span>
        </label>
        <div class="catalogue-filter-actions">
            <button type="submit" class="catalogue-apply">Apply filters</button>
            <?php if ($filterActive): ?><a href="category.php?slug=<?= e($category['slug']) ?>" class="catalogue-reset">Clear</a><?php endif; ?>
        </div>
    </form>

    <div class="catalogue-toolbar">
        <span><?= count($products) ?> <?= count($products) === 1 ? 'product' : 'products' ?> found</span>
        <span><?= $filterActive ? 'Your selected filters' : 'New discoveries, thoughtfully selected' ?></span>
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
            <h2><?= $filterActive ? 'No matching products found.' : 'Something lovely is on its way.' ?></h2>
            <p><?= $filterActive ? 'Try another search or adjust your filters to see more of this collection.' : "We're preparing this collection. Check back soon for the first arrivals." ?></p>
            <?php if ($filterActive): ?>
                <a class="primary-action" href="category.php?slug=<?= e($category['slug']) ?>">Clear all filters</a>
            <?php else: ?>
                <a class="primary-action" href="index.php#departments">Explore other departments</a>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</main>
<footer><span><?= e((string) ($config['app']['name'] ?? 'Online Store')) ?></span><span>Beauty · Fashion · Accessories · Home</span></footer>
<script>
    (() => {
        const toggle = document.querySelector('.menu-toggle');
        const nav = document.querySelector('.main-nav');
        if (!toggle || !nav) return;

        const closeMenu = () => {
            nav.classList.remove('is-open');
            toggle.setAttribute('aria-expanded', 'false');
            toggle.setAttribute('aria-label', 'Open navigation menu');
        };

        toggle.addEventListener('click', () => {
            const isOpen = toggle.getAttribute('aria-expanded') === 'true';
            nav.classList.toggle('is-open', !isOpen);
            toggle.setAttribute('aria-expanded', String(!isOpen));
            toggle.setAttribute('aria-label', isOpen ? 'Open navigation menu' : 'Close navigation menu');
        });

        nav.querySelectorAll('a').forEach(link => link.addEventListener('click', closeMenu));
        document.addEventListener('keydown', event => {
            if (event.key === 'Escape') closeMenu();
        });
        document.addEventListener('click', event => {
            if (!nav.contains(event.target) && !toggle.contains(event.target)) closeMenu();
        });
    })();
</script>
<script src="assets/js/app.js" defer></script></body>
</html>
