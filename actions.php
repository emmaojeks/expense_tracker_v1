<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

send_security_headers();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: dashboard.php');
    exit;
}

$user = Auth::requireLogin();

$csrfToken = $_POST['csrf_token'] ?? null;
if (!Csrf::verify(is_string($csrfToken) ? $csrfToken : null)) {
    Flash::set('danger', 'Security token expired. Please try your request again.');
    header('Location: dashboard.php');
    exit;
}

$action = trim((string) ($_POST['action'] ?? ''));

try {
    $pdo = Database::connection();

    switch ($action) {
        case 'add_fund':
            Auth::requireRole('admin');

            $amountRaw = str_replace(',', '', trim((string) ($_POST['amount'] ?? '')));
            $amount = is_numeric($amountRaw) ? (float) $amountRaw : 0.0;
            $description = trim((string) ($_POST['description'] ?? ''));
            $date = trim((string) ($_POST['transaction_date'] ?? ''));
            $notes = trim((string) ($_POST['notes'] ?? ''));

            if ($amount <= 0) {
                Flash::set('danger', 'Enter a valid Naira amount greater than zero.');
                break;
            }
            if ($description === '' || mb_strlen($description) > 255) {
                Flash::set('danger', 'Provide a description up to 255 characters.');
                break;
            }
            if (!valid_date($date)) {
                Flash::set('danger', 'Select a valid transaction date.');
                break;
            }

            LedgerRepository::addFund($pdo, $user['id'], $amount, $description, $date, $notes);
            Flash::set('success', 'Added ' . format_naira($amount) . ' to petty cash.');
            break;

        case 'add_expense':
            Auth::requireRole('accountant');

            $amountRaw = str_replace(',', '', trim((string) ($_POST['amount'] ?? '')));
            $amount = is_numeric($amountRaw) ? (float) $amountRaw : 0.0;
            $category = trim((string) ($_POST['category'] ?? ''));
            $description = trim((string) ($_POST['description'] ?? ''));
            $date = trim((string) ($_POST['transaction_date'] ?? ''));
            $notes = trim((string) ($_POST['notes'] ?? ''));

            if ($amount <= 0) {
                Flash::set('danger', 'Enter a valid Naira expense amount greater than zero.');
                break;
            }
            if (!in_array($category, EXPENSE_CATEGORIES, true)) {
                Flash::set('danger', 'Select a valid expense category.');
                break;
            }
            if ($description === '' || mb_strlen($description) > 255) {
                Flash::set('danger', 'Provide an expense description up to 255 characters.');
                break;
            }
            if (!valid_date($date)) {
                Flash::set('danger', 'Select a valid transaction date.');
                break;
            }

            $receiptPath = null;
            if (isset($_FILES['receipt']) && (int) ($_FILES['receipt']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $receiptPath = ReceiptStorage::upload($_FILES['receipt']);
            }

            try {
                LedgerRepository::addExpense(
                    $pdo,
                    $user['id'],
                    $amount,
                    $category,
                    $description,
                    $date,
                    $notes,
                    $receiptPath
                );
                Flash::set('success', 'Recorded expense of ' . format_naira($amount) . '.');
            } catch (Throwable $innerEx) {
                ReceiptStorage::delete($receiptPath);
                throw $innerEx;
            }
            break;

        case 'delete_tx':
            Auth::requireRole('admin');

            $txId = filter_var($_POST['transaction_id'] ?? null, FILTER_VALIDATE_INT);
            if ($txId === false || $txId <= 0) {
                Flash::set('danger', 'Invalid transaction reference.');
                break;
            }

            $receiptPath = LedgerRepository::deleteTransaction($pdo, $txId);
            ReceiptStorage::delete($receiptPath);
            Flash::set('success', 'Transaction deleted and cash balance recalculated.');
            break;

        case 'change_password':
            $currentPassword = (string) ($_POST['current_password'] ?? '');
            $newPassword = (string) ($_POST['new_password'] ?? '');
            $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

            $result = Auth::changePassword(
                $pdo,
                $user['id'],
                $currentPassword,
                $newPassword,
                $confirmPassword
            );

            Flash::set($result['ok'] ? 'success' : 'danger', $result['message']);
            break;

        default:
            Flash::set('warning', 'Unknown action requested.');
            break;
    }
} catch (DomainException | InvalidArgumentException | RuntimeException $e) {
    Flash::set('danger', $e->getMessage());
} catch (Throwable $e) {
    Flash::set('danger', 'Unable to save changes right now. Please try again.');
}

header('Location: dashboard.php');
exit;
