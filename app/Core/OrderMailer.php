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
        $safeName = self::e($name);
        $rows = ''; $plainItems = [];
        foreach ($items as $item) {
            $qty = max(0, (int)($item['quantity'] ?? 0));
            $product = (string)($item['name'] ?? $item['product_name'] ?? 'Product');
            $variantLabel = trim((string)($item['variant_label'] ?? ''));
            $amount = isset($item['line_total']) ? (float)$item['line_total'] : (float)($item['line_cents'] ?? 0) / 100;
            $imageUrl = $this->productImageUrl((string)($item['image_path'] ?? ''));
            $thumbnail = '<td width="76" valign="middle" style="width:76px;padding:12px 14px 12px 0;border-bottom:1px solid #eee9e5">'
                . ($imageUrl !== ''
                    ? '<img src="'.self::e($imageUrl).'" width="64" height="76" alt="'.self::e($product).'" style="display:block;width:64px;height:76px;object-fit:cover;border:0;border-radius:5px;background:#f3f1ee">'
                    : '<div aria-hidden="true" style="width:64px;height:76px;border-radius:5px;background:#f3f1ee">&nbsp;</div>')
                . '</td>';
            $rows .= '<tr>'.$thumbnail.'<td style="padding:16px 12px 16px 0;border-bottom:1px solid #eee9e5;font-size:13px;line-height:1.5;color:#393431">'.self::e($product).($variantLabel !== '' ? '<div style="padding-top:4px;font-size:11px;color:#77716b">'.self::e($variantLabel).'</div>' : '').'<div style="padding-top:4px;font-size:11px;color:#938981">Quantity: '.$qty.'</div></td><td align="right" valign="middle" style="padding:16px 0;border-bottom:1px solid #eee9e5;white-space:nowrap;font-size:13px;font-weight:bold;color:#393431">GH₵ '.number_format($amount,2).'</td></tr>';
            $plainItems[] = '- '.$product.($variantLabel !== '' ? ' ('.$variantLabel.')' : '').' x '.$qty.' — GH₵ '.number_format($amount,2);
        }
        if ($rows === '') $rows = '<tr><td colspan="2" style="padding:16px 0;color:#827971">Your order details are being prepared.</td></tr>';
        $total = number_format((float)($order['grand_total'] ?? 0),2);
        $discount = (float)($order['discount_total'] ?? 0);
        $discountRow = $discount > 0 ? '<tr><td style="padding:9px 0;color:#386b50;font-size:12px">Promotional discount</td><td align="right" style="padding:9px 0;color:#386b50;font-size:12px">− GH₵ '.number_format($discount,2).'</td></tr>' : '';
        $plainDiscount = $discount > 0 ? "Promotional discount: − GH₵ ".number_format($discount,2)."\\n" : '';
        $url = $trackingUrl ?: ($this->base !== '' ? $this->base.'/account.php' : '');
        $label = $trackingUrl ? 'TRACK MY ORDER' : 'VIEW MY ACCOUNT';
        $private = $trackingUrl ? '<p class="muted" style="margin-top:18px">Your tracking link is private. Please do not forward or share it with anyone.</p>' : '';
        $body = '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0"><tr><td style="padding:0 0 22px">'
            .'<div style="display:inline-block;padding:7px 11px;background:#f7eeee;border:1px solid #f0dfe1;border-radius:30px;color:#9e626b;font-size:9px;font-weight:bold;letter-spacing:1.5px">✓ &nbsp; ORDER RECEIVED</div>'
            .'<h1 class="email-title" style="font-family:Georgia,Times New Roman,serif;font-size:34px;line-height:1.18;font-weight:normal;color:#292725;margin:18px 0 12px">A lovely choice, '.$safeName.'.</h1>'
            .'<p style="font-size:14px;line-height:1.8;color:#706861;margin:0">Your order is safely with us. We are getting everything in place and will keep you updated as it moves along.</p>'
            .'</td></tr></table>'
            .$this->reference($number)
            .'<h2 style="margin:30px 0 12px;font-size:15px;letter-spacing:.2px">A little recap</h2>'
            .'<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">'.$rows.'</table>'
            .'<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin-top:12px"><tr><td style="padding:9px 0;color:#827971;font-size:12px">Payment</td><td align="right" style="padding:9px 0;color:#393431;font-size:12px">Cash on delivery</td></tr>'.$discountRow.'<tr><td style="padding:14px 0;border-top:1px solid #e9e3de;font-size:14px;font-weight:bold;color:#292725">Order total</td><td align="right" style="padding:14px 0;border-top:1px solid #e9e3de;font-family:Georgia,Times New Roman,serif;font-size:21px;color:#9e626b">GH₵ '.$total.'</td></tr></table>'
            .'<table role="presentation" cellspacing="0" cellpadding="0" border="0" style="margin:24px 0 10px"><tr><td bgcolor="#a75f68" style="background:#a75f68;border-radius:5px"><a href="'.self::e($url).'" style="display:inline-block;padding:15px 25px;color:#ffffff;font-size:10px;font-weight:bold;letter-spacing:1.5px;text-decoration:none">'.($url !== '' ? $label : 'ORDER RECEIVED').'</a></td></tr></table>'
            .($url === '' ? '<p class="muted">We will keep you updated by email as your order progresses.</p>' : '')
            .$private
            .'<div style="margin-top:30px;padding:18px 20px;background:#faf8f6;border-left:3px solid #c58b91"><div style="font-family:Georgia,Times New Roman,serif;font-size:16px;color:#393431;margin-bottom:5px">Need a hand?</div><p style="font-size:12px;line-height:1.7;color:#827971;margin:0">Just reply to this email. We are happy to help with any questions about your order.</p></div>';
        $text = "Hello {$name},\n\nYour order is safely with us. We are getting everything in place and will keep you updated.\n\nOrder: {$number}\n\nItems:\n".implode("\n",$plainItems)."\n\nPayment: Cash on delivery\n{$plainDiscount}Order total: GH₵ {$total}\n";
        if ($url !== '') $text .= "\n{$label}: {$url}\n";
        if ($trackingUrl) $text .= "Your tracking link is private. Please do not share it.\n";
        $text .= "\nThank you for choosing {$this->store}.";
        return ['subject'=>'Order received — '.$number,'html'=>$this->layout('Your order is safely with us. Here is your order recap.',$body),'text'=>$text];
    }
    public function buildStatusUpdate(array $order, string $status): ?array {
        $copy = [
            'confirmed'=>['ORDER CONFIRMED','Wonderful news — it is confirmed.','Your order is confirmed. We will begin preparing it.'],
            'processing'=>['BEING PREPARED','Good things are taking shape.','Our team is carefully preparing your order. We will let you know when it is on its way.'],
            'shipped'=>['ON THE WAY','Your order is on its way.','Your order has left us and is on its way to you.'],
            'delivered'=>['DELIVERED','A little something, delivered.','Your order has been marked as delivered. We hope you love it.'],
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
                    $details .= '<tr><td style="padding:10px 0;color:#827971;font-size:12px">'.$label.'</td><td align="right" style="padding:10px 0;color:#393431;font-size:12px;font-weight:bold">'.self::e((string)$order[$key]).'</td></tr>';
                    $plainDetails .= "\n{$label}: ".$order[$key];
                }
            }
        }
        $url = !empty($order['user_id']) && $this->base !== '' ? $this->base.'/account.php' : '';
        $guest = empty($order['user_id']) ? '<p class="muted" style="margin-top:16px">For secure guest tracking, use the private tracking link in your original order-received email.</p>' : '';
        $accent = $status === 'cancelled' ? '#9a5a5a' : '#a75f68';
        $body = '<div style="display:inline-block;padding:7px 11px;background:#f7eeee;border:1px solid #f0dfe1;border-radius:30px;color:'.$accent.';font-size:9px;font-weight:bold;letter-spacing:1.5px">'.self::e($eyebrow).'</div>'
            .'<h1 class="email-title" style="font-family:Georgia,Times New Roman,serif;font-size:31px;line-height:1.2;font-weight:normal;color:#292725;margin:18px 0 12px">'.self::e($heading).'</h1>'
            .'<p style="font-size:14px;line-height:1.8;color:#706861">Hello '.self::e($name).', '.self::e($message).'</p>'
            .$this->reference($number)
            .($details !== '' ? '<h2 style="margin:26px 0 8px;font-size:14px">Delivery details</h2><table role="presentation" width="100%" cellspacing="0" cellpadding="0">'.$details.'</table>' : '')
            .$this->button($url,'VIEW MY ACCOUNT')
            .$guest
            .'<div style="margin-top:28px;padding:17px 19px;background:#faf8f6;border-left:3px solid '.$accent.'"><p style="font-size:12px;line-height:1.7;color:#827971;margin:0">We will continue to keep you informed whenever there is an important update to your order.</p></div>';
        $text = "Hello {$name},\n\n{$message}\n\nOrder: {$number}\nStatus: ".ucfirst($status).$plainDetails;
        if ($url !== '') $text .= "\nView your account: {$url}";
        if (empty($order['user_id'])) $text .= "\nUse the private tracking link in your original order-received email for guest tracking.";
        $text .= "\n\nThank you,\n{$this->store}";
        return ['subject'=>'Order update — '.$number.' — '.ucfirst($status),'html'=>$this->layout($heading,$body),'text'=>$text];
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
    private function productImageUrl(string $path): string {
        $path = trim($path);
        if ($path === '' || $this->base === '') return '';
        $parts = parse_url($this->base);
        if (!is_array($parts) || !in_array(strtolower((string)($parts['scheme'] ?? '')), ['http', 'https'], true)) return '';
        $host = strtolower((string)($parts['host'] ?? ''));
        if ($host === '' || $host === 'localhost' || $host === '127.0.0.1' || $host === '::1' || str_ends_with($host, '.localhost')) return '';
        if (str_starts_with($path, '//') || preg_match('~^[a-z][a-z0-9+.-]*:~i', $path)) return '';
        return $this->base . '/' . ltrim($path, '/');
    }
    private function reference(string $number): string { return '<div style="margin:22px 0;padding:15px 18px;background:#f8f6f3;border:1px solid #eee9e5;border-radius:10px"><div style="font-size:9px;letter-spacing:1.5px;color:#8b8179">ORDER REFERENCE</div><div style="margin-top:5px;font-size:15px;font-weight:bold">'.self::e($number).'</div></div>'; }
    private function button(string $url,string $label): string { return $url===''?'':'<p style="margin:26px 0"><a href="'.self::e($url).'" style="display:inline-block;padding:14px 22px;background:#a75f68;color:#fff;text-decoration:none;border-radius:999px;font-size:12px;font-weight:bold">'.self::e($label).'</a></p>'; }
    private static function e(string $value): string { return htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
}
