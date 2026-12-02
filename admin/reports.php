<?php
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';

$user = requireAdmin();
$pdo = getDbConnection();

// User count, daily transaction volume, and failed payments
$userSummary = $pdo->query(
    "SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN role = 'customer' THEN 1 ELSE 0 END) AS customers,
        SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active_cnt,
        SUM(CASE WHEN status = 'blocked' THEN 1 ELSE 0 END) AS blocked_cnt
     FROM users"
)->fetch();

$dailyStmt = $pdo->query(
    "SELECT DATE(created_at) AS tx_date,
            COUNT(*) AS total_count,
            COALESCE(SUM(CASE WHEN status = 'completed' THEN amount ELSE 0 END), 0) AS completed_vol,
            SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) AS failed_count,
            COALESCE(SUM(CASE WHEN status = 'failed' THEN amount ELSE 0 END), 0) AS failed_vol
     FROM transactions
     WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 13 DAY)
     GROUP BY DATE(created_at)
     ORDER BY tx_date DESC"
);
$dailyRows = $dailyStmt->fetchAll();

$failedStmt = $pdo->query(
    "SELECT t.*, u.name AS user_name, u.email AS user_email
     FROM transactions t
     LEFT JOIN users u ON u.user_id = COALESCE(t.sender_id, t.receiver_id)
     WHERE t.status = 'failed'
     ORDER BY t.created_at DESC LIMIT 15"
);
$failedPayments = $failedStmt->fetchAll();

// Unusual activity detection
$flags = getFlaggedActivities($pdo);

$pageTitle = 'Reports & Flagged Activity';
$activeNav = 'reports';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="stack-lg">
    <!-- User Summary KPIs -->
    <section class="grid-4">
        <div class="stat-card">
            <div>
                <div class="stat-label">Total Accounts</div>
                <div class="stat-value"><?= (int) $userSummary['total'] ?></div>
                <div class="stat-note"><?= (int) $userSummary['customers'] ?> customers</div>
            </div>
            <div class="stat-icon navy"><?= svgIcon('users', 'icon-md') ?></div>
        </div>
        <div class="stat-card">
            <div>
                <div class="stat-label">Active Accounts</div>
                <div class="stat-value" style="color: var(--emerald);"><?= (int) $userSummary['active_cnt'] ?></div>
                <div class="stat-note">In good standing</div>
            </div>
            <div class="stat-icon emerald"><?= svgIcon('check', 'icon-md') ?></div>
        </div>
        <div class="stat-card">
            <div>
                <div class="stat-label">Blocked Accounts</div>
                <div class="stat-value" style="color: var(--danger);"><?= (int) $userSummary['blocked_cnt'] ?></div>
                <div class="stat-note">Suspended by admin</div>
            </div>
            <div class="stat-icon danger"><?= svgIcon('shield', 'icon-md') ?></div>
        </div>
        <div class="stat-card">
            <div>
                <div class="stat-label">Flagged Alerts</div>
                <div class="stat-value"><?= count($flags) ?></div>
                <div class="stat-note">Unusual activity items</div>
            </div>
            <div class="stat-icon amber"><?= svgIcon('alert', 'icon-md') ?></div>
        </div>
    </section>

    <!-- Flagged Unusual Activity -->
    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Flagged Unusual Activity Monitor</h2>
                <p class="card-subtitle">Automatically flags rapid transfers (&ge; 3/hour), high-value transactions (&ge; ₹10,000), and repeated failed logins.</p>
            </div>
        </div>

        <?php if (empty($flags)): ?>
            <div class="alert alert-success" style="margin-bottom: 0;">
                <span class="alert-dot"></span>
                <span>No suspicious or unusual activity patterns detected right now.</span>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Severity</th>
                            <th>Trigger Rule</th>
                            <th>Account</th>
                            <th>Details</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($flags as $f): ?>
                            <tr>
                                <td><span class="badge badge-<?= $f['severity'] === 'high' ? 'blocked' : 'processing' ?>"><?= e(strtoupper($f['severity'])) ?></span></td>
                                <td style="font-weight: 600; color: var(--heading);"><?= e($f['rule']) ?></td>
                                <td><?= e($f['user']) ?></td>
                                <td style="color: var(--muted);"><?= e($f['detail']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <!-- Daily Transaction Volume & Failed Payments -->
    <div class="grid-2">
        <section class="card">
            <div class="card-header">
                <div>
                    <h3 class="card-title">Daily Transaction Volume</h3>
                    <p class="card-subtitle">Day-by-day summary of transaction count, completed volume, and failures</p>
                </div>
            </div>

            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Tx Count</th>
                            <th>Failed</th>
                            <th class="text-right">Completed Vol</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($dailyRows as $d): ?>
                            <tr>
                                <td style="font-weight: 600;"><?= e(formatDateOnly($d['tx_date'])) ?></td>
                                <td><?= (int) $d['total_count'] ?></td>
                                <td>
                                    <?php if ((int) $d['failed_count'] > 0): ?>
                                        <span class="badge badge-failed"><?= (int) $d['failed_count'] ?> (<?= e(formatCurrency($d['failed_vol'])) ?>)</span>
                                    <?php else: ?>
                                        <span style="color: var(--muted);">0</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-right" style="font-weight: 700; color: var(--emerald);"><?= e(formatCurrency($d['completed_vol'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="card">
            <div class="card-header">
                <div>
                    <h3 class="card-title">Failed Payments Log</h3>
                    <p class="card-subtitle">Failed transactions and bank rejections (auto-refunded)</p>
                </div>
            </div>

            <?php if (empty($failedPayments)): ?>
                <div class="empty-state">
                    <h4>Zero failed payments</h4>
                    <p>No failed transactions have occurred.</p>
                </div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Ref ID</th>
                                <th>User</th>
                                <th>Type</th>
                                <th class="text-right">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($failedPayments as $fp): ?>
                                <tr>
                                    <td class="mono"><?= e($fp['reference_id']) ?></td>
                                    <td><?= e($fp['user_name'] ?: '—') ?></td>
                                    <td><span class="badge badge-<?= e($fp['type']) ?>"><?= e($fp['type']) ?></span></td>
                                    <td class="text-right" style="font-weight: 700; color: var(--danger);"><?= e(formatCurrency($fp['amount'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
