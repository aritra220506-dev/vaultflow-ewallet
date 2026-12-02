<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$existing = currentUser();
if ($existing) {
    redirect($existing['role'] === 'admin' ? 'admin/dashboard.php' : 'customer/dashboard.php');
}

$error = '';
$nameValue = '';
$emailValue = '';
$mobileValue = '';
$bankNameValue = '';
$bankAccountValue = '';
$bankIfscValue = '';
$upiIdValue = '';
$banks = getSupportedBanks();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $error = 'Security verification failed (CSRF). Please reload and try again.';
    } else {
        $nameValue = trim($_POST['name'] ?? '');
        $emailValue = strtolower(trim($_POST['email'] ?? ''));
        $mobileValue = trim($_POST['mobile_number'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';
        $paymentPin = trim($_POST['payment_pin'] ?? '');

        $bankNameValue = trim($_POST['bank_name'] ?? '');
        $bankAccountValue = trim($_POST['bank_account'] ?? '');
        $bankIfscValue = strtoupper(trim($_POST['bank_ifsc'] ?? ''));
        $upiIdValue = strtolower(trim($_POST['upi_id'] ?? ''));

        if (mb_strlen($nameValue) < 2 || mb_strlen($nameValue) > 120) {
            $error = 'Please enter your full name (2 to 120 characters).';
        } elseif (!filter_var($emailValue, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } elseif (strlen($password) < 6) {
            $error = 'Password must be at least 6 characters long.';
        } elseif ($password !== $confirmPassword) {
            $error = 'Password and Confirm Password do not match.';
        } elseif (!preg_match('/^\d{4,6}$/', $paymentPin)) {
            $error = 'Please choose a 4 to 6 digit Payment PIN for approving transfers.';
        } elseif ($bankNameValue === '' || $bankAccountValue === '' || $bankIfscValue === '') {
            $error = 'Please connect a simulated bank account (Bank Name, Account Number, and IFSC).';
        } else {
            try {
                $pdo = getDbConnection();
                $userId = registerCustomerAccount(
                    $pdo,
                    $nameValue,
                    $emailValue,
                    $mobileValue,
                    $password,
                    $paymentPin,
                    [
                        'bank_name'    => $bankNameValue,
                        'bank_account' => $bankAccountValue,
                        'bank_ifsc'    => $bankIfscValue,
                        'upi_id'       => $upiIdValue,
                    ]
                );

                $stmt = $pdo->prepare('SELECT user_id, name, email, mobile_number, role, status FROM users WHERE user_id = ?');
                $stmt->execute([$userId]);
                $newUser = $stmt->fetch();

                loginUser($newUser);
                setFlash('success', 'Wallet account created (₹0.00 balance) and simulated bank linked!');
                redirect('customer/dashboard.php');
            } catch (InvalidArgumentException $e) {
                $error = $e->getMessage();
            } catch (Throwable $e) {
                error_log('Registration error: ' . $e->getMessage());
                $error = 'Registration failed due to a server error. Please try again.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register · VaultFlow E-Wallet</title>
    <script>
        (function () {
            document.documentElement.setAttribute('data-theme', localStorage.getItem('vaultflow_theme') || 'light');
        })();
    </script>
    <link rel="stylesheet" href="<?= appUrl('assets/css/style.css') ?>">
</head>
<body>
    <header class="public-header">
        <a href="<?= appUrl('index.php') ?>" class="public-brand" title="Go to Home Screen">
            <div class="brand-mark"><?= svgIcon('wallet', 'icon-md') ?></div>
            <div>
                <div class="brand-name">VaultFlow</div>
                <div class="brand-sub">Digital E-Wallet System</div>
            </div>
        </a>

        <div class="public-nav-actions">
            <button type="button" id="themeToggleBtn" class="theme-toggle-btn" onclick="toggleTheme()" aria-label="Toggle theme">
                <span class="theme-icon-sun"><?= svgIcon('sun', 'icon-sm') ?></span>
                <span class="theme-icon-moon"><?= svgIcon('moon', 'icon-sm') ?></span>
                <span id="themeToggleLabel">Dark</span>
            </button>
            <a href="<?= appUrl('index.php') ?>" class="btn btn-outline btn-sm">Home</a>
            <a href="<?= appUrl('login.php') ?>" class="btn btn-primary btn-sm">Sign In</a>
        </div>
    </header>

    <main class="auth-center-wrap">
        <div class="auth-glass-card wide">
            <h2>Create Customer Wallet</h2>
            <p class="sub">Register with your details, 10-digit mobile number, Payment PIN, and linked bank account.</p>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error" role="alert">
                    <span class="alert-dot"></span>
                    <span><?= e($error) ?></span>
                </div>
            <?php endif; ?>

            <form method="POST" action="<?= appUrl('register.php') ?>" id="registerForm">
                <?= csrfField() ?>

                <div class="grid-2" style="gap: 12px;">
                    <div class="form-group">
                        <label class="form-label" for="name">Full Name</label>
                        <input class="form-control" type="text" id="name" name="name"
                               value="<?= e($nameValue) ?>" placeholder="e.g. Ananya Roy" minlength="2" maxlength="120" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="mobile_number">Mobile Number (10 digits)</label>
                        <input class="form-control mono" type="tel" id="mobile_number" name="mobile_number"
                               value="<?= e($mobileValue) ?>" placeholder="9876543215" maxlength="13" required>
                    </div>
                </div>

                <div class="grid-2" style="gap: 12px;">
                    <div class="form-group">
                        <label class="form-label" for="email">Email Address</label>
                        <input class="form-control" type="email" id="email" name="email"
                               value="<?= e($emailValue) ?>" placeholder="ananya@example.com" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="payment_pin">Payment PIN (4–6 digits)</label>
                        <input class="form-control mono" type="password" id="payment_pin" name="payment_pin"
                               placeholder="e.g. 1234" maxlength="6" pattern="\d{4,6}" required>
                    </div>
                </div>

                <div class="grid-2" style="gap: 12px;">
                    <div class="form-group">
                        <label class="form-label" for="password">Password</label>
                        <input class="form-control" type="password" id="password" name="password"
                               placeholder="Minimum 6 characters" minlength="6" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="confirm_password">Confirm Password</label>
                        <input class="form-control" type="password" id="confirm_password" name="confirm_password"
                               placeholder="Re-enter password" minlength="6" required>
                        <div id="pwMatchHint" class="form-hint"></div>
                    </div>
                </div>

                <div class="bank-collapsible" style="border-style: solid; margin-top: 4px;">
                    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 10px;">
                        <span style="font-size: 0.84rem; font-weight: 700; color: var(--heading); display: inline-flex; align-items: center; gap: 6px;">
                            <?= svgIcon('bank', 'icon-xs') ?> Connect Simulated Bank Account
                        </span>
                        <button type="button" class="btn btn-outline btn-sm" style="padding: 4px 10px; font-size: 0.74rem;" onclick="fillDemoBank()">
                            Use Demo Bank
                        </button>
                    </div>

                    <div class="grid-2" style="gap: 10px;">
                        <div class="form-group" style="margin-bottom: 10px;">
                            <label class="form-label" for="regBankName">Bank Name</label>
                            <select class="form-control" id="regBankName" name="bank_name" required>
                                <option value="">Select Bank...</option>
                                <?php foreach ($banks as $bank): ?>
                                    <option value="<?= e($bank) ?>" <?= $bankNameValue === $bank ? 'selected' : '' ?>><?= e($bank) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group" style="margin-bottom: 10px;">
                            <label class="form-label" for="regBankAccount">Simulated Account No.</label>
                            <input class="form-control" type="text" id="regBankAccount" name="bank_account"
                                   value="<?= e($bankAccountValue) ?>" placeholder="e.g. 542100008192" required>
                        </div>
                    </div>

                    <div class="grid-2" style="gap: 10px;">
                        <div class="form-group" style="margin-bottom: 0;">
                            <label class="form-label" for="regBankIfsc">IFSC / Routing Code</label>
                            <input class="form-control" type="text" id="regBankIfsc" name="bank_ifsc"
                                   value="<?= e($bankIfscValue) ?>" placeholder="HDFC0001234" required>
                        </div>
                        <div class="form-group" style="margin-bottom: 0;">
                            <label class="form-label" for="regUpiId">Simulated UPI ID</label>
                            <input class="form-control" type="text" id="regUpiId" name="upi_id"
                                   value="<?= e($upiIdValue) ?>" placeholder="ananya@vaultpay">
                        </div>
                    </div>
                </div>

                <button type="submit" class="btn btn-emerald" style="width: 100%;">
                    Create Account &amp; Link Bank
                </button>
            </form>

            <p class="auth-switch">
                Already have an account? <a href="<?= appUrl('login.php') ?>">Sign in here</a>
            </p>
        </div>
    </main>

    <script src="<?= appUrl('assets/js/app.js') ?>"></script>
    <script>
        const pw = document.getElementById('password');
        const cpw = document.getElementById('confirm_password');
        const hint = document.getElementById('pwMatchHint');
        function checkMatch() {
            if (!cpw.value) { hint.textContent = ''; hint.className = 'form-hint'; return; }
            if (pw.value === cpw.value) {
                hint.textContent = 'Passwords match.';
                hint.className = 'form-hint success';
            } else {
                hint.textContent = 'Passwords do not match.';
                hint.className = 'form-hint error';
            }
        }
        pw.addEventListener('input', checkMatch);
        cpw.addEventListener('input', checkMatch);

        function fillDemoBank() {
            document.getElementById('regBankName').value = 'HDFC Bank';
            document.getElementById('regBankAccount').value = '54210000' + Math.floor(1000 + Math.random() * 8999);
            document.getElementById('regBankIfsc').value = 'HDFC0001234';
            const emailVal = document.getElementById('email').value.trim();
            const prefix = emailVal ? emailVal.split('@')[0].replace(/[^a-z0-9]/gi, '').toLowerCase() : 'demo';
            document.getElementById('regUpiId').value = (prefix || 'demo') + '@vaultpay';
        }
    </script>
</body>
</html>
