<?php
declare(strict_types=1);

$services = require dirname(__DIR__) . '/app/bootstrap.php';
$pdo = ($services['database'])();
$config = $services['config'];
$appName = (string) ($config['app']['name'] ?? 'Everyday Store');
$baseUrl = rtrim((string) ($config['app']['base_url'] ?? ''), '/');

function homeEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

\App\Core\Security::startSession();
$cartCount = isset($_SESSION['cart']) && is_array($_SESSION['cart'])
    ? array_sum(array_map('intval', $_SESSION['cart']))
    : 0;

$featuredQuery = $pdo->query(
    "SELECT p.id, p.name, p.slug, p.short_description, p.price, p.compare_at_price,
            p.stock_quantity, c.name AS category_name,
            (SELECT pi.image_path
             FROM product_images pi
             WHERE pi.product_id = p.id
             ORDER BY pi.is_primary DESC, pi.sort_order ASC, pi.id ASC
             LIMIT 1) AS image_path,
            (SELECT pi.alt_text
             FROM product_images pi
             WHERE pi.product_id = p.id
             ORDER BY pi.is_primary DESC, pi.sort_order ASC, pi.id ASC
             LIMIT 1) AS image_alt
     FROM products p
     LEFT JOIN categories c ON c.id = p.category_id
     WHERE p.status = 'active'
     ORDER BY p.is_featured DESC, p.published_at DESC, p.created_at DESC
     LIMIT 4"
);
$featuredProducts = $featuredQuery->fetchAll();

$heroProducts = array_slice(
    array_values(array_filter(
        $featuredProducts,
        static fn(array $product): bool => !empty($product['image_path'])
    )),
    0,
    3
);

$departmentsQuery = $pdo->query(
    "SELECT c.id, c.name, c.slug, c.description, COUNT(DISTINCT p.id) AS product_count
     FROM categories c
     LEFT JOIN categories child ON child.parent_id = c.id AND child.is_active = 1
     LEFT JOIN products p ON (p.category_id = c.id OR p.category_id = child.id) AND p.status = 'active'
     WHERE c.parent_id IS NULL AND c.is_active = 1
     GROUP BY c.id, c.name, c.slug, c.description, c.sort_order
     ORDER BY c.sort_order, c.name"
);
$departments = $departmentsQuery->fetchAll();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#eeefed">
    <title><?= homeEscape($appName) ?> — Find your everyday favourite</title>
    <meta name="description" content="Discover beauty, fashion, bags, accessories and home essentials at <?= homeEscape($appName) ?>. Find your next everyday favourite.">
    <link rel="icon" type="image/svg+xml" href="<?= homeEscape($baseUrl) ?>/favicon.svg?v=20261216">
    <link rel="stylesheet" href="<?= homeEscape($baseUrl) ?>/assets/css/app.css?v=20261226-random-spotlight">
</head>
<body class="home-page">
    <header class="site-header">
        <a class="brand" href="index.php" aria-label="<?= homeEscape($appName) ?> home"><?= homeEscape($appName) ?><span class="brand-period">.</span></a>
        <nav class="main-nav" id="main-nav" aria-label="Main navigation">
            <?php foreach ($departments as $department): ?>
                <a href="category.php?slug=<?= homeEscape($department['slug']) ?>"><?= homeEscape($department['name']) ?></a>
            <?php endforeach; ?>
            <a href="#our-story">Our story</a>
        </nav>
        <div class="header-tools">
            <a class="account-link" href="login.php">Account</a>
            <a class="bag-link" href="cart.php" aria-label="Shopping bag, <?= $cartCount ?> items">
                <span>Bag</span><span class="bag-count"><?= $cartCount ?></span>
            </a>
        </div>
        <button class="menu-toggle" type="button" aria-label="Open navigation menu" aria-controls="main-nav" aria-expanded="false">
            <span></span><span></span><span></span>
        </button>
    </header>

    <main>
        <section class="home-hero<?= $heroProducts ? ' home-hero-has-spotlight' : '' ?>">
            <div class="hero-backdrop" aria-hidden="true"></div>
            <div class="hero-inner">
                <p class="eyebrow hero-kicker"><span></span> THE EVERYDAY EDIT</p>
                <h1>Find your<br><em>everyday</em><br>favourite.</h1>
                <p class="hero-description">A considered collection of beauty and fashion, chosen to make the everyday feel a little more like you.</p>
                <div class="hero-actions">
                    <a class="primary-action" href="#featured">Explore the collection <span aria-hidden="true">↗</span></a>
                    <a class="text-action" href="category.php?slug=beauty-cosmetics">Shop beauty <span aria-hidden="true">→</span></a>
                </div>
            </div>
            <?php if ($heroProducts): ?>
                <div class="hero-product-showcase" aria-label="Featured product spotlight">
                    <?php foreach ($heroProducts as $heroIndex => $heroProduct): ?>
                        <a class="hero-product-slide<?= $heroIndex === 0 ? ' is-active' : '' ?>" href="product.php?slug=<?= homeEscape($heroProduct['slug']) ?>" data-hero-slide="<?= (int) $heroIndex ?>" aria-hidden="<?= $heroIndex === 0 ? 'false' : 'true' ?>"<?= $heroIndex === 0 ? '' : ' tabindex="-1"' ?>>
                            <img src="<?= homeEscape($baseUrl . '/' . ltrim($heroProduct['image_path'], '/')) ?>" alt="<?= homeEscape((string) ($heroProduct['image_alt'] ?: $heroProduct['name'])) ?>" loading="eager" decoding="async">
                            <span class="hero-product-caption">
                                <span class="hero-product-eyebrow">NOW IN THE EVERYDAY EDIT</span>
                                <span class="hero-product-name"><?= homeEscape($heroProduct['name']) ?></span>
                                <span class="hero-product-price">GH₵ <?= number_format((float) $heroProduct['price'], 2) ?></span>
                                <span class="hero-product-cta">DISCOVER ↗</span>
                            </span>
                        </a>
                    <?php endforeach; ?>
                    <?php if (count($heroProducts) > 1): ?>
                        <span class="hero-spotlight-progress" aria-hidden="true"><span></span></span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <div class="hero-caption"><span>01 — 02</span><span>BEAUTY, STYLE & THE LITTLE THINGS</span></div>
            <div class="hero-side-note">MADE FOR YOUR EVERYDAY</div>
        </section>

        <section class="home-intro">
            <p class="eyebrow">A GOOD PLACE TO START</p>
            <h2>Good taste is personal.<br><em>So is everything here.</em></h2>
            <p>Explore pieces that fit your routine, your mood and your own kind of style.</p>
        </section>

        <section class="home-departments" id="departments">
            <div class="home-section-heading">
                <div><p class="eyebrow">SHOP BY DEPARTMENT</p><h2>Choose your mood.</h2></div>
                <span class="section-index">01 / THE COLLECTIONS</span>
            </div>
            <div class="home-department-grid">
                <?php foreach ($departments as $index => $department): ?>
                    <a class="home-department-card home-department-<?= homeEscape($department['slug']) ?> <?= $department['slug'] === 'beauty-cosmetics' ? 'home-beauty' : ($department['slug'] === 'fashion-clothing' ? 'home-fashion' : '') ?>" href="category.php?slug=<?= homeEscape($department['slug']) ?>">
                        <span class="home-department-top"><span><?= sprintf('%02d', $index + 1) ?></span><span><?= homeEscape($department['name']) ?></span></span>
                        <span class="home-department-bottom">
                            <span class="home-department-title"><?= homeEscape($department['name']) ?></span>
                            <span class="home-department-cta">Explore department <b>↗</b></span>
                        </span>
                        <span class="home-department-count"><?= (int) $department['product_count'] ?> <?= (int) $department['product_count'] === 1 ? 'product' : 'products' ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="home-featured" id="featured">
            <div class="home-section-heading">
                <div><p class="eyebrow">A FEW GOOD FINDS</p><h2>Worth a closer look.</h2></div>
                <a class="subtle-link" href="category.php?slug=beauty-cosmetics">Explore all collections <span>↗</span></a>
            </div>
            <?php if ($featuredProducts): ?>
                <div class="home-product-grid">
                    <?php foreach ($featuredProducts as $product): ?>
                        <article class="home-product-card">
                            <a class="home-product-image" href="product.php?slug=<?= homeEscape($product['slug']) ?>">
                                <?php if (!empty($product['image_path'])): ?>
                                    <img src="<?= homeEscape($baseUrl . '/' . ltrim($product['image_path'], '/')) ?>" alt="<?= homeEscape((string) ($product['image_alt'] ?: $product['name'])) ?>" loading="lazy">
                                <?php else: ?>
                                    <span class="home-image-placeholder">Image<br>coming soon</span>
                                <?php endif; ?>
                                <?php if ((int) $product['stock_quantity'] < 1): ?><span class="home-stock-label">Sold out</span><?php endif; ?>
                                <span class="home-view-product">View product ↗</span>
                            </a>
                            <div class="home-product-meta"><span><?= homeEscape((string) ($product['category_name'] ?? 'THE COLLECTION')) ?></span><span>0<?= (int) array_search($product, $featuredProducts, true) + 1 ?></span></div>
                            <h3><a href="product.php?slug=<?= homeEscape($product['slug']) ?>"><?= homeEscape($product['name']) ?></a></h3>
                            <?php if (!empty($product['short_description'])): ?><p class="home-product-description"><?= homeEscape($product['short_description']) ?></p><?php endif; ?>
                            <div class="home-product-price">GH₵ <?= number_format((float) $product['price'], 2) ?><?php if ($product['compare_at_price'] !== null && (float) $product['compare_at_price'] > (float) $product['price']): ?> <del>GH₵ <?= number_format((float) $product['compare_at_price'], 2) ?></del><?php endif; ?></div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="home-empty-featured">
                    <span>✳</span><h3>Your next favourite is on its way.</h3>
                    <p>We're getting the first products ready. In the meantime, explore our departments.</p>
                    <a class="text-action" href="#departments">Explore departments <span>→</span></a>
                </div>
            <?php endif; ?>
        </section>

        <section class="home-story" id="our-story">
            <div class="home-story-image" role="img" aria-label="A calm, considered lifestyle scene"></div>
            <div class="home-story-copy">
                <p class="eyebrow">A LITTLE ABOUT US</p>
                <h2>Less scrolling.<br><em>More finding what you love.</em></h2>
                <p>We believe shopping should feel simple and inspiring. That's why we're bringing beauty and personal style together in one thoughtful place, with new finds to discover as we grow.</p>
                <a class="text-action" href="#departments">Find your department <span>→</span></a>
            </div>
        </section>

        <section class="home-promise">
            <div><span class="promise-mark">✳</span><h3>Thoughtful finds</h3><p>Collections made to be explored.</p></div>
            <div><span class="promise-mark">◇</span><h3>Simple shopping</h3><p>A clear, easy way to find your favourites.</p></div>
            <div><span class="promise-mark">♡</span><h3>Here to help</h3><p>Support when you need a hand.</p></div>
        </section>
    </main>

    <footer class="home-footer">
        <div class="footer-main"><a class="brand" href="index.php"><?= homeEscape($appName) ?><span class="brand-period">.</span></a><p>Find your everyday favourite.</p><a href="#departments">Back to top ↑</a></div>
        <div class="footer-bottom"><span>© <?= date('Y') ?> <?= homeEscape($appName) ?>. All rights reserved.</span><span>BEAUTY · FASHION · ACCESSORIES · HOME</span></div>
    </footer>

    
<script src="assets/js/app.js" defer></script>
<script>
(() => {
  const slides = Array.from(document.querySelectorAll('[data-hero-slide]'));
  if (!slides.length) return;
  const progress = document.querySelector('.hero-spotlight-progress span');
  let active = -1;
  const showRandom = () => {
    let next = Math.floor(Math.random() * slides.length);
    if (slides.length > 1 && next === active) next = (next + 1 + Math.floor(Math.random() * (slides.length - 1))) % slides.length;
    slides.forEach((slide, index) => {
      const selected = index === next;
      slide.classList.toggle('is-active', selected);
      slide.setAttribute('aria-hidden', selected ? 'false' : 'true');
      if (selected) slide.removeAttribute('tabindex'); else slide.setAttribute('tabindex', '-1');
    });
    active = next;
    if (progress) { progress.classList.remove('is-running'); void progress.offsetWidth; progress.classList.add('is-running'); }
  };
  showRandom();
  if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    window.setInterval(showRandom, 6000);
  }
})();
</script>

</body>
</html>
