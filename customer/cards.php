<?php
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';

$user = requireCustomer();
$pdo = getDbConnection();
$userId = (int) $user['user_id'];
$banks = getSupportedBanks();
$themes = getCardThemes();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf('customer/cards.php');
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'add_card') {
            $newCardId = linkExistingCard(
                $pdo,
                $userId,
                $_POST['bank_name'] ?? '',
                $_POST['cardholder_name'] ?? '',
                $_POST['card_number'] ?? '',
                $_POST['expiry_date'] ?? '',
                $_POST['cvv'] ?? '',
                $_POST['card_type'] ?? 'Debit Card',
                $_POST['card_theme'] ?? 'navy'
            );
            setFlash('success', 'Existing card verified and linked to your wallet cleanly (CVV not stored).');
            redirect('customer/cards.php?card_id=' . $newCardId);
        } elseif ($action === 'toggle_status') {
            $cardId = (int) ($_POST['card_id'] ?? 0);
            $stmt = $pdo->prepare('SELECT card_id, masked_number, status FROM cards WHERE card_id = ? AND user_id = ? LIMIT 1');
            $stmt->execute([$cardId, $userId]);
            $card = $stmt->fetch();
            if (!$card) {
                throw new InvalidArgumentException('Selected card was not found.');
            }
            $newStatus = $card['status'] === 'active' ? 'frozen' : 'active';
            $upd = $pdo->prepare('UPDATE cards SET status = ? WHERE card_id = ? AND user_id = ?');
            $upd->execute([$newStatus, $cardId, $userId]);

            setFlash(
                $newStatus === 'frozen' ? 'warning' : 'success',
                'Card ' . $card['masked_number'] . ' is now ' . strtoupper($newStatus) . '.'
            );
            redirect('customer/cards.php?card_id=' . $cardId);
        } elseif ($action === 'remove_card') {
            $cardId = (int) ($_POST['card_id'] ?? 0);
            $stmt = $pdo->prepare('SELECT card_id, masked_number FROM cards WHERE card_id = ? AND user_id = ? LIMIT 1');
            $stmt->execute([$cardId, $userId]);
            $card = $stmt->fetch();
            if (!$card) {
                throw new InvalidArgumentException('Selected card was not found.');
            }
            $del = $pdo->prepare('DELETE FROM cards WHERE card_id = ? AND user_id = ?');
            $del->execute([$cardId, $userId]);

            setFlash('info', 'Linked card ' . $card['masked_number'] . ' has been removed.');
            redirect('customer/cards.php');
        }
    } catch (Throwable $e) {
        setFlash('error', $e->getMessage());
        redirect('customer/cards.php');
    }
}

$stmt = $pdo->prepare('SELECT * FROM cards WHERE user_id = ? ORDER BY created_at DESC, card_id DESC');
$stmt->execute([$userId]);
$cards = $stmt->fetchAll();

$selectedCard = null;
$requestedId = (int) ($_GET['card_id'] ?? 0);
if (!empty($cards)) {
    foreach ($cards as $c) {
        if ((int) $c['card_id'] === $requestedId) {
            $selectedCard = $c;
            break;
        }
    }
    if (!$selectedCard) {
        $selectedCard = $cards[0];
    }
}

$pageTitle = 'My Cards';
$activeNav = 'cards';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="stack-lg">
    <div class="welcome-row">
        <div>
            <h2 class="welcome-heading">My Wallet Cards</h2>
            <p class="welcome-sub">Link an existing card by selecting your bank, entering card details, and choosing from 6 custom card themes.</p>
        </div>
        <button type="button" class="btn btn-emerald" onclick="openAddCardModal()">
            <?= svgIcon('plus-circle', 'icon-sm') ?> Add Existing Card
        </button>
    </div>

    <?php if (empty($cards)): ?>
        <div class="card empty-state">
            <?= svgIcon('credit-card', 'icon-lg') ?>
            <h4>No cards linked yet</h4>
            <p>Click "Add Existing Card" to link a simulated bank card to your wallet.</p>
            <button type="button" class="btn btn-primary" style="margin-top: 10px;" onclick="openAddCardModal()">
                <?= svgIcon('plus-circle', 'icon-sm') ?> Add Existing Card
            </button>
        </div>
    <?php else: ?>
        <div class="grid-main-side">
            <!-- Selected Virtual Card Preview & Controls -->
            <section class="card stack-md">
                <div class="card-header" style="margin-bottom: 4px;">
                    <div>
                        <h3 class="card-title"><?= e($selectedCard['bank_name']) ?> &middot; <?= e($selectedCard['card_type']) ?></h3>
                        <p class="card-subtitle">Status:
                            <span class="badge badge-<?= e($selectedCard['status']) ?>">
                                <?= e($selectedCard['status']) ?>
                            </span>
                        </p>
                    </div>
                    <span class="mono" style="color: var(--muted);">Theme: <?= e(ucfirst($selectedCard['card_theme'])) ?></span>
                </div>

                <div class="virtual-card theme-<?= e($selectedCard['card_theme']) ?> <?= $selectedCard['status'] === 'frozen' ? 'is-frozen' : '' ?>">
                    <div class="vcard-top">
                        <div class="vcard-brand">
                            <?= svgIcon('bank', 'icon-sm') ?>
                            <span><?= e($selectedCard['bank_name']) ?></span>
                        </div>
                        <span class="badge badge-<?= e($selectedCard['status']) ?>">
                            <?= $selectedCard['status'] === 'frozen' ? 'Frozen' : 'Active' ?>
                        </span>
                    </div>

                    <div style="display: flex; align-items: center; justify-content: space-between; margin-top: 14px; position: relative; z-index: 1;">
                        <div class="vcard-chip"></div>
                        <span style="font-size: 0.74rem; opacity: 0.85; font-weight: 600;"><?= e($selectedCard['card_type']) ?></span>
                    </div>

                    <div class="vcard-number"><?= e($selectedCard['masked_number']) ?></div>

                    <div class="vcard-bottom">
                        <div>
                            <div class="vcard-label">Cardholder Name</div>
                            <div class="vcard-value"><?= e($selectedCard['cardholder_name']) ?></div>
                        </div>
                        <div>
                            <div class="vcard-label">Valid Thru</div>
                            <div class="vcard-value"><?= e($selectedCard['expiry_date']) ?></div>
                        </div>
                        <div class="vcard-emblem">
                            <span class="emblem-circle"></span>
                            <span class="emblem-circle second"></span>
                        </div>
                    </div>
                </div>

                <div class="filter-row" style="justify-content: space-between; padding-top: 6px;">
                    <form method="POST" action="<?= appUrl('customer/cards.php') ?>" id="toggleCardForm">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="toggle_status">
                        <input type="hidden" name="card_id" value="<?= (int) $selectedCard['card_id'] ?>">
                        <?php if ($selectedCard['status'] === 'active'): ?>
                            <button type="button" class="btn btn-outline"
                                    data-masked="<?= e($selectedCard['masked_number']) ?>"
                                    onclick="confirmToggleCard('freeze', this.dataset.masked)">
                                <?= svgIcon('snowflake', 'icon-sm') ?> Freeze Card
                            </button>
                        <?php else: ?>
                            <button type="button" class="btn btn-emerald"
                                    data-masked="<?= e($selectedCard['masked_number']) ?>"
                                    onclick="confirmToggleCard('unfreeze', this.dataset.masked)">
                                <?= svgIcon('check', 'icon-sm') ?> Unfreeze Card
                            </button>
                        <?php endif; ?>
                    </form>

                    <form method="POST" action="<?= appUrl('customer/cards.php') ?>" id="removeCardForm">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="remove_card">
                        <input type="hidden" name="card_id" value="<?= (int) $selectedCard['card_id'] ?>">
                        <button type="button" class="btn btn-danger-soft"
                                data-masked="<?= e($selectedCard['masked_number']) ?>"
                                onclick="confirmRemoveCard(this.dataset.masked)">
                            <?= svgIcon('trash', 'icon-sm') ?> Remove Card
                        </button>
                    </form>
                </div>

                <div class="alert alert-info" style="margin-bottom: 0;">
                    <span class="alert-dot"></span>
                    <span><strong>Prototype Security:</strong> Only the bank name and masked last 4 digits are saved. CVV and full 16-digit PANs are never stored in the database.</span>
                </div>
            </section>

            <!-- Card List -->
            <section class="card">
                <div class="card-header">
                    <div>
                        <h3 class="card-title">Linked Cards (<?= count($cards) ?>)</h3>
                        <p class="card-subtitle">Select any card to inspect, freeze, or remove</p>
                    </div>
                </div>

                <div class="stack-md">
                    <?php foreach ($cards as $c):
                        $isSelected = (int) $c['card_id'] === (int) $selectedCard['card_id'];
                    ?>
                        <a href="<?= appUrl('customer/cards.php?card_id=' . (int) $c['card_id']) ?>"
                           class="card-list-item <?= $isSelected ? 'selected' : '' ?>">
                            <div>
                                <div style="font-weight: 700; color: var(--heading); font-size: 0.9rem;">
                                    <?= e($c['bank_name']) ?> &middot; <?= e($c['masked_number']) ?>
                                </div>
                                <div style="font-size: 0.77rem; color: var(--muted);">
                                    <?= e($c['cardholder_name']) ?> &middot; Exp <?= e($c['expiry_date']) ?> &middot; <?= e(ucfirst($c['card_theme'])) ?>
                                </div>
                            </div>
                            <span class="badge badge-<?= e($c['status']) ?>"><?= e($c['status']) ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </section>
        </div>
    <?php endif; ?>
</div>

<!-- Add Existing Card Modal -->
<div id="addCardModal" class="modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="addCardTitle" hidden>
    <div class="modal-card">
        <div class="modal-header">
            <h3 id="addCardTitle" class="modal-title">Add Existing Card to Wallet</h3>
            <button type="button" class="modal-close" onclick="closeAddCardModal()" aria-label="Close">&times;</button>
        </div>

        <form method="POST" action="<?= appUrl('customer/cards.php') ?>" id="addCardForm">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="add_card">

            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
                <span class="form-hint">Enter simulated card details to link:</span>
                <button type="button" class="btn btn-outline btn-sm" style="padding: 4px 10px; font-size: 0.74rem;" onclick="fillSampleCard()">
                    Fill Sample Card
                </button>
            </div>

            <div class="grid-2" style="gap: 10px;">
                <div class="form-group">
                    <label class="form-label" for="cardBankName">Bank Name</label>
                    <select class="form-control" id="cardBankName" name="bank_name" required>
                        <option value="">Select Bank...</option>
                        <?php foreach ($banks as $bank): ?>
                            <option value="<?= e($bank) ?>" <?= ($user['bank_name'] ?? '') === $bank ? 'selected' : '' ?>><?= e($bank) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label" for="cardType">Card Type</label>
                    <select class="form-control" id="cardType" name="card_type">
                        <option value="Debit Card">Debit Card</option>
                        <option value="Credit Card">Credit Card</option>
                        <option value="Prepaid Wallet">Prepaid Wallet</option>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="cardholderNameInput">Cardholder Name</label>
                <input class="form-control" type="text" id="cardholderNameInput" name="cardholder_name"
                       value="<?= e($user['name']) ?>" minlength="2" maxlength="120" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="cardNumberInput">16-Digit Card Number</label>
                <input class="form-control mono" type="text" id="cardNumberInput" name="card_number"
                       placeholder="4521 8800 1234 5678" maxlength="19" required autocomplete="off">
                <div class="form-hint">Only the last 4 digits are saved (e.g., **** **** **** 5678).</div>
            </div>

            <div class="grid-2" style="gap: 10px;">
                <div class="form-group">
                    <label class="form-label" for="cardExpiryInput">Expiry Date (MM/YY)</label>
                    <input class="form-control mono" type="text" id="cardExpiryInput" name="expiry_date"
                           placeholder="09/29" maxlength="5" required autocomplete="off">
                </div>
                <div class="form-group">
                    <label class="form-label" for="cardCvvInput">CVV (3–4 digits)</label>
                    <input class="form-control mono" type="password" id="cardCvvInput" name="cvv"
                           placeholder="•••" maxlength="4" pattern="\d{3,4}" required autocomplete="off">
                </div>
            </div>

            <div class="form-group">
                <label class="form-label">Select Card Theme (6 Themes)</label>
                <div class="theme-picker">
                    <?php $firstTheme = true; foreach ($themes as $key => $meta): ?>
                        <label class="theme-option">
                            <input type="radio" name="card_theme" value="<?= e($key) ?>" <?= $firstTheme ? 'checked' : '' ?>>
                            <span class="theme-swatch" style="background: <?= e($meta['swatch']) ?>;"></span>
                            <span><?= e($meta['label']) ?></span>
                        </label>
                    <?php $firstTheme = false; endforeach; ?>
                </div>
            </div>

            <div class="modal-actions">
                <button type="button" class="btn btn-outline" onclick="closeAddCardModal()">Cancel</button>
                <button type="submit" class="btn btn-emerald">Link Card</button>
            </div>
        </form>
    </div>
</div>

<script>
const cardNumInput = document.getElementById('cardNumberInput');
const cardExpInput = document.getElementById('cardExpiryInput');

cardNumInput.addEventListener('input', () => {
    const digits = cardNumInput.value.replace(/\D/g, '').slice(0, 16);
    cardNumInput.value = digits.replace(/(\d{4})(?=\d)/g, '$1 ');
});

cardExpInput.addEventListener('input', () => {
    let digits = cardExpInput.value.replace(/\D/g, '').slice(0, 4);
    if (digits.length >= 3) {
        digits = digits.slice(0, 2) + '/' + digits.slice(2);
    }
    cardExpInput.value = digits;
});

function fillSampleCard() {
    const bankSel = document.getElementById('cardBankName');
    if (!bankSel.value) bankSel.value = 'HDFC Bank';
    const rand4 = () => String(Math.floor(1000 + Math.random() * 8999));
    cardNumInput.value = '4532 ' + rand4() + ' ' + rand4() + ' ' + rand4();
    cardExpInput.value = '09/29';
    document.getElementById('cardCvvInput').value = '482';
}

function openAddCardModal() {
    document.getElementById('addCardModal').hidden = false;
}
function closeAddCardModal() {
    document.getElementById('addCardModal').hidden = true;
}
function confirmToggleCard(actionType, maskedNumber) {
    const isFreeze = actionType === 'freeze';
    openConfirmModal({
        title: isFreeze ? 'Freeze Card' : 'Unfreeze Card',
        htmlBody: isFreeze
            ? `<p>Are you sure you want to freeze card <strong>${escapeHtml(maskedNumber)}</strong>? You can unfreeze it anytime.</p>`
            : `<p>Restore card <strong>${escapeHtml(maskedNumber)}</strong> to <strong>Active</strong> status?</p>`,
        confirmText: isFreeze ? 'Yes, Freeze Card' : 'Yes, Unfreeze Card',
        confirmClass: isFreeze ? 'btn-primary' : 'btn-emerald',
        onConfirm: () => document.getElementById('toggleCardForm').submit(),
    });
}
function confirmRemoveCard(maskedNumber) {
    openConfirmModal({
        title: 'Remove Linked Card',
        htmlBody: `<p>Are you sure you want to remove card <strong>${escapeHtml(maskedNumber)}</strong> from your wallet?</p>`,
        confirmText: 'Remove Card',
        confirmClass: 'btn-danger',
        onConfirm: () => document.getElementById('removeCardForm').submit(),
    });
}
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
