<?php
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';

$user = requireAdmin();
$admin = $user;
$pdo = getDbConnection();

$search = trim($_GET['search'] ?? '');
$typeFilter = strtolower(trim($_GET['type'] ?? 'all'));
$statusFilter = strtolower(trim($_GET['status'] ?? 'all'));
$fromDate = trim($_GET['from_date'] ?? '');
$toDate = trim($_GET['to_date'] ?? '');

$sql = "SELECT t.*,
               s.name AS sender_name, s.email AS sender_email,
               r.name AS receiver_name, r.email AS receiver_email
        FROM transactions t
        LEFT JOIN users s ON s.user_id = t.sender_id
        LEFT JOIN users r ON r.user_id = t.receiver_id
        WHERE 1=1";
$params = [];

if (in_array($typeFilter, ['deposit', 'transfer', 'withdrawal'], true)) {
    $sql .= ' AND t.type = ?';
    $params[] = $typeFilter;
}

if (in_array($statusFilter, ['completed', 'processing', 'failed', 'pending'], true)) {
    $sql .= ' AND t.status = ?';
    $params[] = $statusFilter;
}

if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) {
    $sql .= ' AND DATE(t.created_at) >= ?';
    $params[] = $fromDate;
} else {
    $fromDate = '';
}

if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate)) {
    $sql .= ' AND DATE(t.created_at) <= ?';
    $params[] = $toDate;
} else {
    $toDate = '';
}

if ($search !== '') {
    $like = '%' . $search . '%';
    $sql .= " AND (t.reference_id LIKE ? OR COALESCE(t.payment_detail, '') LIKE ? OR COALESCE(t.note, '') LIKE ? OR COALESCE(s.name, '') LIKE ? OR COALESCE(s.email, '') LIKE ? OR COALESCE(r.name, '') LIKE ? OR COALESCE(r.email, '') LIKE ?)";
    array_push($params, $like, $like, $like, $like, $like, $like, $like);
}

$sql .= ' ORDER BY t.created_at DESC, t.transaction_id DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$transactions = $stmt->fetchAll();

$pageTitle = 'All Transactions';
$activeNav = 'transactions';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<section class="card">
    <div class="toolbar">
        <div>
            <h2 class="card-title">Global Transaction Audit Log (Immutable)</h2>
            <p class="card-subtitle">Immutable read-only ledger (records can never be edited or deleted). Click any row to print or download PDF receipt.</p>
        </div>
    </div>

    <form method="GET" action="<?= appUrl('admin/transactions.php') ?>" class="filter-row" style="margin-bottom: 18px;">
        <div class="search-box">
            <?= svgIcon('search', 'icon-xs') ?>
            <input class="form-control" type="text" name="search" value="<?= e($search) ?>"
                   placeholder="Search ref ID, sender, receiver...">
        </div>

        <select class="form-control" name="type" style="width: auto; padding-top: 8px; padding-bottom: 8px; font-size: 0.85rem;">
            <option value="all" <?= $typeFilter === 'all' ? 'selected' : '' ?>>All Types</option>
            <option value="deposit" <?= $typeFilter === 'deposit' ? 'selected' : '' ?>>Deposits</option>
            <option value="transfer" <?= $typeFilter === 'transfer' ? 'selected' : '' ?>>Transfers</option>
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
            <a href="<?= appUrl('admin/transactions.php') ?>" class="btn btn-outline btn-sm">Reset</a>
        <?php endif; ?>
    </form>

    <?php if (empty($transactions)): ?>
        <div class="empty-state">
            <h4>No transactions found</h4>
            <p>Try adjusting your search or filter selections.</p>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Reference ID</th>
                        <th>Sender</th>
                        <th>Receiver / Target</th>
                        <th>Type</th>
                        <th>Method</th>
                        <th>Note</th>
                        <th>Date &amp; Time</th>
                        <th>Status</th>
                        <th class="text-right">Amount</th>
                        <th class="text-right">Receipt</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($transactions as $tx):
                        $senderLabel = $tx['sender_id']
                            ? ($tx['sender_name'] . ' (' . $tx['sender_email'] . ')')
                            : ($tx['payment_detail'] ?: 'Bank Deposit');
                        $receiverLabel = $tx['receiver_id']
                            ? ($tx['receiver_name'] . ' (' . $tx['receiver_email'] . ')')
                            : ($tx['payment_detail'] ?: 'Simulated Target');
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
                            'is_credit'      => $tx['type'] === 'deposit',
                            'sign'           => '',
                        ];
                    ?>
                        <tr class="clickable-row"
                            data-tx="<?= htmlspecialchars(json_encode($receiptPayload), ENT_QUOTES, 'UTF-8') ?>"
                            onclick="openReceiptFromRow(this)"
                            title="Click to view, print, or download receipt">
                            <td class="mono"><?= e($tx['reference_id']) ?></td>
                            <td>
                                <?php if ($tx['sender_id']): ?>
                                    <div style="font-weight: 600;"><?= e($tx['sender_name']) ?></div>
                                    <div style="font-size: 0.76rem; color: var(--muted);"><?= e($tx['sender_email']) ?></div>
                                <?php else: ?>
                                    <span style="color: var(--muted);"><?= e($tx['payment_detail'] ?: 'Bank Deposit') ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($tx['receiver_id']): ?>
                                    <div style="font-weight: 600;"><?= e($tx['receiver_name']) ?></div>
                                    <div style="font-size: 0.76rem; color: var(--muted);"><?= e($tx['receiver_email']) ?></div>
                                <?php else: ?>
                                    <span style="color: var(--muted);"><?= e($tx['payment_detail'] ?: 'Simulated Target') ?></span>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge badge-<?= e($tx['type']) ?>"><?= e($tx['type']) ?></span></td>
                            <td><span class="badge badge-customer" style="text-transform: uppercase;"><?= e($tx['payment_method'] ?? 'p2p') ?></span></td>
                            <td style="color: var(--muted); max-width: 170px;"><?= e($tx['note'] ?: '—') ?></td>
                            <td style="color: var(--muted); white-space: nowrap;"><?= e(formatDateTime($tx['created_at'])) ?></td>
                            <td><span class="badge badge-<?= e($tx['status']) ?>"><?= e($tx['status']) ?></span></td>
                            <td class="text-right" style="font-weight: 700; color: var(--heading); white-space: nowrap;">
                                <?= e(formatCurrency($tx['amount'])) ?>
                            </td>
                            <td class="text-right">
                                <button type="button" class="btn btn-outline btn-sm"
                                        onclick="event.stopPropagation(); openReceiptFromRow(this.closest('tr'));">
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
