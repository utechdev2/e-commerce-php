# Production Deployment Guide

## Hosting requirements
Deploy to a PHP/MariaDB host that supports PHP 8.2+, PDO MySQL, OpenSSL, Fileinfo, Mbstring, sessions, MariaDB 10.6+ or MySQL 8+, Composer 2, HTTPS and scheduled CLI tasks.
This is a traditional PHP application. Use PHP hosting (such as cPanel or a PHP-capable VPS), not static-only hosting.

## 1. Prepare the production database
1. Create a production database and a dedicated database user with a strong password.
2. Grant that user access only to the application database.
3. Import database/schema.sql, then database/seed.sql.
4. Import all migrations below in order. Keep a record of each applied migration.

```text
database/migrations/20261215_email_notifications.sql
database/migrations/20261216_product_inventory_movements.sql
database/migrations/20261217_in_app_notifications.sql
database/migrations/20261218_customer_wishlists.sql
database/migrations/20261219_product_reviews.sql
database/migrations/20261220_promotional_codes.sql
database/migrations/20261221_order_status_history.sql
database/migrations/20261222_supplier_purchase_orders.sql
```
If a migration file is missing from the deployed branch, stop and reconcile the branch before proceeding.

## 2. Configure the web root
The domain document root must point to the repository's public/ directory. Do not expose app/, config/, database/, docs/, scripts/, vendor/ or .git/ over the web.
If your host cannot point the document root to public/, do not upload the repository into public_html and continue unchanged. Configure a safe public entry directory and keep application code, credentials and database files outside the web root.
Enable HTTPS before accepting customer logins or orders.

## 3. Install dependencies
Run from the project root:

```bash
composer install --no-dev --prefer-dist --optimize-autoloader
```
Install from the committed composer.lock on the server where possible.

## 4. Create production configuration
Copy config/config.example.php to config/config.php on the server. Set app.name, app.env=production, app.debug=false, the full HTTPS app.base_url without a trailing slash, production database credentials and verified SMTP details. Set mail.enabled=true only after SMTP is configured.
Never commit or share config/config.php, SMTP credentials, database passwords or production exports.

## 5. Create the first administrator
Run from the project root using server PHP CLI:

```bash
php scripts/create-admin.php
```
Use a unique administrator email and a strong password. The script is CLI-only; never insert a plaintext password into the database.

## 6. Product image storage
New product images are stored in the MySQL `product_images` table as LONGBLOB data and served through `public/image.php`. The PHP process does not need write access to an uploads directory for product images. Keep database backups enabled and monitor database storage usage.

## 7. Configure the email queue
Create a cron task (adjust paths for your host):

```cron
*/5 * * * * /usr/bin/php /path/to/project/scripts/process-email-queue.php
```
Confirm it runs successfully and check Email history after a test order.

## 8. Launch verification
- Visit the storefront over HTTPS; check department, category and product pages.
- Create a test cash-on-delivery order; verify confirmation and stock deduction.
- Verify the order email arrives and is recorded as sent.
- Check admin Orders, analytics, inventory, stock alerts, suppliers, purchase orders and email history.
- Test a partial supplier receipt and verify stock increases by exactly the received amount.
- Test registration, login, profile, addresses, wishlist, reviews and order tracking.
- Verify promotional codes and discount totals.
- Verify image uploads and image rendering over HTTPS.
- Confirm PHP errors and stack traces are not displayed to visitors.
- Configure database backups, including product image BLOB data, and test restoration.
Do not switch DNS or announce the store until checkout, stock, email and admin checks pass.

## 9. After launch
Keep PHP, MariaDB and dependencies patched. Review logs and failed emails. Back up the database and uploads automatically. Apply future migrations during planned maintenance and keep a rollback/backup plan.