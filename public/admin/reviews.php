<?php
declare(strict_types=1);

require __DIR__ . '/_init.php';

use App\Core\Security;

$admin = Security::requireAdmin();
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Security::requireCsrf();
    $reviewId = filter_input(INPUT_POST, 'review_id', FILTER_VALIDATE_INT) ?: 0;
    $decision = (string) ($_POST['decision'] ?? '');
    if ($reviewId < 1 || !in_array($decision, ['approved', 'rejected'], true)) {
        $error = 'Choose a valid review and moderation action.';
    } else {
        $update = $pdo->prepare("UPDATE product_reviews SET status=:status, moderated_by=:admin_id, moderated_at=NOW() WHERE id=:id AND status='pending'");
        $update->execute(['status'=>$decision,'admin_id'=>(int)$admin['id'],'id'=>$reviewId]);
        $message = $update->rowCount() ? 'Review ' . $decision . ' successfully.' : 'That review is no longer pending. Refresh the page.';
    }
}

$status = (string) ($_GET['status'] ?? 'pending');
if (!in_array($status, ['pending','approved','rejected','all'], true)) $status = 'pending';
$counts = $pdo->query("SELECT COUNT(*) total, SUM(status='pending') pending, SUM(status='approved') approved, SUM(status='rejected') rejected FROM product_reviews")->fetch();
$sql = "SELECT r.id,r.rating,r.title,r.review_text,r.status,r.created_at,p.name product_name,p.slug product_slug,u.first_name,u.last_name,u.email,o.order_number
        FROM product_reviews r JOIN products p ON p.id=r.product_id JOIN users u ON u.id=r.user_id JOIN orders o ON o.id=r.order_id";
$params = [];
if ($status !== 'all') { $sql .= " WHERE r.status=:status"; $params['status'] = $status; }
$sql .= " ORDER BY CASE r.status WHEN 'pending' THEN 0 ELSE 1 END, r.created_at DESC LIMIT 100";
$query = $pdo->prepare($sql);
$query->execute($params);
$reviews = $query->fetchAll();

admin_header('Product reviews', $admin);
?>
<section class="review-admin-summary">
    <a href="?status=pending" class="<?= $status==='pending'?'is-active':'' ?>"><strong><?= (int)($counts['pending'] ?? 0) ?></strong><span>Pending</span></a>
    <a href="?status=approved" class="<?= $status==='approved'?'is-active':'' ?>"><strong><?= (int)($counts['approved'] ?? 0) ?></strong><span>Approved</span></a>
    <a href="?status=rejected" class="<?= $status==='rejected'?'is-active':'' ?>"><strong><?= (int)($counts['rejected'] ?? 0) ?></strong><span>Rejected</span></a>
    <a href="?status=all" class="<?= $status==='all'?'is-active':'' ?>"><strong><?= (int)($counts['total'] ?? 0) ?></strong><span>All reviews</span></a>
</section>
<?php if ($message): ?><div class="form-alert"><p><?= admin_e($message) ?></p></div><?php endif; ?>
<?php if ($error): ?><div class="form-alert"><p><?= admin_e($error) ?></p></div><?php endif; ?>
<section class="admin-panel review-admin-list">
    <div class="panel-heading"><div><h2><?= admin_e(ucfirst($status)) ?> reviews</h2><p>Review submissions from customers with delivered orders.</p></div></div>
    <?php if (!$reviews): ?><p class="admin-empty">No reviews in this view yet.</p><?php else: ?>
        <?php foreach ($reviews as $review): ?>
            <article class="review-admin-card">
                <div class="review-admin-meta"><span class="status-pill status-<?= admin_e($review['status']) ?>"><?= admin_e(ucfirst($review['status'])) ?></span><span><?= admin_e(date('d M Y, H:i', strtotime((string)$review['created_at']))) ?></span></div>
                <h3><?= admin_e($review['title']) ?></h3>
                <p class="review-admin-stars"><?= str_repeat('★',(int)$review['rating']) . str_repeat('☆',5-(int)$review['rating']) ?></p>
                <p><?= nl2br(admin_e($review['review_text'])) ?></p>
                <div class="review-admin-details"><span><strong>Product:</strong> <?= admin_e($review['product_name']) ?></span><span><strong>Customer:</strong> <?= admin_e(trim($review['first_name'].' '.$review['last_name'])) ?> (<?= admin_e($review['email']) ?>)</span><span><strong>Order:</strong> <?= admin_e($review['order_number']) ?></span></div>
                <?php if ($review['status'] === 'pending'): ?>
                    <div class="review-admin-actions">
                        <form method="post"><input type="hidden" name="_csrf" value="<?= admin_e(Security::csrfToken()) ?>"><input type="hidden" name="review_id" value="<?= (int)$review['id'] ?>"><input type="hidden" name="decision" value="approved"><button class="admin-button" type="submit">Approve</button></form>
                        <form method="post"><input type="hidden" name="_csrf" value="<?= admin_e(Security::csrfToken()) ?>"><input type="hidden" name="review_id" value="<?= (int)$review['id'] ?>"><input type="hidden" name="decision" value="rejected"><button class="admin-button admin-button-secondary" type="submit">Reject</button></form>
                    </div>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>
</section>
<?php admin_footer(); ?>
