<?php
declare(strict_types=1);

/**
 * Imprest Ledger — Core Configuration, OOP Domain Classes, and Helpers
 */

// Database configuration (WampServer defaults, overridable via environment variables)
define('DB_HOST', getenv('DB_HOST') !== false ? (string) getenv('DB_HOST') : '127.0.0.1');
define('DB_PORT', getenv('DB_PORT') !== false ? (string) getenv('DB_PORT') : '3306');
define('DB_NAME', getenv('DB_NAME') !== false ? (string) getenv('DB_NAME') : 'expense_tracker');
define('DB_USER', getenv('DB_USER') !== false ? (string) getenv('DB_USER') : 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? (string) getenv('DB_PASS') : '');
define('DB_CHARSET', 'utf8mb4');

// Application constants
define('APP_NAME', 'Imprest Ledger');
define('APP_CURRENCY_SYMBOL', '₦');
define('LOW_BALANCE_THRESHOLD', 20000.00);
define('UPLOAD_DIR', __DIR__ . DIRECTORY_SEPARATOR . 'uploads');
define('MAX_RECEIPT_BYTES', 5 * 1024 * 1024); // 5 MB
define('CREDIT_CATEGORY', 'Fund Replenishment');
define('EXPENSE_CATEGORIES', [
    'Office Supplies',
    'Transport & Fuel',
    'Utilities & Internet',
    'Staff Welfare',
    'Repairs & Maintenance',
    'Logistics & Delivery',
    'Miscellaneous',
]);

// Secure session initialization (skipped in CLI unless already active)
if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    $isHttps = (
        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443)
    );

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_name('imprest_ledger_sid');
    session_start();
}

function send_security_headers(): void
{
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
}

function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function format_naira(float|int|string $amount): string
{
    $numeric = (float) $amount;
    $prefix = $numeric < 0 ? '-' : '';
    return $prefix . APP_CURRENCY_SYMBOL . number_format(abs($numeric), 2, '.', ',');
}

function valid_date(string $date): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    return $dt !== false && $dt->format('Y-m-d') === $date;
}

function sanitize_csv_cell(mixed $value): string
{
    $str = (string) ($value ?? '');
    if ($str !== '' && preg_match('/^[=+\-@\t\r]/', $str) === 1) {
        return "'" . $str;
    }
    return $str;
}

final class Database
{
    private static ?PDO $instance = null;

    public static function connection(): PDO
    {
        if (self::$instance instanceof PDO) {
            return self::$instance;
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            DB_HOST,
            DB_PORT,
            DB_NAME,
            DB_CHARSET
        );

        self::$instance = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        return self::$instance;
    }
}

final class Csrf
{
    private const SESSION_KEY = '_csrf_token';

    public static function token(): string
    {
        if (empty($_SESSION[self::SESSION_KEY]) || !is_string($_SESSION[self::SESSION_KEY])) {
            $_SESSION[self::SESSION_KEY] = bin2hex(random_bytes(32));
        }
        return $_SESSION[self::SESSION_KEY];
    }

    public static function field(): string
    {
        return '<input type="hidden" name="csrf_token" value="' . e(self::token()) . '">';
    }

    public static function verify(?string $token): bool
    {
        if (!is_string($token) || $token === '' || empty($_SESSION[self::SESSION_KEY])) {
            return false;
        }
        return hash_equals((string) $_SESSION[self::SESSION_KEY], $token);
    }
}

final class Flash
{
    private const SESSION_KEY = '_flash_messages';

    public static function set(string $type, string $message): void
    {
        if (!isset($_SESSION[self::SESSION_KEY]) || !is_array($_SESSION[self::SESSION_KEY])) {
            $_SESSION[self::SESSION_KEY] = [];
        }
        $_SESSION[self::SESSION_KEY][] = [
            'type' => $type,
            'message' => $message,
        ];
    }

    /**
     * @return array<int, array{type: string, message: string}>
     */
    public static function pull(): array
    {
        $messages = $_SESSION[self::SESSION_KEY] ?? [];
        unset($_SESSION[self::SESSION_KEY]);
        return is_array($messages) ? $messages : [];
    }
}

final class Auth
{
    private const SESSION_KEY = 'auth_user';

    /**
     * @return array{id: int, full_name: string, email: string, role: string}|null
     */
    public static function login(PDO $pdo, string $email, string $password): ?array
    {
        $normalizedEmail = mb_strtolower(trim($email));
        if ($normalizedEmail === '' || $password === '') {
            return null;
        }

        $stmt = $pdo->prepare(
            'SELECT id, full_name, email, password_hash, role FROM users WHERE email = :email LIMIT 1'
        );
        $stmt->execute([':email' => $normalizedEmail]);
        $row = $stmt->fetch();

        if (!$row || !password_verify($password, (string) $row['password_hash'])) {
            return null;
        }

        if (password_needs_rehash((string) $row['password_hash'], PASSWORD_BCRYPT)) {
            $rehash = password_hash($password, PASSWORD_BCRYPT);
            $upd = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
            $upd->execute([':hash' => $rehash, ':id' => (int) $row['id']]);
        }

        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }

        $user = [
            'id' => (int) $row['id'],
            'full_name' => (string) $row['full_name'],
            'email' => (string) $row['email'],
            'role' => (string) $row['role'],
        ];
        $_SESSION[self::SESSION_KEY] = $user;

        return $user;
    }

    /**
     * @return array{id: int, full_name: string, email: string, role: string}|null
     */
    public static function user(): ?array
    {
        $user = $_SESSION[self::SESSION_KEY] ?? null;
        if (!is_array($user) || empty($user['id']) || empty($user['role'])) {
            return null;
        }
        return $user;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function isAdmin(): bool
    {
        $user = self::user();
        return $user !== null && $user['role'] === 'admin';
    }

    public static function isAccountant(): bool
    {
        $user = self::user();
        return $user !== null && $user['role'] === 'accountant';
    }

    /**
     * @return array{id: int, full_name: string, email: string, role: string}
     */
    public static function requireLogin(): array
    {
        $user = self::user();
        if ($user === null) {
            Flash::set('warning', 'Please sign in to access the ledger.');
            header('Location: index.php');
            exit;
        }
        return $user;
    }

    /**
     * @return array{id: int, full_name: string, email: string, role: string}
     */
    public static function requireRole(string $role): array
    {
        $user = self::requireLogin();
        if ($user['role'] !== $role) {
            http_response_code(403);
            Flash::set('danger', 'You do not have permission to perform that action.');
            header('Location: dashboard.php');
            exit;
        }
        return $user;
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public static function changePassword(
        PDO $pdo,
        int $userId,
        string $currentPassword,
        string $newPassword,
        string $confirmPassword
    ): array {
        if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
            return ['ok' => false, 'message' => 'All password fields are required.'];
        }

        if (mb_strlen($newPassword) < 8) {
            return ['ok' => false, 'message' => 'New password must be at least 8 characters long.'];
        }

        if ($newPassword !== $confirmPassword) {
            return ['ok' => false, 'message' => 'New password and confirmation do not match.'];
        }

        $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch();

        if (!$row || !password_verify($currentPassword, (string) $row['password_hash'])) {
            return ['ok' => false, 'message' => 'Your current password is incorrect.'];
        }

        if ($currentPassword === $newPassword) {
            return ['ok' => false, 'message' => 'New password must differ from your current password.'];
        }

        $newHash = password_hash($newPassword, PASSWORD_BCRYPT);
        $upd = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
        $upd->execute([':hash' => $newHash, ':id' => $userId]);

        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }

        return ['ok' => true, 'message' => 'Your password has been updated.'];
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (PHP_SAPI !== 'cli' && ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                (bool) $params['secure'],
                (bool) $params['httponly']
            );
        }
        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }
}

final class ReceiptStorage
{
    private const ALLOWED_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    /**
     * @param array<string, mixed> $file
     */
    public static function upload(array $file): string
    {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error !== UPLOAD_ERR_OK) {
            $message = match ($error) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Receipt file exceeds the 5 MB size limit.',
                UPLOAD_ERR_PARTIAL => 'Receipt upload was interrupted. Please try again.',
                default => 'Could not upload receipt image.',
            };
            throw new RuntimeException($message);
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        $size = (int) ($file['size'] ?? 0);

        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            throw new RuntimeException('Invalid receipt upload payload.');
        }

        if ($size <= 0 || $size > MAX_RECEIPT_BYTES) {
            throw new RuntimeException('Receipt image must be between 1 byte and 5 MB.');
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($tmpPath);
        if (!is_string($mime) || !isset(self::ALLOWED_MIMES[$mime])) {
            throw new RuntimeException('Receipt must be a valid JPG, PNG, or WEBP image.');
        }

        if (@getimagesize($tmpPath) === false) {
            throw new RuntimeException('Uploaded file is not a valid image.');
        }

        if (!is_dir(UPLOAD_DIR) && !mkdir(UPLOAD_DIR, 0755, true) && !is_dir(UPLOAD_DIR)) {
            throw new RuntimeException('Failed to prepare receipt uploads directory.');
        }

        $filename = sprintf('rcpt_%s.%s', bin2hex(random_bytes(16)), self::ALLOWED_MIMES[$mime]);
        $destination = UPLOAD_DIR . DIRECTORY_SEPARATOR . $filename;

        if (!move_uploaded_file($tmpPath, $destination)) {
            throw new RuntimeException('Failed to save receipt image to disk.');
        }

        return $filename;
    }

    public static function delete(?string $filename): void
    {
        if ($filename === null || trim($filename) === '') {
            return;
        }
        $safeName = basename($filename);
        if ($safeName === '' || $safeName === '.' || $safeName === '..') {
            return;
        }
        $path = UPLOAD_DIR . DIRECTORY_SEPARATOR . $safeName;
        if (is_file($path)) {
            @unlink($path);
        }
    }
}

final class LedgerRepository
{
    /**
     * Dynamic balance and summary metrics (SUM(credits) - SUM(debits)).
     *
     * @return array{balance: float, total_credits: float, total_debits: float, month_debits: float, tx_count: int}
     */
    public static function getSummary(PDO $pdo): array
    {
        $sql = "
            SELECT
                COALESCE(SUM(CASE WHEN type = 'credit' THEN amount ELSE 0 END), 0) AS total_credits,
                COALESCE(SUM(CASE WHEN type = 'debit' THEN amount ELSE 0 END), 0) AS total_debits,
                COALESCE(SUM(CASE WHEN type = 'credit' THEN amount ELSE -amount END), 0) AS balance,
                COALESCE(SUM(
                    CASE
                        WHEN type = 'debit'
                         AND YEAR(transaction_date) = YEAR(CURDATE())
                         AND MONTH(transaction_date) = MONTH(CURDATE())
                        THEN amount
                        ELSE 0
                    END
                ), 0) AS month_debits,
                COUNT(*) AS tx_count
            FROM transactions
        ";

        $row = $pdo->query($sql)->fetch();

        return [
            'balance' => (float) ($row['balance'] ?? 0),
            'total_credits' => (float) ($row['total_credits'] ?? 0),
            'total_debits' => (float) ($row['total_debits'] ?? 0),
            'month_debits' => (float) ($row['month_debits'] ?? 0),
            'tx_count' => (int) ($row['tx_count'] ?? 0),
        ];
    }

    /**
     * @param array{type?: string, category?: string, from?: string, to?: string, q?: string} $filters
     * @return array<int, array<string, mixed>>
     */
    public static function getTransactions(PDO $pdo, array $filters = []): array
    {
        $where = [];
        $params = [];

        $type = trim((string) ($filters['type'] ?? ''));
        if ($type === 'credit' || $type === 'debit') {
            $where[] = 't.type = :type';
            $params[':type'] = $type;
        }

        $category = trim((string) ($filters['category'] ?? ''));
        if ($category !== '') {
            $where[] = 't.category = :category';
            $params[':category'] = $category;
        }

        $from = trim((string) ($filters['from'] ?? ''));
        if ($from !== '' && valid_date($from)) {
            $where[] = 't.transaction_date >= :from_date';
            $params[':from_date'] = $from;
        }

        $to = trim((string) ($filters['to'] ?? ''));
        if ($to !== '' && valid_date($to)) {
            $where[] = 't.transaction_date <= :to_date';
            $params[':to_date'] = $to;
        }

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(t.description LIKE :q_desc OR COALESCE(t.notes, \'\') LIKE :q_notes OR t.category LIKE :q_cat OR u.full_name LIKE :q_user)';
            $like = '%' . $q . '%';
            $params[':q_desc'] = $like;
            $params[':q_notes'] = $like;
            $params[':q_cat'] = $like;
            $params[':q_user'] = $like;
        }

        $sql = '
            SELECT
                t.id,
                t.user_id,
                t.type,
                t.category,
                t.amount,
                t.description,
                t.notes,
                t.transaction_date,
                t.receipt_path,
                t.created_at,
                u.full_name AS recorded_by,
                u.role AS recorded_by_role
            FROM transactions t
            INNER JOIN users u ON u.id = t.user_id
        ';

        if ($where !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }

        $sql .= ' ORDER BY t.transaction_date DESC, t.id DESC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    public static function addFund(
        PDO $pdo,
        int $userId,
        float $amount,
        string $description,
        string $date,
        ?string $notes = null
    ): int {
        if ($amount <= 0) {
            throw new InvalidArgumentException('Fund amount must be greater than zero.');
        }

        $stmt = $pdo->prepare('
            INSERT INTO transactions (user_id, type, category, amount, description, notes, transaction_date, receipt_path)
            VALUES (:user_id, :type, :category, :amount, :description, :notes, :transaction_date, NULL)
        ');
        $stmt->execute([
            ':user_id' => $userId,
            ':type' => 'credit',
            ':category' => CREDIT_CATEGORY,
            ':amount' => round($amount, 2),
            ':description' => $description,
            ':notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
            ':transaction_date' => $date,
        ]);

        return (int) $pdo->lastInsertId();
    }

    public static function addExpense(
        PDO $pdo,
        int $userId,
        float $amount,
        string $category,
        string $description,
        string $date,
        ?string $notes = null,
        ?string $receiptPath = null
    ): int {
        if ($amount <= 0) {
            throw new InvalidArgumentException('Expense amount must be greater than zero.');
        }

        $roundedAmount = round($amount, 2);

        $pdo->beginTransaction();
        try {
            $balStmt = $pdo->query("
                SELECT COALESCE(SUM(CASE WHEN type = 'credit' THEN amount ELSE -amount END), 0) AS balance
                FROM transactions
                FOR UPDATE
            ");
            $balanceRow = $balStmt->fetch();
            $currentBalance = round((float) ($balanceRow['balance'] ?? 0), 2);

            if ($roundedAmount > $currentBalance) {
                throw new DomainException(sprintf(
                    'Insufficient petty cash balance. Available cash is %s, so %s cannot be recorded.',
                    format_naira($currentBalance),
                    format_naira($roundedAmount)
                ));
            }

            $stmt = $pdo->prepare('
                INSERT INTO transactions (user_id, type, category, amount, description, notes, transaction_date, receipt_path)
                VALUES (:user_id, :type, :category, :amount, :description, :notes, :transaction_date, :receipt_path)
            ');
            $stmt->execute([
                ':user_id' => $userId,
                ':type' => 'debit',
                ':category' => $category,
                ':amount' => $roundedAmount,
                ':description' => $description,
                ':notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
                ':transaction_date' => $date,
                ':receipt_path' => $receiptPath,
            ]);

            $insertId = (int) $pdo->lastInsertId();
            $pdo->commit();

            return $insertId;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function deleteTransaction(PDO $pdo, int $txId): ?string
    {
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT receipt_path FROM transactions WHERE id = :id FOR UPDATE');
            $stmt->execute([':id' => $txId]);
            $row = $stmt->fetch();

            if (!$row) {
                throw new RuntimeException('Transaction record was not found.');
            }

            $receiptPath = $row['receipt_path'] !== null ? (string) $row['receipt_path'] : null;

            $del = $pdo->prepare('DELETE FROM transactions WHERE id = :id');
            $del->execute([':id' => $txId]);

            $pdo->commit();

            return $receiptPath;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
