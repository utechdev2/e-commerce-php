<?php
declare(strict_types=1);
use App\Core\Security;
require __DIR__ . '/_init.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
Security::requireAdmin();
$after = max(0, (int) (filter_input(INPUT_GET, 'after', FILTER_VALIDATE_INT) ?: 0));
$unread = (int)$pdo->query("SELECT COUNT(*) FROM in_app_notifications WHERE audience='admin' AND read_at IS NULL")->fetchColumn();
$stmt=$pdo->prepare("SELECT n.id,n.notification_type,n.title,n.message,n.target_url,n.read_at,n.created_at,o.order_number FROM in_app_notifications n LEFT JOIN orders o ON o.id=n.related_order_id WHERE n.audience='admin' AND n.id>:after ORDER BY n.id ASC LIMIT 30");
$stmt->execute(['after'=>$after]);
$items=$stmt->fetchAll(PDO::FETCH_ASSOC);
echo json_encode(['unread_count'=>$unread,'notifications'=>array_map(static fn(array $n):array=>['id'=>(int)$n['id'],'type'=>(string)$n['notification_type'],'title'=>(string)$n['title'],'message'=>(string)$n['message'],'target_url'=>$n['target_url'],'read_at'=>$n['read_at'],'created_at'=>(string)$n['created_at'],'order_number'=>$n['order_number']],$items)],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
