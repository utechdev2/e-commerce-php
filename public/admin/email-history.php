<?php
declare(strict_types=1);
require __DIR__.'/_init.php';
use App\Core\EmailNotificationQueue;
use App\Core\Security;
$user=Security::requireAdmin();
$notice=$_SESSION['admin_email_notice']??null; unset($_SESSION['admin_email_notice']);
if($_SERVER['REQUEST_METHOD']==='POST'){
    Security::requireCsrf(); $id=filter_var($_POST['notification_id']??null,FILTER_VALIDATE_INT);
    try {
        $ok=$id ? (new EmailNotificationQueue($pdo,$config))->retry((int)$id) : false;
        $_SESSION['admin_email_notice']=['type'=>$ok?'success':'error','message'=>$ok?'The notification was queued for another delivery attempt.':'Only failed notifications can be retried.'];
    } catch(Throwable $e){error_log('Email retry failed: '.$e->getMessage());$_SESSION['admin_email_notice']=['type'=>'error','message'=>'The notification could not be retried.'];}
    header('Location: email-history.php'); exit;
}
$filter=strtolower(trim((string)($_GET['status']??'')));
$allowed=['queued','processing','sent','failed']; if(!in_array($filter,$allowed,true))$filter='';
$sql="SELECT id,event_key,recipient,subject,status,attempts,max_attempts,last_attempt_at,sent_at,last_error,created_at FROM email_notifications";
$params=[]; if($filter!==''){$sql.=' WHERE status=:status';$params['status']=$filter;}
$sql.=' ORDER BY created_at DESC,id DESC LIMIT 200';
$q=$pdo->prepare($sql);$q->execute($params);$rows=$q->fetchAll();
$counts=$pdo->query("SELECT SUM(status='queued') queued,SUM(status='processing') processing,SUM(status='sent') sent,SUM(status='failed') failed FROM email_notifications")->fetch()?:[];
admin_header('Email notifications',$user);
?>
<section class="stats-grid">
<?php foreach(['queued'=>'Queued','processing'=>'Processing','sent'=>'Sent','failed'=>'Failed'] as $key=>$label): ?>
<article class="stat-card"><span><?=admin_e($label)?></span><strong><?= (int)($counts[$key]??0) ?></strong><small><?= $key==='failed'?'Require attention':($key==='sent'?'Accepted by SMTP':'Notification count') ?></small></article>
<?php endforeach; ?>
</section>
<section class="admin-panel">
<div class="panel-heading"><div><p class="admin-eyebrow">DELIVERY MONITOR</p><h2>Email history</h2></div><a class="admin-button secondary" href="email-history.php">Refresh</a></div>
<?php if(is_array($notice)&&!empty($notice['message'])): ?><div class="<?=($notice['type']??'')==='error'?'form-alert':'order-notice'?>"><?=admin_e($notice['message'])?></div><?php endif; ?>
<div class="email-filters"><a class="<?=$filter===''?'active':''?>" href="email-history.php">All</a><?php foreach($allowed as $status): ?><a class="<?=$filter===$status?'active':''?>" href="email-history.php?status=<?=urlencode($status)?>"><?=admin_e(ucfirst($status))?></a><?php endforeach; ?></div>
<?php if(!$rows): ?><div class="empty-admin"><h3>No email notifications found</h3><p>New order and status emails will appear here.</p></div>
<?php else: ?><div class="table-wrap"><table><thead><tr><th>Created</th><th>Recipient</th><th>Subject</th><th>Status</th><th>Attempts</th><th>Last result</th><th>Action</th></tr></thead><tbody>
<?php foreach($rows as $row): ?><tr>
<td><?=admin_e(date('d M Y H:i',strtotime($row['created_at'])))?></td><td><?=admin_e($row['recipient'])?></td>
<td><?=admin_e($row['subject'])?><small class="table-subtext"><?=admin_e($row['event_key'])?></small></td>
<td><span class="status-pill"><?=admin_e(ucfirst($row['status']))?></span></td><td><?=(int)$row['attempts']?> / <?=(int)$row['max_attempts']?></td>
<td><?=$row['sent_at']?'Sent '.admin_e(date('d M H:i',strtotime($row['sent_at']))):admin_e($row['last_error']?:'Awaiting delivery')?></td>
<td><?php if($row['status']==='failed'): ?><form method="post"><input type="hidden" name="_csrf" value="<?=admin_e(Security::csrfToken())?>"><input type="hidden" name="notification_id" value="<?=(int)$row['id']?>"><button class="admin-button secondary" type="submit">Retry</button></form><?php else: ?>—<?php endif; ?></td>
</tr><?php endforeach; ?>
</tbody></table></div><p class="field-help">Showing the latest 200 notifications. “Sent” means the SMTP server accepted the message; inbox placement is controlled by the recipient's provider.</p><?php endif; ?>
</section>
<?php admin_footer(); ?>
