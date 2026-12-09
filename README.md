# Imprest Ledger — Petty Cash & Expense Tracker

A lightweight, two-role **Petty Cash / Imprest Expense Tracker** built for small businesses tracking cash inflows and daily expenses in **Nigerian Naira (`₦`)**. Designed to run directly on standard PHP/MySQL hosting (WampServer, XAMPP, or shared cPanel hosting) with zero build tools or frameworks.

---

## Features

- **Dynamic Cash Balance:** Computed live from the ledger (`SUM(credits) - SUM(debits)`), never stored in a separate balance column. Includes a low-balance alert when available cash drops below `₦20,000.00`.
- **Clean Two-Role Separation:**
  - **Admin (Owner):** Replenishes petty cash (`Fund Replenishment` credits), audits receipt images, exports filtered CSV reports, and deletes invalid entries (automatically removing attached receipt files). View-only for recording expenses.
  - **Accountant:** Records daily Naira expenses across 7 categories (*Office Supplies*, *Transport & Fuel*, *Utilities & Internet*, *Staff Welfare*, *Repairs & Maintenance*, *Logistics & Delivery*, *Miscellaneous*) with dates, optional notes, and receipt uploads.
- **Transactional Overdraft Protection:** Server-side row locking (`SELECT ... FOR UPDATE`) blocks recording any expense that exceeds the current available Naira balance.
- **Interactive Analytics (Chart.js):**
  - **Cash In vs. Cash Out** grouped bar chart (automatically switches between monthly and daily views based on the filtered date span).
  - **Expenses by Category** horizontal breakdown chart with Naira amounts and percentage share tooltips.
- **Live Filtering & CSV Export:** Filter the ledger in real time by keyword search, transaction type, category, and date range; charts and the Admin CSV export link update automatically to match active filters.
- **Receipt Image Previews:** Upload `JPG`, `PNG`, or `WEBP` receipts (up to 5 MB) with an instant client-side preview before saving and a modal lightbox viewer on the ledger.
- **Authentication & Password Management:** Email/password sign-in plus an in-app **Change Password** modal for both roles.

---

## Tech Stack

- **Backend:** PHP 8+ (OOP, PDO with prepared statements)
- **Database:** MySQL 8+ / MariaDB 10.4+
- **Frontend:** Vanilla HTML5, CSS3, Vanilla JavaScript
- **UI & Charts (CDN):** Bootstrap 5.3, Bootstrap Icons, Chart.js 4.4

No Composer, npm, Node.js, or build step required.

---

## Project Structure

```text
/expense_tracker_v1
├── AGENTS.md           # Project rules and architecture specification
├── README.md           # Documentation
├── schema.sql          # MySQL database, tables, and starter seed data
├── config.php          # DB config, PDO singleton, Auth, CSRF, Flash, ReceiptStorage, LedgerRepository
├── index.php           # Split-pane login page
├── dashboard.php       # Single-screen workspace (KPIs, charts, filters, ledger, modals)
├── actions.php         # POST router (add_fund, add_expense, delete_tx, change_password)
├── export.php          # Admin-only filtered UTF-8 CSV download
├── logout.php          # Session teardown and redirect
├── assets/
│   ├── style.css       # Custom Naira Ledger theme on top of Bootstrap 5
│   └── app.js          # Live filters, Chart.js rendering, receipt preview, modal helpers
└── uploads/            # Receipt image storage (includes .htaccess script-execution guard)
```

---

## Local Setup (WampServer / XAMPP / Shared Hosting)

1. **Clone into your web server root** (for example `C:\wamp64\www\` or `htdocs\`):
   ```bash
   git clone https://github.com/emmaojeks/expense_tracker_v1.git
   ```

2. **Import the database schema:**
   - Open **phpMyAdmin** and import `schema.sql`, **or** run via MySQL CLI:
     ```bash
     mysql -u root -p < schema.sql
     ```
   - This creates the `expense_tracker` database, `users` and `transactions` tables, two starter accounts, and 9 sample Naira transactions (`₦450,000.00` funded, `₦268,500.00` spent, `₦181,500.00` balance).

3. **Configure database credentials (if needed):**
   - `config.php` defaults to standard local settings (`127.0.0.1:3306`, database `expense_tracker`, user `root`, empty password) and also reads environment variables if present:
     - `DB_HOST`
     - `DB_PORT`
     - `DB_NAME`
     - `DB_USER`
     - `DB_PASS`

4. **Ensure `uploads/` is writable** by the web server (PHP) process.

5. **Open in your browser:**
   ```text
   http://localhost/expense_tracker_v1/
   ```

---

## Default Demo Accounts

| Role | Email | Default Password | Capabilities |
| :--- | :--- | :--- | :--- |
| **Admin** | `admin@company.com` | `Admin@1234` | Add funds, delete transactions, export CSV, view ledger & charts |
| **Accountant** | `accountant@company.com` | `Account@1234` | Record expenses & upload receipts, view ledger & charts |

Both users can change their passwords immediately after signing in via the **Change Password** button in the top bar.

---

## Security & Production Notes

- **Passwords:** Hashed with `bcrypt` (`password_hash` / `password_verify`) with automatic rehash checks and session ID regeneration on login and password change.
- **Sessions & CSRF:** Uses `HttpOnly`, `SameSite=Lax`, strict-mode sessions (`Secure` automatically enabled over HTTPS) and timing-safe CSRF token validation (`hash_equals`) on every POST form.
- **Receipt Upload Hardening:** Validates file size (`<= 5 MB`), `is_uploaded_file()`, `finfo` MIME type (`image/jpeg`, `image/png`, `image/webp`), and `getimagesize()`, stores files with randomized hex names, and ships `uploads/.htaccess` to disable directory indexing and script execution.
- **CSV Safety:** Escapes leading formula characters (`=`, `+`, `-`, `@`, tab, CR) on exported text fields and prepends a UTF-8 BOM for clean Excel rendering.

### Before Deploying to Production
1. Sign in as both **Admin** and **Accountant** and change the default seeded passwords.
2. Clear the sample rows in `transactions` (`TRUNCATE TABLE transactions;`) if starting with a fresh ledger.
3. Serve the site over **HTTPS** and set `DB_PASS` (or update `config.php`) with a dedicated, non-root database user.
