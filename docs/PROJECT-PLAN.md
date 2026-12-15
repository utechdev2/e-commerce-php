# E-Commerce PHP — Project Plan

## Product direction

Build a production-minded, multi-category online store. The initial departments are **Beauty & Cosmetics**, **Fashion & Clothing**, **Bags & Accessories**, and **Home & Living**. Categories remain data-driven so further departments can be added without changing the storefront code.

The store is intended for real customers and real orders. It must be responsive, accessible, trustworthy, easy to operate, and maintainable.

## Technology

- PHP 8.2+ with strict typing where practical
- MariaDB with InnoDB and utf8mb4
- Apache through XAMPP for local development
- PDO prepared statements for database access
- HTML, modern CSS and vanilla JavaScript
- Composer only when a dependency is genuinely needed

## Customer experience

1. Premium homepage with clear department discovery and featured products.
2. Category browsing, search, sorting and useful filters.
3. Product pages with images, descriptions, price, stock status and selectable options.
4. Shopping cart that remains consistent across visits.
5. Customer registration, sign-in, addresses and order history.
6. Checkout with delivery details, order review and payment status.
7. Order confirmation and order tracking.
8. Clear contact, delivery, returns, privacy and terms information.

## Store administration

- Protected admin sign-in and role-based authorization.
- Dashboard for sales, orders and stock indicators.
- Manage categories, products, product images, options and inventory.
- Manage orders and update fulfilment statuses.
- Manage customers, promotions and store settings.
- Record important administrative actions.

## Initial database domains

- users and customer addresses
- admin roles
- categories
- products and product images
- product variants/options and inventory
- carts and cart items
- orders and order items
- payments and payment references
- coupons/discounts

## Security and reliability requirements

- Hash passwords with PHP password_hash() and verify with password_verify().
- Use PDO prepared statements for all user-controlled database values.
- Escape output at the point it is rendered.
- Validate input on the server; browser validation is supplementary.
- Use CSRF tokens for state-changing forms.
- Regenerate session IDs after authentication and configure secure cookie flags.
- Enforce authorization on every protected admin action.
- Use database transactions when creating orders and updating stock.
- Never store raw card details or CVVs.
- Validate uploaded image type, size and content; generate safe filenames.
- Keep credentials out of version control and production errors out of customer pages.

## Delivery phases

1. Repository foundation, configuration and database schema.
2. Application bootstrap, routing, shared layout and design system.
3. Storefront homepage and department/category pages.
4. Product catalogue, product detail pages and image handling.
5. Cart and customer accounts.
6. Checkout, order creation and payment integration decision.
7. Admin control centre and store management.
8. Security review, realistic testing, accessibility and deployment preparation.

## Decisions to confirm before launch

- Final store name, logo and brand identity.
- Currency and pricing rules (Ghana cedi is the initial working assumption).
- Delivery areas, fees and fulfilment process.
- Payment methods and provider.
- Returns/refunds policy and customer support contacts.
