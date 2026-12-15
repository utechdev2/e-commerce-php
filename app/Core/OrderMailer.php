<?php
declare(strict_types=1);

namespace App\Core;

use PHPMailer\PHPMailer\PHPMailer;

final class OrderMailer
{
    private array $mailConfig;
    private string $storeName;
    private string $baseUrl;

    public function __construct(array $config)
    {
        $this->mailConfig = $config['mail'] ?? [];
        $this->storeName = (string) ($config['app']['name'] ?? 'Our store');
        $this->baseUrl = rtrim((string) ($config['app']['base_url'] ?? ''), '/');
    }

    public function sendOrderPlaced(array $order, array $items, ?string $trackingUrl = null): bool
    {
        $lines = [
            'Hello ' . (string) ($order['customer_name'] ?? 'there') . ',',
            '',
            'Thank you for shopping with ' . $this->storeName . '. We have received your order.',
            '',
            'Order: ' . (string) ($order['order_number'] ?? ''),
            'Payment: Cash on delivery (pending)',
            '',
            'Items:',
        ];

        foreach ($items as $item) {
            $quantity = (int) ($item['quantity'] ?? 0);
            $name = (string) ($item['name'] ?? $item['product_name'] ?? 'Product');
            $lineTotal = isset($item['line_total'])
                ? (float) $item['line_total']
                : (float) ($item['line_cents'] ?? 0) / 100;
            $lines[] = sprintf('- %s x %d — GH₵ %s', $name, $quantity, number_format($lineTotal, 2));
        }

        $lines[] = '';
        $lines[] = 'Order total: GH₵ ' . number_format((float) ($order['grand_total'] ?? 0), 2);
        $lines[] = 'Delivery fee: To be confirmed separately.';
        if ($trackingUrl !== null && $trackingUrl !== '') {
            $lines[] = '';
            $lines[] = 'Secure order tracking link:';
            $lines[] = $trackingUrl;
            $lines[] = 'Keep this link private. Anyone who has it can view this order.';
        } elseif ($this->baseUrl !== '') {
            $lines[] = '';
            $lines[] = 'You can view your order after signing in to your account: ' . $this->baseUrl . '/account.php';
        }
        $lines[] = '';
        $lines[] = 'We will contact you to confirm delivery arrangements.';
        $lines[] = '';
        $lines[] = 'Thank you,';
        $lines[] = $this->storeName;

        return $this->send(
            (string) ($order['customer_email'] ?? ''),
            'We received your order ' . (string) ($order['order_number'] ?? ''),
            implode("\n", $lines)
        );
    }

    public function sendStatusUpdate(array $order, string $status): bool
    {
        $orderNumber = (string) ($order['order_number'] ?? '');
        $customerName = (string) ($order['customer_name'] ?? 'there');
        $messages = [
            'confirmed' => 'Your order has been confirmed and is being prepared.',
            'processing' => 'Your order is now being prepared.',
            'shipped' => 'Your order has been dispatched.',
            'delivered' => 'Your order has been marked as delivered. Thank you for shopping with us.',
            'cancelled' => 'Your order has been cancelled. If you have questions, please contact our store.',
        ];
        if (!isset($messages[$status])) {
            return false;
        }

        $lines = [
            'Hello ' . $customerName . ',',
            '',
            $messages[$status],
            '',
            'Order: ' . $orderNumber,
            'Current status: ' . ucfirst($status),
        ];
        if ($status === 'shipped') {
            if (!empty($order['delivery_provider'])) {
                $lines[] = 'Delivery method: ' . (string) $order['delivery_provider'];
            }
            if (!empty($order['tracking_reference'])) {
                $lines[] = 'Tracking reference: ' . (string) $order['tracking_reference'];
            }
        }
        if ($this->baseUrl !== '' && !empty($order['user_id'])) {
            $lines[] = '';
            $lines[] = 'View your order after signing in: ' . $this->baseUrl . '/account.php';
        } elseif (empty($order['user_id'])) {
            $lines[] = '';
            $lines[] = 'For secure guest tracking, use the private tracking link in your original order received email.';
        }
        $lines[] = '';
        $lines[] = 'Thank you,';
        $lines[] = $this->storeName;

        return $this->send(
            (string) ($order['customer_email'] ?? ''),
            'Order ' . $orderNumber . ' — ' . ucfirst($status),
            implode("\n", $lines)
        );
    }

    private function send(string $recipient, string $subject, string $body): bool
    {
        if (empty($this->mailConfig['enabled'])) {
            return false;
        }

        if (!class_exists(PHPMailer::class)) {
            error_log('Order email is enabled but PHPMailer is not installed. Run composer install.');
            return false;
        }

        $fromEmail = trim((string) ($this->mailConfig['from_email'] ?? ''));
        $fromName = trim((string) ($this->mailConfig['from_name'] ?? $this->storeName));
        $host = trim((string) ($this->mailConfig['host'] ?? ''));
        $username = (string) ($this->mailConfig['username'] ?? '');
        $password = (string) ($this->mailConfig['password'] ?? '');
        $port = (int) ($this->mailConfig['port'] ?? 587);
        $encryption = strtolower((string) ($this->mailConfig['encryption'] ?? 'tls'));
        $replyTo = trim((string) ($this->mailConfig['reply_to'] ?? ''));

        if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)
            || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)
            || $host === ''
            || $port < 1 || $port > 65535
            || str_contains($fromName, "\r")
            || str_contains($fromName, "\n")
            || ($replyTo !== '' && !filter_var($replyTo, FILTER_VALIDATE_EMAIL))
            || !in_array($encryption, ['tls', 'ssl', 'none'], true)) {
            error_log('Order email skipped: invalid SMTP or sender configuration.');
            return false;
        }

        try {
            $mailer = new PHPMailer(true);
            $mailer->isSMTP();
            $mailer->Host = $host;
            $mailer->Port = $port;
            $mailer->SMTPAuth = !empty($this->mailConfig['auth']);
            $mailer->Username = $username;
            $mailer->Password = $password;
            $mailer->Timeout = 15;
            $mailer->CharSet = 'UTF-8';
            if ($encryption === 'tls') {
                $mailer->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            } elseif ($encryption === 'ssl') {
                $mailer->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            } else {
                $mailer->SMTPSecure = '';
                $mailer->SMTPAutoTLS = false;
            }

            $mailer->setFrom($fromEmail, $fromName);
            $mailer->addAddress($recipient);
            if ($replyTo !== '') {
                $mailer->addReplyTo($replyTo);
            }
            $mailer->Subject = $subject;
            $mailer->Body = $body;
            $mailer->isHTML(false);
            $mailer->send();
            return true;
        } catch (\Throwable $exception) {
            error_log('Order email failed: ' . $exception->getMessage());
            return false;
        }
    }
}
