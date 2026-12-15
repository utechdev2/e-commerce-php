<?php
declare(strict_types=1);

use App\Core\Database;

define('APP_ROOT', dirname(__DIR__));

$composerAutoload = APP_ROOT . '/vendor/autoload.php';
if (is_file($composerAutoload)) {
    require_once $composerAutoload;
}

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relativeClass = substr($class, strlen($prefix));
    $file = APP_ROOT . '/app/' . str_replace('\\', '/', $relativeClass) . '.php';

    if (is_file($file)) {
        require $file;
    }
});

$configPath = APP_ROOT . '/config/config.php';
if (!is_file($configPath)) {
    throw new RuntimeException(
        'Application configuration is missing. Copy config/config.example.php to config/config.php.'
    );
}

$config = require $configPath;
date_default_timezone_set($config['app']['timezone'] ?? 'Africa/Accra');

if (($config['app']['env'] ?? 'production') === 'development' && ($config['app']['debug'] ?? false)) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(E_ALL);
}

return [
    'config' => $config,
    'database' => static fn () => Database::connection($config),
];
