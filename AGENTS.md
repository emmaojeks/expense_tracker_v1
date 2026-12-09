# AGENT.md — Project Rules \& Architecture

## 1\. Project Overview

A lightweight, two-role **Petty Cash / Imprest Expense Tracker** built as a clean, modern SaaS web application.

* **Tech Stack:** Vanilla HTML5, CSS3, Vanilla JavaScript, Bootstrap 5 (via CDN), PHP 8+ (OOP), and MySQL.
* **No Frameworks / No Build Tools:** Do not introduce Composer, npm, Laravel, React, or Tailwind. Keep everything runnable directly on a standard local server (WampServer/XAMPP) and shared hosting.

\---

## 2\. Core Domain Logic \& Roles

The system tracks a single central cash balance dynamically (`SUM(credits) - SUM(debits)`). Never store the running balance in a separate database column.

### User Roles (`users.role`)

1. **`admin` (Boss / Owner):**

   * Can **Add Funds** (`type = 'credit'`) via modal form.
   * Can **Delete** any transaction (must remove associated receipt file from `/uploads` if present).
   * Can **Export CSV** (`export.php`).
   * View-only for recording expenses (keeps financial separation clean).
2. **`accountant` (User):**

   * Can **Record Expenses** (`type = 'debit'`) via modal form, with optional receipt image upload.
   * Cannot add funds, edit, or delete existing transactions (prevents tampering).
   * Full read access to dashboard metrics and ledger history.

\---

## 3\. File Architecture

Maintain a flat, predictable file structure:

```text
/expense-tracker
├── AGENT.md            # Project rules and design system
├── schema.sql          # MySQL database \& table definitions + seed users
├── config.php          # PDO database connection, session\_start(), auth helpers
├── index.php           # Minimalist SaaS split/centered login page
├── dashboard.php       # Main SaaS workspace (KPI cards, filters, modals, ledger)
├── actions.php         # Form POST handler (add\_fund, add\_expense, delete\_tx)
├── export.php          # Streams transactions table as downloadable .csv
├── logout.php          # Destroys session and redirects to index.php
├── /assets
│   ├── style.css       # Custom SaaS overrides on top of Bootstrap 5
│   └── app.js          # Client-side search/filter, modal helpers, image preview
└── /uploads            # Stores uploaded receipt images (ignored in git)

