# VaultFlow — E-Wallet Management System (PHP, MySQL, HTML, CSS, JS)

A clean, light fintech **E-Wallet Management System** built for a B.Tech Computer Science Engineering Software Engineering project using **HTML, CSS, Vanilla JavaScript, PHP (PDO), and MySQL (XAMPP)**.

---

## Folder Structure

```text
C:\xampp\htdocs\ewallet\
├── database.sql                   # 4-table MySQL schema (users, wallets, transactions, cards) + seed data
├── index.php                      # Entry router
├── login.php                      # Login page with role-based redirection
├── register.php                   # Customer registration (atomic user + wallet + starter card)
├── logout.php                     # Session termination
├── config/
│   └── database.php               # PDO MySQL connection + automatic schema bootstrap
├── includes/
│   ├── auth.php                   # Sessions, CSRF protection, RBAC guards
│   ├── functions.php              # Validation, ACID transfers, card generators, SVG icons
│   ├── header.php                 # Responsive sidebar + topbar shell
│   └── footer.php                 # Shared footer + reusable confirmation modal
├── assets/
│   ├── css/style.css              # Light Fintech stylesheet (#142B4A, #16A36A, #F5F7FA)
│   └── js/app.js                  # Sidebar toggle, balance hide/show, confirmation modals
├── customer/
│   ├── dashboard.php              # Balance card, summary KPIs, 7-day SVG chart, recent tx, card preview
│   ├── add-money.php              # Simulated deposit with confirmation dialog
│   ├── send-money.php             # Atomic P2P transfer by email + recipient preview + confirmation
│   ├── api-lookup-recipient.php   # JSON recipient verification endpoint
│   ├── withdraw.php               # Simulated withdrawal with balance locking & confirmation
│   ├── transactions.php           # Full searchable & filterable customer ledger
│   ├── cards.php                  # Virtual Card Management (display, freeze/unfreeze, add, remove)
│   └── profile.php                # View/edit profile & change password
└── admin/
    ├── dashboard.php              # Platform KPIs, volume breakdown chart, recent activity
    ├── users.php                  # Registered users directory + search + block/unblock
    ├── transactions.php           # Global read-only transaction audit log
    └── wallets.php                # Read-only customer wallet balance directory
```

---

## Pre-Seeded Demo Accounts

- **Administrator:** `admin@ewallet.local` / `Admin@123`
- **Customer 1:** `aarav@example.com` / `Password@123` (Balance: `$2,450.00`, 1 Active + 1 Frozen virtual card)
- **Customer 2:** `priya@example.com` / `Password@123` (Balance: `$1,820.50`)
- **Customer 3:** `rohan@example.com` / `Password@123` (Balance: `$940.00`)
- **Blocked Sample Customer:** `neha@example.com` / `Password@123` (Demonstrates blocked-account restriction)

---

## Setup on XAMPP

1. Start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Import `database.sql` via **phpMyAdmin** (`http://localhost/phpmyadmin`) or MySQL CLI (also auto-bootstraps on first visit if `ewallet_db` does not exist yet).
3. Open **`http://localhost/ewallet/`** in your browser.
