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
        // Set enabled=true only after SMTP details have been added to config.php.
        'enabled' => false,
        'host' => '',
        'port' => 587,
        'encryption' => 'tls', // tls, ssl or none
        'auth' => true,
        'username' => '',
        'password' => '',
        'from_email' => '',
        'from_name' => 'Everyday Store',
        'reply_to' => '',
        'max_attempts' => 5, // Total delivery attempts before manual intervention.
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
