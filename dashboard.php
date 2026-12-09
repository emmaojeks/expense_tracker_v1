<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

send_security_headers();

$user = Auth::requireLogin();
$isAdmin = $user['role'] === 'admin';
$isAccountant = $user['role'] === 'accountant';
$flashes = Flash::pull();

$dbError = null;
$summary = [
    'balance' => 0.0,
    'total_credits' => 0.0,
    'total_debits' => 0.0,
    'month_debits' => 0.0,
    'tx_count' => 0,
];
$transactions = [];

try {
    $pdo = Database::connection();
    $summary = LedgerRepository::getSummary($pdo);
    $transactions = LedgerRepository::getTransactions($pdo);
} catch (Throwable $e) {
    $dbError = 'Database connection or tables are not ready yet. Ensure MySQL is running and import schema.sql.';
}

$isLowBalance = $summary['balance'] < LOW_BALANCE_THRESHOLD;
$today = date('Y-m-d');

$ledgerPayload = array_map(
    static function (array $tx): array {
        return [
            'id' => (int) $tx['id'],
            'type' => (string) $tx['type'],
            'category' => (string) $tx['category'],
            'amount' => (float) $tx['amount'],
            'description' => (string) $tx['description'],
            'notes' => (string) ($tx['notes'] ?? ''),
            'transaction_date' => (string) $tx['transaction_date'],
            'receipt_path' => $tx['receipt_path'] !== null ? basename((string) $tx['receipt_path']) : null,
            'recorded_by' => (string) $tx['recorded_by'],
        ];
    },
    $transactions
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard — <?= e(APP_NAME) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/style.css" rel="stylesheet">
</head>
<body class="app-body">
<header class="topbar">
    <div class="container-xl d-flex flex-wrap align-items-center justify-content-between gap-2 py-3">
        <a href="dashboard.php" class="brand-lockup brand-lockup-dark text-decoration-none">
            <span class="brand-mark brand-mark-dark" aria-hidden="true">₦</span>
            <span>
                <span class="brand-name d-block lh-1"><?= e(APP_NAME) ?></span>
                <span class="brand-subtext">Petty Cash Workspace</span>
            </span>
        </a>

        <div class="d-flex flex-wrap align-items-center gap-2">
            <div class="user-pill">
                <span class="user-pill-name"><?= e($user['full_name']) ?></span>
                <span class="role-badge <?= $isAdmin ? 'role-badge-admin' : 'role-badge-accountant' ?>">
                    <?= $isAdmin ? 'Admin' : 'Accountant' ?>
                </span>
            </div>

            <button
                type="button"
                class="btn btn-sm btn-outline-ledger"
                data-bs-toggle="modal"
                data-bs-target="#changePasswordModal"
            >
                <i class="bi bi-key me-1"></i>Change Password
            </button>

            <a href="logout.php" class="btn btn-sm btn-outline-ledger">
                <i class="bi bi-box-arrow-right me-1"></i>Log out
            </a>
        </div>
    </div>
</header>

<main class="container-xl py-4">
    <?php foreach ($flashes as $flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show py-2 px-3 small mb-3" role="alert">
            <?= e($flash['message']) ?>
            <button type="button" class="btn-close btn-close-sm" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endforeach; ?>

    <?php if ($dbError !== null): ?>
        <section class="surface-card p-4 mb-4 border-danger-subtle">
            <h1 class="h5 fw-bold text-danger mb-2">
                <i class="bi bi-database-exclamation me-2"></i>Database Setup Required
            </h1>
            <p class="mb-2 text-muted-ink"><?= e($dbError) ?></p>
            <p class="mb-0 small text-muted-ink">
                Import <code>schema.sql</code> into MySQL and verify the credentials in <code>config.php</code>.
            </p>
        </section>
    <?php endif; ?>

    <!-- Hero Balance & KPI Band -->
    <section class="surface-card hero-kpi-card mb-4">
        <div class="row g-0 align-items-stretch">
            <div class="col-lg-5 p-4 hero-balance-col">
                <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                    <span class="metric-label">Current Cash Balance</span>
                    <?php if ($isLowBalance): ?>
                        <span class="status-badge status-badge-low">
                            <i class="bi bi-exclamation-triangle me-1"></i>Low cash — below <?= e(format_naira(LOW_BALANCE_THRESHOLD)) ?>
                        </span>
                    <?php else: ?>
                        <span class="status-badge status-badge-ok">
                            <i class="bi bi-check-circle me-1"></i>Healthy balance
                        </span>
                    <?php endif; ?>
                </div>

                <div class="hero-balance-value num <?= $isLowBalance ? 'text-amber-ink' : '' ?>">
                    <?= e(format_naira($summary['balance'])) ?>
                </div>

                <div class="d-flex flex-wrap gap-2 mt-3">
                    <?php if ($isAdmin): ?>
                        <button
                            type="button"
                            class="btn btn-brand"
                            data-bs-toggle="modal"
                            data-bs-target="#addFundModal"
                        >
                            <i class="bi bi-plus-lg me-1"></i>Add Funds
                        </button>
                        <a href="export.php" id="exportCsvBtn" class="btn btn-outline-ledger">
                            <i class="bi bi-download me-1"></i>Export CSV
                        </a>
                    <?php elseif ($isAccountant): ?>
                        <button
                            type="button"
                            class="btn btn-brand"
                            data-bs-toggle="modal"
                            data-bs-target="#addExpenseModal"
                        >
                            <i class="bi bi-plus-lg me-1"></i>Record Expense
                        </button>
                    <?php endif; ?>
                </div>
            </div>

            <div class="col-lg-7">
                <div class="row g-0 h-100 kpi-subgrid">
                    <div class="col-sm-4 kpi-cell p-4">
                        <div class="metric-label mb-2">Total Funds Added</div>
                        <div class="kpi-value num text-emerald-ink"><?= e(format_naira($summary['total_credits'])) ?></div>
                        <div class="kpi-caption">Cumulative imprest inflow</div>
                    </div>
                    <div class="col-sm-4 kpi-cell p-4">
                        <div class="metric-label mb-2">Total Expenses</div>
                        <div class="kpi-value num text-crimson-ink"><?= e(format_naira($summary['total_debits'])) ?></div>
                        <div class="kpi-caption">Cumulative cash out</div>
                    </div>
                    <div class="col-sm-4 kpi-cell p-4">
                        <div class="metric-label mb-2">Spent This Month</div>
                        <div class="kpi-value num"><?= e(format_naira($summary['month_debits'])) ?></div>
                        <div class="kpi-caption"><?= e((string) $summary['tx_count']) ?> total ledger entries</div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Insights Row (Chart.js) -->
    <section class="row g-3 mb-4">
        <div class="col-lg-7">
            <div class="surface-card p-3 p-md-4 h-100">
                <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
                    <div>
                        <h2 class="h6 fw-bold mb-0">Cash In vs. Cash Out</h2>
                        <div class="small text-muted-ink">Updates automatically with ledger filters</div>
                    </div>
                    <span id="cashFlowPeriodBadge" class="period-pill">Monthly</span>
                </div>
                <div class="chart-box">
                    <canvas id="cashFlowChart" aria-label="Cash in versus cash out chart"></canvas>
                    <div id="cashFlowEmpty" class="chart-empty d-none">
                        <i class="bi bi-bar-chart fs-4 mb-1"></i>
                        <span>No matching transactions to chart.</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="surface-card p-3 p-md-4 h-100">
                <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
                    <div>
                        <h2 class="h6 fw-bold mb-0">Expenses by Category</h2>
                        <div class="small text-muted-ink">Breakdown of filtered Naira spend</div>
                    </div>
                    <span class="period-pill">NGN (₦)</span>
                </div>
                <div class="chart-box">
                    <canvas id="categoryChart" aria-label="Expenses by category chart"></canvas>
                    <div id="categoryEmpty" class="chart-empty d-none">
                        <i class="bi bi-pie-chart fs-4 mb-1"></i>
                        <span>No expenses match the active filters.</span>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Filterable Ledger -->
    <section class="surface-card">
        <div class="p-3 p-md-4 border-bottom">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <div>
                    <h2 class="h6 fw-bold mb-0">Transaction Ledger</h2>
                    <div id="filteredCount" class="small text-muted-ink">
                        Showing <?= e((string) count($transactions)) ?> of <?= e((string) count($transactions)) ?> entries
                    </div>
                </div>
                <div id="filteredTotals" class="small fw-semibold num text-muted-ink"></div>
            </div>

            <div class="row g-2 align-items-end">
                <div class="col-12 col-md-4 col-lg-3">
                    <label for="filterSearch" class="form-label small fw-semibold mb-1">Search</label>
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                        <input
                            type="search"
                            id="filterSearch"
                            class="form-control"
                            placeholder="Description, note, person..."
                        >
                    </div>
                </div>

                <div class="col-6 col-md-2 col-lg-2">
                    <label for="filterType" class="form-label small fw-semibold mb-1">Type</label>
                    <select id="filterType" class="form-select form-select-sm">
                        <option value="">All types</option>
                        <option value="credit">Funds Added</option>
                        <option value="debit">Expenses</option>
                    </select>
                </div>

                <div class="col-6 col-md-3 col-lg-2">
                    <label for="filterCategory" class="form-label small fw-semibold mb-1">Category</label>
                    <select id="filterCategory" class="form-select form-select-sm">
                        <option value="">All categories</option>
                        <option value="<?= e(CREDIT_CATEGORY) ?>"><?= e(CREDIT_CATEGORY) ?></option>
                        <?php foreach (EXPENSE_CATEGORIES as $cat): ?>
                            <option value="<?= e($cat) ?>"><?= e($cat) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-6 col-md-3 col-lg-2">
                    <label for="filterFrom" class="form-label small fw-semibold mb-1">From Date</label>
                    <input type="date" id="filterFrom" class="form-control form-control-sm">
                </div>

                <div class="col-6 col-md-3 col-lg-2">
                    <label for="filterTo" class="form-label small fw-semibold mb-1">To Date</label>
                    <input type="date" id="filterTo" class="form-control form-control-sm">
                </div>

                <div class="col-12 col-md-2 col-lg-1 d-grid">
                    <button type="button" id="clearFiltersBtn" class="btn btn-sm btn-outline-ledger">
                        Reset
                    </button>
                </div>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table ledger-table align-middle mb-0" id="ledgerTable">
                <thead>
                <tr>
                    <th scope="col">Date</th>
                    <th scope="col">Description</th>
                    <th scope="col">Category</th>
                    <th scope="col">Recorded By</th>
                    <th scope="col">Receipt</th>
                    <th scope="col" class="text-end">Amount</th>
                    <?php if ($isAdmin): ?>
                        <th scope="col" class="text-end">Action</th>
                    <?php endif; ?>
                </tr>
                </thead>
                <tbody>
                <?php if ($transactions === []): ?>
                    <tr>
                        <td colspan="<?= $isAdmin ? '7' : '6' ?>" class="text-center py-5 text-muted-ink">
                            No transactions recorded yet.
                            <?= $isAdmin ? 'Use "Add Funds" to seed the opening float.' : 'Ask an Admin to fund petty cash, then record expenses here.' ?>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($transactions as $tx): ?>
                        <?php
                        $isCredit = $tx['type'] === 'credit';
                        $dateStr = (string) $tx['transaction_date'];
                        $dateDisplay = date('d M Y', strtotime($dateStr));
                        $receiptFile = $tx['receipt_path'] !== null ? basename((string) $tx['receipt_path']) : '';
                        $searchBlob = mb_strtolower(
                            $tx['description'] . ' ' . ($tx['notes'] ?? '') . ' ' . $tx['category'] . ' ' . $tx['recorded_by']
                        );
                        ?>
                        <tr
                            class="ledger-row"
                            data-id="<?= e((string) $tx['id']) ?>"
                            data-type="<?= e((string) $tx['type']) ?>"
                            data-category="<?= e((string) $tx['category']) ?>"
                            data-date="<?= e($dateStr) ?>"
                            data-amount="<?= e((string) $tx['amount']) ?>"
                            data-search="<?= e($searchBlob) ?>"
                        >
                            <td class="text-nowrap">
                                <span class="fw-medium" title="<?= e($dateStr) ?>"><?= e($dateDisplay) ?></span>
                            </td>
                            <td>
                                <div class="fw-semibold text-ink"><?= e((string) $tx['description']) ?></div>
                                <?php if (!empty($tx['notes'])): ?>
                                    <div class="small text-muted-ink ledger-notes"><?= e((string) $tx['notes']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="category-pill <?= $isCredit ? 'category-pill-credit' : 'category-pill-debit' ?>">
                                    <?= e((string) $tx['category']) ?>
                                </span>
                            </td>
                            <td class="small text-muted-ink text-nowrap">
                                <?= e((string) $tx['recorded_by']) ?>
                            </td>
                            <td>
                                <?php if ($receiptFile !== ''): ?>
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-receipt"
                                        data-bs-toggle="modal"
                                        data-bs-target="#receiptModal"
                                        data-receipt-url="uploads/<?= e(rawurlencode($receiptFile)) ?>"
                                        data-receipt-title="<?= e((string) $tx['description']) ?>"
                                        data-receipt-meta="<?= e($dateDisplay . ' • ' . format_naira($tx['amount'])) ?>"
                                    >
                                        <i class="bi bi-image me-1"></i>View
                                    </button>
                                <?php else: ?>
                                    <span class="text-muted-ink small">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-nowrap fw-bold num <?= $isCredit ? 'text-emerald-ink' : 'text-crimson-ink' ?>">
                                <?= $isCredit ? '+' : '-' ?><?= e(format_naira($tx['amount'])) ?>
                            </td>
                            <?php if ($isAdmin): ?>
                                <td class="text-end">
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-outline-danger-subtle"
                                        data-bs-toggle="modal"
                                        data-bs-target="#deleteModal"
                                        data-tx-id="<?= e((string) $tx['id']) ?>"
                                        data-tx-desc="<?= e((string) $tx['description']) ?>"
                                        data-tx-amount="<?= e(($isCredit ? '+' : '-') . format_naira($tx['amount'])) ?>"
                                        data-tx-has-receipt="<?= $receiptFile !== '' ? '1' : '0' ?>"
                                        aria-label="Delete transaction"
                                    >
                                        <i class="bi bi-trash3"></i>
                                    </button>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    <tr id="ledgerEmptyRow" class="d-none">
                        <td colspan="<?= $isAdmin ? '7' : '6' ?>" class="text-center py-5 text-muted-ink">
                            No transactions match your current filters.
                        </td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>

<!-- Embedded data for client-side charts and filtering -->
<script id="ledger-data" type="application/json"><?= json_encode($ledgerPayload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>

<?php if ($isAdmin): ?>
    <!-- Add Funds Modal (Admin Only) -->
    <div class="modal fade" id="addFundModal" tabindex="-1" aria-labelledby="addFundModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="post" action="actions.php">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="add_fund">

                    <div class="modal-header">
                        <h3 class="modal-title h5 fw-bold" id="addFundModalLabel">Add Funds to Petty Cash</h3>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-sm-6">
                                <label for="fundAmount" class="form-label small fw-semibold">Amount (₦)</label>
                                <input
                                    type="number"
                                    step="0.01"
                                    min="1"
                                    class="form-control num"
                                    id="fundAmount"
                                    name="amount"
                                    placeholder="50000.00"
                                    required
                                >
                            </div>
                            <div class="col-sm-6">
                                <label for="fundDate" class="form-label small fw-semibold">Date</label>
                                <input
                                    type="date"
                                    class="form-control"
                                    id="fundDate"
                                    name="transaction_date"
                                    value="<?= e($today) ?>"
                                    required
                                >
                            </div>
                            <div class="col-12">
                                <label for="fundDesc" class="form-label small fw-semibold">Source / Description</label>
                                <input
                                    type="text"
                                    maxlength="255"
                                    class="form-control"
                                    id="fundDesc"
                                    name="description"
                                    placeholder="e.g. Monthly float transfer from operations account"
                                    required
                                >
                            </div>
                            <div class="col-12">
                                <label for="fundNotes" class="form-label small fw-semibold">Notes <span class="text-muted-ink fw-normal">(optional)</span></label>
                                <textarea
                                    class="form-control"
                                    id="fundNotes"
                                    name="notes"
                                    rows="2"
                                    placeholder="Reference number, cheque ID, or remarks"
                                ></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-ledger" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-brand">Add Funds</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Delete Confirmation Modal (Admin Only) -->
    <div class="modal fade" id="deleteModal" tabindex="-1" aria-labelledby="deleteModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="post" action="actions.php">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="delete_tx">
                    <input type="hidden" name="transaction_id" id="deleteTxId" value="">

                    <div class="modal-header">
                        <h3 class="modal-title h5 fw-bold text-danger" id="deleteModalLabel">Delete Transaction</h3>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p class="mb-2">Are you sure you want to permanently remove this entry?</p>
                        <div class="delete-summary-box mb-2">
                            <div class="fw-semibold" id="deleteModalDesc"></div>
                            <div class="small num fw-bold mt-1" id="deleteModalAmount"></div>
                        </div>
                        <p id="deleteModalReceiptNote" class="small text-muted-ink mb-0 d-none">
                            <i class="bi bi-paperclip me-1"></i>The attached receipt image will also be deleted from storage.
                        </p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-ledger" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger">Delete Entry</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if ($isAccountant): ?>
    <!-- Record Expense Modal (Accountant Only) -->
    <div class="modal fade" id="addExpenseModal" tabindex="-1" aria-labelledby="addExpenseModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="post" action="actions.php" enctype="multipart/form-data">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="add_expense">

                    <div class="modal-header">
                        <h3 class="modal-title h5 fw-bold" id="addExpenseModalLabel">Record Petty Cash Expense</h3>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="balance-hint-bar mb-3">
                            <span>Available cash balance:</span>
                            <strong class="num"><?= e(format_naira($summary['balance'])) ?></strong>
                        </div>

                        <?php if ($summary['balance'] <= 0): ?>
                            <div class="alert alert-warning small py-2 px-3 mb-3">
                                Available balance is zero. An Admin must add funds before expenses can be logged.
                            </div>
                        <?php endif; ?>

                        <div class="row g-3">
                            <div class="col-sm-6">
                                <label for="expenseAmount" class="form-label small fw-semibold">Amount (₦)</label>
                                <input
                                    type="number"
                                    step="0.01"
                                    min="1"
                                    max="<?= e(number_format(max(0, $summary['balance']), 2, '.', '')) ?>"
                                    class="form-control num"
                                    id="expenseAmount"
                                    name="amount"
                                    placeholder="5000.00"
                                    required
                                    <?= $summary['balance'] <= 0 ? 'disabled' : '' ?>
                                >
                            </div>
                            <div class="col-sm-6">
                                <label for="expenseDate" class="form-label small fw-semibold">Date</label>
                                <input
                                    type="date"
                                    class="form-control"
                                    id="expenseDate"
                                    name="transaction_date"
                                    value="<?= e($today) ?>"
                                    required
                                    <?= $summary['balance'] <= 0 ? 'disabled' : '' ?>
                                >
                            </div>
                            <div class="col-12">
                                <label for="expenseCategory" class="form-label small fw-semibold">Category</label>
                                <select
                                    class="form-select"
                                    id="expenseCategory"
                                    name="category"
                                    required
                                    <?= $summary['balance'] <= 0 ? 'disabled' : '' ?>
                                >
                                    <option value="" selected disabled>Choose expense category...</option>
                                    <?php foreach (EXPENSE_CATEGORIES as $cat): ?>
                                        <option value="<?= e($cat) ?>"><?= e($cat) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12">
                                <label for="expenseDesc" class="form-label small fw-semibold">Description</label>
                                <input
                                    type="text"
                                    maxlength="255"
                                    class="form-control"
                                    id="expenseDesc"
                                    name="description"
                                    placeholder="e.g. Diesel purchase for office generator"
                                    required
                                    <?= $summary['balance'] <= 0 ? 'disabled' : '' ?>
                                >
                            </div>
                            <div class="col-12">
                                <label for="expenseNotes" class="form-label small fw-semibold">Notes <span class="text-muted-ink fw-normal">(optional)</span></label>
                                <textarea
                                    class="form-control"
                                    id="expenseNotes"
                                    name="notes"
                                    rows="2"
                                    placeholder="Vendor name, voucher ref, or extra context"
                                    <?= $summary['balance'] <= 0 ? 'disabled' : '' ?>
                                ></textarea>
                            </div>
                            <div class="col-12">
                                <label for="expenseReceiptInput" class="form-label small fw-semibold">
                                    Receipt Image <span class="text-muted-ink fw-normal">(optional — JPG, PNG, WEBP up to 5 MB)</span>
                                </label>
                                <input
                                    type="file"
                                    class="form-control form-control-sm"
                                    id="expenseReceiptInput"
                                    name="receipt"
                                    accept="image/jpeg,image/png,image/webp"
                                    <?= $summary['balance'] <= 0 ? 'disabled' : '' ?>
                                >
                                <div id="receiptClientError" class="text-danger small mt-1 d-none"></div>
                                <div id="receiptPreviewWrap" class="receipt-preview-wrap mt-2 d-none">
                                    <img id="receiptPreviewImg" src="" alt="Receipt preview" class="receipt-preview-thumb">
                                    <button type="button" id="clearReceiptBtn" class="btn btn-sm btn-outline-ledger">
                                        Remove image
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-ledger" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-brand" <?= $summary['balance'] <= 0 ? 'disabled' : '' ?>>
                            Save Expense
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- Change Password Modal (Both Roles) -->
<div class="modal fade" id="changePasswordModal" tabindex="-1" aria-labelledby="changePasswordModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="post" action="actions.php" id="changePasswordForm">
                <?= Csrf::field() ?>
                <input type="hidden" name="action" value="change_password">

                <div class="modal-header">
                    <h3 class="modal-title h5 fw-bold" id="changePasswordModalLabel">Change Password</h3>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="changePasswordError" class="alert alert-danger py-2 px-3 small d-none" role="alert"></div>

                    <div class="mb-3">
                        <label for="currentPassword" class="form-label small fw-semibold">Current password</label>
                        <div class="input-group">
                            <input
                                type="password"
                                class="form-control"
                                id="currentPassword"
                                name="current_password"
                                autocomplete="current-password"
                                required
                            >
                            <button
                                class="btn btn-outline-secondary password-toggle-btn"
                                type="button"
                                data-toggle-password="currentPassword"
                                aria-label="Show password"
                            >
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="newPassword" class="form-label small fw-semibold">New password</label>
                        <div class="input-group">
                            <input
                                type="password"
                                class="form-control"
                                id="newPassword"
                                name="new_password"
                                minlength="8"
                                autocomplete="new-password"
                                placeholder="Minimum 8 characters"
                                required
                            >
                            <button
                                class="btn btn-outline-secondary password-toggle-btn"
                                type="button"
                                data-toggle-password="newPassword"
                                aria-label="Show password"
                            >
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>

                    <div class="mb-1">
                        <label for="confirmPassword" class="form-label small fw-semibold">Confirm new password</label>
                        <div class="input-group">
                            <input
                                type="password"
                                class="form-control"
                                id="confirmPassword"
                                name="confirm_password"
                                minlength="8"
                                autocomplete="new-password"
                                required
                            >
                            <button
                                class="btn btn-outline-secondary password-toggle-btn"
                                type="button"
                                data-toggle-password="confirmPassword"
                                aria-label="Show password"
                            >
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-ledger" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-brand">Update Password</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Receipt Preview Lightbox Modal -->
<div class="modal fade" id="receiptModal" tabindex="-1" aria-labelledby="receiptModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h3 class="modal-title h6 fw-bold mb-0" id="receiptModalTitle">Receipt Preview</h3>
                    <div class="small text-muted-ink" id="receiptModalMeta"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body text-center bg-light">
                <img id="receiptModalImg" src="" alt="Uploaded receipt image" class="img-fluid rounded receipt-modal-image">
            </div>
            <div class="modal-footer">
                <a id="receiptModalDownload" href="#" download class="btn btn-outline-ledger btn-sm">
                    <i class="bi bi-download me-1"></i>Download Image
                </a>
                <button type="button" class="btn btn-brand btn-sm" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
<script src="assets/app.js"></script>
</body>
</html>
