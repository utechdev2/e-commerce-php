<?php
declare(strict_types=1);
use App\Core\Security;
$services = require dirname(__DIR__) . '/app/bootstrap.php';
$pdo = ($services['database'])();
Security::startSession();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
$user = $_SESSION['customer_user'] ?? null;
if (!is_array($user) || empty($user['id'])) { http_response_code(401); echo json_encode(['error'=>'Authentication required']); exit; }
$after = max(0, (int) (filter_input(INPUT_GET, 'after', FILTER_VALIDATE_INT) ?: 0));
$uid = (int) $user['id'];
$count = $pdo->prepare("SELECT COUNT(*) FROM in_app_notifications WHERE audience='customer' AND user_id=:uid AND read_at IS NULL");
$count->execute(['uid'=>$uid]);
$stmt = $pdo->prepare("SELECT id,notification_type,title,message,target_url,read_at,created_at FROM in_app_notifications WHERE audience='customer' AND user_id=:uid AND id>:after ORDER BY id ASC LIMIT 30");
$stmt->execute(['uid'=>$uid,'after'=>$after]);
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);
echo json_encode(['unread_count'=>(int)$count->fetchColumn(),'notifications'=>array_map(static fn(array $n):array=>['id'=>(int)$n['id'],'type'=>(string)$n['notification_type'],'title'=>(string)$n['title'],'message'=>(string)$n['message'],'target_url'=>$n['target_url'],'read_at'=>$n['read_at'],'created_at'=>(string)$n['created_at']],$items)], JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
