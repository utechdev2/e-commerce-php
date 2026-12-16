<?php
declare(strict_types=1);
require __DIR__ . '/_init.php';
use App\Core\Security;
$user = Security::requireAdmin();
$status = (string)($_GET['status'] ?? '');
$sql = 'SELECT po.*,s.name AS supplier_name,(SELECT COALESCE(SUM(line_total),0) FROM purchase_order_items i WHERE i.purchase_order_id=po.id) AS total,(SELECT COALESCE(SUM(quantity_ordered),0) FROM purchase_order_items i WHERE i.purchase_order_id=po.id) AS units_ordered,(SELECT COALESCE(SUM(quantity_received),0) FROM purchase_order_items i WHERE i.purchase_order_id=po.id) AS units_received FROM purchase_orders po JOIN suppliers s ON s.id=po.supplier_id';
$params=[];
if(in_array($status,['ordered','partially_received','received','cancelled'],true)){$sql.=' WHERE po.status=:status';$params['status']=$status;}
$sql.=' ORDER BY po.created_at DESC LIMIT 200';
$stmt=$pdo->prepare($sql);$stmt->execute($params);$orders=$stmt->fetchAll();
admin_header('Purchase orders',$user);
?>
<div class="toolbar-row"><form class="filter-form" method="get"><select name="status"><option value="">All statuses</option><?php foreach(['ordered'=>'Ordered','partially_received'=>'Partially received','received'=>'Received','cancelled'=>'Cancelled'] as $k=>$v): ?><option value="<?= $k ?>" <?= $status===$k?'selected':'' ?>><?= $v ?></option><?php endforeach; ?></select><button class="admin-button secondary">Filter</button></form><div><a class="admin-button secondary" href="<?= admin_e(admin_url('suppliers.php')) ?>">Manage suppliers</a> <a class="admin-button" href="<?= admin_e(admin_url('purchase-order-form.php')) ?>">＋ New purchase order</a></div></div>
<section class="admin-panel"><div class="panel-heading"><div><p class="admin-eyebrow">PROCUREMENT</p><h2><?= count($orders) ?> recent purchase orders</h2></div></div>
<?php if(!$orders): ?><div class="empty-admin"><h3>No purchase orders yet</h3><p>Create a purchase order to record stock requested from a supplier.</p></div><?php else: ?><div class="table-wrap"><table><thead><tr><th>PO number</th><th>Supplier</th><th>Ordered</th><th>Received</th><th>Value</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach($orders as $po): ?><tr><td><strong><?= admin_e($po['po_number']) ?></strong></td><td><?= admin_e($po['supplier_name']) ?></td><td><?= (int)$po['units_ordered'] ?> units</td><td><?= (int)$po['units_received'] ?> units</td><td>GH₵ <?= number_format((float)$po['total'],2) ?></td><td><span class="status-pill"><?= admin_e(ucwords(str_replace('_',' ',$po['status']))) ?></span></td><td><a class="table-action" href="<?= admin_e(admin_url('purchase-order-view.php?id='.(int)$po['id'])) ?>">Open</a></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?></section>
<?php admin_footer(); ?>
