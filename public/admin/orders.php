<?php
declare(strict_types=1);
require __DIR__ . '/_init.php';
use App\Core\Security;

$user=Security::requireAdmin();
$statuses=['pending','confirmed','processing','shipped','delivered','cancelled','refunded'];
$status=strtolower(trim((string)($_GET['status']??'')));
$search=trim((string)($_GET['q']??''));
$dateFrom=trim((string)($_GET['from']??''));
$dateTo=trim((string)($_GET['to']??''));
if(!in_array($status,$statuses,true))$status='';
if(strlen($search)>100)$search=substr($search,0,100);
$validDate=static function(string $date):bool { if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date))return false; $parsed=DateTimeImmutable::createFromFormat('!Y-m-d',$date); $errors=DateTimeImmutable::getLastErrors(); return $parsed!==false && ($errors===false || ($errors['warning_count']===0 && $errors['error_count']===0)) && $parsed->format('Y-m-d')===$date; };
if($dateFrom!==''&&!$validDate($dateFrom))$dateFrom='';
if($dateTo!==''&&!$validDate($dateTo))$dateTo='';
$where=[];$params=[];
if($status!==''){$where[]='o.status=:status';$params['status']=$status;}
if($search!==''){$where[]='(o.order_number LIKE :search_number OR o.customer_name LIKE :search_name OR o.customer_email LIKE :search_email OR o.customer_phone LIKE :search_phone)';$term='%'.$search.'%';$params+=['search_number'=>$term,'search_name'=>$term,'search_email'=>$term,'search_phone'=>$term];}
if($dateFrom!==''){$where[]='o.placed_at>=:date_from';$params['date_from']=$dateFrom.' 00:00:00';}
if($dateTo!==''){$where[]='o.placed_at<:date_to';$params['date_to']=(new DateTimeImmutable($dateTo))->modify('+1 day')->format('Y-m-d 00:00:00');}
$whereSql=$where?' WHERE '.implode(' AND ',$where):'';
$baseSql=' FROM orders o'.$whereSql;
if(($_GET['export']??'')==='csv'){
 $export=$pdo->prepare('SELECT o.order_number,o.customer_name,o.customer_email,o.customer_phone,o.subtotal,o.discount_total,o.shipping_total,o.grand_total,o.currency,o.status,o.placed_at,o.delivery_provider,o.tracking_reference'.$baseSql.' ORDER BY o.placed_at DESC LIMIT 10000');
 $export->execute($params);
 header('Content-Type: text/csv; charset=utf-8');
 header('Content-Disposition: attachment; filename="store-orders-'.date('Y-m-d').'.csv"');
 header('Cache-Control: no-store, no-cache, must-revalidate');
 $out=fopen('php://output','w');
 fwrite($out,"\xEF\xBB\xBF");
 fputcsv($out,['Order number','Customer','Email','Phone','Subtotal','Discount','Delivery','Grand total','Currency','Status','Placed at','Delivery provider','Tracking reference']);
 while($row=$export->fetch(PDO::FETCH_ASSOC)){
  foreach($row as $key=>$value){if(is_string($value)&&preg_match('/^[\s]*[=+\-@]/',$value))$row[$key]="'".$value;}
  fputcsv($out,array_values($row));
 }
 fclose($out);exit;
}
$count=$pdo->prepare('SELECT COUNT(*)'.$baseSql);$count->execute($params);$total=(int)$count->fetchColumn();
$perPage=25;$pages=max(1,(int)ceil($total/$perPage));$page=max(1,min($pages,(int)($_GET['page']??1)));$offset=($page-1)*$perPage;
$list=$pdo->prepare('SELECT o.id,o.order_number,o.customer_name,o.customer_email,o.grand_total,o.currency,o.status,o.placed_at'.$baseSql.' ORDER BY o.placed_at DESC LIMIT '.$perPage.' OFFSET '.$offset);
$list->execute($params);$rows=$list->fetchAll(PDO::FETCH_ASSOC);
$queryParams=$_GET;unset($queryParams['page'],$queryParams['export']);
$exportUrl='orders.php?'.http_build_query($queryParams+['export'=>'csv']);
admin_header('Orders',$user);
?>
<section class="admin-panel orders-management">
 <div class="panel-heading"><div><p class="admin-eyebrow">CUSTOMER PURCHASES</p><h2>Order management</h2><p class="orders-result-count"><?= number_format($total) ?> matching order<?= $total===1?'':'s' ?></p></div><a class="admin-button secondary" href="<?= admin_e($exportUrl) ?>">Export CSV</a></div>
 <form method="get" class="orders-filter-form">
  <label>Search<input type="search" name="q" value="<?= admin_e($search) ?>" placeholder="Order number, customer, email or phone"></label>
  <label>Status<select name="status"><option value="">All statuses</option><?php foreach($statuses as $option): ?><option value="<?= admin_e($option) ?>" <?= $status===$option?'selected':'' ?>><?= admin_e(ucfirst($option)) ?></option><?php endforeach; ?></select></label>
  <label>From<input type="date" name="from" value="<?= admin_e($dateFrom) ?>"></label>
  <label>To<input type="date" name="to" value="<?= admin_e($dateTo) ?>"></label>
  <div class="orders-filter-actions"><button class="admin-button" type="submit">Apply filters</button><a href="orders.php">Clear</a></div>
 </form>
 <?php if(!$rows): ?><div class="empty-admin"><h3>No matching orders</h3><p>Try changing the search or filters.</p></div>
 <?php else: ?><div class="table-wrap"><table><thead><tr><th>Order</th><th>Customer</th><th>Total</th><th>Status</th><th>Placed</th><th></th></tr></thead><tbody>
 <?php foreach($rows as $order): ?><tr><td><a class="table-action" href="order-view.php?order=<?= urlencode($order['order_number']) ?>"><?= admin_e($order['order_number']) ?></a><small class="table-subtext"><?= admin_e($order['customer_email']) ?></small></td><td><?= admin_e($order['customer_name']) ?></td><td><?= admin_e($order['currency']) ?> <?= number_format((float)$order['grand_total'],2) ?></td><td><span class="status-pill status-<?= admin_e($order['status']) ?>"><?= admin_e(ucfirst($order['status'])) ?></span></td><td><?= admin_e(date('d M Y H:i',strtotime($order['placed_at']))) ?></td><td><a class="table-action" href="order-view.php?order=<?= urlencode($order['order_number']) ?>">View</a></td></tr><?php endforeach; ?>
 </tbody></table></div>
 <?php if($pages>1): ?><nav class="orders-pagination" aria-label="Order pages"><span>Page <?= $page ?> of <?= $pages ?></span><div><?php if($page>1): ?><a href="?<?= admin_e(http_build_query($queryParams+['page'=>$page-1])) ?>">Previous</a><?php endif; ?><?php if($page<$pages): ?><a href="?<?= admin_e(http_build_query($queryParams+['page'=>$page+1])) ?>">Next</a><?php endif; ?></div></nav><?php endif; ?>
 <?php endif; ?>
</section>
<?php admin_footer(); ?>
