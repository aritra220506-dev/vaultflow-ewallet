<?php
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';

$user = requireCustomer();
$pdo = getDbConnection();
$userId = (int) $user['user_id'];
$error = '';

$balance = getCustomerWalletBalance($pdo, $userId);
$hasLinkedBank = !empty($user['bank_name']) && !empty($user['bank_account_masked']);
$destLabel = $hasLinkedBank ? ($user['bank_name'] . ' (' . $user['bank_account_masked'] . ')') : 'Linked Bank Account';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf('customer/withdraw.php');
    try {
        $amount = parsePositiveAmount($_POST['amount'] ?? '');
        $simOutcome = $_POST['sim_outcome'] ?? 'completed';
        $res = withdrawFromWallet(
            $pdo,
            $userId,
            $amount,
            $destLabel,
            $simOutcome,
            $_POST['idempotency_key'] ?? null
        );

        if ($res['status'] === 'failed') {
            setFlash(
                'warning',
                'Simulated withdrawal of ' . formatCurrency($amount) . ' failed (Ref: ' . $res['reference_id'] . '). Funds were automatically refunded to your wallet.'
            );
        } elseif ($res['status'] === 'processing') {
            setFlash(
                'info',
                'Withdrawal of ' . formatCurrency($amount) . ' to ' . $destLabel . ' is Processing (Ref: ' . $res['reference_id'] . ').'
            );
        } else {
            setFlash(
                'success',
                'Withdrew ' . formatCurrency($amount) . ' to ' . $destLabel . ' (Ref: ' . $res['reference_id'] . ').'
            );
        }
        redirect('customer/withdraw.php');
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$pageTitle = 'Withdraw Money';
$activeNav = 'withdraw';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="grid-main-side">
    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Withdraw Money to Bank</h2>
                <p class="card-subtitle">Move wallet funds to your connected bank account with Processing, Completed, or Failed (auto-refund) states.</p>
            </div>
        </div>

        <div class="summary-list" style="margin-top: 0; margin-bottom: 18px;">
            <div class="summary-row">
                <span style="display: inline-flex; align-items: center; gap: 6px;"><?= svgIcon('bank', 'icon-xs') ?> Destination Bank</span>
                <span><?= e($destLabel) ?></span>
            </div>
        </div>

        <?php if ($error !== ''): ?>
            <div class="alert alert-error" role="alert">
                <span class="alert-dot"></span>
                <span><?= e($error) ?></span>
            </div>
        <?php endif; ?>

        <form method="POST" action="<?= appUrl('customer/withdraw.php') ?>" id="withdrawForm">
            <?= csrfField() ?>
            <?= idempotencyField() ?>

            <div class="form-group">
                <label class="form-label">Quick Withdrawal Amounts</label>
                <div class="quick-chips">
                    <?php foreach ([100, 250, 500, 1000, 2000] as $preset): ?>
                        <button type="button" class="chip-btn" data-amount="<?= $preset ?>">₹<?= $preset ?></button>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="amountInput">Withdrawal Amount (INR)</label>
                <div class="input-prefix-wrap">
                    <span class="input-prefix">₹</span>
                    <input class="form-control" type="text" inputmode="decimal" id="amountInput" name="amount"
                           placeholder="0.00" required autocomplete="off">
                </div>
                <div id="amountHint" class="form-hint">Available balance: <?= e(formatCurrency($balance)) ?></div>
            </div>

            <div class="form-group">
                <label class="form-label" for="simOutcome">Withdrawal Settlement Mode</label>
                <select class="form-control" id="simOutcome" name="sim_outcome">
                    <option value="completed">Instant Settlement (Status: Completed)</option>
                    <option value="processing">Bank Clearance Pending (Status: Processing)</option>
                    <option value="failed">Simulate Bank Failure (Status: Failed &amp; Auto-Refund)</option>
                </select>
            </div>

            <button type="submit" class="btn btn-primary" style="width: 100%;" <?= $balance <= 0 ? 'disabled' : '' ?>>
                <?= svgIcon('arrow-down-circle', 'icon-sm') ?> Withdraw Money
            </button>
        </form>
    </section>

    <aside class="stack-md">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Current Wallet Balance</h3>
            </div>
            <div class="stat-label">Available to Withdraw</div>
            <div class="stat-value"><?= e(formatCurrency($balance)) ?></div>
            <p class="card-subtitle" style="margin-top: 10px;">
                Withdrawals deduct the balance immediately inside a row-locked SQL transaction and automatically refund if the simulated bank transfer fails.
            </p>
        </div>
    </aside>
</div>

<script>
const currentBalance = <?= json_encode($balance) ?>;
const amountInput = document.getElementById('amountInput');
const amountHint = document.getElementById('amountHint');

amountInput.addEventListener('input', () => {
    const raw = amountInput.value.trim();
    if (!raw) {
        amountHint.textContent = 'Available balance: ' + formatInr(currentBalance);
        amountHint.className = 'form-hint';
        return;
    }
    if (!/^\d+(\.\d{1,2})?$/.test(raw) || Number(raw) <= 0) {
        amountHint.textContent = 'Enter a valid positive amount (up to 2 decimal places).';
        amountHint.className = 'form-hint error';
    } else if (Number(raw) > currentBalance) {
        amountHint.textContent = 'Insufficient funds. Available balance is ' + formatInr(currentBalance) + '.';
        amountHint.className = 'form-hint error';
    } else {
        amountHint.textContent = 'Remaining balance after withdrawal: ' + formatInr(currentBalance - Number(raw));
        amountHint.className = 'form-hint success';
    }
});

document.getElementById('withdrawForm').addEventListener('submit', function (e) {
    e.preventDefault();
    const form = this;
    const raw = amountInput.value.trim();
    const outcome = document.getElementById('simOutcome').value;

    if (!/^\d+(\.\d{1,2})?$/.test(raw) || Number(raw) <= 0) {
        amountHint.textContent = 'Enter a valid positive amount.';
        amountHint.className = 'form-hint error';
        return;
    }

    const amt = Number(raw);
    if (amt > currentBalance) {
        amountHint.textContent = 'Insufficient funds. Available balance is ' + formatInr(currentBalance) + '.';
        amountHint.className = 'form-hint error';
        return;
    }

    const projected = outcome === 'failed' ? currentBalance : (currentBalance - amt);
    openConfirmModal({
        title: 'Confirm Simulated Withdrawal',
        htmlBody: `
            <p>Please confirm this simulated bank withdrawal:</p>
            <div class="summary-list">
                <div class="summary-row"><span>Destination</span><span><?= e($destLabel) ?></span></div>
                <div class="summary-row"><span>Withdrawal Amount</span><span>${formatInr(amt)}</span></div>
                <div class="summary-row"><span>Simulated Outcome</span><span>${escapeHtml(outcome.toUpperCase())}</span></div>
                <div class="summary-row"><span>Projected Balance</span><span>${formatInr(projected)}</span></div>
            </div>
        `,
        confirmText: 'Confirm Withdrawal',
        confirmClass: 'btn-primary',
        onConfirm: () => form.submit(),
    });
});
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
