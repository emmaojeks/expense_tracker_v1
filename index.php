<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

send_security_headers();

if (Auth::check()) {
    header('Location: dashboard.php');
    exit;
}

$email = '';
$error = '';
$flashes = Flash::pull();

if (isset($_GET['logged_out']) && $_GET['logged_out'] === '1') {
    $flashes[] = ['type' => 'success', 'message' => 'You have been signed out.'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $csrfToken = $_POST['csrf_token'] ?? null;

    if (!Csrf::verify(is_string($csrfToken) ? $csrfToken : null)) {
        $error = 'Your session form expired. Please refresh and try again.';
    } elseif ($email === '' || $password === '') {
        $error = 'Enter both your email address and password.';
    } else {
        try {
            $pdo = Database::connection();
            $user = Auth::login($pdo, $email, $password);
            if ($user !== null) {
                Flash::set('success', 'Signed in as ' . $user['full_name'] . '.');
                header('Location: dashboard.php');
                exit;
            }
            $error = 'Invalid email address or password.';
        } catch (Throwable $e) {
            $error = 'Cannot connect to the database. Confirm MySQL is running and schema.sql has been imported.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In — <?= e(APP_NAME) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/style.css" rel="stylesheet">
</head>
<body class="login-body">
<main class="login-shell">
    <section class="login-brand-pane d-flex flex-column justify-content-between">
        <div>
            <div class="brand-lockup mb-4">
                <span class="brand-mark" aria-hidden="true">₦</span>
                <span class="brand-name"><?= e(APP_NAME) ?></span>
            </div>
            <h1 class="login-headline">Every Naira accounted for, without spreadsheet drift.</h1>
            <p class="login-lead">
                A dedicated petty cash and imprest ledger built for small business teams — live cash balance, receipt trails, and clean role separation.
            </p>
        </div>

        <div class="login-role-cards">
            <div class="role-summary-card">
                <div class="role-summary-title"><i class="bi bi-shield-check me-2"></i>Admin (Owner)</div>
                <p class="role-summary-text mb-0">Replenishes float, audits receipts, exports CSV reports, and removes invalid entries.</p>
            </div>
            <div class="role-summary-card">
                <div class="role-summary-title"><i class="bi bi-receipt-cutoff me-2"></i>Accountant</div>
                <p class="role-summary-text mb-0">Logs daily Naira expenses by category with photo receipts against live available cash.</p>
            </div>
        </div>
    </section>

    <section class="login-form-pane d-flex align-items-center justify-content-center">
        <div class="login-card">
            <div class="d-lg-none brand-lockup brand-lockup-dark mb-4">
                <span class="brand-mark brand-mark-dark" aria-hidden="true">₦</span>
                <span class="brand-name"><?= e(APP_NAME) ?></span>
            </div>

            <h2 class="h4 fw-bold mb-1">Sign in to your ledger</h2>
            <p class="text-muted-ink small mb-4">Use your workspace email and password to continue.</p>

            <?php foreach ($flashes as $flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?> py-2 px-3 small" role="alert">
                    <?= e($flash['message']) ?>
                </div>
            <?php endforeach; ?>

            <?php if ($error !== ''): ?>
                <div class="alert alert-danger py-2 px-3 small" role="alert">
                    <i class="bi bi-exclamation-circle me-1"></i><?= e($error) ?>
                </div>
            <?php endif; ?>

            <form method="post" action="index.php" novalidate>
                <?= Csrf::field() ?>

                <div class="mb-3">
                    <label for="loginEmail" class="form-label fw-semibold small">Email address</label>
                    <input
                        type="email"
                        class="form-control"
                        id="loginEmail"
                        name="email"
                        value="<?= e($email) ?>"
                        placeholder="name@company.com"
                        autocomplete="email"
                        required
                        autofocus
                    >
                </div>

                <div class="mb-4">
                    <label for="loginPassword" class="form-label fw-semibold small">Password</label>
                    <div class="input-group">
                        <input
                            type="password"
                            class="form-control"
                            id="loginPassword"
                            name="password"
                            placeholder="Enter your password"
                            autocomplete="current-password"
                            required
                        >
                        <button
                            class="btn btn-outline-secondary password-toggle-btn"
                            type="button"
                            data-toggle-password="loginPassword"
                            aria-label="Show password"
                        >
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn btn-brand w-100 py-2 fw-semibold">
                    Sign In
                </button>
            </form>

            <div class="mt-4 pt-3 border-top">
                <button
                    class="btn btn-link btn-sm p-0 text-decoration-none text-muted-ink"
                    type="button"
                    data-bs-toggle="collapse"
                    data-bs-target="#demoCredentials"
                    aria-expanded="false"
                    aria-controls="demoCredentials"
                >
                    <i class="bi bi-key me-1"></i>Default seed accounts
                </button>
                <div class="collapse mt-2" id="demoCredentials">
                    <div class="demo-creds-box small">
                        <div><strong>Admin:</strong> <code>admin@company.com</code> / <code>Admin@1234</code></div>
                        <div><strong>Accountant:</strong> <code>accountant@company.com</code> / <code>Account@1234</code></div>
                        <div class="text-muted-ink mt-1">You can update either password after signing in via <strong>Change Password</strong>.</div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
<script src="assets/app.js"></script>
</body>
</html>
