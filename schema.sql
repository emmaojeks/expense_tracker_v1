-- Imprest Ledger — Petty Cash / Imprest Expense Tracker
-- MySQL 8.0+ / MariaDB 10.4+ compatible schema and starter seed data

CREATE DATABASE IF NOT EXISTS `expense_tracker`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `expense_tracker`;

CREATE TABLE IF NOT EXISTS `users` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `full_name` VARCHAR(120) NOT NULL,
    `email` VARCHAR(190) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `role` ENUM('admin', 'accountant') NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `transactions` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `type` ENUM('credit', 'debit') NOT NULL,
    `category` VARCHAR(80) NOT NULL,
    `amount` DECIMAL(14, 2) NOT NULL,
    `description` VARCHAR(255) NOT NULL,
    `notes` TEXT NULL,
    `transaction_date` DATE NOT NULL,
    `receipt_path` VARCHAR(255) NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    CONSTRAINT `chk_transactions_amount_positive` CHECK (`amount` > 0),
    CONSTRAINT `fk_transactions_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
    KEY `idx_transactions_date_id` (`transaction_date`, `id`),
    KEY `idx_transactions_type` (`type`),
    KEY `idx_transactions_category` (`category`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed users:
-- Admin:      admin@company.com / Admin@1234
-- Accountant: accountant@company.com / Account@1234
INSERT IGNORE INTO `users` (`id`, `full_name`, `email`, `password_hash`, `role`) VALUES
    (1, 'Adaeze Okafor', 'admin@company.com', '$2y$10$Zo6l0aY37YrN1lGUXsgr0.DmEfJsa1xgeueVTwgUcXLZl8oXkD4XG', 'admin'),
    (2, 'Chinedu Balogun', 'accountant@company.com', '$2y$10$3vBVKt/7NX7m49Tv1KAgoucXQfWQMtULldOsfCNDulvrqocONF1Au', 'accountant');

-- Starter petty cash ledger rows (₦450,000.00 funded, ₦268,500.00 spent, ₦181,500.00 balance)
INSERT IGNORE INTO `transactions` (`id`, `user_id`, `type`, `category`, `amount`, `description`, `notes`, `transaction_date`, `receipt_path`) VALUES
    (1, 1, 'credit', 'Fund Replenishment', 250000.00, 'Opening imprest float replenishment', 'Bank transfer from GTBank operations account', DATE_SUB(CURDATE(), INTERVAL 42 DAY), NULL),
    (2, 2, 'debit', 'Office Supplies', 24500.00, 'A4 printing paper, toner cartridge & stationery', 'Purchased from Ikeja Computer Village vendor', DATE_SUB(CURDATE(), INTERVAL 39 DAY), NULL),
    (3, 2, 'debit', 'Transport & Fuel', 48000.00, 'Generator diesel (40 litres) & dispatch fuel', 'Power backup during grid outage', DATE_SUB(CURDATE(), INTERVAL 34 DAY), NULL),
    (4, 2, 'debit', 'Utilities & Internet', 35000.00, 'Office fibre broadband monthly renewal', 'MainOne SME plan', DATE_SUB(CURDATE(), INTERVAL 28 DAY), NULL),
    (5, 2, 'debit', 'Repairs & Maintenance', 62000.00, 'Inverter battery terminal & AC servicing', 'Preventive maintenance for front office unit', DATE_SUB(CURDATE(), INTERVAL 22 DAY), NULL),
    (6, 1, 'credit', 'Fund Replenishment', 200000.00, 'Mid-month petty cash top-up', 'Cheque encashment for operational float', DATE_SUB(CURDATE(), INTERVAL 18 DAY), NULL),
    (7, 2, 'debit', 'Logistics & Delivery', 29000.00, 'Dispatch rider fees for Lagos Island deliveries', 'Batch of 11 customer parcels', DATE_SUB(CURDATE(), INTERVAL 14 DAY), NULL),
    (8, 2, 'debit', 'Staff Welfare', 42500.00, 'Weekly team lunch & drinking water dispensers', 'Canteen refill and 12 dispenser bottles', DATE_SUB(CURDATE(), INTERVAL 8 DAY), NULL),
    (9, 2, 'debit', 'Miscellaneous', 27500.00, 'Stamp duty & bank POS paper rolls', 'Receipted at Victoria Island branch', DATE_SUB(CURDATE(), INTERVAL 3 DAY), NULL);
