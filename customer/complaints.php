<?php
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';

$user = requireCustomer();
$pdo = getDbConnection();
$userId = (int) $user['user_id'];
$error = '';

$prefillRef = trim($_GET['ref'] ?? $_POST['transaction_ref'] ?? '');
$subjectVal = trim($_POST['subject'] ?? '');
$messageVal = trim($_POST['message'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf('customer/complaints.php');

    if (mb_strlen($subjectVal) < 4 || mb_strlen($subjectVal) > 150) {
        $error = 'Subject must be 4 to 150 characters.';
    } elseif (mb_strlen($messageVal) < 10) {
        $error = 'Please describe your issue in at least 10 characters.';
    } else {
        $cleanRef = $prefillRef !== '' ? substr($prefillRef, 0, 32) : null;
        if ($cleanRef !== null) {
            $chk = $pdo->prepare('SELECT 1 FROM transactions WHERE reference_id = ? AND (sender_id = ? OR receiver_id = ?) LIMIT 1');
            $chk->execute([$cleanRef, $userId, $userId]);
            if (!$chk->fetch()) {
                $error = 'Selected transaction reference does not belong to your account.';
            }
        }

        if ($error === '') {
            $ins = $pdo->prepare(
                'INSERT INTO complaints (user_id, transaction_ref, subject, message, status) VALUES (?, ?, ?, ?, ?)'
            );
            $ins->execute([$userId, $cleanRef, $subjectVal, $messageVal, 'open']);
            setFlash('success', 'Complaint submitted! An administrator will review and reply shortly.');
            redirect('customer/complaints.php');
        }
    }
}

$txListStmt = $pdo->prepare(
    'SELECT reference_id, type, amount, status FROM transactions WHERE sender_id = ? OR receiver_id = ? ORDER BY created_at DESC LIMIT 20'
);
$txListStmt->execute([$userId, $userId]);
$myTxOptions = $txListStmt->fetchAll();

$compStmt = $pdo->prepare('SELECT * FROM complaints WHERE user_id = ? ORDER BY created_at DESC');
$compStmt->execute([$userId]);
$complaints = $compStmt->fetchAll();

$pageTitle = 'Complaints & Support';
$activeNav = 'complaints';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="grid-main-side">
    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">My Transaction Complaints</h2>
                <p class="card-subtitle">Track open disputes and view administrator replies.</p>
            </div>
        </div>

        <?php if (empty($complaints)): ?>
            <div class="empty-state">
                <h4>No complaints raised</h4>
                <p>If you have an issue with any transaction, submit a complaint using the form.</p>
            </div>
        <?php else: ?>
            <div class="stack-md">
                <?php foreach ($complaints as $c): ?>
                    <div class="summary-list" style="margin-top: 0; padding: 14px 16px;">
                        <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px;">
                            <strong style="color: var(--heading);"><?= e($c['subject']) ?></strong>
                            <span class="badge badge-<?= e($c['status']) ?>"><?= e($c['status']) ?></span>
                        </div>
                        <div style="font-size: 0.78rem; color: var(--muted);">
                            <?php if ($c['transaction_ref']): ?>
                                Ref: <span class="mono"><?= e($c['transaction_ref']) ?></span> &middot;
                            <?php endif; ?>
                            Submitted <?= e(formatDateTime($c['created_at'])) ?>
                        </div>
                        <p style="margin: 6px 0 0; font-size: 0.87rem;"><?= e($c['message']) ?></p>

                        <?php if (!empty($c['admin_reply'])): ?>
                            <div style="margin-top: 8px; padding: 10px 12px; border-radius: 10px; background: var(--emerald-soft); border: 1px solid rgba(22, 163, 106, 0.25); font-size: 0.84rem;">
                                <strong style="color: var(--emerald);">Admin Reply:</strong> <?= e($c['admin_reply']) ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header">
            <div>
                <h3 class="card-title">Raise a New Complaint</h3>
                <p class="card-subtitle">Report an issue regarding any transaction</p>
            </div>
        </div>

        <?php if ($error !== ''): ?>
            <div class="alert alert-error" role="alert">
                <span class="alert-dot"></span>
                <span><?= e($error) ?></span>
            </div>
        <?php endif; ?>

        <form method="POST" action="<?= appUrl('customer/complaints.php') ?>">
            <?= csrfField() ?>

            <div class="form-group">
                <label class="form-label" for="transactionRef">Related Transaction (Optional)</label>
                <select class="form-control" id="transactionRef" name="transaction_ref">
                    <option value="">General Wallet / Account Issue</option>
                    <?php foreach ($myTxOptions as $t): ?>
                        <option value="<?= e($t['reference_id']) ?>" <?= $prefillRef === $t['reference_id'] ? 'selected' : '' ?>>
                            <?= e($t['reference_id'] . ' · ' . strtoupper($t['type']) . ' · ' . formatCurrency($t['amount']) . ' (' . $t['status'] . ')') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label" for="complaintSubject">Subject</label>
                <input class="form-control" type="text" id="complaintSubject" name="subject"
                       value="<?= e($subjectVal) ?>" placeholder="e.g. Delayed withdrawal or wrong transfer" minlength="4" maxlength="150" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="complaintMessage">Details</label>
                <textarea class="form-control" id="complaintMessage" name="message" rows="4"
                          placeholder="Describe your concern clearly..." minlength="10" required><?= e($messageVal) ?></textarea>
            </div>

            <button type="submit" class="btn btn-primary" style="width: 100%;">
                <?= svgIcon('message', 'icon-sm') ?> Submit Complaint
            </button>
        </form>
    </section>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
