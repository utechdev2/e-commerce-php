<?php
declare(strict_types=1);

$services = require dirname(__DIR__) . '/app/bootstrap.php';
$pdo = ($services['database'])();
$config = $services['config'];

use App\Core\Security;

Security::startSession();
$base = rtrim((string) $config['app']['base_url'], '/');
$user = $_SESSION['customer_user'] ?? null;

if (!is_array($user) || empty($user['id'])) {
    header('Location: login.php');
    exit;
}
$userId = (int) $user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Security::requireCsrf();
    $action = (string) ($_POST['action'] ?? '');
    $productId = filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT);
    if ($productId && $productId > 0 && in_array($action, ['add', 'remove'], true)) {
        if ($action === 'add') {
            $check = $pdo->prepare("SELECT id FROM products WHERE id = :id AND status = 'active' LIMIT 1");
            $check->execute(['id' => $productId]);
            if ($check->fetchColumn()) {
                $save = $pdo->prepare('INSERT IGNORE INTO customer_wishlists (user_id, product_id) VALUES (:user_id, :product_id)');
                $save->execute(['user_id' => $userId, 'product_id' => $productId]);
            }
        } else {
            $remove = $pdo->prepare('DELETE FROM customer_wishlists WHERE user_id = :user_id AND product_id = :product_id');
            $remove->execute(['user_id' => $userId, 'product_id' => $productId]);
        }
    }

    $returnSlug = (string) ($_POST['return_slug'] ?? '');
    if ($returnSlug !== '' && preg_match('/^[a-z0-9-]+$/', $returnSlug)) {
        header('Location: product.php?slug=' . rawurlencode($returnSlug));
    } else {
        header('Location: wishlist.php');
    }
    exit;
}

$itemsQuery = $pdo->prepare(
    "SELECT p.id, p.name, p.slug, p.price, p.compare_at_price, p.status,
            c.name AS category_name,
            (SELECT pi.image_path FROM product_images pi
             WHERE pi.product_id = p.id
             ORDER BY pi.is_primary DESC, pi.sort_order, pi.id LIMIT 1) AS image_path
     FROM customer_wishlists w
     JOIN products p ON p.id = w.product_id
     JOIN categories c ON c.id = p.category_id
     WHERE w.user_id = :user_id AND p.status = 'active' AND c.is_active = 1
     ORDER BY w.created_at DESC"
);
$itemsQuery->execute(['user_id' => $userId]);
$items = $itemsQuery->fetchAll(PDO::FETCH_ASSOC);

$notificationQuery = $pdo->prepare("SELECT COUNT(*) FROM in_app_notifications WHERE audience = 'customer' AND user_id = :id AND read_at IS NULL");
$notificationQuery->execute(['id' => $userId]);
$unread = (int) $notificationQuery->fetchColumn();
$latestNotificationId = (int) $pdo->query("SELECT COALESCE(MAX(id),0) FROM in_app_notifications WHERE audience='customer' AND user_id=" . $userId)->fetchColumn();

function wishlist_e(string|int|float|null $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#eeefed">
    <title>My wishlist — <?= wishlist_e($config['app']['name']) ?></title>
    <link rel="stylesheet" href="<?= wishlist_e($base) ?>/assets/css/app.css">
    <link rel="stylesheet" href="<?= wishlist_e($base) ?>/assets/css/shop.css">
</head>
<body data-notifications-endpoint="notifications-feed.php" data-notification-unread="<?= $unread ?>" data-notification-last-id="<?= $latestNotificationId ?>">
<header class="site-header account-site-header">
    <a class="brand" href="index.php"><?= wishlist_e($config['app']['name']) ?></a>
    <button class="menu-toggle account-menu-toggle" type="button" aria-expanded="false" aria-label="Open navigation menu"><span></span><span></span><span></span></button>
    <nav class="main-nav" aria-label="Main navigation">
        <a href="category.php?slug=beauty-cosmetics">Beauty</a>
        <a href="category.php?slug=fashion-clothing">Fashion</a>
        <a href="category.php?slug=bags-accessories">Bags &amp; Accessories</a>
        <a href="category.php?slug=home-living">Home &amp; Living</a>
    </nav>
    <div class="account-header-actions">
        <a class="account-header-notifications" href="notifications.php">Updates <span data-live-unread <?= $unread > 0 ? '' : 'hidden' ?>><?= $unread > 99 ? '99+' : $unread ?></span></a>
        <a class="header-action" href="cart.php">Your bag</a>
    </div>
</header>
<main class="wishlist-page">
    <section class="wishlist-heading">
        <div><p class="eyebrow">SAVED FOR LATER</p><h1>Your wishlist<span>.</span></h1><p>Keep the pieces you love close, and come back whenever you're ready.</p></div>
        <span class="wishlist-count"><?= count($items) ?> SAVED</span>
    </section>
    <?php if (!$items): ?>
        <section class="wishlist-empty">
            <span class="wishlist-empty-mark">♡</span>
            <h2>Your wishlist is waiting.</h2>
            <p>Save products you love and they’ll be gathered here for you.</p>
            <a class="primary-action" href="index.php#departments">Explore collections <span>↗</span></a>
        </section>
    <?php else: ?>
        <section class="wishlist-grid" aria-label="Saved products">
            <?php foreach ($items as $item): ?>
                <article class="wishlist-card">
                    <a class="wishlist-card-image" href="product.php?slug=<?= rawurlencode((string) $item['slug']) ?>">
                        <?php if ($item['image_path']): ?>
                            <img src="<?= wishlist_e($base . '/' . ltrim((string) $item['image_path'], '/')) ?>" alt="<?= wishlist_e($item['name']) ?>" loading="lazy">
                        <?php else: ?>
                            <span>Image coming soon</span>
                        <?php endif; ?>
                    </a>
                    <div class="wishlist-card-copy">
                        <p class="eyebrow"><?= wishlist_e($item['category_name']) ?></p>
                        <h2><a href="product.php?slug=<?= rawurlencode((string) $item['slug']) ?>"><?= wishlist_e($item['name']) ?></a></h2>
                        <strong>GH₵ <?= number_format((float) $item['price'], 2) ?></strong>
                        <div class="wishlist-card-actions">
                            <a class="primary-action" href="product.php?slug=<?= rawurlencode((string) $item['slug']) ?>">View product <span>↗</span></a>
                            <form method="post">
                                <input type="hidden" name="_csrf" value="<?= wishlist_e(Security::csrfToken()) ?>">
                                <input type="hidden" name="action" value="remove">
                                <input type="hidden" name="product_id" value="<?= (int) $item['id'] ?>">
                                <button type="submit" aria-label="Remove <?= wishlist_e($item['name']) ?> from wishlist">Remove</button>
                            </form>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>
    <div class="wishlist-footer-links"><a href="account.php">← Back to my account</a><a href="index.php#departments">Continue shopping ↗</a></div>
</main>
<footer><span><?= wishlist_e($config['app']['name']) ?></span><span>Thoughtfully selected. Made for everyday.</span></footer>
<script>
(() => {
    const button = document.querySelector('.account-menu-toggle');
    const nav = document.querySelector('.account-site-header .main-nav');
    if (!button || !nav) return;
    button.addEventListener('click', () => {
        const open = nav.classList.toggle('is-open');
        button.setAttribute('aria-expanded', String(open));
        button.setAttribute('aria-label', open ? 'Close navigation menu' : 'Open navigation menu');
    });
})();
</script>
<script src="assets/js/app.js" defer></script>
</body>
</html>
