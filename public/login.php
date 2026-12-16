<?php
declare(strict_types=1);

$services = require dirname(__DIR__) . '/app/bootstrap.php';
$pdo = ($services['database'])();
$config = $services['config'];

use App\Core\Security;

Security::startSession();
$base = rtrim((string) $config['app']['base_url'], '/');
if (!empty($_SESSION['customer_user'])) {
    header('Location: account.php');
    exit;
}

$error = '';
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Security::requireCsrf();
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $error = 'Enter your email address and password.';
    } else {
        $statement = $pdo->prepare(
            "SELECT id, email, password_hash, first_name, last_name, role, is_active
             FROM users WHERE email = :email AND role = 'customer' LIMIT 1"
        );
        $statement->execute(['email' => $email]);
        $account = $statement->fetch();

        if ($account && (int) $account['is_active'] === 1
            && password_verify($password, $account['password_hash'])) {
            session_regenerate_id(true);
            unset($account['password_hash'], $account['is_active']);
            $_SESSION['customer_user'] = $account;
            $update = $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = :id');
            $update->execute(['id' => $account['id']]);
            header('Location: account.php');
            exit;
        }

        $error = 'Those sign-in details could not be verified.';
    }
}

function login_e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!doctype html>
<html lang="en">
<head>
    <link rel="icon" type="image/svg+xml" href="<?= htmlspecialchars(rtrim((string) ($config['app']['base_url'] ?? ''), '/'), ENT_QUOTES, 'UTF-8') ?>/favicon.svg?v=20261216-premium">

    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="theme-color" content="#eeefed">
    <title>Sign in — <?= login_e((string) $config['app']['name']) ?></title>
    <link rel="stylesheet" href="<?= login_e($base) ?>/assets/css/app.css?v=20261216-premium">
    <link rel="stylesheet" href="<?= login_e($base) ?>/assets/css/shop.css?v=20261216-premium">
    <style>
        .auth-admin-link{display:inline-flex;align-items:center;gap:7px;margin-top:24px;padding-top:17px;border-top:1px solid var(--line);color:var(--muted);font-size:10px;transition:color .2s ease}
        .auth-admin-link a{color:var(--accent-dark);font-weight:700}
        .auth-admin-link a:hover,.auth-admin-link a:focus-visible{color:var(--ink);text-decoration:underline;text-underline-offset:3px}
    </style>
</head>
<body>
<header class="site-header">
    <a class="brand" href="index.php"><?= login_e((string) $config['app']['name']) ?></a>
    <nav aria-label="Main navigation" class="main-nav" id="main-nav"><a href="category.php?slug=beauty-cosmetics">Beauty</a><a href="category.php?slug=fashion-clothing">Fashion</a></nav>
    <a class="header-action" href="cart.php">Your bag</a>
    <button class="menu-toggle" type="button" aria-label="Open navigation menu" aria-controls="main-nav" aria-expanded="false"><span></span><span></span><span></span></button>
</header>
<main class="auth-page">
    <section class="auth-card auth-card-compact">
        <p class="eyebrow">GOOD TO HAVE YOU BACK</p>
        <h1>Welcome back<span>.</span></h1>
        <p class="auth-intro">Sign in to continue with your shopping experience.</p>
        <?php if ($error !== ''): ?><div class="auth-alert" role="alert"><?= login_e($error) ?></div><?php endif; ?>
        <form method="post" action="login.php" class="auth-form">
            <input type="hidden" name="_csrf" value="<?= login_e(Security::csrfToken()) ?>">
            <label>Email address<input type="email" name="email" autocomplete="username" maxlength="190" value="<?= login_e($email) ?>" required></label>
            <label>Password<input type="password" name="password" autocomplete="current-password" required></label>
            <button class="primary-action auth-submit" type="submit">Sign in <span>↗</span></button>
        </form>
        <p class="auth-switch">New here? <a href="register.php">Create an account</a></p>
        <p class="auth-admin-link">Store team? <a href="admin/login.php">Admin sign in ↗</a></p>
        <a class="auth-back" href="index.php">← Back to the store</a>
    </section>
</main>
<footer><span><?= login_e((string) $config['app']['name']) ?></span><span>Beauty · Fashion · More to come</span></footer>
<script src="assets/js/app.js" defer></script>
</body>
</html>
