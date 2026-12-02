<?php
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';

$user = requireCustomer();
$pdo = getDbConnection();
$userId = (int) $user['user_id'];
$banks = getSupportedBanks();

$profileError = '';
$bankError = '';
$passwordError = '';
$pinError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf('customer/profile.php');
    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {
        $newName = trim($_POST['name'] ?? '');
        $newEmail = strtolower(trim($_POST['email'] ?? ''));
        $rawMobile = trim($_POST['mobile_number'] ?? '');

        if (mb_strlen($newName) < 2 || mb_strlen($newName) > 120) {
            $profileError = 'Full name must be between 2 and 120 characters.';
        } elseif (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
            $profileError = 'Please enter a valid email address.';
        } else {
            try {
                $cleanMobile = normalizeMobileNumber($rawMobile);
                $dupEmail = $pdo->prepare('SELECT user_id FROM users WHERE email = ? AND user_id <> ? LIMIT 1');
                $dupEmail->execute([$newEmail, $userId]);
                if ($dupEmail->fetch()) {
                    throw new InvalidArgumentException('That email address is already registered to another account.');
                }
                $dupMobile = $pdo->prepare('SELECT user_id FROM users WHERE mobile_number = ? AND user_id <> ? LIMIT 1');
                $dupMobile->execute([$cleanMobile, $userId]);
                if ($dupMobile->fetch()) {
                    throw new InvalidArgumentException('That mobile number is already registered to another account.');
                }

                $upd = $pdo->prepare('UPDATE users SET name = ?, email = ?, mobile_number = ? WHERE user_id = ?');
                $upd->execute([$newName, $newEmail, $cleanMobile, $userId]);
                setFlash('success', 'Your profile details have been updated.');
                redirect('customer/profile.php');
            } catch (InvalidArgumentException $e) {
                $profileError = $e->getMessage();
            }
        }
    } elseif ($action === 'update_bank') {
        try {
            updateUserBankDetails(
                $pdo,
                $userId,
                $_POST['bank_name'] ?? '',
                $_POST['bank_account'] ?? '',
                $_POST['bank_ifsc'] ?? '',
                $_POST['upi_id'] ?? ''
            );
            setFlash('success', 'Connected bank account & UPI handle updated cleanly.');
            redirect('customer/profile.php');
        } catch (InvalidArgumentException $e) {
            $bankError = $e->getMessage();
        }
    } elseif ($action === 'update_pin') {
        try {
            updatePaymentPin(
                $pdo,
                $userId,
                $_POST['account_password'] ?? '',
                $_POST['new_pin'] ?? ''
            );
            setFlash('success', 'Your Payment PIN has been updated cleanly.');
            redirect('customer/profile.php');
        } catch (InvalidArgumentException $e) {
            $pinError = $e->getMessage();
        }
    } elseif ($action === 'change_password') {
        $currentPw = $_POST['current_password'] ?? '';
        $newPw = $_POST['new_password'] ?? '';
        $confirmPw = $_POST['confirm_password'] ?? '';

        $stmt = $pdo->prepare('SELECT password FROM users WHERE user_id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $row = $stmt->fetch();

        if (!$row || !password_verify($currentPw, $row['password'])) {
            $passwordError = 'Your current password is incorrect.';
        } elseif (strlen($newPw) < 6) {
            $passwordError = 'New password must be at least 6 characters long.';
        } elseif ($newPw !== $confirmPw) {
            $passwordError = 'New password and confirmation do not match.';
        } else {
            $hash = password_hash($newPw, PASSWORD_DEFAULT);
            $upd = $pdo->prepare('UPDATE users SET password = ? WHERE user_id = ?');
            $upd->execute([$hash, $userId]);
            setFlash('success', 'Your password has been changed successfully.');
            redirect('customer/profile.php');
        }
    }
}

$pageTitle = 'My Profile';
$activeNav = 'profile';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="stack-lg">
    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Account &amp; Connected Bank Overview</h2>
                <p class="card-subtitle">Your customer identity, mobile number, and linked simulated bank details</p>
            </div>
            <span class="badge badge-<?= e($user['status']) ?>"><?= e($user['status']) ?></span>
        </div>

        <div class="grid-4">
            <div>
                <div class="stat-label">Customer Name</div>
                <div style="font-size: 1rem; font-weight: 700; color: var(--heading); margin-top: 4px;"><?= e($user['name']) ?></div>
            </div>
            <div>
                <div class="stat-label">Email &amp; Mobile</div>
                <div style="font-size: 0.92rem; font-weight: 600; color: var(--text); margin-top: 4px;">
                    <?= e($user['email']) ?><br>
                    <span class="mono" style="color: var(--muted);"><?= e($user['mobile_number'] ?: 'Not set') ?></span>
                </div>
            </div>
            <div>
                <div class="stat-label">Linked Bank</div>
                <div style="font-size: 0.92rem; font-weight: 600; color: var(--emerald); margin-top: 4px;">
                    <?= $user['bank_name'] ? e($user['bank_name'] . ' (' . $user['bank_account_masked'] . ')') : 'Not linked' ?>
                </div>
            </div>
            <div>
                <div class="stat-label">Account Created</div>
                <div style="font-size: 0.92rem; font-weight: 600; color: var(--text); margin-top: 4px;"><?= e(formatDateOnly($user['created_at'])) ?></div>
            </div>
        </div>
    </section>

    <section class="card">
        <div class="card-header">
            <div>
                <h3 class="card-title">Connected Bank Details (Simulated Prototype)</h3>
                <p class="card-subtitle">Connect or update your bank account and UPI ID for fetching funds into your wallet.</p>
            </div>
        </div>

        <?php if ($bankError !== ''): ?>
            <div class="alert alert-error" role="alert">
                <span class="alert-dot"></span>
                <span><?= e($bankError) ?></span>
            </div>
        <?php endif; ?>

        <form method="POST" action="<?= appUrl('customer/profile.php') ?>">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="update_bank">

            <div class="grid-2" style="gap: 14px;">
                <div class="form-group">
                    <label class="form-label" for="profBankName">Bank Name</label>
                    <select class="form-control" id="profBankName" name="bank_name" required>
                        <option value="">Select Bank...</option>
                        <?php foreach ($banks as $bank): ?>
                            <option value="<?= e($bank) ?>" <?= ($user['bank_name'] ?? '') === $bank ? 'selected' : '' ?>><?= e($bank) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label" for="profBankAccount">Simulated Account Number</label>
                    <input class="form-control mono" type="text" id="profBankAccount" name="bank_account"
                           placeholder="Enter 6-18 digits (current: <?= e($user['bank_account_masked'] ?: 'None') ?>)" required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="profBankIfsc">IFSC / Routing Code</label>
                    <input class="form-control mono" type="text" id="profBankIfsc" name="bank_ifsc"
                           value="<?= e($user['bank_ifsc'] ?? '') ?>" placeholder="HDFC0001234" required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="profUpiId">Simulated UPI ID</label>
                    <input class="form-control" type="text" id="profUpiId" name="upi_id"
                           value="<?= e($user['upi_id'] ?? '') ?>" placeholder="yourname@vaultpay" required>
                </div>
            </div>

            <button type="submit" class="btn btn-emerald">
                <?= svgIcon('bank', 'icon-sm') ?> Save Bank Details
            </button>
        </form>
    </section>

    <div class="grid-3">
        <!-- Edit Profile -->
        <section class="card">
            <div class="card-header">
                <div>
                    <h3 class="card-title">Edit Profile</h3>
                    <p class="card-subtitle">Update name, email, or mobile</p>
                </div>
            </div>

            <?php if ($profileError !== ''): ?>
                <div class="alert alert-error" role="alert">
                    <span class="alert-dot"></span>
                    <span><?= e($profileError) ?></span>
                </div>
            <?php endif; ?>

            <form method="POST" action="<?= appUrl('customer/profile.php') ?>">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="update_profile">

                <div class="form-group">
                    <label class="form-label" for="profileName">Full Name</label>
                    <input class="form-control" type="text" id="profileName" name="name"
                           value="<?= e($user['name']) ?>" minlength="2" maxlength="120" required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="profileEmail">Email Address</label>
                    <input class="form-control" type="email" id="profileEmail" name="email"
                           value="<?= e($user['email']) ?>" required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="profileMobile">Mobile Number (10 digits)</label>
                    <input class="form-control mono" type="tel" id="profileMobile" name="mobile_number"
                           value="<?= e($user['mobile_number'] ?? '') ?>" maxlength="13" required>
                </div>

                <button type="submit" class="btn btn-primary">Save Profile</button>
            </form>
        </section>

        <!-- Payment PIN Management -->
        <section class="card">
            <div class="card-header">
                <div>
                    <h3 class="card-title">Payment PIN</h3>
                    <p class="card-subtitle">4–6 digit PIN required for transfers</p>
                </div>
            </div>

            <?php if ($pinError !== ''): ?>
                <div class="alert alert-error" role="alert">
                    <span class="alert-dot"></span>
                    <span><?= e($pinError) ?></span>
                </div>
            <?php endif; ?>

            <form method="POST" action="<?= appUrl('customer/profile.php') ?>">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="update_pin">

                <div class="form-group">
                    <label class="form-label" for="pinAccountPw">Account Password</label>
                    <input class="form-control" type="password" id="pinAccountPw" name="account_password" required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="newPinInput">New Payment PIN (4–6 digits)</label>
                    <input class="form-control mono" type="password" id="newPinInput" name="new_pin"
                           maxlength="6" pattern="\d{4,6}" placeholder="e.g. 1234" required>
                    <div class="form-hint">Status: <?= !empty($user['has_pin']) ? 'PIN configured' : 'Not set yet' ?></div>
                </div>

                <button type="submit" class="btn btn-primary">Update Payment PIN</button>
            </form>
        </section>

        <!-- Change Password -->
        <section class="card">
            <div class="card-header">
                <div>
                    <h3 class="card-title">Change Password</h3>
                    <p class="card-subtitle">Minimum 6 characters</p>
                </div>
            </div>

            <?php if ($passwordError !== ''): ?>
                <div class="alert alert-error" role="alert">
                    <span class="alert-dot"></span>
                    <span><?= e($passwordError) ?></span>
                </div>
            <?php endif; ?>

            <form method="POST" action="<?= appUrl('customer/profile.php') ?>">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="change_password">

                <div class="form-group">
                    <label class="form-label" for="currentPassword">Current Password</label>
                    <input class="form-control" type="password" id="currentPassword" name="current_password" required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="newPassword">New Password</label>
                    <input class="form-control" type="password" id="newPassword" name="new_password" minlength="6" required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="confirmPassword">Confirm New Password</label>
                    <input class="form-control" type="password" id="confirmPassword" name="confirm_password" minlength="6" required>
                </div>

                <button type="submit" class="btn btn-emerald">Update Password</button>
            </form>
        </section>
    </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
