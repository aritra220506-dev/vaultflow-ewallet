<?php
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';

$user = requireAdmin();
$admin = $user;
$pdo = getDbConnection();

$search = trim($_GET['search'] ?? '');

$sql = "SELECT u.user_id, u.name, u.email, u.status, u.created_at,
               w.wallet_id, w.balance, w.updated_at
        FROM users u
        INNER JOIN wallets w ON w.user_id = u.user_id
        WHERE u.role = 'customer'";
$params = [];

if ($search !== '') {
    $like = '%' . $search . '%';
    $sql .= ' AND (u.name LIKE ? OR u.email LIKE ? OR CAST(u.user_id AS CHAR) = ? OR CAST(w.wallet_id AS CHAR) = ?)';
    array_push($params, $like, $like, $search, $search);
}

$sql .= ' ORDER BY w.balance DESC, u.user_id ASC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$wallets = $stmt->fetchAll();

$totalDisplayed = 0.0;
foreach ($wallets as $w) {
    $totalDisplayed += (float) $w['balance'];
}

$pageTitle = 'Wallet Management';
$activeNav = 'wallets';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<section class="card">
    <div class="toolbar">
        <div>
            <h2 class="card-title">Customer Wallets Directory (Read-Only)</h2>
            <p class="card-subtitle">
                Showing <?= count($wallets) ?> customer wallet(s) &middot; Total Liquidity:
                <strong style="color: var(--emerald);"><?= e(formatCurrency($totalDisplayed)) ?></strong>
            </p>
        </div>

        <form method="GET" action="<?= appUrl('admin/wallets.php') ?>" class="filter-row">
            <div class="search-box">
                <?= svgIcon('search', 'icon-xs') ?>
                <input class="form-control" type="text" name="search" value="<?= e($search) ?>"
                       placeholder="Search user name, email, wallet ID...">
            </div>
            <button type="submit" class="btn btn-primary btn-sm">Search</button>
            <?php if ($search !== ''): ?>
                <a href="<?= appUrl('admin/wallets.php') ?>" class="btn btn-outline btn-sm">Reset</a>
            <?php endif; ?>
        </form>
    </div>

    <?php if (empty($wallets)): ?>
        <div class="empty-state">
            <h4>No wallets match your search</h4>
            <p>Try a different customer name or email address.</p>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>User ID</th>
                        <th>Wallet ID</th>
                        <th>Customer Name</th>
                        <th>Email</th>
                        <th>Account Status</th>
                        <th>Last Updated</th>
                        <th class="text-right">Current Balance</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($wallets as $w): ?>
                        <tr>
                            <td class="mono">#<?= (int) $w['user_id'] ?></td>
                            <td class="mono">#W-<?= (int) $w['wallet_id'] ?></td>
                            <td style="font-weight: 600; color: var(--navy);"><?= e($w['name']) ?></td>
                            <td><?= e($w['email']) ?></td>
                            <td><span class="badge badge-<?= e($w['status']) ?>"><?= e($w['status']) ?></span></td>
                            <td style="color: var(--muted);"><?= e(formatDateTime($w['updated_at'])) ?></td>
                            <td class="text-right" style="font-weight: 700; color: var(--emerald);">
                                <?= e(formatCurrency($w['balance'])) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <div class="alert alert-info" style="margin-top: 18px; margin-bottom: 0;">
        <span class="alert-dot"></span>
        <span><strong>Audit Integrity:</strong> Manual wallet balance editing is disabled by design. All balance changes occur strictly through logged, transactional deposits, transfers, or withdrawals.</span>
    </div>
</section>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
