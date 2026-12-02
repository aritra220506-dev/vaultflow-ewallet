<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$user = currentUser();
$dashboardHref = $user ? ($user['role'] === 'admin' ? 'admin/dashboard.php' : 'customer/dashboard.php') : null;
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>VaultFlow · Digital E-Wallet Home</title>
    <script>
        (function () {
            document.documentElement.setAttribute('data-theme', localStorage.getItem('vaultflow_theme') || 'light');
        })();
    </script>
    <link rel="stylesheet" href="<?= appUrl('assets/css/style.css') ?>">
</head>
<body>
    <header class="public-header">
        <a href="<?= appUrl('index.php') ?>" class="public-brand" title="VaultFlow Home">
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

            <?php if ($user): ?>
                <a href="<?= appUrl($dashboardHref) ?>" class="btn btn-emerald btn-sm">Open Dashboard</a>
                <a href="<?= appUrl('logout.php') ?>" class="btn btn-outline btn-sm">Logout</a>
            <?php else: ?>
                <a href="<?= appUrl('login.php') ?>" class="btn btn-outline btn-sm">Sign In</a>
                <a href="<?= appUrl('register.php') ?>" class="btn btn-emerald btn-sm">Create Wallet</a>
            <?php endif; ?>
        </div>
    </header>

    <main class="home-shell">
        <section class="hero-glass">
            <span class="hero-pill">
                <?= svgIcon('shield', 'icon-xs') ?> Simulated Fintech Prototype · ACID MySQL Transactions
            </span>

            <h1 class="hero-title">
                Modern Digital Wallet for Instant Transfers &amp; Card Control
            </h1>

            <p class="hero-desc">
                Connect your simulated bank account, fetch funds, send money via P2P, UPI, QR, or Card, and manage themed virtual cards in Light or Dark glassmorphic mode.
            </p>

            <div class="hero-cta-row">
                <?php if ($user): ?>
                    <a href="<?= appUrl($dashboardHref) ?>" class="btn btn-emerald">
                        <?= svgIcon('dashboard', 'icon-sm') ?> Go to My Dashboard
                    </a>
                <?php else: ?>
                    <a href="<?= appUrl('login.php?role=customer') ?>" class="btn btn-emerald">
                        <?= svgIcon('user', 'icon-sm') ?> Customer Login
                    </a>
                    <a href="<?= appUrl('login.php?role=admin') ?>" class="btn btn-primary">
                        <?= svgIcon('shield', 'icon-sm') ?> Admin Login
                    </a>
                    <a href="<?= appUrl('register.php') ?>" class="btn btn-outline">
                        <?= svgIcon('plus-circle', 'icon-sm') ?> Register New Wallet
                    </a>
                <?php endif; ?>
            </div>
        </section>

        <section class="grid-3">
            <div class="card">
                <div class="stat-icon emerald" style="margin-bottom: 12px;"><?= svgIcon('bank', 'icon-md') ?></div>
                <h3 class="card-title">Connected Bank Funding</h3>
                <p class="card-subtitle" style="margin-top: 6px; line-height: 1.6;">
                    Link your simulated bank account and UPI ID to fetch money into your wallet or withdraw anytime — just like modern payment apps.
                </p>
            </div>

            <div class="card">
                <div class="stat-icon navy" style="margin-bottom: 12px;"><?= svgIcon('send', 'icon-md') ?></div>
                <h3 class="card-title">P2P, UPI, QR &amp; Card Transfers</h3>
                <p class="card-subtitle" style="margin-top: 6px; line-height: 1.6;">
                    Send funds atomically to registered peers by email, or simulate instant payments via UPI ID, QR code, and card numbers.
                </p>
            </div>

            <div class="card">
                <div class="stat-icon amber" style="margin-bottom: 12px;"><?= svgIcon('credit-card', 'icon-md') ?></div>
                <h3 class="card-title">Custom Existing Card Vault</h3>
                <p class="card-subtitle" style="margin-top: 6px; line-height: 1.6;">
                    Link existing cards by choosing your bank, entering card details, picking from 6 premium card themes, and freezing or unfreezing anytime.
                </p>
            </div>
        </section>
    </main>

    <script src="<?= appUrl('assets/js/app.js') ?>"></script>
</body>
</html>
