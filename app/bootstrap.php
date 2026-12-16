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

$readEnv = static function (string $key): ?string {
    $value = getenv($key);
    return $value === false || $value === '' ? null : $value;
};

$configPath = APP_ROOT . '/config/config.php';
if (is_file($configPath)) {
    $config = require $configPath;
} else {
    // Production hosts provide secrets through environment variables.
    // Keep the example file as safe defaults; never generate a real config.php.
    $examplePath = APP_ROOT . '/config/config.example.php';
    if (!is_file($examplePath)) {
        throw new RuntimeException('Application configuration and example configuration are both missing.');
    }
    $config = require $examplePath;
}

$config['app'] = $config['app'] ?? [];
$config['mail'] = $config['mail'] ?? [];
$config['database'] = $config['database'] ?? [];

// Environment variables override local config, allowing one codebase to run
// safely on XAMPP and on managed hosting such as EthioDeploy.
$appEnvironment = $readEnv('APP_ENV');
if ($appEnvironment !== null) {
    $config['app']['env'] = $appEnvironment;
}
$appName = $readEnv('APP_NAME');
if ($appName !== null) {
    $config['app']['name'] = $appName;
}
$appUrl = $readEnv('APP_URL');
if ($appUrl !== null) {
    $config['app']['base_url'] = rtrim($appUrl, '/');
}
$appTimezone = $readEnv('APP_TIMEZONE');
if ($appTimezone !== null) {
    $config['app']['timezone'] = $appTimezone;
}
$appDebug = $readEnv('APP_DEBUG');
if ($appDebug !== null) {
    $config['app']['debug'] = filter_var($appDebug, FILTER_VALIDATE_BOOLEAN);
}

// EthioDeploy injects its managed MySQL connection as DATABASE_URL.
$databaseUrl = $readEnv('DATABASE_URL');
if ($databaseUrl !== null) {
    $databaseParts = parse_url($databaseUrl);
    if (
        $databaseParts === false
        || ($databaseParts['scheme'] ?? '') !== 'mysql'
        || empty($databaseParts['host'])
        || empty($databaseParts['user'])
        || !isset($databaseParts['path'])
        || trim($databaseParts['path'], '/') === ''
    ) {
        throw new RuntimeException('DATABASE_URL is not a valid MySQL connection URL.');
    }

    $databaseQuery = [];
    if (!empty($databaseParts['query'])) {
        parse_str($databaseParts['query'], $databaseQuery);
    }

    $config['database'] = [
        'host' => $databaseParts['host'],
        'port' => (int) ($databaseParts['port'] ?? 3306),
        'name' => rawurldecode(trim($databaseParts['path'], '/')),
        'username' => rawurldecode($databaseParts['user']),
        'password' => rawurldecode($databaseParts['pass'] ?? ''),
        'charset' => $databaseQuery['charset'] ?? 'utf8mb4',
    ];
} else {
    // Optional split DB_* variables are useful on other PHP hosts.
    foreach ([
        'DB_HOST' => 'host',
        'DB_PORT' => 'port',
        'DB_NAME' => 'name',
        'DB_USERNAME' => 'username',
        'DB_PASSWORD' => 'password',
        'DB_CHARSET' => 'charset',
    ] as $environmentKey => $configKey) {
        $value = $readEnv($environmentKey);
        if ($value !== null) {
            $config['database'][$configKey] = $configKey === 'port' ? (int) $value : $value;
        }
    }
}

// Optional SMTP environment variables keep production mail credentials out of Git.
foreach ([
    'MAIL_HOST' => 'host',
    'MAIL_PORT' => 'port',
    'MAIL_ENCRYPTION' => 'encryption',
    'MAIL_USERNAME' => 'username',
    'MAIL_PASSWORD' => 'password',
    'MAIL_FROM_EMAIL' => 'from_email',
    'MAIL_FROM_NAME' => 'from_name',
    'MAIL_REPLY_TO' => 'reply_to',
] as $environmentKey => $configKey) {
    $value = $readEnv($environmentKey);
    if ($value !== null) {
        $config['mail'][$configKey] = $configKey === 'port' ? (int) $value : $value;
    }
}
$mailEnabled = $readEnv('MAIL_ENABLED');
if ($mailEnabled !== null) {
    $config['mail']['enabled'] = filter_var($mailEnabled, FILTER_VALIDATE_BOOLEAN);
}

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
