<?php
declare(strict_types=1);
namespace App\Core;
use PDO;
use Throwable;

final class EmailNotificationQueue {
    private OrderMailer $mailer;
    private int $maxAttempts;
    private bool $enabled;
    public function __construct(private PDO $pdo,array $config) {
        $this->mailer=new OrderMailer($config);
        $this->maxAttempts=max(1,min(10,(int)($config['mail']['max_attempts'] ?? 5)));
        $this->enabled=!empty($config['mail']['enabled']);
    }
    public function queueOrderPlaced(int $orderId,array $order,array $items,?string $trackingUrl=null): void {
        $this->enqueue($orderId,'order:'.$orderId.':placed',(string)$order['customer_email'],$this->mailer->buildOrderPlaced($order,$items,$trackingUrl));
    }
    public function queueStatusUpdate(int $orderId,array $order,string $status): void {
        $message=$this->mailer->buildStatusUpdate($order,$status);
        if ($message!==null) $this->enqueue($orderId,'order:'.$orderId.':status:'.$status,(string)$order['customer_email'],$message);
    }
    private function enqueue(int $orderId,string $eventKey,string $recipient,array $message): void {
        if (!$this->enabled) return;
        if (!filter_var($recipient,FILTER_VALIDATE_EMAIL)) { error_log('Email notification has invalid recipient: '.$eventKey); return; }
        try {
            $insert=$this->pdo->prepare("INSERT IGNORE INTO email_notifications (order_id,event_key,recipient,subject,html_body,text_body,status,attempts,max_attempts,next_attempt_at) VALUES (:order_id,:event_key,:recipient,:subject,:html,:text,'queued',0,:max_attempts,CURRENT_TIMESTAMP)");
            $insert->execute(['order_id'=>$orderId,'event_key'=>$eventKey,'recipient'=>$recipient,'subject'=>$message['subject'],'html'=>$message['html'],'text'=>$message['text'],'max_attempts'=>$this->maxAttempts]);
            $find=$this->pdo->prepare('SELECT id FROM email_notifications WHERE event_key=:event_key LIMIT 1');
            $find->execute(['event_key'=>$eventKey]); $id=(int)$find->fetchColumn();
            if ($id>0) $this->dispatchById($id);
        } catch (Throwable $e) { error_log('Could not queue email '.$eventKey.': '.$e->getMessage()); }
    }
    public function processDue(int $limit=25): int {
        if (!$this->enabled) return 0;
        $limit=max(1,min(100,$limit));
        $this->pdo->exec("UPDATE email_notifications SET status='queued',locked_at=NULL,next_attempt_at=CURRENT_TIMESTAMP WHERE status='processing' AND locked_at<DATE_SUB(CURRENT_TIMESTAMP,INTERVAL 15 MINUTE)");
        $ids=$this->pdo->query("SELECT id FROM email_notifications WHERE status='queued' AND next_attempt_at<=CURRENT_TIMESTAMP ORDER BY next_attempt_at,id LIMIT ".$limit)->fetchAll(PDO::FETCH_COLUMN);
        $sent=0; foreach($ids as $id) if($this->dispatchById((int)$id)) $sent++; return $sent;
    }
    public function retry(int $id): bool {
        if (!$this->enabled) return false;
        $s=$this->pdo->prepare("UPDATE email_notifications SET status='queued',attempts=0,next_attempt_at=CURRENT_TIMESTAMP,locked_at=NULL,last_error=NULL WHERE id=:id AND status='failed'");
        $s->execute(['id'=>$id]); if($s->rowCount()!==1) return false; $this->dispatchById($id); return true;
    }
    private function dispatchById(int $id): bool {
        $this->pdo->beginTransaction();
        try {
            $s=$this->pdo->prepare("SELECT * FROM email_notifications WHERE id=:id AND status='queued' AND next_attempt_at<=CURRENT_TIMESTAMP FOR UPDATE");
            $s->execute(['id'=>$id]); $row=$s->fetch();
            if(!$row){$this->pdo->commit();return false;}
            $attempt=(int)$row['attempts']+1;
            $u=$this->pdo->prepare("UPDATE email_notifications SET status='processing',attempts=:attempt,locked_at=CURRENT_TIMESTAMP,last_attempt_at=CURRENT_TIMESTAMP WHERE id=:id");
            $u->execute(['attempt'=>$attempt,'id'=>$id]); $this->pdo->commit();
        } catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();error_log('Email queue claim failed: '.$e->getMessage());return false;}
        $sent=$this->mailer->sendMessage((string)$row['recipient'],(string)$row['subject'],(string)$row['html_body'],(string)$row['text_body']);
        if($sent){
            $u=$this->pdo->prepare("UPDATE email_notifications SET status='sent',sent_at=CURRENT_TIMESTAMP,locked_at=NULL,last_error=NULL,html_body='',text_body='' WHERE id=:id");
            $u->execute(['id'=>$id]); return true;
        }
        $final=$attempt >= (int)$row['max_attempts'];
        $delay=min(240,2 ** min($attempt,7));
        $u=$this->pdo->prepare("UPDATE email_notifications SET status=:status,locked_at=NULL,last_error=:error,next_attempt_at=DATE_ADD(CURRENT_TIMESTAMP, INTERVAL ".$delay." MINUTE) WHERE id=:id");
        $u->execute(['status'=>$final?'failed':'queued','error'=>'SMTP delivery failed. Check the PHP error log and SMTP configuration.','id'=>$id]);
        return false;
    }
}
