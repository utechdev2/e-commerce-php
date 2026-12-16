# E-Commerce PHP

A multi-category online store built with PHP, MariaDB and Apache through XAMPP. The store currently includes four departments: **Beauty & Cosmetics**, **Fashion & Clothing**, **Bags & Accessories**, and **Home & Living**. Its data-driven category system supports further departments without rebuilding the storefront.

## Technology

- PHP 8.2+
- MariaDB 10.6+ / MySQL 8+
- Apache (XAMPP)
- HTML5, CSS3 and vanilla JavaScript
- PDO with native prepared statements

## Current foundation

- Project plan: `docs/PROJECT-PLAN.md`
- Relational database schema: `database/schema.sql`
- Starter departments and categories: `database/seed.sql`
- Example configuration: `config/config.example.php`
- PDO database connection: `app/Core/Database.php`
- Application bootstrap: `app/bootstrap.php`
- Initial responsive storefront: `public/index.php`
- Admin inventory adjustments and stock movement audit: `public/admin/inventory.php`
- Live stock alerts for low and out-of-stock products and variants: `public/admin/stock-alerts.php`
- Supplier directory and purchase-order workflow with partial goods receiving and stock audit: `public/admin/suppliers.php`, `public/admin/purchase-orders.php`
- Inventory movement migration: `database/migrations/20261216_product_inventory_movements.sql`
- In-app notification migration: `database/migrations/20261217_in_app_notifications.sql`
- In-app notifications: customer and admin notification centres with unread counts, mark-as-read controls and 12-second background live updates
- Customer profile management: editable name and phone details plus a saved delivery address book
- Verified customer reviews: delivered-order eligibility, pending moderation, and approved ratings on product pages
- Promotional codes: percentage/fixed discounts, validity windows, minimum spend, usage caps and redemption records
- Advanced order management: searchable/filterable orders, date ranges, CSV export and a staff-attributed order status audit trail
- Store analytics: date-filtered order value, sales trends, best sellers, category performance, order status distribution and repeat-customer insights
- Product variants: per-variant SKU, option values, price adjustments and stock; selected options are carried through cart, checkout and order records
- Product image storage: validated JPG, PNG and WebP images stored as MySQL LONGBLOB data and served through a PHP image endpoint
- Branded navigation loader: custom animated transition for internal page navigation and form submissions

## Local setup (XAMPP)

1. Clone the repository into your XAMPP `htdocs` directory.
2. Start **Apache** and **MySQL** from the XAMPP Control Panel.
3. Open phpMyAdmin and create a database named `ecommerce_php` using `utf8mb4_unicode_ci`.
4. Import `database/schema.sql` into that database.
5. Import `database/seed.sql` to create the four departments and their starter subcategories.
6. Copy `config/config.example.php` to `config/config.php`.
7. Update the database username/password and `base_url` in `config/config.php`. The default XAMPP database user is commonly `root` with an empty password on a local development installation.
8. Visit `http://localhost/e-commerce-php/public/`.

For production hosting, follow `docs/PRODUCTION-DEPLOYMENT.md`. The domain document root must point to `public/`; do not expose the repository root.

Do not commit `config/config.php` or real credentials. The local configuration file is ignored by Git.

## Development principles

- Separate presentation, application logic and database access.
- Use PDO prepared statements for all user-controlled database values.
- Validate input on the server and escape output when rendering it.
- Hash passwords with PHP's password hashing API.
- Protect state-changing requests with CSRF tokens.
- Enforce authorization on every protected admin action.
- Use transactions for order creation and stock changes.
- Never store raw payment card details or CVVs.
- Validate image uploads and generate safe filenames.

## Roadmap

1. Foundation and database (in progress)
2. Application routing, shared layout and design system
3. Storefront and category browsing
4. Product catalogue, options and image management
5. Cart and customer accounts
6. Checkout, order processing and payment integration
7. Admin control centre
8. Security, testing and deployment preparation

## Administrator setup

After importing the database schema, create your first administrator from the project root:

```bash
php scripts/create-admin.php
```

On Windows XAMPP, you can use `C:\\xampp\\php\\php.exe scripts\\create-admin.php` if PHP is not on PATH. Then sign in at `http://localhost/e-commerce-php/public/admin/login.php`.

See `docs/ADMIN-SETUP.md` for the administrator and product-management walkthrough.

See `docs/PROJECT-PLAN.md` for the full scope and launch decisions.

See `docs/ORDER-EMAIL-SETUP.md` to configure branded customer emails, apply the email outbox migration, schedule retries and monitor delivery history.

After pulling, import these migrations into the existing `ecommerce_php` database if you have not already done so:

- `database/migrations/20261217_in_app_notifications.sql` — in-app notifications.
- `database/migrations/20261218_customer_wishlists.sql` — customer wishlists.
- `database/migrations/20261219_product_reviews.sql` — verified customer reviews.
- `database/migrations/20261220_promotional_codes.sql` — promotion settings and redemption records.
- `database/migrations/20261221_order_status_history.sql` — order status audit trail.
- `database/migrations/20261222_supplier_purchase_orders.sql` — suppliers, purchase orders and receiving history.
- `database/migrations/20261223_product_images_mysql.sql` — MySQL BLOB storage for newly uploaded product images.

See `docs/ADMIN-SETUP.md` for variant management, notification usage, wishlists, review moderation and supplier purchasing.
