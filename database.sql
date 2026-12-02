-- ============================================================================
-- VaultFlow E-Wallet Management System - MySQL Database Schema & Seed Data
-- Compatible with XAMPP (MySQL / MariaDB)
-- Tables: users, wallets, transactions, cards, merchants, complaints
-- ============================================================================

SET NAMES utf8mb4;

CREATE DATABASE IF NOT EXISTS `ewallet_db`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `ewallet_db`;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `complaints`;
DROP TABLE IF EXISTS `merchants`;
DROP TABLE IF EXISTS `cards`;
DROP TABLE IF EXISTS `transactions`;
DROP TABLE IF EXISTS `wallets`;
DROP TABLE IF EXISTS `users`;
SET FOREIGN_KEY_CHECKS = 1;

-- 1. users: Customer & Admin accounts, mobile number, lockout tracking, hashed PIN & linked bank
CREATE TABLE `users` (
  `user_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(160) NOT NULL,
  `mobile_number` VARCHAR(15) NULL,
  `password` VARCHAR(255) NOT NULL,
  `payment_pin` VARCHAR(255) NULL,
  `role` ENUM('customer', 'admin') NOT NULL DEFAULT 'customer',
  `status` ENUM('active', 'blocked') NOT NULL DEFAULT 'active',
  `failed_login_attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `locked_until` DATETIME NULL,
  `bank_name` VARCHAR(100) NULL,
  `bank_account_masked` VARCHAR(32) NULL,
  `bank_ifsc` VARCHAR(24) NULL,
  `upi_id` VARCHAR(100) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `uk_users_email` (`email`),
  UNIQUE KEY `uk_users_mobile` (`mobile_number`),
  KEY `idx_users_role_status` (`role`, `status`),
  KEY `idx_users_upi_id` (`upi_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. wallets: 1-to-1 customer wallet balances
CREATE TABLE `wallets` (
  `wallet_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `balance` DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`wallet_id`),
  UNIQUE KEY `uk_wallets_user_id` (`user_id`),
  CONSTRAINT `fk_wallets_user` FOREIGN KEY (`user_id`)
    REFERENCES `users` (`user_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `chk_wallets_non_negative` CHECK (`balance` >= 0.00)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. transactions: Immutable deposit, transfer, merchant payment, and withdrawal ledger
CREATE TABLE `transactions` (
  `transaction_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `reference_id` VARCHAR(32) NOT NULL,
  `idempotency_key` VARCHAR(64) NULL,
  `sender_id` INT UNSIGNED NULL,
  `receiver_id` INT UNSIGNED NULL,
  `amount` DECIMAL(12, 2) NOT NULL,
  `type` ENUM('deposit', 'transfer', 'withdrawal') NOT NULL,
  `payment_method` ENUM('p2p', 'upi', 'qr', 'card', 'bank', 'merchant') NOT NULL DEFAULT 'p2p',
  `payment_detail` VARCHAR(160) NULL,
  `note` VARCHAR(255) NULL,
  `status` ENUM('completed', 'processing', 'failed', 'pending') NOT NULL DEFAULT 'completed',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`transaction_id`),
  UNIQUE KEY `uk_transactions_reference` (`reference_id`),
  UNIQUE KEY `uk_transactions_idempotency` (`idempotency_key`),
  KEY `idx_transactions_sender` (`sender_id`),
  KEY `idx_transactions_receiver` (`receiver_id`),
  KEY `idx_transactions_type` (`type`),
  KEY `idx_transactions_status` (`status`),
  KEY `idx_transactions_created_at` (`created_at`),
  CONSTRAINT `fk_transactions_sender` FOREIGN KEY (`sender_id`)
    REFERENCES `users` (`user_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_transactions_receiver` FOREIGN KEY (`receiver_id`)
    REFERENCES `users` (`user_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `chk_transactions_positive_amount` CHECK (`amount` > 0.00)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. cards: Simulated linked/virtual wallet card metadata (never stores real CVVs or full PANs)
CREATE TABLE `cards` (
  `card_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `bank_name` VARCHAR(100) NOT NULL DEFAULT 'HDFC Bank',
  `cardholder_name` VARCHAR(120) NOT NULL,
  `masked_number` VARCHAR(25) NOT NULL,
  `last_four` CHAR(4) NOT NULL,
  `expiry_date` CHAR(5) NOT NULL,
  `card_type` VARCHAR(40) NOT NULL DEFAULT 'Debit Card',
  `card_theme` VARCHAR(30) NOT NULL DEFAULT 'navy',
  `status` ENUM('active', 'frozen') NOT NULL DEFAULT 'active',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`card_id`),
  UNIQUE KEY `uk_cards_user_masked` (`user_id`, `masked_number`, `bank_name`),
  KEY `idx_cards_user_id` (`user_id`),
  CONSTRAINT `fk_cards_user` FOREIGN KEY (`user_id`)
    REFERENCES `users` (`user_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. merchants: Registered merchants for merchant payments
CREATE TABLE `merchants` (
  `merchant_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `merchant_code` VARCHAR(32) NOT NULL,
  `merchant_name` VARCHAR(120) NOT NULL,
  `category` VARCHAR(60) NOT NULL,
  `status` ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`merchant_id`),
  UNIQUE KEY `uk_merchants_code` (`merchant_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. complaints: Customer transaction complaints & Admin resolution
CREATE TABLE `complaints` (
  `complaint_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `transaction_ref` VARCHAR(32) NULL,
  `subject` VARCHAR(150) NOT NULL,
  `message` TEXT NOT NULL,
  `status` ENUM('open', 'resolved') NOT NULL DEFAULT 'open',
  `admin_reply` TEXT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `resolved_at` DATETIME NULL,
  PRIMARY KEY (`complaint_id`),
  KEY `idx_complaints_user` (`user_id`),
  KEY `idx_complaints_status` (`status`),
  CONSTRAINT `fk_complaints_user` FOREIGN KEY (`user_id`)
    REFERENCES `users` (`user_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- Seed Data
-- Admin password: Admin@123
-- Customer password: Password@123 | Demo Payment PIN: 1234
-- ============================================================================

INSERT INTO `users` (`user_id`, `name`, `email`, `mobile_number`, `password`, `payment_pin`, `role`, `status`, `bank_name`, `bank_account_masked`, `bank_ifsc`, `upi_id`, `created_at`) VALUES
  (1, 'System Administrator', 'admin@ewallet.local', '9000000001', '$2y$12$E/oOgdIw1VbV9QgifQjv0O0rF6SLkCLc.Uy37IhffHm7EKjaeBq/y', NULL, 'admin', 'active', NULL, NULL, NULL, NULL, DATE_SUB(NOW(), INTERVAL 15 DAY)),
  (2, 'Aarav Sharma', 'aarav@example.com', '9876543210', '$2y$12$HcuomYEO.kj7FM6Q4M8qS.CQ7VW6x92F6sPrXmQoNh5xn9NigT6T.', '$2y$12$Lyiw62AApywdRmKUV7T7ju.REUTlho7aLZOmeDK8LDJu60C5y9SLa', 'customer', 'active', 'HDFC Bank', 'XXXX XXXX 4821', 'HDFC0001234', 'aarav@vaultpay', DATE_SUB(NOW(), INTERVAL 10 DAY)),
  (3, 'Priya Patel', 'priya@example.com', '9876543211', '$2y$12$HcuomYEO.kj7FM6Q4M8qS.CQ7VW6x92F6sPrXmQoNh5xn9NigT6T.', '$2y$12$Lyiw62AApywdRmKUV7T7ju.REUTlho7aLZOmeDK8LDJu60C5y9SLa', 'customer', 'active', 'ICICI Bank', 'XXXX XXXX 7719', 'ICIC0000412', 'priya@vaultpay', DATE_SUB(NOW(), INTERVAL 8 DAY)),
  (4, 'Rohan Verma', 'rohan@example.com', '9876543212', '$2y$12$HcuomYEO.kj7FM6Q4M8qS.CQ7VW6x92F6sPrXmQoNh5xn9NigT6T.', '$2y$12$Lyiw62AApywdRmKUV7T7ju.REUTlho7aLZOmeDK8LDJu60C5y9SLa', 'customer', 'active', 'State Bank of India (SBI)', 'XXXX XXXX 3094', 'SBIN0005521', 'rohan@vaultpay', DATE_SUB(NOW(), INTERVAL 6 DAY)),
  (5, 'Neha Kapoor', 'neha@example.com', '9876543213', '$2y$12$HcuomYEO.kj7FM6Q4M8qS.CQ7VW6x92F6sPrXmQoNh5xn9NigT6T.', '$2y$12$Lyiw62AApywdRmKUV7T7ju.REUTlho7aLZOmeDK8LDJu60C5y9SLa', 'customer', 'blocked', 'Axis Bank', 'XXXX XXXX 9182', 'UTIB0000908', 'neha@vaultpay', DATE_SUB(NOW(), INTERVAL 5 DAY));

INSERT INTO `wallets` (`wallet_id`, `user_id`, `balance`, `updated_at`) VALUES
  (1, 2, 2450.00, NOW()),
  (2, 3, 1820.50, NOW()),
  (3, 4, 940.00, NOW()),
  (4, 5, 150.00, NOW());

INSERT INTO `merchants` (`merchant_code`, `merchant_name`, `category`, `status`) VALUES
  ('MERCH-101', 'Campus Cafeteria', 'Food & Dining', 'active'),
  ('MERCH-102', 'TechBook Store', 'Books & Stationery', 'active'),
  ('MERCH-103', 'Metro Transit Pass', 'Transport', 'active'),
  ('MERCH-104', 'CloudLab Hosting', 'Education & Tech', 'active');

INSERT INTO `transactions` (`reference_id`, `sender_id`, `receiver_id`, `amount`, `type`, `payment_method`, `payment_detail`, `note`, `status`, `created_at`) VALUES
  ('TXN-2026-1001', NULL, 2, 2000.00, 'deposit', 'bank', 'HDFC Bank (XXXX 4821)', 'Fetched from linked bank', 'completed', DATE_SUB(NOW(), INTERVAL 6 DAY)),
  ('TXN-2026-1002', NULL, 3, 1500.00, 'deposit', 'bank', 'ICICI Bank (XXXX 7719)', 'Account opening deposit', 'completed', DATE_SUB(NOW(), INTERVAL 5 DAY)),
  ('TXN-2026-1003', NULL, 4, 1200.00, 'deposit', 'bank', 'SBI (XXXX 3094)', 'Semester allowance deposit', 'completed', DATE_SUB(NOW(), INTERVAL 4 DAY)),
  ('TXN-2026-1004', 2, 3, 350.00, 'transfer', 'p2p', 'priya@example.com', 'Project hardware split', 'completed', DATE_SUB(NOW(), INTERVAL 3 DAY)),
  ('TXN-2026-1005', 4, 2, 260.00, 'transfer', 'upi', 'aarav@vaultpay', 'Lab book reimbursement', 'completed', DATE_SUB(NOW(), INTERVAL 2 DAY)),
  ('TXN-2026-1006', 2, NULL, 160.00, 'withdrawal', 'bank', 'HDFC Bank (XXXX 4821)', 'Simulated bank withdrawal', 'completed', DATE_SUB(NOW(), INTERVAL 2 DAY)),
  ('TXN-2026-1007', NULL, 2, 700.00, 'deposit', 'bank', 'HDFC Bank (XXXX 4821)', 'Freelance UI milestone', 'completed', DATE_SUB(NOW(), INTERVAL 1 DAY)),
  ('TXN-2026-1008', 3, 4, 129.50, 'transfer', 'qr', 'QR-ROHAN-004', 'Team dinner settlement', 'completed', DATE_SUB(NOW(), INTERVAL 14 HOUR)),
  ('TXN-2026-1009', 4, NULL, 100.00, 'transfer', 'merchant', 'MERCH-102 · TechBook Store', 'Software Engineering textbook', 'completed', DATE_SUB(NOW(), INTERVAL 6 HOUR)),
  ('TXN-2026-1010', NULL, 5, 150.00, 'deposit', 'bank', 'Axis Bank (XXXX 9182)', 'Initial deposit', 'completed', DATE_SUB(NOW(), INTERVAL 5 DAY)),
  ('TXN-2026-1011', 3, NULL, 220.00, 'withdrawal', 'bank', 'ICICI Bank (XXXX 7719)', 'Simulated bank rejection (refunded)', 'failed', DATE_SUB(NOW(), INTERVAL 3 HOUR));

INSERT INTO `cards` (`user_id`, `bank_name`, `cardholder_name`, `masked_number`, `last_four`, `expiry_date`, `card_type`, `card_theme`, `status`, `created_at`) VALUES
  (2, 'HDFC Bank', 'Aarav Sharma', '**** **** **** 4521', '4521', '08/29', 'Debit Card', 'navy', 'active', DATE_SUB(NOW(), INTERVAL 9 DAY)),
  (2, 'ICICI Bank', 'Aarav Sharma', '**** **** **** 8834', '8834', '11/28', 'Debit Card', 'emerald', 'frozen', DATE_SUB(NOW(), INTERVAL 4 DAY)),
  (3, 'ICICI Bank', 'Priya Patel', '**** **** **** 6190', '6190', '05/29', 'Debit Card', 'royal', 'active', DATE_SUB(NOW(), INTERVAL 7 DAY)),
  (4, 'State Bank of India (SBI)', 'Rohan Verma', '**** **** **** 2047', '2047', '03/30', 'Virtual Debit', 'teal', 'active', DATE_SUB(NOW(), INTERVAL 5 DAY));

INSERT INTO `complaints` (`user_id`, `transaction_ref`, `subject`, `message`, `status`, `admin_reply`, `created_at`, `resolved_at`) VALUES
  (3, 'TXN-2026-1011', 'Withdrawal failed verification', 'My bank withdrawal of ₹220.00 failed, please confirm the refund status.', 'resolved', 'Your ₹220.00 withdrawal was automatically reversed back to your wallet balance immediately upon failure.', DATE_SUB(NOW(), INTERVAL 2 HOUR), DATE_SUB(NOW(), INTERVAL 1 HOUR)),
  (2, 'TXN-2026-1004', 'Receipt clarification', 'Need confirmation on reference ID TXN-2026-1004 for reimbursement.', 'open', NULL, DATE_SUB(NOW(), INTERVAL 45 MINUTE), NULL);
