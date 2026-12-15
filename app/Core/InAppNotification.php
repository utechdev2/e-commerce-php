<?php
declare(strict_types=1);
namespace App\\Core;

use PDO;

final class InAppNotification
{
    public function __construct(private PDO $pdo) {}

    public function admin(string $type, string $title, string $message, ?string $url = null, ?int $orderId = null): void
    {
        $this->insert('admin', null, $type, $title, $message, $url, $orderId);
    }

    public function customer(?int $userId, string $type, string $title, string $message, ?string $url = null, ?int $orderId = null): void
    {
        if (!$userId) return;
        $this->insert('customer', $userId, $type, $title, $message, $url, $orderId);
    }

    private function insert(string $audience, ?int $userId, string $type, string $title, string $message, ?string $url, ?int $orderId): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO in_app_notifications (audience,user_id,notification_type,title,message,target_url,related_order_id)
             VALUES (:audience,:user_id,:type,:title,:message,:url,:order_id)'
        );
        $stmt->execute([
            'audience' => $audience, 'user_id' => $userId, 'type' => $type,
            'title' => mb_substr($title, 0, 190), 'message' => mb_substr($message, 0, 500),
            'url' => $url, 'order_id' => $orderId,
        ]);
    }

    public function unreadCount(string $audience, ?int $userId = null): int
    {
        if ($audience === 'admin') {
            return (int) $this->pdo->query("SELECT COUNT(*) FROM in_app_notifications WHERE audience='admin' AND read_at IS NULL")->fetchColumn();
        }
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM in_app_notifications WHERE audience='customer' AND user_id=:user_id AND read_at IS NULL");
        $stmt->execute(['user_id' => $userId]);
        return (int) $stmt->fetchColumn();
    }
}
