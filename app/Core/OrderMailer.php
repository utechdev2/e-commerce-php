<?php
declare(strict_types=1);

namespace App\Core;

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
            $lineTotal = (float) ($item['line_cents'] ?? 0) / 100;
            if (isset($item['line_total'])) {
                $lineTotal = (float) $item['line_total'];
            }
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

        $fromEmail = trim((string) ($this->mailConfig['from_email'] ?? ''));
        $fromName = trim((string) ($this->mailConfig['from_name'] ?? $this->storeName));
        $replyTo = trim((string) ($this->mailConfig['reply_to'] ?? ''));

        if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)
            || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)
            || str_contains($fromName, "\r")
            || str_contains($fromName, "\n")
            || ($replyTo !== '' && !filter_var($replyTo, FILTER_VALIDATE_EMAIL))) {
            error_log('Order email skipped: invalid recipient or sender configuration.');
            return false;
        }

        $encodedName = function_exists('mb_encode_mimeheader')
            ? mb_encode_mimeheader($fromName, 'UTF-8', 'B', "\r\n")
            : $fromName;
        $encodedSubject = function_exists('mb_encode_mimeheader')
            ? mb_encode_mimeheader($subject, 'UTF-8', 'B', "\r\n")
            : $subject;

        $headers = [
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
            'From: ' . $encodedName . ' <' . $fromEmail . '>',
        ];
        if ($replyTo !== '') {
            $headers[] = 'Reply-To: ' . $replyTo;
        }

        try {
            $sent = @mail($recipient, $encodedSubject, $body, implode("\r\n", $headers));
            if (!$sent) {
                error_log('Order email could not be handed to the configured PHP mail transport.');
            }
            return $sent;
        } catch (\Throwable $exception) {
            error_log('Order email failed: ' . $exception->getMessage());
            return false;
        }
    }
}
