<?php
declare(strict_types=1);
require __DIR__ . '/_init.php';
use App\Core\Security;
$user=Security::requireAdmin();$notice=(string)($_SESSION['admin_coupon_notice']??'');unset($_SESSION['admin_coupon_notice']);
if($_SERVER['REQUEST_METHOD']==='POST'){
 Security::requireCsrf();$action=(string)($_POST['action']??'');
 try{
  if($action==='toggle'){$q=$pdo->prepare('UPDATE coupons SET is_active=IF(is_active=1,0,1) WHERE id=:id');$q->execute(['id'=>(int)($_POST['id']??0)]);$_SESSION['admin_coupon_notice']='Promotion status updated.';}
  elseif($action==='save'){
   $id=(int)($_POST['id']??0);$code=strtoupper(trim((string)($_POST['code']??'')));$desc=trim((string)($_POST['description']??''));$type=(string)($_POST['discount_type']??'percentage');
   $value=filter_var($_POST['discount_value']??null,FILTER_VALIDATE_FLOAT);$min=filter_var($_POST['minimum_order_amount']??'0',FILTER_VALIDATE_FLOAT);$capRaw=trim((string)($_POST['max_discount_amount']??''));$cap=$capRaw===''?null:filter_var($capRaw,FILTER_VALIDATE_FLOAT);
   $start=trim((string)($_POST['starts_at']??''));$end=trim((string)($_POST['expires_at']??''));$usesRaw=trim((string)($_POST['usage_limit']??''));$uses=$usesRaw===''?null:filter_var($usesRaw,FILTER_VALIDATE_INT);$per=filter_var($_POST['per_customer_limit']??'1',FILTER_VALIDATE_INT);
   if(!preg_match('/^[A-Z0-9_-]{3,60}$/',$code))throw new DomainException('Use 3–60 letters, numbers, hyphens or underscores for the code.');
   if(mb_strlen($desc)>255||!in_array($type,['percentage','fixed'],true)||$value===false||$value<=0||($type==='percentage'&&$value>100)||$min===false||$min<0||($capRaw!==''&&($cap===false||$cap<=0))||($usesRaw!==''&&($uses===false||$uses<1))||$per===false||$per<0)throw new DomainException('Check the discount, minimum spend, usage limits and description.');
   $startDate=$start===''?null:date('Y-m-d H:i:s',strtotime($start));$endDate=$end===''?null:date('Y-m-d H:i:s',strtotime($end));
   if(($start!==''&&!strtotime($start))||($end!==''&&!strtotime($end))||($startDate&&$endDate&&$endDate<=$startDate))throw new DomainException('Check the promotion start and expiry dates.');
   $p=['code'=>$code,'description'=>$desc?:null,'type'=>$type,'value'=>$value,'minimum'=>$min,'cap'=>$cap,'starts'=>$startDate,'expires'=>$endDate,'usage'=>$uses,'per'=>$per,'active'=>isset($_POST['is_active'])?1:0];
   if($id){$p['id']=$id;$sql='UPDATE coupons SET code=:code,description=:description,discount_type=:type,discount_value=:value,minimum_order_amount=:minimum,max_discount_amount=:cap,starts_at=:starts,expires_at=:expires,usage_limit=:usage,per_customer_limit=:per,is_active=:active WHERE id=:id';}
   else{$p['creator']=(int)$user['id'];$sql='INSERT INTO coupons(code,description,discount_type,discount_value,minimum_order_amount,max_discount_amount,starts_at,expires_at,usage_limit,per_customer_limit,is_active,created_by) VALUES(:code,:description,:type,:value,:minimum,:cap,:starts,:expires,:usage,:per,:active,:creator)';}
   $pdo->prepare($sql)->execute($p);$_SESSION['admin_coupon_notice']='Promotional code saved.';
  }else throw new DomainException('Unknown promotion action.');
 }catch(PDOException $e){error_log('Promotion save failed: '.$e->getMessage());$_SESSION['admin_coupon_notice']=$e->getCode()==='23000'?'That code already exists.':'The promotion could not be saved.';}
 catch(DomainException $e){$_SESSION['admin_coupon_notice']=$e->getMessage();}
 header('Location: promotions.php');exit;
}
$editId=(int)($_GET['edit']??0);$editing=null;if($editId){$q=$pdo->prepare('SELECT * FROM coupons WHERE id=:id');$q->execute(['id'=>$editId]);$editing=$q->fetch(PDO::FETCH_ASSOC)?:null;}
$rows=$pdo->query('SELECT c.*,(SELECT COUNT(*) FROM coupon_redemptions r WHERE r.coupon_id=c.id) redemptions,(SELECT COALESCE(SUM(r.discount_amount),0) FROM coupon_redemptions r WHERE r.coupon_id=c.id) total_discount FROM coupons c ORDER BY c.created_at DESC')->fetchAll(PDO::FETCH_ASSOC);
admin_header('Promotional codes',$user);
?>
<section class="admin-panel"><div class="panel-heading"><div><p class="admin-eyebrow">SALES & MARKETING</p><h2><?= $editing?'Edit promotion':'Create a promotion' ?></h2></div></div>
<?php if($notice!==''): ?><div class="order-notice"><?= admin_e($notice) ?></div><?php endif; ?>
<form method="post" class="promotion-form"><input type="hidden" name="_csrf" value="<?= admin_e(Security::csrfToken()) ?>"><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($editing['id']??0) ?>">
<div class="promotion-fields">
<label>Code<input name="code" maxlength="60" required value="<?= admin_e($editing['code']??'') ?>" placeholder="WELCOME10"></label>
<label>Description<input name="description" maxlength="255" value="<?= admin_e($editing['description']??'') ?>"></label>
<label>Discount type<select name="discount_type"><option value="percentage" <?= ($editing['discount_type']??'percentage')==='percentage'?'selected':'' ?>>Percentage (%)</option><option value="fixed" <?= ($editing['discount_type']??'')==='fixed'?'selected':'' ?>>Fixed amount (GH₵)</option></select></label>
<label>Discount value<input type="number" name="discount_value" min=".01" step=".01" required value="<?= admin_e($editing['discount_value']??'') ?>"></label>
<label>Minimum order (GH₵)<input type="number" name="minimum_order_amount" min="0" step=".01" value="<?= admin_e($editing['minimum_order_amount']??'0') ?>"></label>
<label>Maximum discount (GH₵)<input type="number" name="max_discount_amount" min=".01" step=".01" value="<?= admin_e($editing['max_discount_amount']??'') ?>"></label>
<label>Starts at<input type="datetime-local" name="starts_at" value="<?= !empty($editing['starts_at'])?admin_e(date('Y-m-d\TH:i',strtotime($editing['starts_at']))):'' ?>"></label>
<label>Expires at<input type="datetime-local" name="expires_at" value="<?= !empty($editing['expires_at'])?admin_e(date('Y-m-d\TH:i',strtotime($editing['expires_at']))):'' ?>"></label>
<label>Total usage limit<input type="number" name="usage_limit" min="1" step="1" value="<?= admin_e($editing['usage_limit']??'') ?>" placeholder="Unlimited"></label>
<label>Uses per customer<input type="number" name="per_customer_limit" min="0" step="1" value="<?= admin_e($editing['per_customer_limit']??'1') ?>"><small>0 means unlimited.</small></label>
</div><label class="promotion-active"><input type="checkbox" name="is_active" value="1" <?= !isset($editing['is_active'])||(int)$editing['is_active']===1?'checked':'' ?>> Active</label>
<div class="form-actions"><button class="admin-button" type="submit">Save promotion</button><?php if($editing): ?><a class="admin-button secondary" href="promotions.php">Cancel</a><?php endif; ?></div></form></section>
<section class="admin-panel"><div class="panel-heading"><div><p class="admin-eyebrow">PROMOTION LIBRARY</p><h2>All codes</h2></div></div>
<?php if(!$rows): ?><div class="empty-admin"><h3>No promotions yet</h3><p>Create a code above to offer a discount.</p></div><?php else: ?><div class="table-wrap"><table><thead><tr><th>Code</th><th>Offer</th><th>Uses</th><th>Discount given</th><th>Validity</th><th>Status</th><th>Actions</th></tr></thead><tbody>
<?php foreach($rows as $r): ?><tr><td><strong><?= admin_e($r['code']) ?></strong><small class="table-subtext"><?= admin_e($r['description']??'') ?></small></td><td><?= $r['discount_type']==='percentage'?admin_e($r['discount_value']).'%':'GH₵ '.number_format((float)$r['discount_value'],2) ?><small class="table-subtext">Min GH₵ <?= number_format((float)$r['minimum_order_amount'],2) ?></small></td><td><?= (int)$r['usage_count'] ?><?= $r['usage_limit']!==null?' / '.(int)$r['usage_limit']:' / ∞' ?></td><td>GH₵ <?= number_format((float)$r['total_discount'],2) ?></td><td><?= !empty($r['starts_at'])?admin_e(date('d M Y H:i',strtotime($r['starts_at']))):'Immediately' ?><small class="table-subtext"><?= !empty($r['expires_at'])?'Until '.admin_e(date('d M Y H:i',strtotime($r['expires_at']))):'No expiry' ?></small></td><td><?= (int)$r['is_active']?'Active':'Inactive' ?></td><td><a href="promotions.php?edit=<?= (int)$r['id'] ?>">Edit</a><form method="post" class="inline-promotion-action"><input type="hidden" name="_csrf" value="<?= admin_e(Security::csrfToken()) ?>"><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="text-action"><?= (int)$r['is_active']?'Deactivate':'Activate' ?></button></form></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?></section>
<?php admin_footer(); ?>
