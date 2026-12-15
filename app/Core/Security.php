<?php
declare(strict_types=1);

namespace App\Core;

final class Security
{
    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        session_name('ecommerce_store_session');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    public static function csrfToken(): string
    {
        self::startSession();
        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf'];
    }

    public static function verifyCsrf(?string $token): bool
    {
        self::startSession();
        return is_string($token)
            && isset($_SESSION['_csrf'])
            && hash_equals($_SESSION['_csrf'], $token);
    }

    public static function requireCsrf(): void
    {
        if (!self::verifyCsrf($_POST['_csrf'] ?? null)) {
            http_response_code(419);
            exit('Your session expired. Please go back, refresh the page and try again.');
        }
    }

    public static function requireAdmin(): array
    {
        self::startSession();
        $user = $_SESSION['admin_user'] ?? null;
        if (!is_array($user) || !in_array($user['role'] ?? '', ['admin', 'manager'], true)) {
            header('Location: login.php');
            exit;
        }
        return $user;
    }

    public static function escape(string|int|float|null $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
