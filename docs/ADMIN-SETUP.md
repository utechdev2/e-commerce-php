# Admin Control Centre Setup

## 1. Update your local copy

Pull the `feature/store-foundation` branch and keep Apache and MySQL running.

## 2. Confirm the database

The admin pages use the tables in `database/schema.sql`. If you already imported the schema during the initial setup, do not import it again.

## 3. Create the first administrator

Open a terminal in the project root and run:

```bash
php scripts/create-admin.php
```

Enter the administrator email, name and a strong password (at least 12 characters). This script is CLI-only; it cannot be run from a browser. The account is stored using PHP's password hashing API.

On Windows XAMPP, if `php` is not recognized, use the full PHP executable path, for example:

```bat
C:\\xampp\\php\\php.exe scripts\\create-admin.php
```

## 4. Sign in

Visit:

`http://localhost/e-commerce-php/public/admin/login.php`

## 5. Add products

- Open Products and choose Add product.
- Enter a unique SKU, product name, category, price and stock.
- Choose Draft to keep a product hidden, or Active to publish it.
- Upload JPG, PNG or WebP images (maximum 5 MB each).
- Save the product. The first uploaded image is set as the primary image.

## 6. Manage inventory

- Open **Inventory** from the admin sidebar.
- Select a product and enter a positive quantity to receive stock or a negative quantity to remove stock.
- Provide a reason for every adjustment (for example, supplier delivery, damaged goods or stock correction).
- The system updates the product quantity and records the before/after values, administrator and reason in one database transaction.
- Inventory history displays the latest 100 adjustments.

Before using Inventory for the first time, import `database/migrations/20261216_product_inventory_movements.sql` into the existing `ecommerce_php` database using phpMyAdmin.

## Notes

- Keep `config/config.php` private and never commit real credentials.
- The admin routes require an authenticated admin or manager account.
- Product creation uses server-side validation, CSRF protection, prepared statements and randomized upload filenames.
- Category editing and order fulfilment actions are intentionally not enabled yet; those are separate implementation steps.
- For production, use HTTPS, disable PHP error display, configure backups and review server upload limits and file permissions.
