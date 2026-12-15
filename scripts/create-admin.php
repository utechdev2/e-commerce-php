<?php
declare(strict_types=1);

/**
 * Run from the project root:
 * php scripts/create-admin.php
 *
 * This script is CLI-only so administrator creation cannot be triggered over HTTP.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$services = require dirname(__DIR__) . '/app/bootstrap.php';
$pdo = ($services['database'])();

function ask(string $prompt): string
{
    fwrite(STDOUT, $prompt);
    return trim((string) fgets(STDIN));
}

$email = strtolower(ask('Administrator email: '));
$firstName = ask('First name: ');
$lastName = ask('Last name: ');

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $firstName === '' || $lastName === '') {
    fwrite(STDERR, "Please provide a valid email, first name and last name.\n");
    exit(1);
}

fwrite(STDOUT, 'Password (minimum 12 characters): ');
if (PHP_OS_FAMILY === 'Windows') {
    $password = trim((string) fgets(STDIN));
} else {
    system('stty -echo');
    $password = trim((string) fgets(STDIN));
    system('stty echo');
    fwrite(STDOUT, PHP_EOL);
}

if (strlen($password) < 12) {
    fwrite(STDERR, "Password must contain at least 12 characters.\n");
    exit(1);
}

$check = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
$check->execute(['email' => $email]);
if ($check->fetch()) {
    fwrite(STDERR, "An account with that email already exists. No changes made.\n");
    exit(1);
}

$insert = $pdo->prepare(
    "INSERT INTO users (email, password_hash, first_name, last_name, role, is_active)
     VALUES (:email, :password_hash, :first_name, :last_name, 'admin', 1)"
);
$insert->execute([
    'email' => $email,
    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
    'first_name' => $firstName,
    'last_name' => $lastName,
]);

fwrite(STDOUT, "Administrator created successfully. You can now sign in at /admin/login.php.\n");
