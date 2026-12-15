<?php
declare(strict_types=1);
$services=require dirname(__DIR__).'/app/bootstrap.php';$pdo=($services['database'])();$config=$services['config'];$base=rtrim((string)$config['app']['base_url'],'/');
\\App\\Core\\Security::startSession();
if(empty($_SESSION['cart_csrf']))$_SESSION['cart_csrf']=bin2hex(random_bytes(32));
if(!isset($_SESSION['cart'])||!is_array($_SESSION['cart']))$_SESSION['cart']=[];
foreach($_SESSION['cart'] as $oldKey=>$oldQty){if(ctype_digit((string)$oldKey)){$_SESSION['cart'][$oldKey.':0']=$oldQty;unset($_SESSION['cart'][$oldKey]);}}
function ce(string $v):string{return htmlspecialchars($v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function cr():never{header('Location: cart.php');exit;}
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!hash_equals((string)$_SESSION['cart_csrf'],(string)($_POST['_csrf']??''))){http_response_code(419);exit('Session expired. Refresh and try again.');}
 $action=(string)($_POST['action']??'');$id=filter_input(INPUT_POST,'product_id',FILTER_VALIDATE_INT);$variantId=max(0,(int)($_POST['variant_id']??0));$qty=filter_input(INPUT_POST,'quantity',FILTER_VALIDATE_INT);$key=$id?($id.':'.$variantId):'';
 if($id&&$action==='add'&&$qty&&$qty>0){
  $s=$pdo->prepare("SELECT id,stock_quantity,track_inventory FROM products WHERE id=:id AND status='active'");$s->execute(['id'=>$id]);$p=$s->fetch();
  if($p){
   $activeCount=$pdo->prepare('SELECT COUNT(*) FROM product_variants WHERE product_id=:id AND is_active=1');$activeCount->execute(['id'=>$id]);$hasVariants=(int)$activeCount->fetchColumn()>0;
   $stock=(int)$p['stock_quantity'];$validVariant=true;
   if($variantId>0){$v=$pdo->prepare('SELECT stock_quantity FROM product_variants WHERE id=:variant AND product_id=:product AND is_active=1');$v->execute(['variant'=>$variantId,'product'=>$id]);$variant=$v->fetch();if(!$variant)$validVariant=false;else $stock=(int)$variant['stock_quantity'];}
   elseif($hasVariants)$validVariant=false;
   if(!$validVariant)$_SESSION['cart_notice']='Please choose an available product option.';
   else{$n=(int)($_SESSION['cart'][$key]??0)+$qty;if((int)$p['track_inventory']===1)$n=min($n,$stock);if($n>0){$_SESSION['cart'][$key]=$n;$_SESSION['cart_notice']='Added to your bag.';}else $_SESSION['cart_notice']='This option is out of stock.';}
  }else $_SESSION['cart_notice']='That product is no longer available.';
 }elseif($id&&in_array($action,['update','remove'],true)){
  if($action==='remove')unset($_SESSION['cart'][$key]);
  elseif(!$qty||$qty<1)unset($_SESSION['cart'][$key]);
  else{$s=$pdo->prepare("SELECT p.stock_quantity,p.track_inventory,p.status,v.stock_quantity variant_stock FROM products p LEFT JOIN product_variants v ON v.id=:variant AND v.product_id=p.id AND v.is_active=1 WHERE p.id=:id");$s->execute(['variant'=>$variantId?:null,'id'=>$id]);$p=$s->fetch();if(!$p||$p['status']!=='active')unset($_SESSION['cart'][$key]);else{$stock=$variantId?(int)$p['variant_stock']:(int)$p['stock_quantity'];$n=(int)$p['track_inventory']===1?min($qty,$stock):min($qty,99);if($n<1)unset($_SESSION['cart'][$key]);else $_SESSION['cart'][$key]=$n;}}
  $_SESSION['cart_notice']=$action==='remove'?'Item removed from your bag.':'Your bag has been updated.';
 }cr();
}
$notice=(string)($_SESSION['cart_notice']??'');unset($_SESSION['cart_notice']);$items=[];$subtotal=0.0;$validCart=[];
foreach($_SESSION['cart'] as $key=>$rawQty){
 if(!preg_match('/^(\\d+):(\\d+)$/',(string)$key,$match))continue;$id=(int)$match[1];$variantId=(int)$match[2];$qty=max(0,(int)$rawQty);if(!$qty)continue;
 $s=$pdo->prepare("SELECT p.id,p.name,p.slug,p.price,p.stock_quantity,p.track_inventory,p.status,i.image_path,i.alt_text,v.id variant_id,v.sku variant_sku,v.option_values,v.price_adjustment,v.stock_quantity variant_stock FROM products p LEFT JOIN product_images i ON i.product_id=p.id AND i.is_primary=1 LEFT JOIN product_variants v ON v.id=:variant AND v.product_id=p.id AND v.is_active=1 WHERE p.id=:id AND p.status='active' LIMIT 1");
 $s->execute(['variant'=>$variantId?:null,'id'=>$id]);$p=$s->fetch();if(!$p)continue;
 if($variantId && empty($p['variant_id']))continue;
 $active=$pdo->prepare('SELECT COUNT(*) FROM product_variants WHERE product_id=:id AND is_active=1');$active->execute(['id'=>$id]);if(!$variantId&&(int)$active->fetchColumn()>0)continue;
 $stock=$variantId?(int)$p['variant_stock']:(int)$p['stock_quantity'];if((int)$p['track_inventory']===1)$qty=min($qty,$stock);if($qty<1)continue;
 $p['variant_id']=$variantId?:null;$p['options']=$variantId?(json_decode((string)$p['option_values'],true)?:[]):[];$p['unit_price']=(float)$p['price']+(float)($p['price_adjustment']??0);$p['quantity']=$qty;$p['line_total']=$p['unit_price']*$qty;$p['cart_key']=$key;$p['stock_limit']=(int)$p['track_inventory']===1?$stock:99;$subtotal+=$p['line_total'];$items[]=$p;$validCart[$key]=$qty;
}
$_SESSION['cart']=$validCart;$count=array_sum($_SESSION['cart']);
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#eeefed"><title>Your bag — <?=ce($config['app']['name'])?></title><link rel="stylesheet" href="<?=ce($base)?>/assets/css/app.css"><link rel="stylesheet" href="<?=ce($base)?>/assets/css/shop.css"></head><body><header class="site-header"><a class="brand" href="index.php"><?=ce($config['app']['name'])?></a><nav aria-label="Main navigation"><a href="category.php?slug=beauty-cosmetics">Beauty</a><a href="category.php?slug=fashion-clothing">Fashion</a><a href="index.php#story">Our story</a><a href="login.php">Account</a></nav><a class="header-action" href="index.php#departments">Continue shopping</a></header>
<main class="cart-page"><div class="cart-heading"><p class="eyebrow">YOUR SELECTION</p><h1>Your bag<span>.</span></h1><p><?=$count?> <?=$count===1?'item':'items'?> in your bag</p></div><?php if($notice):?><div class="cart-notice" role="status"><?=ce($notice)?></div><?php endif;?>
<?php if(!$items):?><section class="empty-cart"><span>✳</span><h2>Your bag is taking a little break.</h2><p>When something catches your eye, add it here and it will be waiting for you.</p><a class="primary-action" href="index.php#departments">Explore collections <span>↗</span></a></section>
<?php else:?><div class="cart-layout"><section class="cart-items"><?php foreach($items as $p):?><article class="cart-item"><a class="cart-item-image" href="product.php?slug=<?=ce($p['slug'])?>"><?php if($p['image_path']):?><img src="<?=ce($base.'/'.ltrim($p['image_path'],'/'))?>" alt="<?=ce($p['alt_text']?:$p['name'])?>"><?php else:?><span>Image<br>coming soon</span><?php endif;?></a><div class="cart-item-info"><p class="eyebrow">SELECTED FOR YOU</p><h2><a href="product.php?slug=<?=ce($p['slug'])?>"><?=ce($p['name'])?></a></h2><?php if($p['options']):?><p class="cart-unit-price"><?=ce(implode(' · ',array_map(fn($k,$v)=>$k.': '.$v,array_keys($p['options']),array_values($p['options']))) )?></p><?php endif;?><p class="cart-unit-price">GH₵ <?=number_format($p['unit_price'],2)?> each</p><div class="cart-item-controls"><form method="post" class="quantity-update"><input type="hidden" name="_csrf" value="<?=ce($_SESSION['cart_csrf'])?>"><input type="hidden" name="action" value="update"><input type="hidden" name="product_id" value="<?=(int)$p['id']?>"><input type="hidden" name="variant_id" value="<?=(int)($p['variant_id']??0)?>"><label class="visually-hidden" for="qty-<?=ce($p['cart_key'])?>">Quantity</label><input id="qty-<?=ce($p['cart_key'])?>" type="number" name="quantity" min="0" max="<?=$p['stock_limit']?>" value="<?=(int)$p['quantity']?>"><button type="submit">Update</button></form><form method="post"><input type="hidden" name="_csrf" value="<?=ce($_SESSION['cart_csrf'])?>"><input type="hidden" name="action" value="remove"><input type="hidden" name="product_id" value="<?=(int)$p['id']?>"><input type="hidden" name="variant_id" value="<?=(int)($p['variant_id']??0)?>"><button class="remove-item" type="submit">Remove</button></form></div></div><strong class="cart-line-total">GH₵ <?=number_format($p['line_total'],2)?></strong></article><?php endforeach;?></section>
<aside class="cart-summary"><p class="eyebrow">ORDER SUMMARY</p><h2>A good choice.</h2><div class="summary-line"><span>Subtotal</span><strong>GH₵ <?=number_format($subtotal,2)?></strong></div><div class="summary-line"><span>Delivery</span><span>Calculated at checkout</span></div><div class="summary-total"><span>Estimated total</span><strong>GH₵ <?=number_format($subtotal,2)?></strong></div><p class="summary-note">Delivery fees and final order details will be confirmed at checkout.</p><a class="primary-action checkout-placeholder" href="checkout.php">Continue to checkout <span>↗</span></a><a class="continue-link" href="index.php#departments">Continue shopping</a></aside></div><?php endif;?></main><footer><span><?=ce($config['app']['name'])?></span><span>Beauty · Fashion · More to come</span></footer><script src="assets/js/app.js" defer></script></body></html>