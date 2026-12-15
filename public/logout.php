<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Security;

Security::startSession();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: account.php');
    exit;
}
Security::requireCsrf();
unset($_SESSION['customer_user']);
session_regenerate_id(true);
header('Location: index.php');
exit;
