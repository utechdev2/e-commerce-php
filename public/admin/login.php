<?php
declare(strict_types=1);

require __DIR__ . '/_init.php';

use App\Core\Security;

if (!empty($_SESSION['admin_user'])) {
    header('Location: index.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Security::requireCsrf();
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $error = 'Enter your email address and password.';
    } else {
        $query = $pdo->prepare(
            'SELECT id, email, password_hash, first_name, last_name, role, is_active
             FROM users WHERE email = :email LIMIT 1'
        );
        $query->execute(['email' => $email]);
        $account = $query->fetch();

        if ($account && (int) $account['is_active'] === 1
            && in_array($account['role'], ['admin', 'manager'], true)
            && password_verify($password, $account['password_hash'])) {
            session_regenerate_id(true);
            unset($account['password_hash'], $account['is_active']);
            $_SESSION['admin_user'] = $account;
            $update = $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = :id');
            $update->execute(['id' => $account['id']]);
            header('Location: index.php');
            exit;
        }

        // Do not reveal whether an email exists or whether the account is an administrator.
        $error = 'Those sign-in details could not be verified.';
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Administrator sign in</title>
    <link rel="stylesheet" href="<?= admin_e(admin_url('assets/admin.css')) ?>">
</head>
<body class="login-body">
    <form class="login-card" method="post" action="login.php">
        <a class="admin-brand login-brand" href="../index.php">STORE<span>ADMIN</span></a>
        <p class="admin-eyebrow">SECURE ACCESS</p>
        <h1>Welcome back.</h1>
        <p class="login-copy">Sign in to manage your store.</p>
        <?php if ($error !== ''): ?><div class="form-alert"><?= admin_e($error) ?></div><?php endif; ?>
        <input type="hidden" name="_csrf" value="<?= admin_e(Security::csrfToken()) ?>">
        <label>Email address<input type="email" name="email" autocomplete="username" required maxlength="190"></label>
        <label>Password<input type="password" name="password" autocomplete="current-password" required></label>
        <button class="admin-button" type="submit">Sign in to dashboard</button>
        <a class="back-store" href="../index.php">← Back to store</a>
    </form>
<script src="../assets/js/app.js" defer></script></body>
</html>
