<?php
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';

$user = requireCustomer();
$pdo = getDbConnection();
$userId = (int) $user['user_id'];

$balance = getCustomerWalletBalance($pdo, $userId);

$summaryStmt = $pdo->prepare(
    "SELECT
        COALESCE(SUM(CASE WHEN type = 'deposit' AND receiver_id = ? THEN amount ELSE 0 END), 0) AS total_added,
        COALESCE(SUM(CASE WHEN type = 'transfer' AND sender_id = ? THEN amount ELSE 0 END), 0) AS total_sent,
        COALESCE(SUM(CASE WHEN type = 'withdrawal' AND sender_id = ? THEN amount ELSE 0 END), 0) AS total_withdrawn
     FROM transactions
     WHERE status = 'completed'"
);
$summaryStmt->execute([$userId, $userId, $userId]);
$summary = $summaryStmt->fetch() ?: ['total_added' => 0, 'total_sent' => 0, 'total_withdrawn' => 0];

$recentStmt = $pdo->prepare(
    "SELECT t.*, s.name AS sender_name, r.name AS receiver_name
     FROM transactions t
     LEFT JOIN users s ON s.user_id = t.sender_id
     LEFT JOIN users r ON r.user_id = t.receiver_id
     WHERE t.sender_id = ? OR t.receiver_id = ?
     ORDER BY t.created_at DESC, t.transaction_id DESC
     LIMIT 5"
);
$recentStmt->execute([$userId, $userId]);
$recentTransactions = $recentStmt->fetchAll();

$cardsStmt = $pdo->prepare(
    'SELECT card_id, bank_name, cardholder_name, masked_number, expiry_date, card_theme, status
     FROM cards
     WHERE user_id = ?
     ORDER BY (status = "active") DESC, created_at DESC
     LIMIT 3'
);
$cardsStmt->execute([$userId]);
$cards = $cardsStmt->fetchAll();

$days = [];
for ($i = 6; $i >= 0; $i--) {
    $dateKey = date('Y-m-d', strtotime("-{$i} days"));
    $days[$dateKey] = [
        'label'   => date('D', strtotime($dateKey)),
        'inflow'  => 0.0,
        'outflow' => 0.0,
    ];
}

$chartStmt = $pdo->prepare(
    "SELECT DATE(created_at) AS tx_date, type, sender_id, receiver_id, amount
     FROM transactions
     WHERE status = 'completed'
       AND created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
       AND (sender_id = ? OR receiver_id = ?)"
);
$chartStmt->execute([$userId, $userId]);
foreach ($chartStmt->fetchAll() as $row) {
    $d = $row['tx_date'];
    if (!isset($days[$d])) {
        continue;
    }
    $amt = (float) $row['amount'];
    if ($row['type'] === 'deposit' || ($row['type'] === 'transfer' && (int) $row['receiver_id'] === $userId)) {
        $days[$d]['inflow'] += $amt;
    } else {
        $days[$d]['outflow'] += $amt;
    }
}

$maxChartVal = 100.0;
foreach ($days as $day) {
    $maxChartVal = max($maxChartVal, $day['inflow'], $day['outflow']);
}

$pageTitle = 'Dashboard';
$activeNav = 'dashboard';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="stack-lg">
    <div class="welcome-row">
        <div>
            <h2 class="welcome-heading">Welcome back, <?= e($user['name']) ?></h2>
            <p class="welcome-sub">
                Linked Bank:
                <strong><?= $user['bank_name'] ? e($user['bank_name'] . ' (' . $user['bank_account_masked'] . ')') : 'Not linked' ?></strong>
                <?php if ($user['upi_id']): ?>
                    &middot; UPI: <span class="mono"><?= e($user['upi_id']) ?></span>
                <?php endif; ?>
            </p>
        </div>
        <a href="<?= appUrl('customer/transactions.php') ?>" class="btn btn-outline btn-sm">
            <?= svgIcon('list', 'icon-xs') ?> View All Transactions
        </a>
    </div>

    <section class="wallet-hero">
        <div>
            <div class="wallet-label-row">
                <span>Available Wallet Balance</span>
                <button type="button" id="balanceToggleBtn" class="balance-toggle-btn" title="Show or hide balance">
                    <?= svgIcon('eye', 'icon-xs') ?>
                    <span data-toggle-label>Hide</span>
                </button>
            </div>
            <div id="walletBalanceValue" class="wallet-amount" data-real-value="<?= e(formatCurrency($balance)) ?>">
                <?= e(formatCurrency($balance)) ?>
            </div>
            <div class="wallet-meta">
                Account Holder: <?= e($user['name']) ?> &middot; Simulated INR Wallet
            </div>
        </div>

        <div class="quick-actions">
            <a href="<?= appUrl('customer/add-money.php') ?>" class="btn btn-emerald">
                <?= svgIcon('plus-circle', 'icon-sm') ?> Add Money
            </a>
            <a href="<?= appUrl('customer/send-money.php') ?>" class="btn btn-ghost-light">
                <?= svgIcon('send', 'icon-sm') ?> Send Money
            </a>
            <a href="<?= appUrl('customer/withdraw.php') ?>" class="btn btn-ghost-light">
                <?= svgIcon('arrow-down-circle', 'icon-sm') ?> Withdraw
            </a>
        </div>
    </section>

    <section class="grid-3">
        <div class="stat-card">
            <div>
                <div class="stat-label">Total Money Added</div>
                <div class="stat-value"><?= e(formatCurrency($summary['total_added'])) ?></div>
                <div class="stat-note">Fetched from connected bank</div>
            </div>
            <div class="stat-icon emerald"><?= svgIcon('plus-circle', 'icon-md') ?></div>
        </div>

        <div class="stat-card">
            <div>
                <div class="stat-label">Total Money Sent</div>
                <div class="stat-value"><?= e(formatCurrency($summary['total_sent'])) ?></div>
                <div class="stat-note">P2P, UPI, QR &amp; Card transfers</div>
            </div>
            <div class="stat-icon navy"><?= svgIcon('send', 'icon-md') ?></div>
        </div>

        <div class="stat-card">
            <div>
                <div class="stat-label">Total Money Withdrawn</div>
                <div class="stat-value"><?= e(formatCurrency($summary['total_withdrawn'])) ?></div>
                <div class="stat-note">Withdrawn to connected bank</div>
            </div>
            <div class="stat-icon amber"><?= svgIcon('arrow-down-circle', 'icon-md') ?></div>
        </div>
    </section>

    <section class="grid-main-side">
        <div class="card">
            <div class="card-header">
                <div>
                    <h3 class="card-title">Transaction Activity (Last 7 Days)</h3>
                    <p class="card-subtitle">Daily inflow (deposits &amp; received) vs outflow (sent &amp; withdrawals)</p>
                </div>
            </div>

            <div class="chart-legend">
                <span><span class="legend-dot" style="background: #16A36A;"></span>Inflow</span>
                <span><span class="legend-dot" style="background: #142B4A;"></span>Outflow</span>
            </div>

            <div class="chart-box">
                <svg viewBox="0 0 560 190" width="100%" height="190" role="img" aria-label="7-day transaction activity chart">
                    <?php
                    $barAreaHeight = 140;
                    $baseY = 155;
                    $colWidth = 76;
                    $idx = 0;
                    foreach ($days as $day):
                        $x = 24 + ($idx * $colWidth);
                        $inH = max(4, (int) round(($day['inflow'] / $maxChartVal) * $barAreaHeight));
                        $outH = max(4, (int) round(($day['outflow'] / $maxChartVal) * $barAreaHeight));
                        if ($day['inflow'] == 0.0) $inH = 3;
                        if ($day['outflow'] == 0.0) $outH = 3;
                    ?>
                        <line x1="<?= $x - 8 ?>" y1="<?= $baseY ?>" x2="<?= $x + 54 ?>" y2="<?= $baseY ?>" stroke="rgba(148,163,184,0.3)" stroke-width="1"/>
                        <rect x="<?= $x ?>" y="<?= $baseY - $inH ?>" width="18" height="<?= $inH ?>" rx="4" fill="#16A36A">
                            <title><?= e($day['label']) ?> Inflow: <?= e(formatCurrency($day['inflow'])) ?></title>
                        </rect>
                        <rect x="<?= $x + 24 ?>" y="<?= $baseY - $outH ?>" width="18" height="<?= $outH ?>" rx="4" fill="#142B4A">
                            <title><?= e($day['label']) ?> Outflow: <?= e(formatCurrency($day['outflow'])) ?></title>
                        </rect>
                        <text x="<?= $x + 21 ?>" y="176" text-anchor="middle" font-size="11" fill="#64748B" font-weight="600"><?= e($day['label']) ?></text>
                    <?php $idx++; endforeach; ?>
                </svg>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div>
                    <h3 class="card-title">My Linked Cards</h3>
                    <p class="card-subtitle">Existing bank cards in wallet</p>
                </div>
                <a href="<?= appUrl('customer/cards.php') ?>" class="btn btn-outline btn-sm">Manage Cards</a>
            </div>

            <?php if (empty($cards)): ?>
                <div class="empty-state" style="padding: 24px 12px;">
                    <p>No cards linked yet.</p>
                    <a href="<?= appUrl('customer/cards.php') ?>" class="btn btn-primary btn-sm">Add Existing Card</a>
                </div>
            <?php else: ?>
                <div class="stack-md">
                    <?php $first = $cards[0]; ?>
                    <div class="virtual-card theme-<?= e($first['card_theme']) ?> <?= $first['status'] === 'frozen' ? 'is-frozen' : '' ?>" style="min-height: 165px; padding: 18px;">
                        <div class="vcard-top">
                            <span class="vcard-brand"><?= svgIcon('bank', 'icon-sm') ?> <?= e($first['bank_name']) ?></span>
                            <span class="badge badge-<?= e($first['status']) ?>"><?= e($first['status']) ?></span>
                        </div>
                        <div class="vcard-number" style="font-size: 1.05rem; margin: 14px 0;"><?= e($first['masked_number']) ?></div>
                        <div class="vcard-bottom">
                            <div>
                                <div class="vcard-label">Cardholder</div>
                                <div class="vcard-value" style="font-size: 0.84rem;"><?= e($first['cardholder_name']) ?></div>
                            </div>
                            <div>
                                <div class="vcard-label">Expires</div>
                                <div class="vcard-value" style="font-size: 0.84rem;"><?= e($first['expiry_date']) ?></div>
                            </div>
                            <div class="vcard-emblem">
                                <span class="emblem-circle"></span>
                                <span class="emblem-circle second"></span>
                            </div>
                        </div>
                    </div>

                    <?php foreach (array_slice($cards, 1) as $c): ?>
                        <div class="card-list-item" onclick="window.location='<?= appUrl('customer/cards.php?card_id=' . (int) $c['card_id']) ?>'">
                            <div>
                                <div style="font-weight: 600; font-size: 0.86rem;"><?= e($c['bank_name']) ?> &middot; <?= e($c['masked_number']) ?></div>
                                <div style="font-size: 0.76rem; color: var(--muted);">Exp <?= e($c['expiry_date']) ?></div>
                            </div>
                            <span class="badge badge-<?= e($c['status']) ?>"><?= e($c['status']) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <section class="card">
        <div class="card-header">
            <div>
                <h3 class="card-title">Recent Transactions</h3>
                <p class="card-subtitle">Click any transaction row to view, print, or download its receipt</p>
            </div>
            <a href="<?= appUrl('customer/transactions.php') ?>" class="btn btn-outline btn-sm">Full History</a>
        </div>

        <?php if (empty($recentTransactions)): ?>
            <div class="empty-state">
                <h4>No transactions yet</h4>
                <p>Fetch funds from your connected bank or send a transfer to get started.</p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Reference ID</th>
                            <th>Type</th>
                            <th>Method</th>
                            <th>Party / Detail</th>
                            <th>Date &amp; Time</th>
                            <th class="text-right">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentTransactions as $tx):
                            $isCredit = $tx['type'] === 'deposit' || ($tx['type'] === 'transfer' && (int) $tx['receiver_id'] === $userId);
                            $party = $tx['payment_detail'] ?: 'Simulated System';
                            if ($tx['type'] === 'transfer' && $tx['receiver_id']) {
                                $party = $isCredit
                                    ? 'From ' . ($tx['sender_name'] ?? 'Customer')
                                    : 'To ' . ($tx['receiver_name'] ?? 'Customer');
                            }
                            $receiptPayload = [
                                'reference_id'   => $tx['reference_id'],
                                'type'           => $tx['type'],
                                'payment_method' => $tx['payment_method'] ?? 'p2p',
                                'sender'         => $tx['sender_name'] ?: ($tx['payment_detail'] ?: 'Connected Bank'),
                                'receiver'       => $tx['receiver_name'] ?: ($tx['payment_detail'] ?: 'External Target'),
                                'note'           => $tx['note'] ?: '—',
                                'date'           => formatDateTime($tx['created_at']),
                                'status'         => $tx['status'],
                                'amount'         => (float) $tx['amount'],
                                'is_credit'      => $isCredit,
                                'sign'           => $isCredit ? '+' : '-',
                            ];
                        ?>
                            <tr class="clickable-row"
                                data-tx="<?= htmlspecialchars(json_encode($receiptPayload), ENT_QUOTES, 'UTF-8') ?>"
                                onclick="openReceiptFromRow(this)"
                                title="Click to view, print, or download receipt">
                                <td class="mono"><?= e($tx['reference_id']) ?></td>
                                <td><span class="badge badge-<?= e($tx['type']) ?>"><?= e($tx['type']) ?></span></td>
                                <td><span class="badge badge-customer" style="text-transform: uppercase;"><?= e($tx['payment_method'] ?? 'p2p') ?></span></td>
                                <td><?= e($party) ?></td>
                                <td style="color: var(--muted);"><?= e(formatDateTime($tx['created_at'])) ?></td>
                                <td class="text-right <?= $isCredit ? 'amt-credit' : 'amt-debit' ?>">
                                    <?= $isCredit ? '+' : '-' ?><?= e(formatCurrency($tx['amount'])) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
