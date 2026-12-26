<?php
declare(strict_types=1);
$services=require dirname(__DIR__).'/app/bootstrap.php'; $pdo=($services['database'])(); $config=$services['config']; $base=rtrim((string)$config['app']['base_url'],'/');
\App\Core\Security::startSession();
if(empty($_SESSION['cart_csrf']))$_SESSION['cart_csrf']=bin2hex(random_bytes(32));
function pe(string $v):string{return htmlspecialchars($v,ENT_QUOTES,'UTF-8');}
$slug=(string)($_GET['slug']??'');
if(!preg_match('/^[a-z0-9-]+$/',$slug)){http_response_code(404);exit('Product not found.');}
$q=$pdo->prepare("SELECT p.*,c.name category_name,c.slug category_slug FROM products p JOIN categories c ON c.id=p.category_id WHERE p.slug=:slug AND p.status='active' AND c.is_active=1 LIMIT 1");
$q->execute(['slug'=>$slug]); $p=$q->fetch(); if(!$p){http_response_code(404);exit('Product not found.');}
$q=$pdo->prepare('SELECT image_path,alt_text FROM product_images WHERE product_id=:id ORDER BY is_primary DESC,sort_order,id');$q->execute(['id'=>$p['id']]);$images=$q->fetchAll();
$q=$pdo->prepare("SELECT p.name,p.slug,p.price,i.image_path,i.alt_text FROM products p LEFT JOIN product_images i ON i.product_id=p.id AND i.is_primary=1 WHERE p.category_id=:cat AND p.id<>:id AND p.status='active' ORDER BY p.is_featured DESC,p.published_at DESC LIMIT 4");$q->execute(['cat'=>$p['category_id'],'id'=>$p['id']]);$related=$q->fetchAll();
$variantQuery=$pdo->prepare('SELECT id,sku,option_values,price_adjustment,stock_quantity FROM product_variants WHERE product_id=:id AND is_active=1 ORDER BY id');
$variantQuery->execute(['id'=>$p['id']]);$variants=$variantQuery->fetchAll();
$available=$variants ? ((int)$p['track_inventory']!==1 || count(array_filter($variants,fn($v)=>(int)$v['stock_quantity']>0))>0) : ((int)$p['track_inventory']!==1||(int)$p['stock_quantity']>0);
$customerUserId = (int) ($_SESSION['customer_user']['id'] ?? 0);
$isWishlisted = false;
if ($customerUserId > 0) {
    $wishlistCheck = $pdo->prepare('SELECT 1 FROM customer_wishlists WHERE user_id = :user_id AND product_id = :product_id LIMIT 1');
    $wishlistCheck->execute(['user_id' => $customerUserId, 'product_id' => (int) $p['id']]);
    $isWishlisted = (bool) $wishlistCheck->fetchColumn();
}
$reviewMessage = '';
$reviewError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['review_action'] ?? '') === 'submit') {
    \App\Core\Security::requireCsrf();
    if ($customerUserId < 1) {
        $reviewError = 'Please sign in before submitting a review.';
    } else {
        $reviewOrderId = filter_input(INPUT_POST, 'review_order_id', FILTER_VALIDATE_INT) ?: 0;
        $reviewRating = filter_input(INPUT_POST, 'rating', FILTER_VALIDATE_INT) ?: 0;
        $reviewTitle = trim((string) ($_POST['review_title'] ?? ''));
        $reviewText = trim((string) ($_POST['review_text'] ?? ''));
        $eligible = $pdo->prepare("SELECT o.id FROM orders o JOIN order_items oi ON oi.order_id=o.id WHERE o.id=:order_id AND o.user_id=:user_id AND o.status='delivered' AND oi.product_id=:product_id LIMIT 1");
        $eligible->execute(['order_id'=>$reviewOrderId,'user_id'=>$customerUserId,'product_id'=>(int)$p['id']]);
        if (!$eligible->fetchColumn()) {
            $reviewError = 'Choose a delivered order that contains this product.';
        } elseif ($reviewRating < 1 || $reviewRating > 5 || $reviewTitle === '' || mb_strlen($reviewTitle) > 120 || $reviewText === '' || mb_strlen($reviewText) > 3000) {
            $reviewError = 'Please provide a rating, a title (up to 120 characters) and a review (up to 3,000 characters).';
        } else {
            try {
                $insertReview = $pdo->prepare("INSERT INTO product_reviews (product_id,user_id,order_id,rating,title,review_text) VALUES (:product_id,:user_id,:order_id,:rating,:title,:review_text)");
                $insertReview->execute(['product_id'=>(int)$p['id'],'user_id'=>$customerUserId,'order_id'=>$reviewOrderId,'rating'=>$reviewRating,'title'=>$reviewTitle,'review_text'=>$reviewText]);
                $reviewMessage = 'Thank you. Your review has been submitted for moderation.';
            } catch (\PDOException $exception) {
                if ($exception->getCode() === '23000') $reviewError = 'You have already reviewed this product for that order.';
                else throw $exception;
            }
        }
    }
}
$approvedReviewQuery = $pdo->prepare("SELECT r.rating,r.title,r.review_text,r.created_at,u.first_name FROM product_reviews r JOIN users u ON u.id=r.user_id WHERE r.product_id=:product_id AND r.status='approved' ORDER BY r.created_at DESC LIMIT 30");
$approvedReviewQuery->execute(['product_id'=>(int)$p['id']]);
$approvedReviews = $approvedReviewQuery->fetchAll();
$ratingSummaryQuery = $pdo->prepare("SELECT COUNT(*) review_count, COALESCE(AVG(rating),0) average_rating FROM product_reviews WHERE product_id=:product_id AND status='approved'");
$ratingSummaryQuery->execute(['product_id'=>(int)$p['id']]);
$ratingSummary = $ratingSummaryQuery->fetch();
$eligibleOrders = [];
if ($customerUserId > 0) {
    $eligibleQuery = $pdo->prepare("SELECT o.id,o.order_number,o.placed_at FROM orders o JOIN order_items oi ON oi.order_id=o.id LEFT JOIN product_reviews r ON r.order_id=o.id AND r.product_id=oi.product_id AND r.user_id=o.user_id WHERE o.user_id=:user_id AND o.status='delivered' AND oi.product_id=:product_id AND r.id IS NULL ORDER BY o.placed_at DESC");
    $eligibleQuery->execute(['user_id'=>$customerUserId,'product_id'=>(int)$p['id']]);
    $eligibleOrders = $eligibleQuery->fetchAll();
}
$max=(int)$p['track_inventory']===1?max(1,(int)$p['stock_quantity']):99;
?>
<!doctype html><html lang="en"><head>
    <link rel="icon" type="image/svg+xml" href="<?= htmlspecialchars(rtrim((string) ($config['app']['base_url'] ?? ''), '/'), ENT_QUOTES, 'UTF-8') ?>/favicon.svg?v=20261216-premium">
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#eeefed"><title><?=pe($p['name'])?> — <?=pe($config['app']['name'])?></title><link rel="stylesheet" href="<?=pe($base)?>/assets/css/app.css?v=20261216-premium"><link rel="stylesheet" href="<?=pe($base)?>/assets/css/shop.css?v=20261226-compact-product"></head><body>
<header class="site-header"><a class="brand" href="index.php"><?=pe($config['app']['name'])?></a><nav aria-label="Main navigation" class="main-nav" id="main-nav"><a href="category.php?slug=beauty-cosmetics">Beauty</a><a href="category.php?slug=fashion-clothing">Fashion</a><a href="index.php#story">Our story</a><a href="login.php">Account</a></nav><a class="header-action" href="cart.php">Your bag</a><button class="menu-toggle" type="button" aria-label="Open navigation menu" aria-controls="main-nav" aria-expanded="false"><span></span><span></span><span></span></button></header>
<main class="product-page"><div class="breadcrumbs"><a href="index.php">Home</a><span>/</span><a href="category.php?slug=<?=pe($p['category_slug'])?>"><?=pe($p['category_name'])?></a><span>/</span><?=pe($p['name'])?></div>
<div class="product-detail"><section class="product-gallery"><div class="product-main-image"><?php if($images):?><img id="main-product-image" src="<?=pe($base.'/'.ltrim($images[0]['image_path'],'/'))?>" alt="<?=pe($images[0]['alt_text']?:$p['name'])?>"><?php else:?><div class="product-image-placeholder">Image coming soon</div><?php endif;?></div>
<?php if(count($images)>1):?><div class="product-thumbnails"><?php foreach($images as $i=>$img):?><button type="button" class="product-thumbnail <?=$i===0?'is-active':''?>" data-image="<?=pe($base.'/'.ltrim($img['image_path'],'/'))?>" data-alt="<?=pe($img['alt_text']?:$p['name'])?>" aria-label="View image <?=$i+1?>"><img src="<?=pe($base.'/'.ltrim($img['image_path'],'/'))?>" alt=""></button><?php endforeach;?></div><?php endif;?></section>
<section class="product-details"><p class="eyebrow"><?=pe($p['category_name'])?><?=((int)$p['is_featured']===1?' · EDITOR’S PICK':'')?></p><h1><?=pe($p['name'])?></h1><?php if($p['short_description']):?><p class="product-lead"><?=pe($p['short_description'])?></p><?php endif;?>
<div class="detail-price"><strong id="variant-price">GH₵ <?=number_format((float)$p['price'],2)?></strong><?php if($p['compare_at_price']!==null&&(float)$p['compare_at_price']>(float)$p['price']):?><del>GH₵ <?=number_format((float)$p['compare_at_price'],2)?></del><span class="saving-label">SPECIAL PRICE</span><?php endif;?></div><div class="detail-rule"></div>
<p class="availability <?=$available?'is-available':'is-unavailable'?>"><span></span><?=$available?($variants?((int)$p['track_inventory']===1?'Choose an available option':'Choose your option'):((int)$p['track_inventory']===1?((int)$p['stock_quantity']<=5?'Only '.(int)$p['stock_quantity'].' left in stock':'Available now'):'Available to order')):'Currently sold out'?></p>
<?php if ($customerUserId > 0): ?><form class="product-wishlist-form" method="post" action="wishlist.php"><input type="hidden" name="_csrf" value="<?=pe(\App\Core\Security::csrfToken())?>"><input type="hidden" name="product_id" value="<?=(int)$p['id']?>"><input type="hidden" name="return_slug" value="<?=pe($slug)?>"><input type="hidden" name="action" value="<?=$isWishlisted?'remove':'add'?>"><button type="submit" class="product-wishlist-button <?=$isWishlisted?'is-saved':''?>"><?=$isWishlisted?'♥ Saved to wishlist':'♡ Save to wishlist'?></button></form><?php else: ?><a class="product-wishlist-login" href="login.php">Sign in to save this item ♡</a><?php endif; ?>
<?php if($available):?><form class="add-to-cart-form" method="post" action="cart.php"><input type="hidden" name="_csrf" value="<?=pe($_SESSION['cart_csrf'])?>"><input type="hidden" name="action" value="add"><input type="hidden" name="product_id" value="<?=(int)$p['id']?>"><?php if($variants):?><label for="variant_id">Choose your option</label><select id="variant_id" name="variant_id" required><option value="">Select an option</option><?php foreach($variants as $variant):$options=json_decode((string)$variant['option_values'],true)?:[];?><option value="<?=(int)$variant['id']?>" data-price="<?=number_format((float)$p['price']+(float)$variant['price_adjustment'],2,'.','')?>" data-stock="<?= (int)$p['track_inventory'] === 1 ? (int)$variant['stock_quantity'] : 99 ?>" <?=((int)$p['track_inventory']===1&&(int)$variant['stock_quantity']<1?'disabled':'')?>><?=pe(implode(' · ',array_map(fn($k,$v)=>$k.': '.$v,array_keys($options),array_values($options))))?><?=((int)$variant['stock_quantity']<1?' — Sold out':'')?></option><?php endforeach;?></select><?php endif;?><label for="quantity">Quantity</label><div class="purchase-row"><input id="quantity" type="number" name="quantity" min="1" max="<?=$max?>" value="1" required><button class="primary-action" type="submit">Add to bag <span>↗</span></button></div></form><?php else:?><button class="primary-action is-disabled" disabled>Currently unavailable</button><?php endif;?>
<div class="detail-rule"></div><div class="product-rating-summary"><span class="rating-stars"><?= $ratingSummary['review_count'] ? str_repeat('★', (int) round((float)$ratingSummary['average_rating']) ) . str_repeat('☆', 5-(int)round((float)$ratingSummary['average_rating'])) : '☆☆☆☆☆' ?></span><strong><?= number_format((float)$ratingSummary['average_rating'],1) ?></strong><span><?= (int)$ratingSummary['review_count'] ?> customer review<?= (int)$ratingSummary['review_count'] === 1 ? '' : 's' ?></span></div><div class="product-description"><h2>About this piece</h2><p><?=$p['description']?nl2br(pe($p['description'])):'Thoughtfully selected and ready to become part of your everyday favourites.'?></p></div><div class="product-assurance"><span>Secure shopping</span><span>Carefully selected</span><span>Customer support</span></div></section></div>
<section class="product-reviews" id="reviews"><div class="section-heading"><div><p class="eyebrow">CUSTOMER EXPERIENCES</p><h2>Reviews &amp; ratings</h2><p>Only customers with a delivered order can submit a review. Published reviews are moderated.</p></div><span class="product-reviews-score"><?= number_format((float)$ratingSummary['average_rating'],1) ?> / 5</span></div>
<?php if($reviewMessage): ?><p class="review-feedback is-success"><?= pe($reviewMessage) ?></p><?php endif; ?><?php if($reviewError): ?><p class="review-feedback is-error"><?= pe($reviewError) ?></p><?php endif; ?>
<?php if($customerUserId > 0 && $eligibleOrders): ?><form class="product-review-form" method="post" action="product.php?slug=<?= pe($slug) ?>#reviews"><input type="hidden" name="_csrf" value="<?= pe(\App\Core\Security::csrfToken()) ?>"><input type="hidden" name="review_action" value="submit"><h3>Share your experience</h3><label>Delivered order<select name="review_order_id" required><?php foreach($eligibleOrders as $eligibleOrder): ?><option value="<?= (int)$eligibleOrder['id'] ?>"><?= pe($eligibleOrder['order_number']) ?> · <?= pe(date('d M Y', strtotime((string)$eligibleOrder['placed_at']))) ?></option><?php endforeach; ?></select></label><label>Rating<select name="rating" required><option value="">Choose a rating</option><option value="5">★★★★★ — Excellent</option><option value="4">★★★★☆ — Very good</option><option value="3">★★★☆☆ — Good</option><option value="2">★★☆☆☆ — Fair</option><option value="1">★☆☆☆☆ — Poor</option></select></label><label>Review title<input name="review_title" maxlength="120" required></label><label>Your review<textarea name="review_text" rows="5" maxlength="3000" required></textarea></label><button class="primary-action" type="submit">Submit review <span>↗</span></button><p class="review-form-note">Your review will appear after it has been approved by our team.</p></form><?php elseif($customerUserId < 1): ?><p class="review-prompt"><a href="login.php">Sign in</a> to leave a review after your order has been delivered.</p><?php else: ?><p class="review-prompt">Reviews are available after a product has been delivered to you. If you've already reviewed your delivered orders, thank you for sharing your experience.</p><?php endif; ?>
<div class="product-review-list"><?php if(!$approvedReviews): ?><p class="review-prompt">There are no published reviews yet. Be the first eligible customer to share your experience.</p><?php else: ?><?php foreach($approvedReviews as $review): ?><article class="product-review"><div class="product-review-top"><span class="rating-stars"><?= str_repeat('★',(int)$review['rating']) . str_repeat('☆',5-(int)$review['rating']) ?></span><time><?= pe(date('d M Y',strtotime((string)$review['created_at']))) ?></time></div><h3><?= pe($review['title']) ?></h3><p><?= nl2br(pe($review['review_text'])) ?></p><span class="review-author"><?= pe($review['first_name']) ?> · Verified purchase</span></article><?php endforeach; ?><?php endif; ?></div></section>
<?php if($related):?><section class="related-products"><div class="section-heading"><div><p class="eyebrow">KEEP EXPLORING</p><h2>You may also like</h2></div><a href="category.php?slug=<?=pe($p['category_slug'])?>">View collection ↗</a></div><div class="product-grid"><?php foreach($related as $r):?><article class="product-card"><a class="product-image" href="product.php?slug=<?=pe($r['slug'])?>"><?php if($r['image_path']):?><img src="<?=pe($base.'/'.ltrim($r['image_path'],'/'))?>" alt="<?=pe($r['alt_text']?:$r['name'])?>" loading="lazy"><?php else:?><span class="image-placeholder">Product image<br>coming soon</span><?php endif;?></a><div class="product-info"><h2><a href="product.php?slug=<?=pe($r['slug'])?>"><?=pe($r['name'])?></a></h2><div class="product-price">GH₵ <?=number_format((float)$r['price'],2)?></div></div></article><?php endforeach;?></div></section><?php endif;?></main><footer><span><?=pe($config['app']['name'])?></span><span>Beauty · Fashion · More to come</span></footer>
<script>
document.querySelectorAll('.product-thumbnail').forEach(b=>b.addEventListener('click',()=>{const m=document.getElementById('main-product-image');if(!m)return;m.src=b.dataset.image;m.alt=b.dataset.alt||'';document.querySelectorAll('.product-thumbnail').forEach(x=>x.classList.remove('is-active'));b.classList.add('is-active')}));
const variantSelect=document.getElementById('variant_id');
if(variantSelect){variantSelect.addEventListener('change',()=>{const option=variantSelect.selectedOptions[0];if(!option||!option.value)return;document.getElementById('variant-price').textContent='GH₵ '+Number(option.dataset.price).toFixed(2);const quantity=document.getElementById('quantity');quantity.max=Math.max(1,Number(option.dataset.stock));quantity.value=1;});}
</script><script src="assets/js/app.js" defer></script></body></html>