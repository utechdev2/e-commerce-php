# Order email notifications

The application uses PHPMailer over authenticated SMTP. Email is disabled by default, so local checkout and order management continue to work until a mail provider is configured.

## 1. Install PHP dependencies

From the repository root, run:

```bash
composer install
```

This installs PHPMailer into `vendor/`. Do not commit the `vendor/` directory.

## 2. Configure SMTP locally

Open your local `config/config.php` (not the example file committed to Git) and add or update the `mail` section:

```php
'mail' => [
    'enabled' => true,
    'host' => 'smtp.your-provider.com',
    'port' => 587,
    'encryption' => 'tls',
    'auth' => true,
    'username' => 'your-smtp-username',
    'password' => 'your-smtp-password',
    'from_email' => 'orders@your-domain.com',
    'from_name' => 'Your Store Name',
    'reply_to' => 'support@your-domain.com',
],
```

Use the SMTP hostname, port, encryption method and credentials supplied by your email provider. Port 587 commonly uses STARTTLS; port 465 commonly uses SSL. Do not assume these values—follow the provider's instructions.

Keep `config/config.php` out of Git. Never put SMTP credentials in source files, screenshots, commits or public issue reports. For production, use the hosting platform's secret/environment-variable facility where available.

## 3. What customers receive

- **Order received:** sent after the order and payment record have been committed. Guest orders include their private tracking URL.
- **Order confirmed / processing / dispatched / delivered / cancelled:** sent after an administrator successfully changes the order status.
- Dispatched emails include the saved delivery method and tracking reference when present.

A failed email does not roll back an order or prevent an administrator from changing its status. Failures are written to the PHP error log. The application does not yet provide a delivery dashboard, automatic retries or a permanent email history.

## 4. Local testing

After installing dependencies and configuring a real SMTP mailbox, place a low-value test order using an email address you control. Confirm the order-received email arrives, then use the admin order page to move it through the workflow and verify the status emails.

Do not enable email with placeholder SMTP values. SMTP delivery from a local XAMPP machine depends on outbound network access and the provider's authentication/security requirements.
