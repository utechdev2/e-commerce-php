<?php
declare(strict_types=1);
require __DIR__ . '/_init.php';
use App\Core\Security;
$user = Security::requireAdmin();
$errors = [];
$success = (string) ($_SESSION['supplier_flash'] ?? '');
unset($_SESSION['supplier_flash']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Security::requireCsrf();
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?: null;
    $name = trim((string) ($_POST['name'] ?? ''));
    $contact = trim((string) ($_POST['contact_person'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $phone = trim((string) ($_POST['phone'] ?? ''));
    $address = trim((string) ($_POST['address'] ?? ''));
    $notes = trim((string) ($_POST['notes'] ?? ''));
    if ($name === '' || mb_strlen($name) > 190) $errors[] = 'Supplier name is required (maximum 190 characters).';
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid supplier email.';
    if (mb_strlen($contact) > 150 || mb_strlen($phone) > 40) $errors[] = 'Contact details are too long.';
    if (!$errors) {
        if ($id) {
            $save = $pdo->prepare('UPDATE suppliers SET name=:name,contact_person=:contact,email=:email,phone=:phone,address=:address,notes=:notes WHERE id=:id');
            $save->execute(['name'=>$name,'contact'=>$contact ?: null,'email'=>$email ?: null,'phone'=>$phone ?: null,'address'=>$address ?: null,'notes'=>$notes ?: null,'id'=>$id]);
        } else {
            $save = $pdo->prepare('INSERT INTO suppliers (name,contact_person,email,phone,address,notes) VALUES (:name,:contact,:email,:phone,:address,:notes)');
            $save->execute(['name'=>$name,'contact'=>$contact ?: null,'email'=>$email ?: null,'phone'=>$phone ?: null,'address'=>$address ?: null,'notes'=>$notes ?: null]);
        }
        $_SESSION['supplier_flash'] = 'Supplier saved.';
        header('Location: suppliers.php'); exit;
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_id'])) {
    Security::requireCsrf();
    $toggleId = filter_var($_POST['toggle_id'], FILTER_VALIDATE_INT);
    if ($toggleId) {
        $stmt = $pdo->prepare('UPDATE suppliers SET is_active=1-is_active WHERE id=:id');
        $stmt->execute(['id' => $toggleId]);
    }
    header('Location: suppliers.php');
    exit;
}
$edit = null;
if (isset($_GET['edit'])) { $stmt=$pdo->prepare('SELECT * FROM suppliers WHERE id=:id'); $stmt->execute(['id'=>(int)$_GET['edit']]); $edit=$stmt->fetch() ?: null; }
$suppliers = $pdo->query('SELECT s.*, (SELECT COUNT(*) FROM purchase_orders po WHERE po.supplier_id=s.id) AS order_count FROM suppliers s ORDER BY s.is_active DESC,s.name')->fetchAll();
admin_header('Suppliers', $user);
?>
<?php if ($success): ?><div class="form-success"><?= admin_e($success) ?></div><?php endif; ?>
<?php if ($errors): ?><div class="form-alert"><?php foreach($errors as $error): ?><p><?= admin_e($error) ?></p><?php endforeach; ?></div><?php endif; ?>
<div class="form-layout">
<section class="admin-panel"><h2><?= $edit ? 'Edit supplier' : 'Add supplier' ?></h2>
<form class="admin-form" method="post"><input type="hidden" name="_csrf" value="<?= admin_e(Security::csrfToken()) ?>"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
<label>Supplier / company name<input name="name" maxlength="190" required value="<?= admin_e($edit['name'] ?? $_POST['name'] ?? '') ?>"></label>
<label>Contact person<input name="contact_person" maxlength="150" value="<?= admin_e($edit['contact_person'] ?? '') ?>"></label>
<div class="two-fields"><label>Email<input type="email" name="email" value="<?= admin_e($edit['email'] ?? '') ?>"></label><label>Phone<input name="phone" maxlength="40" value="<?= admin_e($edit['phone'] ?? '') ?>"></label></div>
<label>Address<textarea name="address" rows="2"><?= admin_e($edit['address'] ?? '') ?></textarea></label><label>Notes<textarea name="notes" rows="3"><?= admin_e($edit['notes'] ?? '') ?></textarea></label>
<button class="admin-button" type="submit">Save supplier</button><?php if($edit): ?> <a class="cancel-link" href="suppliers.php">Cancel</a><?php endif; ?></form></section>
<section class="admin-panel"><div class="panel-heading"><div><p class="admin-eyebrow">SUPPLIER DIRECTORY</p><h2><?= count($suppliers) ?> suppliers</h2></div></div>
<?php if(!$suppliers): ?><div class="empty-admin"><h3>No suppliers yet</h3><p>Add a supplier to start creating purchase orders.</p></div><?php else: ?><div class="table-wrap"><table><thead><tr><th>Supplier</th><th>Contact</th><th>Orders</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach($suppliers as $s): ?><tr><td><strong><?= admin_e($s['name']) ?></strong><small class="table-subtext"><?= admin_e($s['email'] ?: $s['phone']) ?></small></td><td><?= admin_e($s['contact_person'] ?: '—') ?></td><td><?= (int)$s['order_count'] ?></td><td><?= (int)$s['is_active'] ? 'Active' : 'Inactive' ?></td><td><a class="table-action" href="?edit=<?= (int)$s['id'] ?>">Edit</a> · <form method="post" style="display:inline"><input type="hidden" name="_csrf" value="<?= admin_e(Security::csrfToken()) ?>"><input type="hidden" name="toggle_id" value="<?= (int)$s['id'] ?>"><button class="text-action" type="submit"><?= (int)$s['is_active'] ? 'Disable' : 'Enable' ?></button></form></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?></section></div>
<?php admin_footer(); ?>
