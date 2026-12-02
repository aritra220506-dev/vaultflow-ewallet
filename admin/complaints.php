<?php
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';

$user = requireAdmin();
$pdo = getDbConnection();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf('admin/complaints.php');
    $complaintId = (int) ($_POST['complaint_id'] ?? 0);
    $reply = trim($_POST['admin_reply'] ?? '');
    $markResolved = ($_POST['status'] ?? 'resolved') === 'resolved';

    if ($complaintId <= 0 || mb_strlen($reply) < 3) {
        setFlash('error', 'Please enter a valid reply before saving.');
    } else {
        $stmt = $pdo->prepare(
            "UPDATE complaints
             SET admin_reply = ?,
                 status = ?,
                 resolved_at = CASE WHEN ? = 'resolved' THEN NOW() ELSE NULL END
             WHERE complaint_id = ?"
        );
        $newStatus = $markResolved ? 'resolved' : 'open';
        $stmt->execute([$reply, $newStatus, $newStatus, $complaintId]);
        setFlash('success', 'Complaint #' . $complaintId . ' updated (' . strtoupper($newStatus) . ').');
    }
    redirect('admin/complaints.php');
}

$statusFilter = strtolower(trim($_GET['status'] ?? 'all'));
$sql = "SELECT c.*, u.name AS user_name, u.email AS user_email
        FROM complaints c
        INNER JOIN users u ON u.user_id = c.user_id
        WHERE 1=1";
$params = [];
if (in_array($statusFilter, ['open', 'resolved'], true)) {
    $sql .= ' AND c.status = ?';
    $params[] = $statusFilter;
}
$sql .= " ORDER BY (c.status = 'open') DESC, c.created_at DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$complaints = $stmt->fetchAll();

$pageTitle = 'Customer Complaints';
$activeNav = 'complaints';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<section class="card">
    <div class="toolbar">
        <div>
            <h2 class="card-title">Customer Complaints &amp; Resolution Queue</h2>
            <p class="card-subtitle">Review transaction disputes, send replies, and mark issues resolved.</p>
        </div>

        <form method="GET" action="<?= appUrl('admin/complaints.php') ?>" class="filter-row">
            <select class="form-control" name="status" style="width: auto; padding-top: 8px; padding-bottom: 8px;" onchange="this.form.submit()">
                <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>All Complaints</option>
                <option value="open" <?= $statusFilter === 'open' ? 'selected' : '' ?>>Open Only</option>
                <option value="resolved" <?= $statusFilter === 'resolved' ? 'selected' : '' ?>>Resolved Only</option>
            </select>
        </form>
    </div>

    <?php if (empty($complaints)): ?>
        <div class="empty-state">
            <h4>No complaints found</h4>
            <p>All customer complaints matching this filter have been handled.</p>
        </div>
    <?php else: ?>
        <div class="stack-md">
            <?php foreach ($complaints as $c): ?>
                <div class="summary-list" style="margin-top: 0; padding: 16px;">
                    <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; flex-wrap: wrap;">
                        <div>
                            <strong style="color: var(--heading); font-size: 0.96rem;">#<?= (int) $c['complaint_id'] ?> · <?= e($c['subject']) ?></strong>
                            <div style="font-size: 0.8rem; color: var(--muted); margin-top: 2px;">
                                From <?= e($c['user_name']) ?> (<?= e($c['user_email']) ?>)
                                <?php if ($c['transaction_ref']): ?>
                                    &middot; Tx Ref: <span class="mono"><?= e($c['transaction_ref']) ?></span>
                                <?php endif; ?>
                                &middot; <?= e(formatDateTime($c['created_at'])) ?>
                            </div>
                        </div>
                        <span class="badge badge-<?= e($c['status']) ?>"><?= e($c['status']) ?></span>
                    </div>

                    <p style="margin: 8px 0 10px; font-size: 0.88rem;"><?= e($c['message']) ?></p>

                    <form method="POST" action="<?= appUrl('admin/complaints.php') ?>" class="stack-md" style="gap: 10px;">
                        <?= csrfField() ?>
                        <input type="hidden" name="complaint_id" value="<?= (int) $c['complaint_id'] ?>">
                        <input type="hidden" name="status" value="resolved">
                        <textarea class="form-control" name="admin_reply" rows="2"
                                  placeholder="Write official resolution reply..." required><?= e($c['admin_reply'] ?? '') ?></textarea>
                        <div style="display: flex; justify-content: flex-end; gap: 8px;">
                            <button type="submit" class="btn btn-emerald btn-sm">
                                <?= svgIcon('check', 'icon-xs') ?> <?= $c['status'] === 'resolved' ? 'Update Reply' : 'Reply & Mark Resolved' ?>
                            </button>
                        </div>
                    </form>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
