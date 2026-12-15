<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use RuntimeException;

final class Database
{
    private static ?PDO $connection = null;

    private function __construct()
    {
    }

    public static function connection(array $config): PDO
    {
        if (self::$connection instanceof PDO) {
            return self::$connection;
        }

        $db = $config['database'] ?? [];
        foreach (['host', 'name', 'username'] as $required) {
            if (empty($db[$required])) {
                throw new RuntimeException('Database configuration is missing: ' . $required);
            }
        }

        $port = (int) ($db['port'] ?? 3306);
        $charset = $db['charset'] ?? 'utf8mb4';
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $db['host'],
            $port,
            $db['name'],
            $charset
        );

        try {
            self::$connection = new PDO(
                $dsn,
                (string) $db['username'],
                (string) ($db['password'] ?? ''),
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]
            );
        } catch (PDOException $exception) {
            // Log the underlying exception server-side; do not expose credentials or
            // database details to customers.
            error_log('Database connection failed: ' . $exception->getMessage());
            throw new RuntimeException('The application could not connect to its database.');
        }

        return self::$connection;
    }
}
