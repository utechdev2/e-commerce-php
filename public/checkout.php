<?php
declare(strict_types=1);

$services = require dirname(__DIR__) . '/app/bootstrap.php';
$pdo = ($services['database'])();
$config = $services['config'];

use App\Core\Security;
use App\Core\EmailNotificationQueue;
use App\Core\InAppNotification;

Security::startSession();
$base = rtrim((string) $config['app']['base_url'], '/');
if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}
$cart = $_SESSION['cart'];
if (!$cart) {
    header('Location: cart.php');
    exit;
}

$customer = null;
if (!empty($_SESSION['customer_user']['id'])) {
    $profile = $pdo->prepare(
        "SELECT id, email, first_name, last_name, phone
         FROM users WHERE id = :id AND role = 'customer' AND is_active = 1 LIMIT 1"
    );
    $profile->execute(['id' => $_SESSION['customer_user']['id']]);
    $customer = $profile->fetch() ?: null;
    if (!$customer) {
        unset($_SESSION['customer_user']);
    }
}

$values = [
    'first_name' => (string) ($customer['first_name'] ?? ''),
    'last_name' => (string) ($customer['last_name'] ?? ''),
    'email' => (string) ($customer['email'] ?? ''),
    'phone' => (string) ($customer['phone'] ?? ''),
    'address_line_1' => '',
    'address_line_2' => '',
    'city' => '',
    'region' => '',
    'customer_note' => '',
];
$savedAddresses = [];
$defaultAddressId = 0;
$selectedAddressId = 0;
if ($customer) {
    $addressQuery = $pdo->prepare(
        "SELECT id, label, recipient_name, phone, address_line_1, address_line_2, city, region, is_default
         FROM customer_addresses WHERE user_id = :user_id AND country_code = 'GH'
         ORDER BY is_default DESC, created_at DESC"
    );
    $addressQuery->execute(['user_id' => (int) $customer['id']]);
    $savedAddresses = $addressQuery->fetchAll(PDO::FETCH_ASSOC);
    if ($savedAddresses) {
        $defaultAddressId = (int) $savedAddresses[0]['id'];
        $selectedAddressId = $_SERVER['REQUEST_METHOD'] === 'POST'
            ? (int) ($_POST['saved_address_choice'] ?? 0)
            : $defaultAddressId;
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $recipientParts = preg_split('/\\s+/', trim((string) $savedAddresses[0]['recipient_name']), 2) ?: [];
            $values['first_name'] = $recipientParts[0] ?? $values['first_name'];
            $values['last_name'] = $recipientParts[1] ?? '';
            $values['phone'] = (string) $savedAddresses[0]['phone'];
            $values['address_line_1'] = (string) $savedAddresses[0]['address_line_1'];
            $values['address_line_2'] = (string) ($savedAddresses[0]['address_line_2'] ?? '');
            $values['city'] = (string) $savedAddresses[0]['city'];
            $values['region'] = (string) $savedAddresses[0]['region'];
        }
    }
}
$error = '';

function checkout_e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function checkout_cart_items(PDO $pdo, array $cart): array
{
    $items=[];$subtotalCents=0;
    foreach($cart as $cartKey=>$rawQuantity){
        if(preg_match('/^(\d+):(\d+)$/',(string)$cartKey,$parts)){$id=(int)$parts[1];$variantId=(int)$parts[2];}
        elseif(ctype_digit((string)$cartKey)){$id=(int)$cartKey;$variantId=0;}else continue;
        $quantity=filter_var($rawQuantity,FILTER_VALIDATE_INT);if(!$id||!$quantity||$quantity<1)continue;
        $stmt=$pdo->prepare("SELECT p.id,p.name,p.sku,p.price,p.stock_quantity,p.track_inventory,p.status,
            (SELECT pi.image_path FROM product_images pi WHERE pi.product_id=p.id ORDER BY pi.is_primary DESC,pi.sort_order,pi.id LIMIT 1) image_path,
            v.id variant_id,v.sku variant_sku,v.option_values,v.price_adjustment,v.stock_quantity variant_stock
            FROM products p LEFT JOIN product_variants v ON v.id=:variant AND v.product_id=p.id AND v.is_active=1 WHERE p.id=:id LIMIT 1");
        $stmt->execute(['variant'=>$variantId?:null,'id'=>$id]);$p=$stmt->fetch();if(!$p||$p['status']!=='active')continue;
        $count=$pdo->prepare('SELECT COUNT(*) FROM product_variants WHERE product_id=:id AND is_active=1');$count->execute(['id'=>$id]);
        if($variantId&&!$p['variant_id'])continue;if(!$variantId&&(int)$count->fetchColumn()>0)continue;
        $stock=$variantId?(int)$p['variant_stock']:(int)$p['stock_quantity'];if((int)$p['track_inventory']===1)$quantity=min($quantity,$stock);else $quantity=min($quantity,99);if($quantity<1)continue;
        $options=$variantId?(json_decode((string)$p['option_values'],true)?:[]):[];
        $unitCents=(int)round(((float)$p['price']+(float)($p['price_adjustment']??0))*100);
        $p['quantity']=$quantity;$p['unit_cents']=$unitCents;$p['line_cents']=$unitCents*$quantity;$p['variant_id']=$variantId?:null;
        $p['selected_options']=$options;$p['sku']=$variantId?$p['variant_sku']:$p['sku'];
        $p['variant_label']=$options?implode(' · ',array_map(fn($k,$v)=>$k.': '.$v,array_keys($options),array_values($options))):'';
        $items[]=$p;$subtotalCents+=$p['line_cents'];
    }
    return [$items,$subtotalCents];
}


function checkout_coupon(PDO $pdo, string $code, int $subtotalCents, ?int $userId, string $email, bool $lock = false): array {
    $q=$pdo->prepare('SELECT * FROM coupons WHERE code=:code AND is_active=1 LIMIT 1'.($lock?' FOR UPDATE':''));
    $q->execute(['code'=>strtoupper(trim($code))]); $coupon=$q->fetch(PDO::FETCH_ASSOC);
    if(!$coupon)return ['valid'=>false,'message'=>'That promotional code is not valid.'];
    $now=new DateTimeImmutable('now');
    if(!empty($coupon['starts_at'])&&$now<new DateTimeImmutable($coupon['starts_at']))return ['valid'=>false,'message'=>'This code is not active yet.'];
    if(!empty($coupon['expires_at'])&&$now>new DateTimeImmutable($coupon['expires_at']))return ['valid'=>false,'message'=>'This promotional code has expired.'];
    if($coupon['usage_limit']!==null&&(int)$coupon['usage_count']>=(int)$coupon['usage_limit'])return ['valid'=>false,'message'=>'This promotional code has reached its usage limit.'];
    if($subtotalCents<(int)round((float)$coupon['minimum_order_amount']*100))return ['valid'=>false,'message'=>'Your order does not meet the minimum spend for this code.'];
    $limit=(int)($coupon['per_customer_limit']??1);
    if($limit>0){
        $used=$userId?$pdo->prepare('SELECT COUNT(*) FROM coupon_redemptions WHERE coupon_id=:coupon AND user_id=:uid'):$pdo->prepare('SELECT COUNT(*) FROM coupon_redemptions WHERE coupon_id=:coupon AND user_id IS NULL AND guest_email=:email');
        $params=['coupon'=>$coupon['id']];
        if($userId)$params['uid']=$userId;else $params['email']=strtolower($email);
        $used->execute($params);if((int)$used->fetchColumn()>=$limit)return ['valid'=>false,'message'=>'You have already used this code the maximum number of times.'];
    }
    $discount=$coupon['discount_type']==='percentage'?(int)round($subtotalCents*(float)$coupon['discount_value']/100):(int)round((float)$coupon['discount_value']*100);
    if($coupon['discount_type']==='percentage'&&$coupon['max_discount_amount']!==null)$discount=min($discount,(int)round((float)$coupon['max_discount_amount']*100));
    $discount=min($subtotalCents,max(0,$discount));if($discount<1)return ['valid'=>false,'message'=>'This code does not apply a discount to your current order.'];
    return ['valid'=>true,'coupon'=>$coupon,'discount_cents'=>$discount,'message'=>'Code applied successfully.'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array((string)($_POST['checkout_action']??''),['apply_coupon','remove_coupon'],true)) {
    Security::requireCsrf();
    if($_POST['checkout_action']==='remove_coupon'){unset($_SESSION['checkout_coupon']);$_SESSION['checkout_coupon_notice']='Promotional code removed.';}
    else {
        $code=strtoupper(trim((string)($_POST['coupon_code']??'')));
        [$previewItems,$previewSubtotal]=checkout_cart_items($pdo,$_SESSION['cart']);
        $result=($code!==''&&strlen($code)<=60)?checkout_coupon($pdo,$code,$previewSubtotal,$customer?(int)$customer['id']:null,(string)($customer['email']??$_POST['email']??'')):['valid'=>false,'message'=>'Enter a valid promotional code.'];
        if($result['valid']){$_SESSION['checkout_coupon']=$code;$_SESSION['checkout_coupon_notice']=$result['message'];}
        else{unset($_SESSION['checkout_coupon']);$_SESSION['checkout_coupon_notice']=$result['message'];}
    }
    header('Location: checkout.php');exit;
}
$couponNotice=(string)($_SESSION['checkout_coupon_notice']??'');unset($_SESSION['checkout_coupon_notice']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Security::requireCsrf();
    foreach ($values as $key => $_) {
        $values[$key] = trim((string) ($_POST[$key] ?? ''));
    }

    $email = strtolower($values['email']);
    if ($values['first_name'] === '' || $values['last_name'] === '') {
        $error = 'Please enter the recipient’s first and last name.';
    } elseif (strlen($values['first_name']) > 100 || strlen($values['last_name']) > 100) {
        $error = 'Names must each be 100 characters or fewer.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        $error = 'Please enter a valid email address.';
    } elseif ($values['phone'] === '' || strlen($values['phone']) > 30) {
        $error = 'Please enter a phone number of 30 characters or fewer.';
    } elseif ($values['address_line_1'] === '' || strlen($values['address_line_1']) > 190) {
        $error = 'Please enter a delivery address.';
    } elseif (strlen($values['address_line_2']) > 190) {
        $error = 'The additional address line is too long.';
    } elseif ($values['city'] === '' || strlen($values['city']) > 100
        || $values['region'] === '' || strlen($values['region']) > 100) {
        $error = 'Please enter your city and region.';
    } elseif (strlen($values['customer_note']) > 1000) {
        $error = 'Your order note must be 1,000 characters or fewer.';
    } else {
        try {
            $pdo->beginTransaction();
            $lockedItems = [];
            $lowStockAlerts = [];
            $subtotalCents = 0;

            foreach ($cart as $cartKey => $rawQuantity) {
                if (preg_match('/^(\d+):(\d+)$/', (string) $cartKey, $parts)) { $id=(int)$parts[1]; $variantId=(int)$parts[2]; }
                elseif (ctype_digit((string)$cartKey)) { $id=(int)$cartKey; $variantId=0; }
                else continue;
                $quantity=filter_var($rawQuantity,FILTER_VALIDATE_INT);if(!$id||!$quantity||$quantity<1)continue;
                $statement=$pdo->prepare("SELECT id,name,sku,price,stock_quantity,track_inventory,status FROM products WHERE id=:id FOR UPDATE");
                $statement->execute(['id'=>$id]);$product=$statement->fetch();
                if(!$product||$product['status']!=='active')throw new RuntimeException('One of the products in your bag is no longer available. Please review your bag.');
                $variant=null;
                $variantCount=$pdo->prepare('SELECT COUNT(*) FROM product_variants WHERE product_id=:id AND is_active=1');$variantCount->execute(['id'=>$id]);
                if($variantId){$vs=$pdo->prepare('SELECT id,sku,option_values,price_adjustment,stock_quantity FROM product_variants WHERE id=:variant AND product_id=:product AND is_active=1 FOR UPDATE');$vs->execute(['variant'=>$variantId,'product'=>$id]);$variant=$vs->fetch();if(!$variant)throw new RuntimeException('A selected option is no longer available. Please review your bag.');}
                elseif((int)$variantCount->fetchColumn()>0)throw new RuntimeException('Please select an option for ' . $product['name'] . '.');
                $stock=$variant?(int)$variant['stock_quantity']:(int)$product['stock_quantity'];
                if((int)$product['track_inventory']===1&&$stock<$quantity)throw new RuntimeException('The available stock for ' . $product['name'] . ' has changed. Please update your bag.');
                $quantity=min($quantity,99);$options=$variant?(json_decode((string)$variant['option_values'],true)?:[]):[];
                $unitCents=(int)round(((float)$product['price']+(float)($variant['price_adjustment']??0))*100);
                $product['variant_id']=$variantId?:null;$product['selected_options']=$options;
                $product['variant_label']=$options?implode(' · ',array_map(fn($k,$v)=>$k.': '.$v,array_keys($options),array_values($options))):'';
                if($variant)$product['sku']=$variant['sku'];
                $image=$pdo->prepare('SELECT image_path FROM product_images WHERE product_id=:id ORDER BY is_primary DESC,sort_order,id LIMIT 1');$image->execute(['id'=>$id]);$product['image_path']=$image->fetchColumn()?:null;
                $product['quantity']=$quantity;$product['unit_cents']=$unitCents;$product['line_cents']=$unitCents*$quantity;
                $lockedItems[]=$product;$subtotalCents+=$product['line_cents'];
            }

            if (!$lockedItems) {
                throw new RuntimeException('Your bag has no available products. Please return to your bag.');
            }

            $shippingAddress = [
                'recipient_name' => trim($values['first_name'] . ' ' . $values['last_name']),
                'phone' => $values['phone'],
                'address_line_1' => $values['address_line_1'],
                'address_line_2' => $values['address_line_2'],
                'city' => $values['city'],
                'region' => $values['region'],
                'country_code' => 'GH',
                'country' => 'Ghana',
            ];
            $customerName = $shippingAddress['recipient_name'];
            $orderNumber = 'ORD-' . gmdate('ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
            $guestTrackingToken = $customer ? null : bin2hex(random_bytes(32));
            $trackingTokenHash = $guestTrackingToken ? hash('sha256', $guestTrackingToken) : null;
            $subtotal = number_format($subtotalCents / 100, 2, '.', '');
            $couponCode=(string)($_SESSION['checkout_coupon']??'');$couponResult=null;$discountCents=0;
            if($couponCode!==''){$couponResult=checkout_coupon($pdo,$couponCode,$subtotalCents,$customer?(int)$customer['id']:null,$email,true);if(!$couponResult['valid'])throw new RuntimeException($couponResult['message'].' Remove the code or apply another one.');$discountCents=(int)$couponResult['discount_cents'];}
            $discountAmount=number_format($discountCents/100,2,'.','');$grandTotal=number_format(($subtotalCents-$discountCents)/100,2,'.','');

            $insertOrder = $pdo->prepare(
                "INSERT INTO orders
                    (order_number, user_id, customer_email, customer_name, customer_phone,
                     shipping_address, subtotal, discount_total, shipping_total, grand_total,
                     currency, status, tracking_access_token_hash, customer_note)
                 VALUES
                    (:order_number, :user_id, :customer_email, :customer_name, :customer_phone,
                     :shipping_address, :subtotal, :discount_total, 0.00, :grand_total,
                     'GHS', 'pending', :tracking_access_token_hash, :customer_note)"
            );
            $insertOrder->execute([
                'order_number' => $orderNumber,
                'user_id' => $customer ? (int) $customer['id'] : null,
                'customer_email' => $email,
                'customer_name' => $customerName,
                'customer_phone' => $values['phone'],
                'shipping_address' => json_encode($shippingAddress, JSON_THROW_ON_ERROR),
                'subtotal' => $subtotal,
                'discount_total' => $discountAmount,
                'grand_total' => $grandTotal,
                'tracking_access_token_hash' => $trackingTokenHash,
                'customer_note' => $values['customer_note'] !== '' ? $values['customer_note'] : null,
            ]);
            $orderId = (int) $pdo->lastInsertId();

            $insertItem = $pdo->prepare(
                'INSERT INTO order_items
                    (order_id, product_id, variant_id, product_name, sku, selected_options, unit_price, quantity, line_total, inventory_deducted)
                 VALUES (:order_id, :product_id, :variant_id, :product_name, :sku, :selected_options, :unit_price, :quantity, :line_total, :inventory_deducted)'
            );
            $reduceStock = $pdo->prepare(
                'UPDATE products SET stock_quantity = stock_quantity - :quantity WHERE id = :id'
            );

            foreach ($lockedItems as $item) {
                $insertItem->execute([
                    'order_id' => $orderId,
                    'product_id' => (int) $item['id'],
                    'variant_id' => $item['variant_id'],
                    'product_name' => $item['name'],
                    'sku' => $item['sku'],
                    'selected_options' => $item['selected_options'] ? json_encode($item['selected_options'], JSON_THROW_ON_ERROR) : null,
                    'unit_price' => number_format($item['unit_cents'] / 100, 2, '.', ''),
                    'quantity' => $item['quantity'],
                    'line_total' => number_format($item['line_cents'] / 100, 2, '.', ''),
                    'inventory_deducted' => (int) $item['track_inventory'] === 1 ? 1 : 0,
                ]);
                if ((int) $item['track_inventory'] === 1) {
                    if ($item['variant_id']) {
                        $variantReduce=$pdo->prepare('UPDATE product_variants SET stock_quantity=stock_quantity-:quantity WHERE id=:id AND stock_quantity>=:quantity_check');
                        $variantReduce->execute(['quantity'=>$item['quantity'],'id'=>$item['variant_id'],'quantity_check'=>$item['quantity']]);
                        if($variantReduce->rowCount()!==1)throw new RuntimeException('The selected option just sold out. Please update your bag.');
                        $remaining=$pdo->prepare('SELECT stock_quantity FROM product_variants WHERE id=:id');$remaining->execute(['id'=>$item['variant_id']]);$left=(int)$remaining->fetchColumn();
                        if($left<=5)$lowStockAlerts[]=['title'=>'Variant running low','message'=>$item['name'].' · '.$item['variant_label'].' has '.$left.' left.'];
                    } else {
                        $reduceStock->execute(['quantity'=>$item['quantity'],'id'=>(int)$item['id']]);
                        $remaining=$pdo->prepare('SELECT stock_quantity FROM products WHERE id=:id');$remaining->execute(['id'=>$item['id']]);$left=(int)$remaining->fetchColumn();
                        if($left<=5)$lowStockAlerts[]=['title'=>'Product running low','message'=>$item['name'].' has '.$left.' left in stock.'];
                    }
                }
            }

            $payment = $pdo->prepare(
                "INSERT INTO payments (order_id, provider, amount, currency, status)
                 VALUES (:order_id, 'cash_on_delivery', :amount, 'GHS', 'pending')"
            );
            $payment->execute(['order_id' => $orderId, 'amount' => $grandTotal]);
            if($couponResult!==null){
                $couponId=(int)$couponResult['coupon']['id'];
                $consume=$pdo->prepare('UPDATE coupons SET usage_count=usage_count+1 WHERE id=:id AND (usage_limit IS NULL OR usage_count<usage_limit)');$consume->execute(['id'=>$couponId]);
                if($consume->rowCount()!==1)throw new RuntimeException('This promotional code has just reached its usage limit. Please try again without it.');
                $redeem=$pdo->prepare('INSERT INTO coupon_redemptions (coupon_id,order_id,user_id,guest_email,discount_amount) VALUES (:coupon,:order_id,:user_id,:email,:discount)');
                $redeem->execute(['coupon'=>$couponId,'order_id'=>$orderId,'user_id'=>$customer?(int)$customer['id']:null,'email'=>$customer?null:$email,'discount'=>$discountAmount]);
            }

            $pdo->commit();

            // Email runs only after the order transaction commits. A mail transport
            // failure must never undo a successfully placed order.
            $trackingUrl = $guestTrackingToken !== null
                ? $base . '/order-tracking.php?order=' . rawurlencode($orderNumber) . '&token=' . rawurlencode($guestTrackingToken)
                : null;
            $notificationOrder = [
                'order_number' => $orderNumber,
                'customer_name' => $customerName,
                'customer_email' => $email,
                'grand_total' => $grandTotal,
                'discount_total' => $discountAmount,
            ];
            (new EmailNotificationQueue($pdo, $config))->queueOrderPlaced($orderId, $notificationOrder, $lockedItems, $trackingUrl);
            try {
                $inApp = new InAppNotification($pdo);
                foreach ($lowStockAlerts as $alert) {
                    $inApp->admin('low_stock', $alert['title'], $alert['message'], $base . '/admin/inventory.php', $orderId);
                }
                $inApp->admin('new_order', 'New order received', $orderNumber . ' · GH₵ ' . $subtotal, $base . '/admin/order-view.php?order=' . rawurlencode($orderNumber), $orderId);
                if ($customer) {
                    $inApp->customer((int) $customer['id'], 'order_placed', 'Your order is received', 'We have received ' . $orderNumber . ' and will keep you updated.', $base . '/order-tracking.php?order=' . rawurlencode($orderNumber), $orderId);
                }
            } catch (Throwable $notificationError) {
                error_log('In-app order notification failed: ' . $notificationError->getMessage());
            }

            $_SESSION['recent_order_number'] = $orderNumber;
            if ($guestTrackingToken !== null) {
                $_SESSION['recent_guest_tracking_token'] = $guestTrackingToken;
            } else {
                unset($_SESSION['recent_guest_tracking_token']);
            }
            $_SESSION['cart'] = [];
            unset($_SESSION['checkout_coupon']);
            header('Location: order-confirmation.php');
            exit;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($exception instanceof RuntimeException) {
                $error = $exception->getMessage();
            } else {
                error_log('Checkout failed: ' . $exception->getMessage());
                $error = 'We could not place your order just now. Your bag has been kept. Please try again.';
            }
        }
    }
}

[$items, $subtotalCents] = checkout_cart_items($pdo, $_SESSION['cart']);
if (!$items) {
    header('Location: cart.php');
    exit;
}
$subtotal = number_format($subtotalCents / 100, 2);
$appliedCoupon=null;$discountCents=0;
if(!empty($_SESSION['checkout_coupon'])){$appliedCoupon=checkout_coupon($pdo,(string)$_SESSION['checkout_coupon'],$subtotalCents,$customer?(int)$customer['id']:null,(string)($customer['email']??''));if(!$appliedCoupon['valid']){unset($_SESSION['checkout_coupon']);$couponNotice=$appliedCoupon['message'];$appliedCoupon=null;}else $discountCents=(int)$appliedCoupon['discount_cents'];}
$discountDisplay=number_format($discountCents/100,2);$totalDisplay=number_format(($subtotalCents-$discountCents)/100,2);
?>
<!doctype html>
<html lang="en">
<head>
    <link rel="icon" type="image/svg+xml" href="<?= htmlspecialchars(rtrim((string) ($config['app']['base_url'] ?? ''), '/'), ENT_QUOTES, 'UTF-8') ?>/favicon.svg?v=20261216-premium">

    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="theme-color" content="#eeefed">
    <title>Checkout — <?= checkout_e((string) $config['app']['name']) ?></title>
    <link rel="stylesheet" href="<?= checkout_e($base) ?>/assets/css/app.css?v=20261216-premium">
    <link rel="stylesheet" href="<?= checkout_e($base) ?>/assets/css/shop.css?v=20261216-premium">
</head>
<body>
<header class="site-header">
    <a class="brand" href="index.php"><?= checkout_e((string) $config['app']['name']) ?></a>
    <nav aria-label="Main navigation" class="main-nav" id="main-nav"><a href="category.php?slug=beauty-cosmetics">Beauty</a><a href="category.php?slug=fashion-clothing">Fashion</a><a href="login.php">Account</a></nav>
    <a class="header-action" href="cart.php">Back to bag</a>
<button class="menu-toggle" type="button" aria-label="Open navigation menu" aria-controls="main-nav" aria-expanded="false"><span></span><span></span><span></span></button></header>
<main class="checkout-page">
    <div class="checkout-heading"><p class="eyebrow">ALMOST YOURS</p><h1>Checkout<span>.</span></h1><p>Tell us where to bring your order.</p></div>
    <?php if ($error !== ''): ?><div class="auth-alert checkout-alert" role="alert"><?= checkout_e($error) ?></div><?php endif; ?>
    <div class="checkout-layout">
        <form method="post" action="checkout.php" class="checkout-form">
            <input type="hidden" name="_csrf" value="<?= checkout_e(Security::csrfToken()) ?>">
            <section class="checkout-panel">
                <p class="eyebrow">01 / CONTACT</p><h2>Your details</h2>
                <div class="checkout-fields-two">
                    <label>First name<input name="first_name" autocomplete="given-name" maxlength="100" value="<?= checkout_e($values['first_name']) ?>" required></label>
                    <label>Last name<input name="last_name" autocomplete="family-name" maxlength="100" value="<?= checkout_e($values['last_name']) ?>" required></label>
                </div>
                <label>Email address<input type="email" name="email" autocomplete="email" maxlength="190" value="<?= checkout_e($values['email']) ?>" required></label>
                <label>Phone number<input type="tel" name="phone" autocomplete="tel" maxlength="30" value="<?= checkout_e($values['phone']) ?>" required></label>
            </section>
            <section class="checkout-panel">
                <p class="eyebrow">02 / DELIVERY</p><h2>Where should we deliver?</h2>
                <?php if ($savedAddresses): ?>
                    <label class="checkout-saved-address-label">Use a saved address
                        <select id="saved-address-choice">
                            <option value="">Enter a different address</option>
                            <?php foreach ($savedAddresses as $savedAddress): ?>
                                <option value="<?= (int) $savedAddress['id'] ?>" data-address="<?= checkout_e(json_encode($savedAddress, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)) ?>" <?= (int) $savedAddress['id'] === $selectedAddressId ? 'selected' : '' ?>><?= checkout_e(($savedAddress['label'] ?: 'Saved address') . ' — ' . $savedAddress['address_line_1'] . ', ' . $savedAddress['city']) ?><?= !empty($savedAddress['is_default']) ? ' (Default)' : '' ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <p class="checkout-saved-address-hint">Choosing an address fills in the details below. You can edit them for this order without changing your saved address.</p>
                <?php elseif ($customer): ?>
                    <p class="checkout-saved-address-hint">You have no saved Ghana delivery addresses yet. <a href="profile.php#addresses">Add one to your address book</a>.</p>
                <?php endif; ?>
                <label>Address line 1<input name="address_line_1" autocomplete="address-line1" maxlength="190" value="<?= checkout_e($values['address_line_1']) ?>" placeholder="House number, street or area" required></label>
                <label>Address line 2 <span class="auth-optional">OPTIONAL</span><input name="address_line_2" autocomplete="address-line2" maxlength="190" value="<?= checkout_e($values['address_line_2']) ?>" placeholder="Apartment, landmark or directions"></label>
                <div class="checkout-fields-two">
                    <label>City / town<input name="city" autocomplete="address-level2" maxlength="100" value="<?= checkout_e($values['city']) ?>" required></label>
                    <label>Region<input name="region" autocomplete="address-level1" maxlength="100" value="<?= checkout_e($values['region']) ?>" placeholder="e.g. Greater Accra" required></label>
                </div>
                <label>Country<input value="Ghana" readonly aria-readonly="true"></label>
                <label>Order note <span class="auth-optional">OPTIONAL</span><textarea name="customer_note" rows="3" maxlength="1000" placeholder="Anything we should know about delivery?"><?= checkout_e($values['customer_note']) ?></textarea></label>
            </section>
            <section class="checkout-panel checkout-coupon-panel">
                <p class="eyebrow">PROMOTIONAL CODE</p><h2>Have a code?</h2>
                <?php if($couponNotice!==''): ?><p class="coupon-feedback"><?= checkout_e($couponNotice) ?></p><?php endif; ?>
                <?php if($appliedCoupon): ?><div class="coupon-applied"><span><strong><?= checkout_e($appliedCoupon['coupon']['code']) ?></strong> · GH₵ <?= checkout_e($discountDisplay) ?> off</span><button type="submit" name="checkout_action" value="remove_coupon" class="coupon-remove">Remove</button></div>
                <?php else: ?><div class="coupon-entry"><input type="text" name="coupon_code" maxlength="60" placeholder="Enter promotional code" autocomplete="off"><button type="submit" name="checkout_action" value="apply_coupon" class="admin-button">Apply code</button></div><?php endif; ?>
            </section>
            <section class="checkout-panel payment-panel">
                <p class="eyebrow">03 / PAYMENT</p><h2>Payment on delivery</h2>
                <div class="payment-choice"><span class="payment-radio"></span><div><strong>Cash on delivery</strong><p>Payment is due when your order is delivered. We’ll confirm delivery arrangements with you.</p></div><span class="payment-tag">PENDING</span></div>
            </section>
            <button class="primary-action checkout-place-order" type="submit">Place your order <span>↗</span></button>
            <p class="checkout-terms">By placing your order, you confirm that your contact and delivery details are correct.</p>
        </form>
        <aside class="checkout-summary">
            <p class="eyebrow">YOUR ORDER</p><h2>In your bag</h2>
            <?php foreach ($items as $item): ?>
                <div class="checkout-summary-item"><span class="checkout-quantity"><?= (int) $item['quantity'] ?></span><span><?= checkout_e($item['name']) ?><?php if (!empty($item['variant_label'])): ?><small class="checkout-variant-label"><?= checkout_e($item['variant_label']) ?></small><?php endif; ?></span><strong>GH₵ <?= number_format($item['line_cents'] / 100, 2) ?></strong></div>
            <?php endforeach; ?>
            <div class="summary-line"><span>Subtotal</span><strong>GH₵ <?= checkout_e($subtotal) ?></strong></div>
            <?php if($discountCents>0): ?><div class="summary-line coupon-discount-line"><span>Discount</span><strong>− GH₵ <?= checkout_e($discountDisplay) ?></strong></div><?php endif; ?>
            <div class="summary-line"><span>Delivery</span><span>To be confirmed</span></div>
            <div class="summary-total"><span>Order total</span><strong>GH₵ <?= checkout_e($totalDisplay) ?></strong></div>
            <p class="summary-note">No delivery fee has been added yet. We’ll contact you to confirm the delivery arrangements and any applicable fee before dispatch.</p>
            <a class="continue-link" href="cart.php">← Return to your bag</a>
        </aside>
    </div>
</main>
<footer><span><?= checkout_e((string) $config['app']['name']) ?></span><span>Beauty · Fashion · More to come</span></footer>
<script>
(() => {
    const selector = document.getElementById('saved-address-choice');
    if (!selector) return;
    const fields = {phone:'phone', address_line_1:'address_line_1', address_line_2:'address_line_2', city:'city', region:'region'};
    const setValue = (name, value) => {
        const input = document.querySelector('[name="' + name + '"]');
        if (input) input.value = value || '';
    };
    selector.addEventListener('change', () => {
        const option = selector.selectedOptions[0];
        if (!option || !option.dataset.address) {
            ['address_line_1','address_line_2','city','region'].forEach(name => setValue(name, ''));
            return;
        }
        let address;
        try { address = JSON.parse(option.dataset.address); } catch (_) { return; }
        const nameParts = String(address.recipient_name || '').trim().split(/\s+/, 2);
        setValue('first_name', nameParts[0] || '');
        setValue('last_name', nameParts[1] || '');
        Object.entries(fields).forEach(([key, name]) => setValue(name, address[key]));
    });
})();
</script>
<script src="assets/js/app.js" defer></script></body>
</html>
