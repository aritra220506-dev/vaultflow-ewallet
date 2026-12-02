<?php
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';

$user = requireCustomer();
$pdo = getDbConnection();
$userId = (int) $user['user_id'];
$error = '';
$merchants = getActiveMerchants($pdo);

$activeMethod = strtolower(trim($_POST['payment_method'] ?? $_GET['method'] ?? 'p2p'));
if (!in_array($activeMethod, ['p2p', 'merchant', 'upi', 'qr', 'card'], true)) {
    $activeMethod = 'p2p';
}

$recipientEmail = trim($_POST['recipient_email'] ?? '');
$merchantCode = trim($_POST['merchant_code'] ?? '');
$upiId = trim($_POST['upi_id'] ?? '');
$qrCode = trim($_POST['qr_code'] ?? '');
$targetCardNumber = trim($_POST['target_card_number'] ?? '');
$targetCardHolder = trim($_POST['target_card_holder'] ?? '');
$noteValue = trim($_POST['note'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf('customer/send-money.php');
    try {
        $res = executeMultiMethodPayment($pdo, $userId, $activeMethod, $_POST);
        setFlash(
            'success',
            'Sent ' . formatCurrency($_POST['amount']) . ' via ' . strtoupper($activeMethod)
            . ' to ' . $res['recipient_name'] . ' (Ref: ' . $res['reference_id'] . ').'
        );
        redirect('customer/send-money.php?method=' . urlencode($activeMethod));
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$balance = getCustomerWalletBalance($pdo, $userId);
$pageTitle = 'Send Money';
$activeNav = 'send-money';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="grid-main-side">
    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Send Money &amp; Merchant Pay</h2>
                <p class="card-subtitle">Pay via P2P (Email / Mobile), Registered Merchant, UPI ID, QR Code, or Card — protected by your Payment PIN.</p>
            </div>
        </div>

        <!-- 5 Payment Mode Tabs -->
        <div class="method-tabs" role="tablist" aria-label="Payment Methods">
            <button type="button" class="method-tab <?= $activeMethod === 'p2p' ? 'active' : '' ?>" data-method="p2p" onclick="switchSendMethod('p2p')">
                <?= svgIcon('users', 'icon-sm') ?>
                <span>P2P Transfer</span>
            </button>
            <button type="button" class="method-tab <?= $activeMethod === 'merchant' ? 'active' : '' ?>" data-method="merchant" onclick="switchSendMethod('merchant')">
                <?= svgIcon('store', 'icon-sm') ?>
                <span>Merchant Pay</span>
            </button>
            <button type="button" class="method-tab <?= $activeMethod === 'upi' ? 'active' : '' ?>" data-method="upi" onclick="switchSendMethod('upi')">
                <?= svgIcon('smartphone', 'icon-sm') ?>
                <span>UPI ID</span>
            </button>
            <button type="button" class="method-tab <?= $activeMethod === 'qr' ? 'active' : '' ?>" data-method="qr" onclick="switchSendMethod('qr')">
                <?= svgIcon('qr', 'icon-sm') ?>
                <span>QR Pay</span>
            </button>
            <button type="button" class="method-tab <?= $activeMethod === 'card' ? 'active' : '' ?>" data-method="card" onclick="switchSendMethod('card')">
                <?= svgIcon('credit-card', 'icon-sm') ?>
                <span>Card Transfer</span>
            </button>
        </div>

        <?php if ($error !== ''): ?>
            <div class="alert alert-error" role="alert">
                <span class="alert-dot"></span>
                <span><?= e($error) ?></span>
            </div>
        <?php endif; ?>

        <form method="POST" action="<?= appUrl('customer/send-money.php') ?>" id="sendMoneyForm">
            <?= csrfField() ?>
            <?= idempotencyField() ?>
            <input type="hidden" name="payment_method" id="paymentMethodInput" value="<?= e($activeMethod) ?>">
            <input type="hidden" name="payment_pin" id="paymentPinHidden" value="">

            <!-- Panel 1: P2P Email or Mobile Number -->
            <div id="panel_p2p" style="display: <?= $activeMethod === 'p2p' ? 'block' : 'none' ?>;">
                <div class="form-group">
                    <label class="form-label" for="recipientEmail">Recipient Email or 10-Digit Mobile Number</label>
                    <input class="form-control" type="text" id="recipientEmail" name="recipient_email"
                           value="<?= e($recipientEmail) ?>" placeholder="e.g. priya@example.com or 9876543211" autocomplete="off">
                    <div id="recipientPreview" class="form-hint">Enter a registered customer email or mobile number for atomic P2P wallet transfer.</div>
                </div>
            </div>

            <!-- Panel 2: Registered Merchant -->
            <div id="panel_merchant" style="display: <?= $activeMethod === 'merchant' ? 'block' : 'none' ?>;">
                <div class="form-group">
                    <label class="form-label" for="merchantSelect">Select Registered Merchant</label>
                    <select class="form-control" id="merchantSelect" onchange="if(this.value) document.getElementById('merchantCodeInput').value = this.value;">
                        <option value="">Choose a merchant or enter ID below...</option>
                        <?php foreach ($merchants as $m): ?>
                            <option value="<?= e($m['merchant_code']) ?>" <?= $merchantCode === $m['merchant_code'] ? 'selected' : '' ?>>
                                <?= e($m['merchant_code'] . ' — ' . $m['merchant_name'] . ' (' . $m['category'] . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="merchantCodeInput">Or Enter Merchant ID</label>
                    <input class="form-control mono" type="text" id="merchantCodeInput" name="merchant_code"
                           value="<?= e($merchantCode) ?>" placeholder="e.g. MERCH-101" autocomplete="off">
                </div>
            </div>

            <!-- Panel 3: UPI ID -->
            <div id="panel_upi" style="display: <?= $activeMethod === 'upi' ? 'block' : 'none' ?>;">
                <div class="form-group">
                    <label class="form-label" for="upiIdInput">Recipient UPI ID</label>
                    <input class="form-control" type="text" id="upiIdInput" name="upi_id"
                           value="<?= e($upiId) ?>" placeholder="e.g. priya@vaultpay or cafe@okaxis" autocomplete="off">
                    <div class="quick-chips" style="margin-top: 8px; margin-bottom: 0;">
                        <button type="button" class="chip-btn" onclick="document.getElementById('upiIdInput').value='priya@vaultpay'">priya@vaultpay</button>
                        <button type="button" class="chip-btn" onclick="document.getElementById('upiIdInput').value='rohan@vaultpay'">rohan@vaultpay</button>
                        <button type="button" class="chip-btn" onclick="document.getElementById('upiIdInput').value='campus.cafe@okaxis'">campus.cafe@okaxis</button>
                    </div>
                </div>
            </div>

            <!-- Panel 4: QR Pay -->
            <div id="panel_qr" style="display: <?= $activeMethod === 'qr' ? 'block' : 'none' ?>;">
                <div class="form-group">
                    <label class="form-label" for="qrCodeInput">Simulated QR Merchant / Peer Code</label>
                    <input class="form-control" type="text" id="qrCodeInput" name="qr_code"
                           value="<?= e($qrCode) ?>" placeholder="e.g. QR-CAMPUS-CAFE-102" autocomplete="off">
                    <div class="quick-chips" style="margin-top: 8px; margin-bottom: 0;">
                        <button type="button" class="chip-btn" onclick="selectSampleQr('QR-CAMPUS-CAFE-102')">Scan Cafe QR</button>
                        <button type="button" class="chip-btn" onclick="selectSampleQr('QR-BOOKSTORE-204')">Scan Bookstore QR</button>
                        <button type="button" class="chip-btn" onclick="selectSampleQr('QR-HOSTEL-MESS-09')">Scan Mess QR</button>
                    </div>
                </div>
            </div>

            <!-- Panel 5: Card Transfer -->
            <div id="panel_card" style="display: <?= $activeMethod === 'card' ? 'block' : 'none' ?>;">
                <div class="grid-2" style="gap: 12px;">
                    <div class="form-group">
                        <label class="form-label" for="targetCardNumber">Destination 16-Digit Card Number</label>
                        <input class="form-control mono" type="text" id="targetCardNumber" name="target_card_number"
                               value="<?= e($targetCardNumber) ?>" placeholder="4521 8800 1234 9901" maxlength="19" autocomplete="off">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="targetCardHolder">Recipient Name</label>
                        <input class="form-control" type="text" id="targetCardHolder" name="target_card_holder"
                               value="<?= e($targetCardHolder) ?>" placeholder="e.g. Priya Patel">
                    </div>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="amountInput">Amount (INR)</label>
                <div class="input-prefix-wrap">
                    <span class="input-prefix">₹</span>
                    <input class="form-control" type="text" inputmode="decimal" id="amountInput" name="amount"
                           placeholder="0.00" required autocomplete="off">
                </div>
                <div id="amountHint" class="form-hint">Available balance: <?= e(formatCurrency($balance)) ?></div>
            </div>

            <div class="form-group">
                <label class="form-label" for="noteInput">Note / Remarks (Optional)</label>
                <input class="form-control" type="text" id="noteInput" name="note" maxlength="200"
                       value="<?= e($noteValue) ?>" placeholder="e.g. Project expenses or split bill">
            </div>

            <button type="submit" id="reviewTransferBtn" class="btn btn-primary" style="width: 100%;">
                <?= svgIcon('send', 'icon-sm') ?> Review &amp; Confirm with PIN
            </button>
        </form>
    </section>

    <aside class="stack-md">
        <div class="card" id="p2pPreviewCard" style="display: <?= $activeMethod === 'p2p' ? 'block' : 'none' ?>;">
            <div class="card-header">
                <h3 class="card-title">P2P Recipient Preview</h3>
            </div>
            <div class="summary-list" style="margin-top: 0;">
                <div class="summary-row"><span>Recipient Name</span><span id="prevName">Waiting for email/mobile...</span></div>
                <div class="summary-row"><span>Email</span><span id="prevEmail">—</span></div>
                <div class="summary-row"><span>Mobile</span><span id="prevMobile" class="mono">—</span></div>
                <div class="summary-row"><span>Account Status</span><span id="prevStatus">—</span></div>
            </div>
        </div>

        <div class="card" id="qrPreviewCard" style="display: <?= $activeMethod === 'qr' ? 'block' : 'none' ?>;">
            <div class="card-header">
                <h3 class="card-title">Simulated QR Scanner</h3>
            </div>
            <div style="display: flex; flex-direction: column; align-items: center; padding: 14px; border: 1px dashed var(--border); border-radius: 12px; gap: 10px;">
                <?= svgIcon('qr', 'icon-lg') ?>
                <div id="qrScanLabel" class="mono" style="color: var(--heading); font-weight: 700;">Ready to scan simulated QR</div>
            </div>
        </div>

        <div class="card">
            <h3 class="card-title" style="margin-bottom: 8px;">Available Balance</h3>
            <div class="stat-value" style="color: var(--emerald);"><?= e(formatCurrency($balance)) ?></div>
            <p class="card-subtitle" style="margin-top: 8px; line-height: 1.6;">
                Every transfer requires your 4–6 digit <strong>Payment PIN</strong> (Demo PIN: <span class="mono">1234</span>) and runs inside an atomic MySQL transaction with duplicate-request protection.
            </p>
        </div>
    </aside>
</div>

<script>
const emailInput = document.getElementById('recipientEmail');
const amountInput = document.getElementById('amountInput');
const previewHint = document.getElementById('recipientPreview');
const amountHint = document.getElementById('amountHint');
const prevName = document.getElementById('prevName');
const prevEmail = document.getElementById('prevEmail');
const prevMobile = document.getElementById('prevMobile');
const prevStatus = document.getElementById('prevStatus');
const targetCardInput = document.getElementById('targetCardNumber');
const currentBalance = <?= json_encode($balance) ?>;

let verifiedRecipient = null;
let lookupTimer = null;

function switchSendMethod(method) {
    document.getElementById('paymentMethodInput').value = method;
    document.querySelectorAll('.method-tab').forEach((tab) => {
        tab.classList.toggle('active', tab.dataset.method === method);
    });
    ['p2p', 'merchant', 'upi', 'qr', 'card'].forEach((m) => {
        document.getElementById('panel_' + m).style.display = m === method ? 'block' : 'none';
    });
    document.getElementById('p2pPreviewCard').style.display = method === 'p2p' ? 'block' : 'none';
    document.getElementById('qrPreviewCard').style.display = method === 'qr' ? 'block' : 'none';
}

function selectSampleQr(code) {
    document.getElementById('qrCodeInput').value = code;
    document.getElementById('qrScanLabel').textContent = code;
}

targetCardInput.addEventListener('input', () => {
    const digits = targetCardInput.value.replace(/\D/g, '').slice(0, 16);
    targetCardInput.value = digits.replace(/(\d{4})(?=\d)/g, '$1 ');
});

function resetRecipientPreview(msg, isError) {
    verifiedRecipient = null;
    prevName.textContent = isError ? 'Not verified' : 'Waiting for email/mobile...';
    prevEmail.textContent = '—';
    prevMobile.textContent = '—';
    prevStatus.textContent = '—';
    previewHint.textContent = msg;
    previewHint.className = 'form-hint' + (isError ? ' error' : '');
}

emailInput.addEventListener('input', () => {
    clearTimeout(lookupTimer);
    const query = emailInput.value.trim();
    if (!query) {
        resetRecipientPreview('Enter a registered customer email or mobile number for atomic P2P wallet transfer.', false);
        return;
    }
    lookupTimer = setTimeout(async () => {
        try {
            const resp = await fetch('<?= appUrl('customer/api-lookup-recipient.php') ?>?query=' + encodeURIComponent(query));
            const data = await resp.json();
            if (data.ok) {
                verifiedRecipient = data.recipient;
                prevName.textContent = data.recipient.name;
                prevEmail.textContent = data.recipient.email;
                prevMobile.textContent = data.recipient.mobile_number || '—';
                prevStatus.innerHTML = '<span class="badge badge-active">Active</span>';
                previewHint.textContent = 'Verified recipient: ' + data.recipient.name;
                previewHint.className = 'form-hint success';
            } else {
                resetRecipientPreview(data.error || 'Recipient not found.', true);
            }
        } catch {
            resetRecipientPreview('Unable to verify recipient right now.', true);
        }
    }, 300);
});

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
        amountHint.textContent = 'Remaining balance after transfer: ' + formatInr(currentBalance - Number(raw));
        amountHint.className = 'form-hint success';
    }
});

document.getElementById('sendMoneyForm').addEventListener('submit', function (e) {
    e.preventDefault();
    const form = this;
    const method = document.getElementById('paymentMethodInput').value;
    const rawAmt = amountInput.value.trim();
    const note = document.getElementById('noteInput').value.trim();

    if (!/^\d+(\.\d{1,2})?$/.test(rawAmt) || Number(rawAmt) <= 0) {
        amountHint.textContent = 'Enter a valid positive amount.';
        amountHint.className = 'form-hint error';
        return;
    }
    const amt = Number(rawAmt);
    if (amt > currentBalance) {
        amountHint.textContent = 'Insufficient funds for this transfer.';
        amountHint.className = 'form-hint error';
        return;
    }

    let targetLabel = '';
    if (method === 'p2p') {
        const query = emailInput.value.trim();
        if (!query) { resetRecipientPreview('Recipient email or mobile number is required.', true); return; }
        targetLabel = verifiedRecipient ? `${verifiedRecipient.name} (${verifiedRecipient.email})` : query;
    } else if (method === 'merchant') {
        targetLabel = document.getElementById('merchantCodeInput').value.trim().toUpperCase();
        if (!targetLabel) { alert('Please select a merchant or enter a Merchant ID.'); return; }
    } else if (method === 'upi') {
        targetLabel = document.getElementById('upiIdInput').value.trim();
        if (!targetLabel) { alert('Please enter a simulated UPI ID.'); return; }
    } else if (method === 'qr') {
        targetLabel = document.getElementById('qrCodeInput').value.trim();
        if (!targetLabel) { alert('Please enter or select a QR code.'); return; }
    } else if (method === 'card') {
        const digits = targetCardInput.value.replace(/\D/g, '');
        if (digits.length !== 16) { alert('Please enter a 16-digit simulated card number.'); return; }
        targetLabel = '**** **** **** ' + digits.slice(-4);
    }

    openConfirmModal({
        title: 'Confirm ' + method.toUpperCase() + ' Payment',
        htmlBody: `
            <p>Review details and enter your <strong>Payment PIN</strong> to authorize:</p>
            <div class="summary-list" style="margin-bottom: 14px;">
                <div class="summary-row"><span>Method</span><span>${escapeHtml(method.toUpperCase())}</span></div>
                <div class="summary-row"><span>Destination</span><span>${escapeHtml(targetLabel)}</span></div>
                <div class="summary-row"><span>Amount</span><span>${formatInr(amt)}</span></div>
                ${note ? `<div class="summary-row"><span>Note</span><span>${escapeHtml(note)}</span></div>` : ''}
                <div class="summary-row"><span>Projected Balance</span><span>${formatInr(currentBalance - amt)}</span></div>
            </div>
            <div class="form-group" style="margin-bottom: 0;">
                <label class="form-label" for="modalPaymentPin">Payment PIN (Demo PIN: 1234)</label>
                <input class="form-control mono" type="password" id="modalPaymentPin" maxlength="6" placeholder="Enter 4-6 digit PIN" autofocus>
                <div id="modalPinError" class="form-hint error" style="display: none;"></div>
            </div>
        `,
        confirmText: 'Authorize & Send',
        confirmClass: 'btn-emerald',
        onConfirm: () => {
            const pinVal = (document.getElementById('modalPaymentPin')?.value || '').trim();
            if (!/^\d{4,6}$/.test(pinVal)) {
                const errEl = document.getElementById('modalPinError');
                errEl.textContent = 'Please enter a valid 4 to 6 digit Payment PIN.';
                errEl.style.display = 'block';
                const submitBtn = document.getElementById('confirmModalSubmit');
                submitBtn.disabled = false;
                submitBtn.textContent = 'Authorize & Send';
                return;
            }
            document.getElementById('paymentPinHidden').value = pinVal;
            form.submit();
        },
    });
});
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
