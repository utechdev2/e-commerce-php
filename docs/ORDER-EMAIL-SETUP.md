# Order email notifications

The application uses PHPMailer over authenticated SMTP. Emails use a branded responsive HTML layout with a plain-text alternative. A persistent database outbox records delivery history and retries temporary failures.

## 1. Install dependencies

From the repository root run `composer install`.

## 2. Configure SMTP locally

Add the provider settings to local `config/config.php` (never commit this file):

```php
'mail' => [
    'enabled' => true,
    'host' => 'smtp-relay.brevo.com',
    'port' => 587,
    'encryption' => 'tls',
    'auth' => true,
    'username' => 'your-brevo-smtp-login',
    'password' => 'your-brevo-smtp-key',
    'from_email' => 'your-verified-sender@example.com',
    'from_name' => 'Everyday Store',
    'reply_to' => 'your-support-address@example.com',
    'max_attempts' => 5,
],
```

Keep SMTP credentials out of source control, screenshots and support messages. Use hosting secrets/environment variables in production.

## 3. Apply the database migration

After pulling the update, select the `ecommerce_php` database in phpMyAdmin, choose **Import**, and import `database/migrations/20261215_email_notifications.sql`. Run it once. It creates `email_notifications`, the persistent outbox and delivery history table. Message bodies are cleared after successful delivery; queued messages retain their bodies so retries can send the same notification.

## 4. Delivery and retries

- Checkout and order-status changes commit first; email failures never roll back an order.
- Each notification has a unique event key to prevent duplicate queue records for the same order event.
- The first delivery attempt runs immediately after the order/status transaction.
- Failed sends are automatically rescheduled with increasing delays, up to five attempts by default.
- After the retry limit, a message is marked failed and an administrator can retry it from **Admin → Email history**.
- The worker recovers stale processing records if PHP stops during delivery.

Add `'max_attempts' => 5` to the local mail configuration if you want to override the default (allowed range 1–10).

## 5. Schedule the retry worker

Manual run from the project root:

```bash
php scripts/process-email-queue.php
```

For local Windows development, create a Windows Task Scheduler task that runs every minute:
- Program: `C:\xampp\php\php.exe`
- Arguments: `C:\xampp\htdocs\e-commerce-php\scripts\process-email-queue.php`
- Start in: `C:\xampp\htdocs\e-commerce-php`

For production, schedule the same CLI script every minute using cron or the hosting platform scheduler. The script is CLI-only.

## 6. Admin monitoring

Open **Admin → Email history** to review queued, processing, sent and failed notifications, attempt counts and errors. The page shows the latest 200 notifications and allows failed messages to be retried. “Sent” means accepted by SMTP, not guaranteed inbox placement.

## 7. Test checklist

1. Apply the migration.
2. Place a test order and check the branded confirmation email.
3. Move it through confirmed, processing, shipped and delivered; verify each message appears in Email history.
4. Test a temporary SMTP failure using an incorrect key in local config only, then restore the valid key. Verify the failed notification remains queued for retry.
5. Run the worker after a retry is due or use the admin Retry action on a failed record.

Never commit `config/config.php`, SMTP keys or `vendor/`.
