<?php
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';

$user = requireCustomer();
$pdo = getDbConnection();
$userId = (int) $user['user_id'];
$error = '';

$activeMethod = strtolower(trim($_POST['topup_method'] ?? $_GET['method'] ?? 'bank'));
if (!in_array($activeMethod, ['bank', 'card', 'upi'], true)) {
    $activeMethod = 'bank';
}

$hasLinkedBank = !empty($user['bank_name']) && !empty($user['bank_account_masked']);
$bankLabel = $hasLinkedBank
    ? ($user['bank_name'] . ' (' . $user['bank_account_masked'] . ')')
    : 'Demo Connected Bank';

// Fetch customer's active linked cards for Debit Card top-up option
$cardsStmt = $pdo->prepare("SELECT card_id, bank_name, masked_number FROM cards WHERE user_id = ? AND status = 'active' ORDER BY created_at DESC");
$cardsStmt->execute([$userId]);
$activeCards = $cardsStmt->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf('customer/add-money.php');
    try {
        $amount = parsePositiveAmount($_POST['amount'] ?? '');
        $idempotencyKey = $_POST['idempotency_key'] ?? null;

        if ($activeMethod === 'card') {
            $selectedCardId = (int) ($_POST['source_card_id'] ?? 0);
            $cardMatch = null;
            foreach ($activeCards as $ac) {
                if ((int) $ac['card_id'] === $selectedCardId) {
                    $cardMatch = $ac;
                    break;
                }
            }
            if (!$cardMatch) {
                throw new InvalidArgumentException('Please select an active linked card or link a card in My Cards.');
            }
            $sourceLabel = $cardMatch['bank_name'] . ' Card (' . $cardMatch['masked_number'] . ')';
        } elseif ($activeMethod === 'upi') {
            $upiSource = strtolower(trim($_POST['source_upi'] ?? ($user['upi_id'] ?: '')));
            if (!preg_match('/^[a-z0-9._-]{2,50}@[a-z]{2,30}$/', $upiSource)) {
                throw new InvalidArgumentException('Enter a valid UPI ID (e.g. aarav@vaultpay) to top up.');
            }
            $sourceLabel = 'UPI: ' . $upiSource;
        } else {
            $sourceLabel = $bankLabel;
        }

        $res = depositToWallet($pdo, $userId, $amount, $activeMethod, $sourceLabel, $idempotencyKey);
        setFlash(
            'success',
            'Added ' . formatCurrency($amount) . ' via ' . strtoupper($activeMethod) . ' (' . $sourceLabel . ') · Ref: ' . $res['reference_id']
        );
        redirect('customer/add-money.php?method=' . urlencode($activeMethod));
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$balance = getCustomerWalletBalance($pdo, $userId);
$pageTitle = 'Add Money';
$activeNav = 'add-money';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="grid-main-side">
    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Add Money to Wallet</h2>
                <p class="card-subtitle">Top up your wallet using your connected Bank Account, Active Debit Card, or UPI.</p>
            </div>
        </div>

        <div class="method-tabs cols-3" role="tablist" aria-label="Top-up Sources">
            <button type="button" class="method-tab <?= $activeMethod === 'bank' ? 'active' : '' ?>" data-method="bank" onclick="switchTopupMethod('bank')">
                <?= svgIcon('bank', 'icon-sm') ?>
                <span>Bank Account</span>
            </button>
            <button type="button" class="method-tab <?= $activeMethod === 'card' ? 'active' : '' ?>" data-method="card" onclick="switchTopupMethod('card')">
                <?= svgIcon('credit-card', 'icon-sm') ?>
                <span>Debit Card</span>
            </button>
            <button type="button" class="method-tab <?= $activeMethod === 'upi' ? 'active' : '' ?>" data-method="upi" onclick="switchTopupMethod('upi')">
                <?= svgIcon('smartphone', 'icon-sm') ?>
                <span>UPI Top-Up</span>
            </button>
        </div>

        <?php if ($error !== ''): ?>
            <div class="alert alert-error" role="alert">
                <span class="alert-dot"></span>
                <span><?= e($error) ?></span>
            </div>
        <?php endif; ?>

        <form method="POST" action="<?= appUrl('customer/add-money.php') ?>" id="addMoneyForm">
            <?= csrfField() ?>
            <?= idempotencyField() ?>
            <input type="hidden" name="topup_method" id="topupMethodInput" value="<?= e($activeMethod) ?>">

            <!-- Source 1: Bank Account -->
            <div id="topup_bank" style="display: <?= $activeMethod === 'bank' ? 'block' : 'none' ?>;">
                <div class="summary-list" style="margin-top: 0; margin-bottom: 18px;">
                    <div class="summary-row">
                        <span style="display: inline-flex; align-items: center; gap: 6px;"><?= svgIcon('bank', 'icon-xs') ?> Source Bank</span>
                        <span><?= $hasLinkedBank ? e($user['bank_name']) : 'No bank linked yet' ?></span>
                    </div>
                    <?php if ($hasLinkedBank): ?>
                        <div class="summary-row"><span>Account Number</span><span class="mono"><?= e($user['bank_account_masked']) ?></span></div>
                        <div class="summary-row"><span>IFSC / Routing</span><span class="mono"><?= e($user['bank_ifsc'] ?: '—') ?></span></div>
                    <?php else: ?>
                        <div class="summary-row"><span>Action</span><span><a href="<?= appUrl('customer/profile.php') ?>" style="color: var(--emerald); font-weight: 700;">Connect bank in Profile &rarr;</a></span></div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Source 2: Debit Card -->
            <div id="topup_card" style="display: <?= $activeMethod === 'card' ? 'block' : 'none' ?>;">
                <div class="form-group">
                    <label class="form-label" for="sourceCardSelect">Select Active Linked Card</label>
                    <?php if (empty($activeCards)): ?>
                        <div class="alert alert-warning" style="margin-bottom: 0;">
                            <span class="alert-dot"></span>
                            <span>No active linked cards found. <a href="<?= appUrl('customer/cards.php') ?>" style="font-weight: 700; text-decoration: underline;">Link a card in My Cards</a>.</span>
                        </div>
                    <?php else: ?>
                        <select class="form-control" id="sourceCardSelect" name="source_card_id">
                            <?php foreach ($activeCards as $ac): ?>
                                <option value="<?= (int) $ac['card_id'] ?>">
                                    <?= e($ac['bank_name'] . ' · ' . $ac['masked_number']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Source 3: UPI -->
            <div id="topup_upi" style="display: <?= $activeMethod === 'upi' ? 'block' : 'none' ?>;">
                <div class="form-group">
                    <label class="form-label" for="sourceUpiInput">Your Simulated UPI ID</label>
                    <input class="form-control" type="text" id="sourceUpiInput" name="source_upi"
                           value="<?= e($user['upi_id'] ?: '') ?>" placeholder="e.g. aarav@vaultpay">
                    <div class="form-hint">Simulated UPI pull request from your linked UPI handle.</div>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label">Quick Amount Selection</label>
                <div class="quick-chips">
                    <?php foreach ([100, 250, 500, 1000, 2000] as $preset): ?>
                        <button type="button" class="chip-btn" data-amount="<?= $preset ?>">₹<?= $preset ?></button>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="amountInput">Amount to Fetch (INR)</label>
                <div class="input-prefix-wrap">
                    <span class="input-prefix">₹</span>
                    <input class="form-control" type="text" inputmode="decimal" id="amountInput" name="amount"
                           placeholder="0.00" required autocomplete="off">
                </div>
                <div id="amountHint" class="form-hint">Enter a positive amount up to 2 decimal places.</div>
            </div>

            <button type="submit" class="btn btn-emerald" style="width: 100%;">
                <?= svgIcon('plus-circle', 'icon-sm') ?> Fetch &amp; Add Money
            </button>
        </form>
    </section>

    <aside class="stack-md">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Wallet Snapshot</h3>
            </div>
            <div class="stat-label">Current Balance</div>
            <div class="stat-value" style="color: var(--emerald);"><?= e(formatCurrency($balance)) ?></div>
            <p class="card-subtitle" style="margin-top: 10px;">
                Protected by unique reference IDs and duplicate-submission idempotency keys inside an ACID MySQL transaction.
            </p>
        </div>

        <div class="card">
            <h3 class="card-title" style="margin-bottom: 8px;">Change Connected Bank</h3>
            <p class="card-subtitle" style="line-height: 1.6; margin-bottom: 12px;">
                Need to connect a different simulated bank account or UPI handle?
            </p>
            <a href="<?= appUrl('customer/profile.php') ?>" class="btn btn-outline btn-sm">Update Bank in My Profile</a>
        </div>
    </aside>
</div>

<script>
function switchTopupMethod(method) {
    document.getElementById('topupMethodInput').value = method;
    document.querySelectorAll('.method-tab').forEach((tab) => {
        tab.classList.toggle('active', tab.dataset.method === method);
    });
    ['bank', 'card', 'upi'].forEach((m) => {
        document.getElementById('topup_' + m).style.display = m === method ? 'block' : 'none';
    });
}

document.getElementById('addMoneyForm').addEventListener('submit', function (e) {
    e.preventDefault();
    const form = this;
    const method = document.getElementById('topupMethodInput').value;
    const raw = document.getElementById('amountInput').value.trim();
    const hint = document.getElementById('amountHint');

    if (!/^\d+(\.\d{1,2})?$/.test(raw) || Number(raw) <= 0) {
        hint.textContent = 'Please enter a valid positive amount (e.g., 100 or 100.50).';
        hint.className = 'form-hint error';
        return;
    }

    let sourceText = <?= json_encode($bankLabel) ?>;
    if (method === 'card') {
        const sel = document.getElementById('sourceCardSelect');
        if (!sel || !sel.value) {
            hint.textContent = 'Please link and activate a card first.';
            hint.className = 'form-hint error';
            return;
        }
        sourceText = sel.options[sel.selectedIndex].text;
    } else if (method === 'upi') {
        const upiVal = document.getElementById('sourceUpiInput').value.trim();
        if (!upiVal) {
            hint.textContent = 'Please enter your simulated UPI ID.';
            hint.className = 'form-hint error';
            return;
        }
        sourceText = 'UPI: ' + upiVal;
    }

    const amt = Number(raw);
    const current = <?= json_encode($balance) ?>;
    openConfirmModal({
        title: 'Confirm Top-Up (' + method.toUpperCase() + ')',
        htmlBody: `
            <p>Review your simulated wallet top-up before confirming:</p>
            <div class="summary-list">
                <div class="summary-row"><span>Source</span><span>${escapeHtml(sourceText)}</span></div>
                <div class="summary-row"><span>Top-Up Amount</span><span>${formatInr(amt)}</span></div>
                <div class="summary-row"><span>Current Balance</span><span>${formatInr(current)}</span></div>
                <div class="summary-row"><span>New Balance</span><span style="color: var(--emerald);">${formatInr(current + amt)}</span></div>
            </div>
        `,
        confirmText: 'Confirm & Add Money',
        confirmClass: 'btn-emerald',
        onConfirm: () => form.submit(),
    });
});
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
