# E-Commerce PHP

A custom e-commerce application built with PHP, MariaDB and Apache through XAMPP.

## Technology

- PHP 8.2+
- MariaDB / MySQL
- Apache (XAMPP)
- HTML5, CSS3 and vanilla JavaScript
- PDO with prepared statements

## Project goals

Build a responsive, maintainable online store with a customer storefront and a protected administration area.

### Customer storefront
- Homepage and product catalogue
- Product categories, search and filtering
- Product details and stock availability
- Shopping cart
- Customer registration, login and account
- Checkout and order history

### Administration
- Secure administrator authentication
- Dashboard and sales overview
- Product and category management
- Inventory management
- Order processing and status updates
- Customer overview

## Development principles

- Keep presentation, application logic and database access separated.
- Use PDO prepared statements for database queries.
- Validate and normalize all input on the server.
- Escape output to reduce cross-site scripting (XSS) risk.
- Use password hashing and session security for authentication.
- Enforce authorization on every protected admin route.
- Use database transactions for operations that must succeed or fail together.
- Do not store payment card details.

## Local setup

1. Install XAMPP with PHP, Apache and MariaDB.
2. Clone this repository into the XAMPP `htdocs` directory.
3. Start Apache and MySQL from the XAMPP Control Panel.
4. Create the project database in phpMyAdmin.
5. Copy the example environment/configuration file when it is added and set local database credentials.
6. Open the application through `http://localhost/e-commerce-php/public/`.

Setup instructions will be expanded as the application is implemented.

## Project status

Initial project setup. The database schema, storefront, authentication, cart, checkout and admin area will be implemented in planned stages.
