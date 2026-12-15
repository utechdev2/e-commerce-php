<?php
declare(strict_types=1);

/**
 * Copy this file to config.php and update the local values.
 * Never commit real credentials.
 */
return [
    'app' => [
        'name' => 'Everyday Store',
        'env' => 'development',
        'debug' => true,
        'base_url' => 'http://localhost/e-commerce-php/public',
        'timezone' => 'Africa/Accra',
    ],
    'mail' => [
        // Keep disabled until a working mail transport is configured on the server.
        'enabled' => false,
        'from_email' => 'orders@example.com',
        'from_name' => 'Everyday Store',
        'reply_to' => '',
    ],
    'database' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'ecommerce_php',
        'username' => 'root',
        'password' => '',
        'charset' => 'utf8mb4',
    ],
];
