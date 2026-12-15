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
        $store = self::e($this->store);
        $safePreheader = self::e($preheader);
        return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="x-apple-disable-message-reformatting"><title>'.$store.'</title>'
            .'<style>body{margin:0!important;padding:0!important}table{border-collapse:collapse}a{text-decoration:none} @media screen and (max-width:640px){.email-shell{width:100%!important}.email-pad{padding-left:22px!important;padding-right:22px!important}.email-title{font-size:28px!important}}</style>'
            .'</head><body style="margin:0;padding:0;background-color:#f1efec;font-family:Arial,Helvetica,sans-serif;color:#292725">'
            .'<div style="display:none;font-size:1px;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;mso-hide:all">'.$safePreheader.' &nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;</div>'
            .'<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" bgcolor="#f1efec" style="width:100%;background-color:#f1efec"><tr><td align="center" style="padding:34px 14px">'
            .'<table role="presentation" class="email-shell" width="620" cellspacing="0" cellpadding="0" border="0" style="width:100%;max-width:620px">'
            .'<tr><td height="5" bgcolor="#b8757d" style="height:5px;background:#b8757d;font-size:0;line-height:0">&nbsp;</td></tr>'
            .'<tr><td bgcolor="#292725" style="padding:25px 34px 27px;background:#292725">'
            .'<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0"><tr>'
            .'<td valign="middle"><div style="font-family:Georgia,Times New Roman,serif;font-size:27px;line-height:1.1;letter-spacing:-.6px;color:#ffffff">'.$store.'</div>'
            .'<div style="padding-top:8px;font-size:9px;line-height:1.4;letter-spacing:3px;color:#d9a5aa;text-transform:uppercase">A better way to shop</div></td>'
            .'<td width="48" align="right" valign="middle"><div style="width:38px;height:38px;line-height:38px;border:1px solid #71666a;border-radius:50%;text-align:center;color:#e0b0b4;font-family:Georgia,Times New Roman,serif;font-size:15px">ES</div></td>'
            .'</tr></table></td></tr>'
            .'<tr><td bgcolor="#ffffff" class="email-pad" style="padding:38px 42px 40px;background:#ffffff">'
            .'<style>h1{font-family:Georgia,Times New Roman,serif;font-size:32px;line-height:1.2;font-weight:normal;letter-spacing:-.5px;color:#292725;margin:8px 0 14px}h2{font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.4;color:#292725;margin:28px 0 8px}p{font-size:14px;line-height:1.75;color:#6f6862;margin:0 0 14px}.eyebrow{font-size:10px;line-height:1.4;font-weight:bold;letter-spacing:2.2px;color:#a75f68;margin:0 0 8px}.muted{font-size:12px;line-height:1.6;color:#8b8179}</style>'
            .$content.'</td></tr>'
            .'<tr><td bgcolor="#f8f6f3" style="padding:25px 34px 27px;background:#f8f6f3;border-top:1px solid #eee9e5">'
            .'<div style="font-family:Georgia,Times New Roman,serif;font-size:16px;color:#393431;margin-bottom:7px">Thank you for being here.</div>'
            .'<div style="font-size:11px;line-height:1.7;color:#827971">We appreciate you choosing '.$store.'. If you have a question about your order, simply reply to this email and our team will be happy to help.</div>'
            .'<div style="margin-top:18px;padding-top:14px;border-top:1px solid #e9e3de;font-size:9px;line-height:1.5;letter-spacing:1.5px;color:#a49a92;text-transform:uppercase">'.$store.' &nbsp;·&nbsp; Thoughtfully selected. Made for everyday.</div>'
            .'</td></tr></table>'
            .'<div style="padding:16px 8px 0;font-size:10px;line-height:1.5;color:#aaa19a;text-align:center">You are receiving this email because an order was placed with '.$store.'.</div>'
            .'</td></tr></table></body></html>';
    }
    private function reference(string $number): string { return '<div style="margin:22px 0;padding:15px 18px;background:#f8f6f3;border:1px solid #eee9e5;border-radius:10px"><div style="font-size:9px;letter-spacing:1.5px;color:#8b8179">ORDER REFERENCE</div><div style="margin-top:5px;font-size:15px;font-weight:bold">'.self::e($number).'</div></div>'; }
    private function button(string $url,string $label): string { return $url===''?'':'<p style="margin:26px 0"><a href="'.self::e($url).'" style="display:inline-block;padding:14px 22px;background:#a75f68;color:#fff;text-decoration:none;border-radius:999px;font-size:12px;font-weight:bold">'.self::e($label).'</a></p>'; }
    private static function e(string $value): string { return htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
}
