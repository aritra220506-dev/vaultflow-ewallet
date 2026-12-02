<?php
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';

$user = requireAdmin();
$admin = $user;
$pdo = getDbConnection();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf('admin/users.php');
    $targetId = (int) ($_POST['user_id'] ?? 0);
    $newStatus = ($_POST['new_status'] ?? '') === 'blocked' ? 'blocked' : 'active';

    if ($targetId === (int) $admin['user_id']) {
        setFlash('error', 'Administrators cannot block their own account.');
        redirect('admin/users.php');
    }

    $stmt = $pdo->prepare('SELECT user_id, name, role FROM users WHERE user_id = ? LIMIT 1');
    $stmt->execute([$targetId]);
    $target = $stmt->fetch();

    if (!$target) {
        setFlash('error', 'Target user was not found.');
    } elseif ($target['role'] === 'admin') {
        setFlash('error', 'Administrator accounts cannot be blocked from this view.');
    } else {
        $upd = $pdo->prepare('UPDATE users SET status = ? WHERE user_id = ?');
        $upd->execute([$newStatus, $targetId]);
        setFlash(
            $newStatus === 'blocked' ? 'warning' : 'success',
            $target['name'] . ' has been ' . ($newStatus === 'blocked' ? 'blocked' : 'unblocked') . '.'
        );
    }
    redirect('admin/users.php');
}

$search = trim($_GET['search'] ?? '');
$statusFilter = strtolower(trim($_GET['status'] ?? 'all'));

// Never select password or payment_pin
$sql = 'SELECT u.user_id, u.name, u.email, u.mobile_number, u.role, u.status, u.bank_name, u.bank_account_masked, u.created_at, w.balance
        FROM users u
        LEFT JOIN wallets w ON w.user_id = u.user_id
        WHERE 1=1';
$params = [];

if (in_array($statusFilter, ['active', 'blocked'], true)) {
    $sql .= ' AND u.status = ?';
    $params[] = $statusFilter;
}

if ($search !== '') {
    $like = '%' . $search . '%';
    $sql .= ' AND (u.name LIKE ? OR u.email LIKE ? OR COALESCE(u.mobile_number, "") LIKE ? OR CAST(u.user_id AS CHAR) = ?)';
    array_push($params, $like, $like, $like, $search);
}

$sql .= ' ORDER BY u.user_id ASC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();

$pageTitle = 'Manage Users';
$activeNav = 'users';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<section class="card">
    <div class="toolbar">
        <div>
            <h2 class="card-title">Registered Users Directory</h2>
            <p class="card-subtitle">Search by name, email, or mobile number and view wallet status (PINs and passwords are never exposed).</p>
        </div>

        <form method="GET" action="<?= appUrl('admin/users.php') ?>" class="filter-row">
            <div class="search-box">
                <?= svgIcon('search', 'icon-xs') ?>
                <input class="form-control" type="text" name="search" value="<?= e($search) ?>"
                       placeholder="Search name, email, mobile...">
            </div>

            <select class="form-control" name="status" style="width: auto; padding-top: 8px; padding-bottom: 8px; font-size: 0.85rem;" onchange="this.form.submit()">
                <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>All Statuses</option>
                <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active</option>
                <option value="blocked" <?= $statusFilter === 'blocked' ? 'selected' : '' ?>>Blocked</option>
            </select>

            <button type="submit" class="btn btn-primary btn-sm">Search</button>
            <?php if ($search !== '' || $statusFilter !== 'all'): ?>
                <a href="<?= appUrl('admin/users.php') ?>" class="btn btn-outline btn-sm">Reset</a>
            <?php endif; ?>
        </form>
    </div>

    <?php if (empty($users)): ?>
        <div class="empty-state">
            <h4>No users found</h4>
            <p>Adjust your search term or status filter.</p>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>User ID</th>
                        <th>Name</th>
                        <th>Email &amp; Mobile</th>
                        <th>Role</th>
                        <th>Linked Bank</th>
                        <th>Wallet Balance</th>
                        <th>Account Status</th>
                        <th class="text-right">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $u): ?>
                        <tr>
                            <td class="mono">#<?= (int) $u['user_id'] ?></td>
                            <td style="font-weight: 600; color: var(--heading);"><?= e($u['name']) ?></td>
                            <td>
                                <div><?= e($u['email']) ?></div>
                                <div class="mono" style="font-size: 0.75rem; color: var(--muted);"><?= e($u['mobile_number'] ?: '—') ?></div>
                            </td>
                            <td><span class="badge badge-<?= e($u['role']) ?>"><?= e($u['role']) ?></span></td>
                            <td style="font-size: 0.8rem; color: var(--muted);"><?= $u['bank_name'] ? e($u['bank_name'] . ' (' . $u['bank_account_masked'] . ')') : '—' ?></td>
                            <td style="font-weight: 700; color: var(--emerald);"><?= $u['balance'] !== null ? e(formatCurrency($u['balance'])) : '—' ?></td>
                            <td><span class="badge badge-<?= e($u['status']) ?>"><?= e($u['status']) ?></span></td>
                            <td class="text-right">
                                <?php if ($u['role'] === 'admin'): ?>
                                    <span style="font-size: 0.78rem; color: var(--muted);">Protected</span>
                                <?php else:
                                    $isBlocked = $u['status'] === 'blocked';
                                    $nextStatus = $isBlocked ? 'active' : 'blocked';
                                ?>
                                    <form method="POST" action="<?= appUrl('admin/users.php') ?>" style="display: inline;" id="userActionForm_<?= (int) $u['user_id'] ?>">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="user_id" value="<?= (int) $u['user_id'] ?>">
                                        <input type="hidden" name="new_status" value="<?= $nextStatus ?>">
                                        <button type="button"
                                                class="btn btn-sm <?= $isBlocked ? 'btn-emerald' : 'btn-danger-soft' ?>"
                                                data-user-id="<?= (int) $u['user_id'] ?>"
                                                data-user-name="<?= e($u['name']) ?>"
                                                data-next-status="<?= e($nextStatus) ?>"
                                                onclick="confirmUserStatusChange(this.dataset.userId, this.dataset.userName, this.dataset.nextStatus)">
                                            <?= $isBlocked ? 'Unblock User' : 'Block User' ?>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<script>
function confirmUserStatusChange(userId, userName, nextStatus) {
    const blocking = nextStatus === 'blocked';
    openConfirmModal({
        title: blocking ? 'Block Customer Account' : 'Unblock Customer Account',
        htmlBody: blocking
            ? `<p>Are you sure you want to block <strong>${escapeHtml(userName)}</strong>? They will not be able to log in or receive transfers.</p>`
            : `<p>Restore active login and wallet access for <strong>${escapeHtml(userName)}</strong>?</p>`,
        confirmText: blocking ? 'Yes, Block User' : 'Yes, Unblock User',
        confirmClass: blocking ? 'btn-danger' : 'btn-emerald',
        onConfirm: () => document.getElementById('userActionForm_' + userId).submit(),
    });
}
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
