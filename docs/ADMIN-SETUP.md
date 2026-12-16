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
- Add optional variants in the **Product variants** section. Use option text such as `Size=Medium, Colour=Black`; assign each option a unique SKU, optional price adjustment and its own stock quantity.
- Save the product. The first uploaded image is set as the primary image.
- Products with active variants require the shopper to select an available option. The selected options and variant SKU are saved with the order, and stock is deducted/restored against that variant.

## 6. Manage inventory

- Open **Inventory** from the admin sidebar.
- Select a product and enter a positive quantity to receive stock or a negative quantity to remove stock.
- Provide a reason for every adjustment (for example, supplier delivery, damaged goods or stock correction).
- The system updates the product quantity and records the before/after values, administrator and reason in one database transaction.
- Inventory history displays the latest 100 adjustments.

Before using Inventory for the first time, import `database/migrations/20261216_product_inventory_movements.sql` into the existing `ecommerce_php` database using phpMyAdmin.

## In-app notifications

Before opening the notification centre, import `database/migrations/20261217_in_app_notifications.sql` into the existing `ecommerce_php` database using phpMyAdmin. The admin sidebar then displays an unread count and **Notifications** lists new orders and customer order-status activity. Customers with accounts can open `notifications.php` to review order updates and mark them as read. Signed-in customer and admin pages poll for new notifications every 12 seconds and show an in-page alert without requiring a manual refresh. The customer profile page (`profile.php`) allows customers to update their name and phone number and manage saved delivery addresses. Guest shoppers continue to receive email updates and can use their private order-tracking link.

## Customer wishlists

After importing `database/migrations/20261218_customer_wishlists.sql`, signed-in customers can save an active product from its product detail page using **Save to wishlist**. The customer account dashboard links to `wishlist.php`, where shoppers can view saved products, open product details or remove items. The wishlist is private to the signed-in customer. Guests can sign in before saving an item.

## Verified customer reviews

Import `database/migrations/20261219_product_reviews.sql` before enabling reviews. A signed-in customer can submit one review per product per delivered order. Reviews are stored as **pending** and do not appear on the storefront until approved.

Admins and managers can open **Product reviews** from the control-centre sidebar at `/admin/reviews.php`. The moderation screen lists pending, approved and rejected submissions, with controls to approve or reject pending reviews. Product pages show the average rating and approved review count.

## Promotional codes and discounts

Import `database/migrations/20261220_promotional_codes.sql` before opening **Promotional codes** in the admin sidebar. Create percentage or fixed-amount offers, optional maximum percentage discounts, minimum order values, start and expiry times, total usage limits and per-customer limits. Customers enter a code at checkout. Discounts apply to the product subtotal only, not delivery. Successful orders record redemptions and increment usage within the checkout transaction. Guest limits use checkout email; signed-in limits use the customer account. Deactivating a code preserves its history.

## Advanced order management

Import `database/migrations/20261221_order_status_history.sql` before changing order statuses. The Orders workspace supports search by order number, customer name, email or phone; filtering by status and placement dates; pagination; and CSV export of matching orders. Order exports include customer contact, financial totals, status and delivery references. Each subsequent status change is recorded with its previous/new status, the responsible administrator and an optional internal note. The activity trail appears on the order detail page. The initial order placement is shown from the order's own placed-at timestamp.

## Store analytics

Open **Store analytics** from the admin sidebar to review order value and valid order counts, average order value, daily/weekly/monthly trends, best-selling products, category performance, order-status distribution and repeat-customer insights. Choose a preset period or a custom date range (up to two years). Cancelled and refunded orders are excluded from sales-value and customer/product performance metrics; the status breakdown still includes them. Values are grouped by the order currency where applicable. This page uses the existing orders, order items, products and categories tables and does not require a new migration.

## Stock alerts

Open **Stock alerts** from the admin sidebar to see active tracked products and active variants that are out of stock or at/below the selected threshold. The default threshold is five units and can be changed on the page (1–1,000). Products with active variants are monitored by variant; their parent product quantity is not double-counted. The alert list is calculated from current stock whenever the page loads and does not require a migration. Use **Manage** to open the product editor, or **Inventory** for manual stock adjustments.

## Suppliers and purchase orders

Import `database/migrations/20261222_supplier_purchase_orders.sql` before opening the procurement pages. Use **Suppliers** in the admin sidebar to add supplier contact details and enable or disable suppliers. Open **Purchase orders** to create a supplier order with product or variant lines, quantities, unit costs and an expected delivery date. Creating a purchase order does not change stock. Open the order and use **Receive stock** when goods physically arrive; partial deliveries are supported and each receipt is recorded with the administrator, date, reference, SKU and before/after quantity. Stock is increased against the selected variant when a variant is ordered, otherwise against the base product. A purchase order can only be cancelled before any goods have been received.

## Notes

- Keep `config/config.php` private and never commit real credentials.
- The admin routes require an authenticated admin or manager account.
- Product creation uses server-side validation, CSRF protection, prepared statements and randomized upload filenames.
- The storefront uses a branded navigation loader for internal page changes and form submissions. It respects browser back/forward navigation and reduced-motion preferences.
- For production, use HTTPS, disable PHP error display, configure backups and review server upload limits and file permissions.
