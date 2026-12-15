<?php
declare(strict_types=1);
namespace App\Core;
use PHPMailer\PHPMailer\PHPMailer;

final class OrderMailer
{
    private array $mail;
    private string $store;
    private string $base;
    public function __construct(array $config) {
        $this->mail = $config['mail'] ?? [];
        $this->store = (string)($config['app']['name'] ?? 'Everyday Store');
        $this->base = rtrim((string)($config['app']['base_url'] ?? ''), '/');
    }
    public function buildOrderPlaced(array $order, array $items, ?string $trackingUrl = null): array {
        $number = (string)($order['order_number'] ?? '');
        $name = (string)($order['customer_name'] ?? 'there');
        $rows = ''; $plainItems = [];
        foreach ($items as $item) {
            $qty = (int)($item['quantity'] ?? 0);
            $product = (string)($item['name'] ?? $item['product_name'] ?? 'Product');
            $amount = isset($item['line_total']) ? (float)$item['line_total'] : (float)($item['line_cents'] ?? 0) / 100;
            $rows .= '<tr><td style="padding:12px 0;border-bottom:1px solid #eee9e5">'.self::e($product).' <span style="color:#8b8179">× '.$qty.'</span></td><td align="right" style="padding:12px 0;border-bottom:1px solid #eee9e5;white-space:nowrap">GH₵ '.number_format($amount,2).'</td></tr>';
            $plainItems[] = '- '.$product.' x '.$qty.' — GH₵ '.number_format($amount,2);
        }
        $total = number_format((float)($order['grand_total'] ?? 0),2);
        $url = $trackingUrl ?: ($this->base !== '' ? $this->base.'/account.php' : '');
        $label = $trackingUrl ? 'Track your order' : 'View your account';
        $private = $trackingUrl ? '<p style="font-size:12px;color:#8b8179">Keep this tracking link private. Anyone who has it can view this order.</p>' : '';
        $body = '<p class="eyebrow">ORDER RECEIVED</p><h1>Thank you, '.self::e($name).'.</h1><p>We have received your order and will contact you to confirm delivery arrangements.</p>'
            .$this->reference($number).'<h2>Your items</h2><table role="presentation" width="100%" cellspacing="0">'.$rows.'</table>'
            .'<p style="text-align:right;font-size:17px;font-weight:bold;color:#292725">Total: GH₵ '.$total.'</p><p class="muted">Payment method: Cash on delivery</p>'
            .$this->button($url,$label).$private;
        $text = "Hello {$name},\n\nWe received your order {$number}.\n\nItems:\n".implode("\n",$plainItems)."\n\nTotal: GH₵ {$total}\nPayment: Cash on delivery\n";
        if ($url !== '') $text .= "\n{$label}: {$url}\n";
        if ($trackingUrl) $text .= "Keep this tracking link private.\n";
        $text .= "\nThank you,\n{$this->store}";
        return ['subject'=>'We received your order '.$number,'html'=>$this->layout('Your order is in good hands',$body),'text'=>$text];
    }
    public function buildStatusUpdate(array $order, string $status): ?array {
        $copy = [
            'confirmed'=>['ORDER CONFIRMED','Your order is confirmed.','We have confirmed your order and will begin preparing it.'],
            'processing'=>['BEING PREPARED','Your order is being prepared.','Our team is preparing your order. We will let you know when it is dispatched.'],
            'shipped'=>['ON THE WAY','Your order has been dispatched.','Your order has left us and is on its way to you.'],
            'delivered'=>['DELIVERED','Your order has been delivered.','Your order has been marked as delivered. Thank you for shopping with us.'],
            'cancelled'=>['ORDER CANCELLED','Your order has been cancelled.','Your order has been cancelled. Please contact our store if you need assistance.'],
        ];
        if (!isset($copy[$status])) return null;
        [$eyebrow,$heading,$message] = $copy[$status];
        $number = (string)($order['order_number'] ?? '');
        $name = (string)($order['customer_name'] ?? 'there');
        $details = ''; $plainDetails = '';
        if ($status === 'shipped') {
            foreach (['delivery_provider'=>'Delivery method','tracking_reference'=>'Tracking reference'] as $key=>$label) {
                if (!empty($order[$key])) {
                    $details .= '<p><strong>'.self::e($label).':</strong> '.self::e((string)$order[$key]).'</p>';
                    $plainDetails .= "\n{$label}: ".$order[$key];
                }
            }
        }
        $url = !empty($order['user_id']) && $this->base !== '' ? $this->base.'/account.php' : '';
        $guest = empty($order['user_id']) ? '<p class="muted">For secure guest tracking, use the private tracking link in your original order-received email.</p>' : '';
        $body = '<p class="eyebrow">'.$eyebrow.'</p><h1>'.$heading.'</h1><p>Hello '.self::e($name).', '.$message.'</p>'.$this->reference($number).$details.$this->button($url,'View your account').$guest;
        $text = "Hello {$name},\n\n{$message}\n\nOrder: {$number}\nStatus: ".ucfirst($status).$plainDetails;
        if ($url !== '') $text .= "\nView your account: {$url}";
        if (empty($order['user_id'])) $text .= "\nUse the private tracking link in your original order-received email for guest tracking.";
        $text .= "\n\nThank you,\n{$this->store}";
        return ['subject'=>'Order '.$number.' — '.ucfirst($status),'html'=>$this->layout($heading,$body),'text'=>$text];
    }
    public function sendMessage(string $to,string $subject,string $html,string $text): bool {
        if (empty($this->mail['enabled']) || !class_exists(PHPMailer::class)) return false;
        $from = trim((string)($this->mail['from_email'] ?? ''));
        $host = trim((string)($this->mail['host'] ?? ''));
        $encryption = strtolower((string)($this->mail['encryption'] ?? 'tls'));
        if (!filter_var($to,FILTER_VALIDATE_EMAIL) || !filter_var($from,FILTER_VALIDATE_EMAIL) || $host === '' || !in_array($encryption,['tls','ssl','none'],true)) {
            error_log('Order email skipped: invalid SMTP or sender configuration.'); return false;
        }
        try {
            $m = new PHPMailer(true); $m->isSMTP(); $m->Host=$host; $m->Port=(int)($this->mail['port'] ?? 587);
            $m->SMTPAuth=!empty($this->mail['auth']); $m->Username=(string)($this->mail['username'] ?? '');
            $m->Password=(string)($this->mail['password'] ?? ''); $m->Timeout=20; $m->CharSet='UTF-8'; $m->isHTML(true);
            if ($encryption==='tls') $m->SMTPSecure=PHPMailer::ENCRYPTION_STARTTLS;
            elseif ($encryption==='ssl') $m->SMTPSecure=PHPMailer::ENCRYPTION_SMTPS;
            else { $m->SMTPSecure=''; $m->SMTPAutoTLS=false; }
            $m->setFrom($from,(string)($this->mail['from_name'] ?? $this->store));
            $m->addAddress($to);
            $reply=trim((string)($this->mail['reply_to'] ?? '')); if ($reply!=='' && filter_var($reply,FILTER_VALIDATE_EMAIL)) $m->addReplyTo($reply);
            $m->Subject=$subject; $m->Body=$html; $m->AltBody=$text; $m->send(); return true;
        } catch (\Throwable $e) { error_log('Order email failed: '.$e->getMessage()); return false; }
    }
    private function layout(string $preheader,string $content): string {
        return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.self::e($this->store).'</title></head>'
            .'<body style="margin:0;padding:28px 12px;background:#f3f1ee;font-family:Arial,Helvetica,sans-serif;color:#292725"><div style="display:none;max-height:0;overflow:hidden">'.self::e($preheader).'</div>'
            .'<table role="presentation" width="100%" cellspacing="0"><tr><td align="center"><table role="presentation" width="100%" cellspacing="0" style="max-width:620px;background:#fff;border:1px solid #e9e4df;border-radius:18px;overflow:hidden">'
            .'<tr><td style="padding:26px 34px;background:#292725;color:#fff"><div style="font-family:Georgia,serif;font-size:23px">'.self::e($this->store).'</div><div style="margin-top:5px;color:#d7a5aa;font-size:9px;letter-spacing:3px">A BETTER WAY TO SHOP</div></td></tr>'
            .'<tr><td style="padding:34px"><style>h1{font:500 29px Georgia,serif;color:#292725;margin:0 0 14px}.eyebrow{color:#a75f68;font-size:11px;font-weight:bold;letter-spacing:2px}p{line-height:1.7;color:#6f6862}h2{font-size:15px;color:#292725}.muted{font-size:12px;color:#8b8179}</style>'.$content.'</td></tr>'
            .'<tr><td style="padding:22px 34px;background:#f8f6f3;border-top:1px solid #eee9e5;color:#8b8179;font-size:11px;line-height:1.6">Thank you for choosing '.self::e($this->store).'.<br>Questions? Reply to this email and our team will be happy to help.</td></tr>'
            .'</table><p style="color:#aaa19a;font-size:10px">'.self::e($this->store).'</p></td></tr></table></body></html>';
    }
    private function reference(string $number): string { return '<div style="margin:22px 0;padding:15px 18px;background:#f8f6f3;border:1px solid #eee9e5;border-radius:10px"><div style="font-size:9px;letter-spacing:1.5px;color:#8b8179">ORDER REFERENCE</div><div style="margin-top:5px;font-size:15px;font-weight:bold">'.self::e($number).'</div></div>'; }
    private function button(string $url,string $label): string { return $url===''?'':'<p style="margin:26px 0"><a href="'.self::e($url).'" style="display:inline-block;padding:14px 22px;background:#a75f68;color:#fff;text-decoration:none;border-radius:999px;font-size:12px;font-weight:bold">'.self::e($label).'</a></p>'; }
    private static function e(string $value): string { return htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
}
