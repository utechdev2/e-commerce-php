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
    <link rel="icon" type="image/svg+xml" href="<?= htmlspecialchars(rtrim((string) ($config['app']['base_url'] ?? ''), '/'), ENT_QUOTES, 'UTF-8') ?>/favicon.svg?v=20261216-premium">

    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#292725">
    <title>Admin sign in — Store control centre</title>
    <link rel="stylesheet" href="<?= admin_e(admin_url('assets/admin.css?v=20261216-premium')) ?>">
    <style>
        .login-body.admin-login-body{background:radial-gradient(ellipse at top,#e8dcd8 0%,#f2efeb 48%,#e9e7e2 100%)}
        .admin-login-card{position:relative;overflow:hidden;border-top:4px solid #a75f68}
        .admin-login-card:before{content:"";position:absolute;top:0;right:0;width:145px;height:145px;background:radial-gradient(circle,rgba(167,95,104,.10),transparent 70%);pointer-events:none}
        .admin-login-card .login-brand{margin-bottom:30px}
        .admin-login-label{display:inline-flex;align-items:center;gap:8px;margin:0 0 15px;padding:8px 11px;border:1px solid #eadcda;border-radius:999px;background:#faf4f2;color:#874750;font-size:9px;font-weight:700;letter-spacing:.13em;text-transform:uppercase}
        .admin-login-label:before{content:"";width:6px;height:6px;border-radius:50%;background:#a75f68}
        .admin-login-card .admin-eyebrow{margin-bottom:10px}
        .admin-login-card h1{font-size:34px}
        .admin-login-card .login-copy{line-height:1.7}
        .admin-login-card .admin-button{min-height:48px;margin-top:8px}
        .admin-login-divider{height:1px;margin:24px 0 17px;background:var(--line)}
        .customer-login-link{display:block;text-align:center;color:var(--muted);font-size:10px;line-height:1.7}
        .customer-login-link a{color:var(--accent-dark);font-weight:700}
        .customer-login-link a:hover,.customer-login-link a:focus-visible{text-decoration:underline;text-underline-offset:3px}
        @media(max-width:480px){.admin-login-card{padding:32px 24px}}
    </style>
</head>
<body class="login-body admin-login-body">
    <form class="login-card admin-login-card" method="post" action="login.php" aria-labelledby="admin-login-title">
        <a class="admin-brand login-brand" href="../index.php">STORE<span>ADMIN</span></a>
        <p class="admin-login-label">Store team access</p>
        <p class="admin-eyebrow">SECURE ADMINISTRATOR SIGN IN</p>
        <h1 id="admin-login-title">Control centre.</h1>
        <p class="login-copy">Sign in with an authorised administrator or manager account to manage your store.</p>
        <?php if ($error !== ''): ?><div class="form-alert" role="alert"><?= admin_e($error) ?></div><?php endif; ?>
        <input type="hidden" name="_csrf" value="<?= admin_e(Security::csrfToken()) ?>">
        <label>Email address<input type="email" name="email" autocomplete="username" required maxlength="190"></label>
        <label>Password<input type="password" name="password" autocomplete="current-password" required></label>
        <button class="admin-button" type="submit">Sign in to dashboard</button>
        <div class="admin-login-divider" aria-hidden="true"></div>
        <p class="customer-login-link">Shopping with us? <a href="../login.php">Go to customer sign in</a></p>
        <a class="back-store" href="../index.php">← Back to store</a>
    </form>
<script src="../assets/js/app.js" defer></script>
</body>
</html>
