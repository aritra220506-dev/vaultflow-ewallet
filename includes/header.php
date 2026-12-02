<?php
/**
 * Shared Dashboard Layout Header (Customer & Admin Sidebars)
 */
$user = $user ?? currentUser() ?? ['name' => 'Guest', 'email' => '', 'role' => 'customer'];
$pageTitle = $pageTitle ?? 'VaultFlow E-Wallet';
$activeNav = $activeNav ?? 'dashboard';
$isAdmin = ($user['role'] ?? '') === 'admin';
$flash = getFlash();

$customerNav = [
    ['id' => 'dashboard',    'label' => 'Dashboard',      'href' => 'customer/dashboard.php',    'icon' => 'dashboard'],
    ['id' => 'add-money',    'label' => 'Add Money',      'href' => 'customer/add-money.php',    'icon' => 'plus-circle'],
    ['id' => 'send-money',   'label' => 'Send Money',     'href' => 'customer/send-money.php',   'icon' => 'send'],
    ['id' => 'withdraw',     'label' => 'Withdraw Money', 'href' => 'customer/withdraw.php',     'icon' => 'arrow-down-circle'],
    ['id' => 'transactions', 'label' => 'Transactions',   'href' => 'customer/transactions.php', 'icon' => 'list'],
    ['id' => 'cards',        'label' => 'My Cards',       'href' => 'customer/cards.php',        'icon' => 'credit-card'],
    ['id' => 'complaints',   'label' => 'Complaints',     'href' => 'customer/complaints.php',   'icon' => 'message'],
    ['id' => 'profile',      'label' => 'My Profile',     'href' => 'customer/profile.php',      'icon' => 'user'],
];

$adminNav = [
    ['id' => 'dashboard',    'label' => 'Dashboard',         'href' => 'admin/dashboard.php',    'icon' => 'dashboard'],
    ['id' => 'users',        'label' => 'Manage Users',      'href' => 'admin/users.php',        'icon' => 'users'],
    ['id' => 'transactions', 'label' => 'All Transactions',  'href' => 'admin/transactions.php', 'icon' => 'list'],
    ['id' => 'wallets',      'label' => 'Wallet Management', 'href' => 'admin/wallets.php',      'icon' => 'wallet'],
    ['id' => 'complaints',   'label' => 'Complaints',        'href' => 'admin/complaints.php',   'icon' => 'message'],
    ['id' => 'reports',      'label' => 'Reports & Flags',   'href' => 'admin/reports.php',      'icon' => 'chart'],
];

$navItems = $isAdmin ? $adminNav : $customerNav;
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> · VaultFlow E-Wallet</title>
    <script>
        (function () {
            var t = localStorage.getItem('vaultflow_theme') || 'light';
            document.documentElement.setAttribute('data-theme', t);
        })();
    </script>
    <link rel="stylesheet" href="<?= appUrl('assets/css/style.css') ?>">
</head>
<body class="app-body">
    <div id="sidebarOverlay" class="sidebar-overlay" onclick="toggleSidebar(false)"></div>

    <aside id="appSidebar" class="sidebar <?= $isAdmin ? 'sidebar-admin' : '' ?>">
        <!-- VaultFlow Logo Button -> Goes to Home Screen (index.php) -->
        <a href="<?= appUrl('index.php') ?>" class="sidebar-brand brand-link" title="Go to VaultFlow Home">
            <div class="brand-mark">
                <?= svgIcon('wallet', 'icon-md') ?>
            </div>
            <div>
                <div class="brand-name">VaultFlow</div>
                <div class="brand-sub"><?= $isAdmin ? 'Administrator Console' : 'Digital E-Wallet' ?></div>
            </div>
        </a>

        <nav class="sidebar-nav" aria-label="Main Navigation">
            <?php foreach ($navItems as $item): ?>
                <a href="<?= appUrl($item['href']) ?>"
                   class="nav-item <?= $activeNav === $item['id'] ? 'active' : '' ?>">
                    <?= svgIcon($item['icon'], 'icon-sm') ?>
                    <span><?= e($item['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="sidebar-footer">
            <a href="<?= appUrl('index.php') ?>" class="nav-item">
                <?= svgIcon('home', 'icon-sm') ?>
                <span>Home Screen</span>
            </a>
            <a href="<?= appUrl('logout.php') ?>" class="nav-item nav-logout">
                <?= svgIcon('logout', 'icon-sm') ?>
                <span>Logout</span>
            </a>
        </div>
    </aside>

    <div class="main-shell">
        <header class="topbar">
            <div class="topbar-left">
                <button type="button" class="mobile-menu-btn" onclick="toggleSidebar(true)" aria-label="Open navigation menu">
                    <?= svgIcon('menu', 'icon-md') ?>
                </button>
                <div>
                    <h1 class="topbar-title"><?= e($pageTitle) ?></h1>
                </div>
            </div>

            <div class="topbar-right">
                <button type="button" id="themeToggleBtn" class="theme-toggle-btn" onclick="toggleTheme()" aria-label="Toggle light and dark theme" title="Switch Light / Dark Mode">
                    <span class="theme-icon-sun"><?= svgIcon('sun', 'icon-sm') ?></span>
                    <span class="theme-icon-moon"><?= svgIcon('moon', 'icon-sm') ?></span>
                    <span class="theme-label" id="themeToggleLabel">Dark</span>
                </button>

                <span class="role-pill <?= $isAdmin ? 'role-admin' : 'role-customer' ?>">
                    <?= svgIcon($isAdmin ? 'shield' : 'user', 'icon-xs') ?>
                    <?= $isAdmin ? 'Administrator' : 'Customer' ?>
                </span>
                <div class="user-chip">
                    <div class="user-avatar"><?= e(strtoupper(substr($user['name'], 0, 1))) ?></div>
                    <div class="user-meta">
                        <div class="user-name"><?= e($user['name']) ?></div>
                        <div class="user-email"><?= e($user['email']) ?></div>
                    </div>
                </div>
            </div>
        </header>

        <main class="page-content">
            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?>" role="alert" data-auto-dismiss="true">
                    <span class="alert-dot"></span>
                    <span><?= e($flash['message']) ?></span>
                </div>
            <?php endif; ?>
