<?php
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';

$user = requireAdmin();
$pdo = getDbConnection();

// KPI queries
$userStats = $pdo->query(
    "SELECT
        COUNT(*) AS total_users,
        SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active_users,
        SUM(CASE WHEN status = 'blocked' THEN 1 ELSE 0 END) AS blocked_users
     FROM users"
)->fetch();

$walletStats = $pdo->query(
    'SELECT COALESCE(SUM(balance), 0) AS total_balance, COUNT(*) AS wallet_count FROM wallets'
)->fetch();

$txStats = $pdo->query(
    "SELECT
        COUNT(*) AS total_tx,
        COALESCE(SUM(CASE WHEN type = 'deposit' THEN amount ELSE 0 END), 0) AS deposit_vol,
        COALESCE(SUM(CASE WHEN type = 'transfer' THEN amount ELSE 0 END), 0) AS transfer_vol,
        COALESCE(SUM(CASE WHEN type = 'withdrawal' THEN amount ELSE 0 END), 0) AS withdrawal_vol,
        SUM(CASE WHEN type = 'deposit' THEN 1 ELSE 0 END) AS deposit_cnt,
        SUM(CASE WHEN type = 'transfer' THEN 1 ELSE 0 END) AS transfer_cnt,
        SUM(CASE WHEN type = 'withdrawal' THEN 1 ELSE 0 END) AS withdrawal_cnt
     FROM transactions"
)->fetch();

$recentTx = $pdo->query(
    "SELECT t.*, s.name AS sender_name, s.email AS sender_email,
            r.name AS receiver_name, r.email AS receiver_email
     FROM transactions t
     LEFT JOIN users s ON s.user_id = t.sender_id
     LEFT JOIN users r ON r.user_id = t.receiver_id
     ORDER BY t.created_at DESC, t.transaction_id DESC
     LIMIT 6"
)->fetchAll();

$openComplaints = (int) $pdo->query("SELECT COUNT(*) FROM complaints WHERE status = 'open'")->fetchColumn();
$flaggedActivities = getFlaggedActivities($pdo);

$maxVol = max(
    100.0,
    (float) $txStats['deposit_vol'],
    (float) $txStats['transfer_vol'],
    (float) $txStats['withdrawal_vol']
);

$pageTitle = 'Admin Dashboard';
$activeNav = 'dashboard';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="stack-lg">
    <div class="welcome-row">
        <div>
            <h2 class="welcome-heading">Administrator Overview</h2>
            <p class="welcome-sub">Monitor registered users, platform liquidity, and simulated transaction activity.</p>
        </div>
        <a href="<?= appUrl('admin/transactions.php') ?>" class="btn btn-outline btn-sm">
            <?= svgIcon('list', 'icon-xs') ?> View All Transactions
        </a>
    </div>

    <!-- Summary KPIs -->
    <section class="grid-4">
        <div class="stat-card">
            <div>
                <div class="stat-label">Total Registered Users</div>
                <div class="stat-value"><?= (int) $userStats['total_users'] ?></div>
                <div class="stat-note">Active: <?= (int) $userStats['active_users'] ?> &middot; Blocked: <?= (int) $userStats['blocked_users'] ?></div>
            </div>
            <div class="stat-icon navy"><?= svgIcon('users', 'icon-md') ?></div>
        </div>

        <div class="stat-card">
            <div>
                <div class="stat-label">Active vs Blocked</div>
                <div class="stat-value"><?= (int) $userStats['active_users'] ?> <span style="font-size: 1rem; color: var(--muted); font-weight: 600;">/ <?= (int) $userStats['blocked_users'] ?></span></div>
                <div class="stat-note">Active accounts vs blocked accounts</div>
            </div>
            <div class="stat-icon danger"><?= svgIcon('shield', 'icon-md') ?></div>
        </div>

        <div class="stat-card">
            <div>
                <div class="stat-label">Total Wallet Balance</div>
                <div class="stat-value" style="color: var(--emerald);"><?= e(formatCurrency($walletStats['total_balance'])) ?></div>
                <div class="stat-note">Across <?= (int) $walletStats['wallet_count'] ?> customer wallets</div>
            </div>
            <div class="stat-icon emerald"><?= svgIcon('wallet', 'icon-md') ?></div>
        </div>

        <div class="stat-card">
            <div>
                <div class="stat-label">Total Transactions</div>
                <div class="stat-value"><?= (int) $txStats['total_tx'] ?></div>
                <div class="stat-note"><?= (int) $txStats['transfer_cnt'] ?> transfers &middot; <?= (int) $txStats['deposit_cnt'] ?> deposits</div>
            </div>
            <div class="stat-icon amber"><?= svgIcon('list', 'icon-md') ?></div>
        </div>
    </section>

    <!-- Chart + Quick Admin Actions -->
    <section class="grid-main-side">
        <div class="card">
            <div class="card-header">
                <div>
                    <h3 class="card-title">Transaction Volume by Type</h3>
                    <p class="card-subtitle">Cumulative simulated INR volume across all platform operations</p>
                </div>
            </div>

            <?php
            $bars = [
                ['label' => 'Deposits',    'vol' => (float) $txStats['deposit_vol'],    'cnt' => (int) $txStats['deposit_cnt'],    'color' => '#16A36A'],
                ['label' => 'Transfers',   'vol' => (float) $txStats['transfer_vol'],   'cnt' => (int) $txStats['transfer_cnt'],   'color' => '#142B4A'],
                ['label' => 'Withdrawals', 'vol' => (float) $txStats['withdrawal_vol'], 'cnt' => (int) $txStats['withdrawal_cnt'], 'color' => '#D97706'],
            ];
            ?>
            <div class="stack-md">
                <?php foreach ($bars as $b):
                    $pct = (int) round(($b['vol'] / $maxVol) * 100);
                ?>
                    <div>
                        <div style="display: flex; justify-content: space-between; font-size: 0.85rem; margin-bottom: 6px;">
                            <span style="font-weight: 600; color: var(--navy);"><?= e($b['label']) ?> (<?= $b['cnt'] ?>)</span>
                            <span style="font-weight: 700; color: var(--text);"><?= e(formatCurrency($b['vol'])) ?></span>
                        </div>
                        <div style="height: 12px; background: var(--bg); border-radius: 999px; overflow: hidden; border: 1px solid var(--border);">
                            <div style="height: 100%; width: <?= max(3, $pct) ?>%; background: <?= $b['color'] ?>; border-radius: 999px;"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="card stack-md">
            <div>
                <h3 class="card-title">Administrative Controls</h3>
                <p class="card-subtitle">Quick links to platform oversight modules</p>
            </div>
            <a href="<?= appUrl('admin/users.php') ?>" class="btn btn-primary" style="justify-content: flex-start;">
                <?= svgIcon('users', 'icon-sm') ?> Manage Users (Block / Unblock)
            </a>
            <a href="<?= appUrl('admin/wallets.php') ?>" class="btn btn-outline" style="justify-content: flex-start;">
                <?= svgIcon('wallet', 'icon-sm') ?> View Wallet Balances
            </a>
            <a href="<?= appUrl('admin/transactions.php') ?>" class="btn btn-outline" style="justify-content: flex-start;">
                <?= svgIcon('list', 'icon-sm') ?> Audit All Transactions
            </a>
            <a href="<?= appUrl('admin/complaints.php') ?>" class="btn btn-outline" style="justify-content: space-between;">
                <span style="display: inline-flex; align-items: center; gap: 8px;"><?= svgIcon('message', 'icon-sm') ?> Handle Complaints</span>
                <span class="badge badge-<?= $openComplaints > 0 ? 'open' : 'resolved' ?>"><?= $openComplaints ?> open</span>
            </a>
            <a href="<?= appUrl('admin/reports.php') ?>" class="btn btn-outline" style="justify-content: space-between;">
                <span style="display: inline-flex; align-items: center; gap: 8px;"><?= svgIcon('chart', 'icon-sm') ?> Reports &amp; Unusual Flags</span>
                <span class="badge badge-<?= count($flaggedActivities) > 0 ? 'failed' : 'completed' ?>"><?= count($flaggedActivities) ?> flag(s)</span>
            </a>
        </div>
    </section>

    <!-- Recent Transaction Activity -->
    <section class="card">
        <div class="card-header">
            <div>
                <h3 class="card-title">Recent Transaction Activity</h3>
                <p class="card-subtitle">Latest platform-wide simulated financial operations</p>
            </div>
        </div>

        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Reference ID</th>
                        <th>Sender</th>
                        <th>Receiver</th>
                        <th>Type</th>
                        <th>Date &amp; Time</th>
                        <th>Status</th>
                        <th class="text-right">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recentTx as $tx): ?>
                        <tr>
                            <td class="mono"><?= e($tx['reference_id']) ?></td>
                            <td><?= e($tx['sender_name'] ?: 'Simulated System') ?></td>
                            <td><?= e($tx['receiver_name'] ?: 'Simulated Cash-Out') ?></td>
                            <td><span class="badge badge-<?= e($tx['type']) ?>"><?= e($tx['type']) ?></span></td>
                            <td style="color: var(--muted);"><?= e(formatDateTime($tx['created_at'])) ?></td>
                            <td><span class="badge badge-<?= e($tx['status']) ?>"><?= e($tx['status']) ?></span></td>
                            <td class="text-right" style="font-weight: 700; color: var(--navy);"><?= e(formatCurrency($tx['amount'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
