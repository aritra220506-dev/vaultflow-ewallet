<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$existing = currentUser();
if ($existing) {
    redirect($existing['role'] === 'admin' ? 'admin/dashboard.php' : 'customer/dashboard.php');
}

$selectedRole = ($_GET['role'] ?? $_POST['login_role'] ?? 'customer') === 'admin' ? 'admin' : 'customer';
$error = '';
$identifierValue = '';
$banks = getSupportedBanks();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $error = 'Security check failed (CSRF). Please refresh and try again.';
    } else {
        $identifierValue = trim($_POST['identifier'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($identifierValue === '' || $password === '') {
            $error = 'Please enter your email or mobile number and password.';
        } else {
            $pdo = getDbConnection();
            $digits = preg_replace('/\D/', '', $identifierValue);
            if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
                $digits = substr($digits, 2);
            }

            if (preg_match('/^\d{10}$/', $digits) && !str_contains($identifierValue, '@')) {
                $stmt = $pdo->prepare(
                    'SELECT user_id, name, email, mobile_number, password, role, status, failed_login_attempts, locked_until
                     FROM users WHERE mobile_number = ? LIMIT 1'
                );
                $stmt->execute([$digits]);
            } else {
                $stmt = $pdo->prepare(
                    'SELECT user_id, name, email, mobile_number, password, role, status, failed_login_attempts, locked_until
                     FROM users WHERE email = ? LIMIT 1'
                );
                $stmt->execute([strtolower($identifierValue)]);
            }
            $user = $stmt->fetch();

            if (!$user) {
                $error = 'Invalid credentials. Check your email/mobile number and password.';
            } elseif (!empty($user['locked_until']) && strtotime($user['locked_until']) > time()) {
                // 15-minute lockout active
                $minsLeft = max(1, (int) ceil((strtotime($user['locked_until']) - time()) / 60));
                $error = "Account temporarily locked due to 5 failed password attempts. Try again in {$minsLeft} minute(s).";
            } elseif ($user['status'] === 'blocked') {
                $error = 'Your account has been blocked by an administrator.';
            } elseif (!password_verify($password, $user['password'])) {
                $attempts = (int) $user['failed_login_attempts'] + 1;
                if ($attempts >= 5) {
                    $lockStmt = $pdo->prepare(
                        'UPDATE users SET failed_login_attempts = ?, locked_until = DATE_ADD(NOW(), INTERVAL 15 MINUTE) WHERE user_id = ?'
                    );
                    $lockStmt->execute([$attempts, (int) $user['user_id']]);
                    $error = '5 wrong password attempts in a row. Account locked for 15 minutes.';
                } else {
                    $updStmt = $pdo->prepare(
                        'UPDATE users SET failed_login_attempts = ?, locked_until = NULL WHERE user_id = ?'
                    );
                    $updStmt->execute([$attempts, (int) $user['user_id']]);
                    $remaining = 5 - $attempts;
                    $error = "Invalid password. {$remaining} attempt(s) remaining before 15-minute lockout.";
                }
            } elseif ($user['role'] !== $selectedRole) {
                $error = $selectedRole === 'admin'
                    ? 'This is a Customer account. Switch to the Customer Login tab above.'
                    : 'This is an Administrator account. Switch to the Admin Login tab above.';
            } else {
                // Reset failed attempts on successful login
                $resetStmt = $pdo->prepare('UPDATE users SET failed_login_attempts = 0, locked_until = NULL WHERE user_id = ?');
                $resetStmt->execute([(int) $user['user_id']]);

                if ($selectedRole === 'customer' && trim($_POST['bank_name'] ?? '') !== '') {
                    try {
                        updateUserBankDetails(
                            $pdo,
                            (int) $user['user_id'],
                            $_POST['bank_name'] ?? '',
                            $_POST['bank_account'] ?? '',
                            $_POST['bank_ifsc'] ?? 'VAULT0001',
                            $_POST['upi_id'] ?? (explode('@', $user['email'])[0] . '@vaultpay')
                        );
                    } catch (InvalidArgumentException $bankErr) {
                        $error = $bankErr->getMessage();
                    }
                }

                if ($error === '') {
                    loginUser($user);
                    setFlash('success', 'Welcome back, ' . $user['name'] . '!');
                    redirect($user['role'] === 'admin' ? 'admin/dashboard.php' : 'customer/dashboard.php');
                }
            }
        }
    }
}

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login · VaultFlow E-Wallet</title>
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
            <a href="<?= appUrl('register.php') ?>" class="btn btn-emerald btn-sm">Sign Up</a>
        </div>
    </header>

    <main class="auth-center-wrap">
        <div class="auth-glass-card">
            <div class="role-switch-bar" role="tablist" aria-label="Select Login Role">
                <button type="button" id="tabCustomer"
                        class="role-switch-btn <?= $selectedRole === 'customer' ? 'active' : '' ?>"
                        onclick="selectLoginRole('customer')">
                    <?= svgIcon('user', 'icon-sm') ?>
                    <span>Customer Login</span>
                </button>
                <button type="button" id="tabAdmin"
                        class="role-switch-btn <?= $selectedRole === 'admin' ? 'active' : '' ?>"
                        onclick="selectLoginRole('admin')">
                    <?= svgIcon('shield', 'icon-sm') ?>
                    <span>Admin Login</span>
                </button>
            </div>

            <h2 id="loginHeading"><?= $selectedRole === 'admin' ? 'Administrator Sign In' : 'Customer Sign In' ?></h2>
            <p class="sub" id="loginSub">
                <?= $selectedRole === 'admin'
                    ? 'Access platform analytics, user directory, complaints, and global audit.'
                    : 'Sign in with your email or 10-digit mobile number.' ?>
            </p>

            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?>" role="alert">
                    <span class="alert-dot"></span>
                    <span><?= e($flash['message']) ?></span>
                </div>
            <?php endif; ?>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error" role="alert">
                    <span class="alert-dot"></span>
                    <span><?= e($error) ?></span>
                </div>
            <?php endif; ?>

            <form method="POST" action="<?= appUrl('login.php') ?>" novalidate>
                <?= csrfField() ?>
                <input type="hidden" name="login_role" id="loginRoleInput" value="<?= e($selectedRole) ?>">

                <div class="form-group">
                    <label class="form-label" for="identifier">Email Address or Mobile Number</label>
                    <input class="form-control" type="text" id="identifier" name="identifier"
                           value="<?= e($identifierValue) ?>" placeholder="aarav@example.com or 9876543210" required autofocus>
                </div>

                <div class="form-group">
                    <label class="form-label" for="password">Password</label>
                    <input class="form-control" type="password" id="password" name="password"
                           placeholder="Enter your password" required>
                </div>

                <div id="bankConnectSection" style="display: <?= $selectedRole === 'customer' ? 'block' : 'none' ?>;">
                    <details class="bank-collapsible">
                        <summary>
                            <span>+ Connect / Update Bank Account (Optional Prototype)</span>
                            <span style="font-size: 0.72rem; color: var(--muted);">For fetching funds</span>
                        </summary>
                        <div style="margin-top: 12px;">
                            <div class="form-group">
                                <label class="form-label" for="loginBankName">Bank Name</label>
                                <select class="form-control" id="loginBankName" name="bank_name">
                                    <option value="">Keep existing linked bank</option>
                                    <?php foreach ($banks as $bank): ?>
                                        <option value="<?= e($bank) ?>"><?= e($bank) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="grid-2" style="gap: 10px;">
                                <div class="form-group" style="margin-bottom: 8px;">
                                    <label class="form-label" for="loginBankAcc">Simulated Account No.</label>
                                    <input class="form-control" type="text" id="loginBankAcc" name="bank_account" placeholder="e.g. 542100004821">
                                </div>
                                <div class="form-group" style="margin-bottom: 8px;">
                                    <label class="form-label" for="loginBankIfsc">IFSC / Routing Code</label>
                                    <input class="form-control" type="text" id="loginBankIfsc" name="bank_ifsc" placeholder="HDFC0001234">
                                </div>
                            </div>
                            <div class="form-group" style="margin-bottom: 0;">
                                <label class="form-label" for="loginUpiId">Simulated UPI ID</label>
                                <input class="form-control" type="text" id="loginUpiId" name="upi_id" placeholder="yourname@vaultpay">
                            </div>
                        </div>
                    </details>
                </div>

                <button type="submit" id="loginSubmitBtn" class="btn <?= $selectedRole === 'admin' ? 'btn-primary' : 'btn-emerald' ?>" style="width: 100%;">
                    <?= $selectedRole === 'admin' ? 'Sign In as Administrator' : 'Sign In to Wallet' ?>
                </button>
            </form>

            <div class="demo-strip">
                <div class="demo-strip-title">Prototype Demo Accounts (Payment PIN: 1234)</div>
                <div id="customerDemoRow" class="demo-btn-row" style="display: <?= $selectedRole === 'customer' ? 'flex' : 'none' ?>;">
                    <button type="button" class="btn btn-outline btn-sm" onclick="fillDemo('customer', 'aarav@example.com', 'Password@123')">
                        Aarav (Email / 9876543210)
                    </button>
                    <button type="button" class="btn btn-outline btn-sm" onclick="fillDemo('customer', 'priya@example.com', 'Password@123')">
                        Priya (Customer)
                    </button>
                </div>
                <div id="adminDemoRow" class="demo-btn-row" style="display: <?= $selectedRole === 'admin' ? 'flex' : 'none' ?>;">
                    <button type="button" class="btn btn-outline btn-sm" onclick="fillDemo('admin', 'admin@ewallet.local', 'Admin@123')">
                        System Admin (admin@ewallet.local)
                    </button>
                </div>
            </div>

            <p class="auth-switch">
                New to VaultFlow? <a href="<?= appUrl('register.php') ?>">Create a customer wallet</a>
            </p>
        </div>
    </main>

    <script src="<?= appUrl('assets/js/app.js') ?>"></script>
    <script>
        function selectLoginRole(role) {
            const isAdmin = role === 'admin';
            document.getElementById('loginRoleInput').value = role;
            document.getElementById('tabCustomer').classList.toggle('active', !isAdmin);
            document.getElementById('tabAdmin').classList.toggle('active', isAdmin);
            document.getElementById('loginHeading').textContent = isAdmin ? 'Administrator Sign In' : 'Customer Sign In';
            document.getElementById('loginSub').textContent = isAdmin
                ? 'Access platform analytics, user directory, complaints, and global audit.'
                : 'Sign in with your email or 10-digit mobile number.';
            document.getElementById('bankConnectSection').style.display = isAdmin ? 'none' : 'block';
            document.getElementById('customerDemoRow').style.display = isAdmin ? 'none' : 'flex';
            document.getElementById('adminDemoRow').style.display = isAdmin ? 'flex' : 'none';

            const btn = document.getElementById('loginSubmitBtn');
            btn.className = 'btn ' + (isAdmin ? 'btn-primary' : 'btn-emerald');
            btn.textContent = isAdmin ? 'Sign In as Administrator' : 'Sign In to Wallet';
        }

        function fillDemo(role, identifier, password) {
            selectLoginRole(role);
            document.getElementById('identifier').value = identifier;
            document.getElementById('password').value = password;
        }
    </script>
</body>
</html>
