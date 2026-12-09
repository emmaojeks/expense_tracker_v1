<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

$user = Auth::requireRole('admin');

$filters = [
    'type' => trim((string) ($_GET['type'] ?? '')),
    'category' => trim((string) ($_GET['category'] ?? '')),
    'from' => trim((string) ($_GET['from'] ?? '')),
    'to' => trim((string) ($_GET['to'] ?? '')),
    'q' => trim((string) ($_GET['q'] ?? '')),
];

try {
    $pdo = Database::connection();
    $rows = LedgerRepository::getTransactions($pdo, $filters);
} catch (Throwable $e) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Unable to export ledger right now.';
    exit;
}

$filename = sprintf('imprest-ledger-%s.csv', date('Y-m-d'));

send_security_headers();
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

$output = fopen('php://output', 'wb');
if ($output === false) {
    exit;
}

// UTF-8 BOM for clean Excel rendering of Naira text
fwrite($output, "\xEF\xBB\xBF");

fputcsv($output, [
    'ID',
    'Date',
    'Type',
    'Category',
    'Description',
    'Notes',
    'Amount (NGN)',
    'Recorded By',
    'Receipt File',
    'Logged At',
]);

foreach ($rows as $row) {
    fputcsv($output, [
        (string) $row['id'],
        sanitize_csv_cell($row['transaction_date']),
        sanitize_csv_cell(strtoupper((string) $row['type'])),
        sanitize_csv_cell($row['category']),
        sanitize_csv_cell($row['description']),
        sanitize_csv_cell($row['notes'] ?? ''),
        number_format((float) $row['amount'], 2, '.', ''),
        sanitize_csv_cell($row['recorded_by']),
        sanitize_csv_cell($row['receipt_path'] ?? ''),
        sanitize_csv_cell($row['created_at']),
    ]);
}

fclose($output);
exit;
