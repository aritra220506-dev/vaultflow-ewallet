<?php
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';

$user = requireCustomer();
$pdo = getDbConnection();
$userId = (int) $user['user_id'];

$search = trim($_GET['search'] ?? '');
$typeFilter = strtolower(trim($_GET['type'] ?? 'all'));
$statusFilter = strtolower(trim($_GET['status'] ?? 'all'));
$fromDate = trim($_GET['from_date'] ?? '');
$toDate = trim($_GET['to_date'] ?? '');

$allowedTypes = ['all', 'deposit', 'transfer', 'withdrawal', 'sent', 'received'];
if (!in_array($typeFilter, $allowedTypes, true)) {
    $typeFilter = 'all';
}
if (!in_array($statusFilter, ['all', 'completed', 'processing', 'failed'], true)) {
    $statusFilter = 'all';
}

$sql = "SELECT t.*,
               s.name AS sender_name, s.email AS sender_email,
               r.name AS receiver_name, r.email AS receiver_email
        FROM transactions t
        LEFT JOIN users s ON s.user_id = t.sender_id
        LEFT JOIN users r ON r.user_id = t.receiver_id
        WHERE (t.sender_id = ? OR t.receiver_id = ?)";
$params = [$userId, $userId];

if ($typeFilter === 'deposit') {
    $sql .= " AND t.type = 'deposit'";
} elseif ($typeFilter === 'withdrawal') {
    $sql .= " AND t.type = 'withdrawal'";
} elseif ($typeFilter === 'transfer') {
    $sql .= " AND t.type = 'transfer'";
} elseif ($typeFilter === 'sent') {
    $sql .= " AND t.type = 'transfer' AND t.sender_id = ?";
    $params[] = $userId;
} elseif ($typeFilter === 'received') {
    $sql .= " AND t.type = 'transfer' AND t.receiver_id = ?";
    $params[] = $userId;
}

if ($statusFilter !== 'all') {
    $sql .= " AND t.status = ?";
    $params[] = $statusFilter;
}

if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) {
    $sql .= " AND DATE(t.created_at) >= ?";
    $params[] = $fromDate;
} else {
    $fromDate = '';
}

if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate)) {
    $sql .= " AND DATE(t.created_at) <= ?";
    $params[] = $toDate;
} else {
    $toDate = '';
}

if ($search !== '') {
    $like = '%' . $search . '%';
    $sql .= " AND (t.reference_id LIKE ? OR COALESCE(t.payment_detail, '') LIKE ? OR COALESCE(t.note, '') LIKE ? OR COALESCE(s.name, '') LIKE ? OR COALESCE(r.name, '') LIKE ?)";
    array_push($params, $like, $like, $like, $like, $like);
}

$sql .= " ORDER BY t.created_at DESC, t.transaction_id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$transactions = $stmt->fetchAll();

$pageTitle = 'Transactions';
$activeNav = 'transactions';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<section class="card">
    <div class="toolbar" style="align-items: flex-start;">
        <div>
            <h2 class="card-title">Complete Transaction History</h2>
            <p class="card-subtitle">Click any transaction in the history below to view, print, or download its PDF/PNG receipt.</p>
        </div>
    </div>

    <form method="GET" action="<?= appUrl('customer/transactions.php') ?>" class="filter-row" style="margin-bottom: 18px;">
        <div class="search-box">
            <?= svgIcon('search', 'icon-xs') ?>
            <input class="form-control" type="text" name="search" value="<?= e($search) ?>"
                   placeholder="Search ref ID, name, UPI/QR...">
        </div>

        <select class="form-control" name="type" style="width: auto; padding-top: 8px; padding-bottom: 8px; font-size: 0.85rem;">
            <option value="all" <?= $typeFilter === 'all' ? 'selected' : '' ?>>All Types</option>
            <option value="deposit" <?= $typeFilter === 'deposit' ? 'selected' : '' ?>>Deposits</option>
            <option value="transfer" <?= $typeFilter === 'transfer' ? 'selected' : '' ?>>All Transfers</option>
            <option value="sent" <?= $typeFilter === 'sent' ? 'selected' : '' ?>>Transfers Sent</option>
            <option value="received" <?= $typeFilter === 'received' ? 'selected' : '' ?>>Transfers Received</option>
            <option value="withdrawal" <?= $typeFilter === 'withdrawal' ? 'selected' : '' ?>>Withdrawals</option>
        </select>

        <select class="form-control" name="status" style="width: auto; padding-top: 8px; padding-bottom: 8px; font-size: 0.85rem;">
            <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>All Statuses</option>
            <option value="completed" <?= $statusFilter === 'completed' ? 'selected' : '' ?>>Completed</option>
            <option value="processing" <?= $statusFilter === 'processing' ? 'selected' : '' ?>>Processing</option>
            <option value="failed" <?= $statusFilter === 'failed' ? 'selected' : '' ?>>Failed</option>
        </select>

        <input class="form-control" type="date" name="from_date" value="<?= e($fromDate) ?>" title="From date"
               style="width: auto; padding-top: 7px; padding-bottom: 7px; font-size: 0.83rem;">
        <input class="form-control" type="date" name="to_date" value="<?= e($toDate) ?>" title="To date"
               style="width: auto; padding-top: 7px; padding-bottom: 7px; font-size: 0.83rem;">

        <button type="submit" class="btn btn-primary btn-sm">Apply Filters</button>
        <?php if ($search !== '' || $typeFilter !== 'all' || $statusFilter !== 'all' || $fromDate !== '' || $toDate !== ''): ?>
            <a href="<?= appUrl('customer/transactions.php') ?>" class="btn btn-outline btn-sm">Reset</a>
        <?php endif; ?>
    </form>

    <?php if (empty($transactions)): ?>
        <div class="empty-state">
            <h4>No matching transactions</h4>
            <p>Try clearing your filters or perform a deposit or transfer to see records here.</p>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Reference ID</th>
                        <th>Type</th>
                        <th>Method</th>
                        <th>Sender / Source</th>
                        <th>Receiver / Target</th>
                        <th>Status</th>
                        <th>Date &amp; Time</th>
                        <th class="text-right">Amount</th>
                        <th class="text-right">Receipt</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($transactions as $tx):
                        $isCredit = $tx['type'] === 'deposit' || ($tx['type'] === 'transfer' && (int) $tx['receiver_id'] === $userId);
                        $senderLabel = $tx['sender_id']
                            ? ($tx['sender_name'] . ' (' . $tx['sender_email'] . ')')
                            : ($tx['payment_detail'] ?: 'Connected Bank');
                        $receiverLabel = $tx['receiver_id']
                            ? ($tx['receiver_name'] . ' (' . $tx['receiver_email'] . ')')
                            : ($tx['payment_detail'] ?: 'External Target');
                        $receiptPayload = [
                            'reference_id'   => $tx['reference_id'],
                            'type'           => $tx['type'],
                            'payment_method' => $tx['payment_method'] ?? 'p2p',
                            'sender'         => $senderLabel,
                            'receiver'       => $receiverLabel,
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
                            <td>
                                <?php if ($tx['sender_id']): ?>
                                    <div style="font-weight: 600;"><?= e($tx['sender_name']) ?></div>
                                    <div style="font-size: 0.76rem; color: var(--muted);"><?= e($tx['sender_email']) ?></div>
                                <?php else: ?>
                                    <span style="color: var(--muted);"><?= e($tx['payment_detail'] ?: 'Connected Bank') ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($tx['receiver_id']): ?>
                                    <div style="font-weight: 600;"><?= e($tx['receiver_name']) ?></div>
                                    <div style="font-size: 0.76rem; color: var(--muted);"><?= e($tx['receiver_email']) ?></div>
                                <?php else: ?>
                                    <span style="color: var(--muted);"><?= e($tx['payment_detail'] ?: 'External Target') ?></span>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge badge-<?= e($tx['status']) ?>"><?= e($tx['status']) ?></span></td>
                            <td style="color: var(--muted); white-space: nowrap;"><?= e(formatDateTime($tx['created_at'])) ?></td>
                            <td class="text-right <?= $isCredit ? 'amt-credit' : 'amt-debit' ?>" style="white-space: nowrap;">
                                <?= $isCredit ? '+' : '-' ?><?= e(formatCurrency($tx['amount'])) ?>
                            </td>
                            <td class="text-right">
                                <button type="button" class="btn btn-outline btn-sm"
                                        onclick="event.stopPropagation(); openReceiptFromRow(this.closest('tr'));"
                                        title="View, print, or download receipt">
                                    <?= svgIcon('receipt', 'icon-xs') ?> Receipt
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
