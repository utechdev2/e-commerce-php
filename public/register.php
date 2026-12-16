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
$values = ['first_name' => '', 'last_name' => '', 'email' => '', 'phone' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Security::requireCsrf();
    foreach ($values as $key => $_) {
        $values[$key] = trim((string) ($_POST[$key] ?? ''));
    }
    $password = (string) ($_POST['password'] ?? '');
    $confirmation = (string) ($_POST['password_confirmation'] ?? '');

    if ($values['first_name'] === '' || $values['last_name'] === '') {
        $error = 'Please enter your first and last name.';
    } elseif (strlen($values['first_name']) > 100 || strlen($values['last_name']) > 100) {
        $error = 'Your first and last names must each be 100 characters or fewer.';
    } elseif (!filter_var($values['email'], FILTER_VALIDATE_EMAIL) || strlen($values['email']) > 190) {
        $error = 'Please enter a valid email address.';
    } elseif (strlen($values['phone']) > 30) {
        $error = 'Please enter a phone number with no more than 30 characters.';
    } elseif (strlen($password) < 10) {
        $error = 'Your password must contain at least 10 characters.';
    } elseif ($password !== $confirmation) {
        $error = 'Your passwords do not match.';
    } else {
        try {
            $statement = $pdo->prepare(
                'INSERT INTO users (email, password_hash, first_name, last_name, phone, role)
                 VALUES (:email, :password_hash, :first_name, :last_name, :phone, \'customer\')'
            );
            $statement->execute([
                'email' => strtolower($values['email']),
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'first_name' => $values['first_name'],
                'last_name' => $values['last_name'],
                'phone' => $values['phone'] !== '' ? $values['phone'] : null,
            ]);

            $id = (int) $pdo->lastInsertId();
            session_regenerate_id(true);
            $_SESSION['customer_user'] = [
                'id' => $id,
                'email' => strtolower($values['email']),
                'first_name' => $values['first_name'],
                'last_name' => $values['last_name'],
                'role' => 'customer',
            ];
            $login = $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = :id');
            $login->execute(['id' => $id]);
            header('Location: account.php');
            exit;
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                $error = 'An account with that email address already exists. Try signing in instead.';
            } else {
                error_log('Customer registration failed: ' . $exception->getMessage());
                $error = 'We could not create your account right now. Please try again.';
            }
        }
    }
}

function register_e(string $value): string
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
    <title>Create your account — <?= register_e((string) $config['app']['name']) ?></title>
    <link rel="stylesheet" href="<?= register_e($base) ?>/assets/css/app.css?v=20261216-premium">
    <link rel="stylesheet" href="<?= register_e($base) ?>/assets/css/shop.css?v=20261216-premium">
</head>
<body>
<header class="site-header">
    <a class="brand" href="index.php"><?= register_e((string) $config['app']['name']) ?></a>
    <nav aria-label="Main navigation" class="main-nav" id="main-nav"><a href="category.php?slug=beauty-cosmetics">Beauty</a><a href="category.php?slug=fashion-clothing">Fashion</a></nav>
    <a class="header-action" href="cart.php">Your bag</a>
<button class="menu-toggle" type="button" aria-label="Open navigation menu" aria-controls="main-nav" aria-expanded="false"><span></span><span></span><span></span></button></header>
<main class="auth-page">
    <section class="auth-card">
        <p class="eyebrow">A LITTLE MORE PERSONAL</p>
        <h1>Create your account<span>.</span></h1>
        <p class="auth-intro">Join us to keep your details together and make your next visit easier.</p>
        <?php if ($error !== ''): ?><div class="auth-alert" role="alert"><?= register_e($error) ?></div><?php endif; ?>
        <form method="post" action="register.php" class="auth-form">
            <input type="hidden" name="_csrf" value="<?= register_e(Security::csrfToken()) ?>">
            <div class="auth-fields-two">
                <label>First name<input name="first_name" autocomplete="given-name" maxlength="100" value="<?= register_e($values['first_name']) ?>" required></label>
                <label>Last name<input name="last_name" autocomplete="family-name" maxlength="100" value="<?= register_e($values['last_name']) ?>" required></label>
            </div>
            <label>Email address<input type="email" name="email" autocomplete="email" maxlength="190" value="<?= register_e($values['email']) ?>" required></label>
            <label>Phone number <span class="auth-optional">OPTIONAL</span><input type="tel" name="phone" autocomplete="tel" maxlength="30" value="<?= register_e($values['phone']) ?>"></label>
            <label>Password<input type="password" name="password" autocomplete="new-password" minlength="10" required><small>Use at least 10 characters.</small></label>
            <label>Confirm password<input type="password" name="password_confirmation" autocomplete="new-password" minlength="10" required></label>
            <button class="primary-action auth-submit" type="submit">Create account <span>↗</span></button>
        </form>
        <p class="auth-switch">Already have an account? <a href="login.php">Sign in</a></p>
        <a class="auth-back" href="index.php">← Back to the store</a>
    </section>
</main>
<footer><span><?= register_e((string) $config['app']['name']) ?></span><span>Beauty · Fashion · More to come</span></footer>
<script src="assets/js/app.js" defer></script></body>
</html>
