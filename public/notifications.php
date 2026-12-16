<?php
declare(strict_types=1);
$services=require dirname(__DIR__).'/app/bootstrap.php';$pdo=($services['database'])();$config=$services['config'];
use App\\Core\\Security;
Security::startSession();
$user=$_SESSION['customer_user']??null;
if(!is_array($user)||empty($user['id'])){header('Location: login.php');exit;}
$uid=(int)$user['id'];
if($_SERVER['REQUEST_METHOD']==='POST'){
 Security::requireCsrf();
 $id=filter_input(INPUT_POST,'notification_id',FILTER_VALIDATE_INT);
 if($id){$s=$pdo->prepare("UPDATE in_app_notifications SET read_at=COALESCE(read_at,CURRENT_TIMESTAMP) WHERE id=:id AND audience='customer' AND user_id=:uid");$s->execute(['id'=>$id,'uid'=>$uid]);}
 elseif(($_POST['action']??'')==='read_all'){$s=$pdo->prepare("UPDATE in_app_notifications SET read_at=CURRENT_TIMESTAMP WHERE audience='customer' AND user_id=:uid AND read_at IS NULL");$s->execute(['uid'=>$uid]);}
 header('Location: notifications.php');exit;
}
$s=$pdo->prepare("SELECT id,notification_type,title,message,target_url,read_at,created_at FROM in_app_notifications WHERE audience='customer' AND user_id=:uid ORDER BY created_at DESC LIMIT 100");$s->execute(['uid'=>$uid]);$items=$s->fetchAll();
$unread=(int)array_reduce($items,fn($n,$x)=>$n+($x['read_at']===null?1:0),0);
function note_e(string $v):string{return htmlspecialchars($v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
$base=rtrim((string)$config['app']['base_url'],'/');
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Notifications — <?=note_e($config['app']['name'])?></title><link rel="stylesheet" href="<?=$base?>/assets/css/app.css"><link rel="stylesheet" href="<?=$base?>/assets/css/shop.css"></head><body>
<header class="site-header"><a class="brand" href="index.php"><?=note_e($config['app']['name'])?></a><nav><a href="account.php">My account</a><a href="cart.php">Your bag</a></nav><a class="header-action" href="account.php">Back to account</a></header>
<main class="notifications-page"><div class="notifications-heading"><p class="eyebrow">YOUR UPDATES</p><h1>Notifications<span>.</span></h1><p><?=$unread?> unread notification<?=$unread===1?'':'s'?></p><?php if($unread):?><form method="post"><input type="hidden" name="_csrf" value="<?=note_e(Security::csrfToken())?>"><input type="hidden" name="action" value="read_all"><button class="notification-read-all">Mark all as read</button></form><?php endif;?></div>
<section class="notification-list"><?php if(!$items):?><div class="notification-empty"><h2>All quiet for now.</h2><p>Important updates about your orders will appear here.</p></div><?php else:foreach($items as $item):?><article class="notification-item <?=$item['read_at']===null?'is-unread':''?>"><div class="notification-icon">✳</div><div class="notification-copy"><h2><?=note_e($item['title'])?></h2><p><?=note_e($item['message'])?></p><time><?=note_e(date('d M Y · H:i',strtotime($item['created_at'])))?></time><?php if($item['target_url']):?><a href="<?=note_e($item['target_url'])?>">View details ↗</a><?php endif;?></div><?php if($item['read_at']===null):?><form method="post"><input type="hidden" name="_csrf" value="<?=note_e(Security::csrfToken())?>"><input type="hidden" name="notification_id" value="<?=(int)$item['id']?>"><button class="notification-read" type="submit">Mark read</button></form><?php endif;?></article><?php endforeach;endif;?></section></main><footer><span><?=note_e($config['app']['name'])?></span><span>Thoughtfully selected. Made for everyday.</span></footer><script src="assets/js/app.js" defer></script></body></html>