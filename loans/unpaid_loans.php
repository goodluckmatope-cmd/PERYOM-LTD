<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/permissions.php';

check_login();

$pageTitle = 'Unpaid Loans';

if (!function_exists('e')) {
    function e($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('has_table')) {
    function has_table(mysqli $conn, string $table): bool
    {
        $safe = mysqli_real_escape_string($conn, $table);
        $q = mysqli_query($conn, "SHOW TABLES LIKE '{$safe}'");
        return $q && mysqli_num_rows($q) > 0;
    }
}

if (!function_exists('table_has_column')) {
    function table_has_column(mysqli $conn, string $table, string $column): bool
    {
        $table = mysqli_real_escape_string($conn, $table);
        $column = mysqli_real_escape_string($conn, $column);
        $q = mysqli_query($conn, "SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
        return $q && mysqli_num_rows($q) > 0;
    }
}

if (!function_exists('moneyf')) {
    function moneyf($value): string
    {
        return number_format((float)$value, 2);
    }
}

$rows = [];
$errors = [];

/*
|--------------------------------------------------------------------------
| FILTERS
|--------------------------------------------------------------------------
*/
$filter = [
    'date_from' => trim((string)($_GET['date_from'] ?? '')),
    'date_to'   => trim((string)($_GET['date_to'] ?? '')),
    'month'     => trim((string)($_GET['month'] ?? '')),
    'year'      => trim((string)($_GET['year'] ?? '')),
    'status'    => trim((string)($_GET['status'] ?? '')),
    'search'    => trim((string)($_GET['search'] ?? '')),
    'export'    => trim((string)($_GET['export'] ?? '')),
];

$allowedStatuses = ['approved', 'active', 'overdue'];
$exportMode = in_array($filter['export'], ['excel', 'pdf'], true) ? $filter['export'] : '';

/*
|--------------------------------------------------------------------------
| DETECT IF USER HAS SEARCHED
|--------------------------------------------------------------------------
*/
$isSearching = false;
foreach (['date_from', 'date_to', 'month', 'year', 'status', 'search'] as $field) {
    if (!empty($_GET[$field])) {
        $isSearching = true;
        break;
    }
}

if (!has_table($conn, 'loans') || !has_table($conn, 'customers')) {
    $errors[] = 'Tables za loans au customers hazipo.';
}

$loanDateCol = null;
if (empty($errors)) {
    if (table_has_column($conn, 'loans', 'application_date')) {
        $loanDateCol = 'application_date';
    } elseif (table_has_column($conn, 'loans', 'created_at')) {
        $loanDateCol = 'created_at';
    }
}

/*
|--------------------------------------------------------------------------
| FETCH DATA ONLY AFTER SEARCH
|--------------------------------------------------------------------------
*/
if (empty($errors) && $isSearching) {
    $where  = [];
    $params = [];
    $types  = '';

    $where[] = "LOWER(TRIM(l.loan_status)) IN ('approved','active','overdue')";
    $where[] = "(COALESCE(l.total_paid, 0) < COALESCE(l.total_payable, 0))";

    if ($filter['status'] !== '' && in_array(strtolower($filter['status']), $allowedStatuses, true)) {
        $where[] = "LOWER(TRIM(l.loan_status)) = ?";
        $types .= 's';
        $params[] = strtolower($filter['status']);
    }

    if ($filter['search'] !== '') {
        $where[] = "(
            l.loan_number LIKE ?
            OR CONCAT(COALESCE(c.first_name,''), ' ', COALESCE(c.middle_name,''), ' ', COALESCE(c.last_name,'')) LIKE ?
            OR c.phone LIKE ?
        )";
        $searchLike = '%' . $filter['search'] . '%';
        $types .= 'sss';
        $params[] = $searchLike;
        $params[] = $searchLike;
        $params[] = $searchLike;
    }

    if ($loanDateCol) {
        if ($filter['date_from'] !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filter['date_from'])) {
            $where[] = "DATE(l.`{$loanDateCol}`) >= ?";
            $types .= 's';
            $params[] = $filter['date_from'];
        }

        if ($filter['date_to'] !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filter['date_to'])) {
            $where[] = "DATE(l.`{$loanDateCol}`) <= ?";
            $types .= 's';
            $params[] = $filter['date_to'];
        }

        if ($filter['month'] !== '' && ctype_digit($filter['month'])) {
            $month = (int)$filter['month'];
            if ($month >= 1 && $month <= 12) {
                $where[] = "MONTH(l.`{$loanDateCol}`) = ?";
                $types .= 'i';
                $params[] = $month;
            }
        }

        if ($filter['year'] !== '' && ctype_digit($filter['year'])) {
            $year = (int)$filter['year'];
            if ($year >= 2000 && $year <= 2100) {
                $where[] = "YEAR(l.`{$loanDateCol}`) = ?";
                $types .= 'i';
                $params[] = $year;
            }
        }
    }

    $customerBranchSelect = table_has_column($conn, 'customers', 'branch')
        ? "c.branch"
        : "''";

    $sql = "SELECT 
                l.*,
                c.first_name,
                c.middle_name,
                c.last_name,
                c.phone,
                {$customerBranchSelect} AS customer_branch
            FROM loans l
            LEFT JOIN customers c ON c.id = l.customer_id";

    if (!empty($where)) {
        $sql .= " WHERE " . implode(' AND ', $where);
    }

    $sql .= " ORDER BY l.id DESC";

    $stmt = mysqli_prepare($conn, $sql);
    if ($stmt) {
        if ($types !== '' && !empty($params)) {
            mysqli_stmt_bind_param($stmt, $types, ...$params);
        }

        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);

        if ($res) {
            while ($row = mysqli_fetch_assoc($res)) {
                $totalPayable = (float)($row['total_payable'] ?? 0);
                $totalPaid    = (float)($row['total_paid'] ?? 0);
                $balance      = $totalPayable - $totalPaid;

                if ($balance < 0) {
                    $balance = 0;
                }

                $row['calc_balance'] = $balance;
                $rows[] = $row;
            }
        }

        mysqli_stmt_close($stmt);
    } else {
        $errors[] = 'Imeshindikana kuandaa query ya unpaid loans.';
    }
}

/*
|--------------------------------------------------------------------------
| EXPORT EXCEL (CSV)
|--------------------------------------------------------------------------
*/
if ($exportMode === 'excel' && empty($errors) && $isSearching) {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="unpaid_loans_' . date('Ymd_His') . '.csv"');

    $output = fopen('php://output', 'w');
    fputcsv($output, ['Loan No', 'Customer', 'Phone', 'Branch', 'Total Payable', 'Total Paid', 'Balance', 'Status']);

    foreach ($rows as $row) {
        fputcsv($output, [
            (string)($row['loan_number'] ?? ''),
            trim((string)($row['first_name'] ?? '') . ' ' . (string)($row['middle_name'] ?? '') . ' ' . (string)($row['last_name'] ?? '')),
            (string)($row['phone'] ?? ''),
            (string)($row['customer_branch'] ?? ''),
            number_format((float)($row['total_payable'] ?? 0), 2, '.', ''),
            number_format((float)($row['total_paid'] ?? 0), 2, '.', ''),
            number_format((float)($row['calc_balance'] ?? 0), 2, '.', ''),
            (string)($row['loan_status'] ?? ''),
        ]);
    }

    fclose($output);
    exit;
}

/*
|--------------------------------------------------------------------------
| EXPORT PDF / PRINT VIEW
|--------------------------------------------------------------------------
*/
if ($exportMode === 'pdf' && empty($errors) && $isSearching) {
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title>Unpaid Loans PDF</title>
        <style>
            body {
                font-family: Arial, sans-serif;
                padding: 20px;
                color: #111;
            }
            h2 {
                margin: 0 0 8px;
            }
            p {
                margin: 0 0 16px;
                color: #555;
            }
            table {
                width: 100%;
                border-collapse: collapse;
                margin-top: 18px;
            }
            th, td {
                border: 1px solid #ccc;
                padding: 8px;
                font-size: 12px;
                text-align: left;
            }
            th {
                background: #f3f4f6;
            }
            .meta {
                margin-top: 10px;
                font-size: 12px;
                color: #666;
            }
            .print-btn {
                margin-top: 14px;
                padding: 10px 16px;
                border: none;
                background: #0b3a6f;
                color: #fff;
                cursor: pointer;
            }
            @media print {
                .print-btn {
                    display: none;
                }
            }
        </style>
    </head>
    <body>
        <h2>Unpaid Loans Report</h2>
        <p>Mikopo ambayo haijalipwa kikamilifu.</p>

        <div class="meta">
            Generated at: <?= e(date('Y-m-d H:i:s')) ?><br>
            Total Records: <?= count($rows) ?>
        </div>

        <button class="print-btn" onclick="window.print()">Print / Save as PDF</button>

        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Loan No</th>
                    <th>Customer</th>
                    <th>Phone</th>
                    <th>Branch</th>
                    <th>Total Payable</th>
                    <th>Total Paid</th>
                    <th>Balance</th>
                    <th>Status</th>
                    <?php if ($loanDateCol): ?>
                        <th>Date</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (!$rows): ?>
                    <tr>
                        <td colspan="<?= $loanDateCol ? 10 : 9 ?>">No unpaid loans found.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $i => $row): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td><?= e((string)($row['loan_number'] ?? '')) ?></td>
                            <td><?= e(trim((string)($row['first_name'] ?? '') . ' ' . (string)($row['middle_name'] ?? '') . ' ' . (string)($row['last_name'] ?? ''))) ?></td>
                            <td><?= e((string)($row['phone'] ?? '')) ?></td>
                            <td><?= e((string)($row['customer_branch'] ?? '')) ?></td>
                            <td><?= moneyf($row['total_payable'] ?? 0) ?></td>
                            <td><?= moneyf($row['total_paid'] ?? 0) ?></td>
                            <td><?= moneyf($row['calc_balance'] ?? 0) ?></td>
                            <td><?= e((string)($row['loan_status'] ?? '')) ?></td>
                            <?php if ($loanDateCol): ?>
                                <td><?= e((string)($row[$loanDateCol] ?? '')) ?></td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </body>
    </html>
    <?php
    exit;
}

require_once __DIR__ . '/../includes/header.php';
?>
<style>
    .filter-card {
        border: 1px solid #e7edf5;
        border-radius: 16px;
        background: #fff;
        padding: 16px;
        margin-bottom: 18px;
    }

    .summary-chip {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 10px 14px;
        border-radius: 999px;
        background: #f8fafc;
        border: 1px solid #e7edf5;
        font-size: 12px;
        font-weight: 700;
        color: #334155;
        margin-right: 8px;
        margin-bottom: 8px;
    }

    .table thead th {
        white-space: nowrap;
    }

    @media print {
        .filter-card,
        .summary-actions {
            display: none !important;
        }
    }
</style>

<div class="portal-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="portal-main">
        <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

        <div class="portal-content">
            <div class="portal-page-header">
                <h2>Unpaid Loans</h2>
                <p>Mikopo ambayo haijalipwa kikamilifu, pamoja na filters, print, excel, na pdf.</p>
            </div>

            <?= display_flash(); ?>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                    <strong>Tafadhali rekebisha haya:</strong>
                    <ul style="margin:10px 0 0 18px;">
                        <?php foreach ($errors as $error): ?>
                            <li><?= e($error) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <div class="filter-card">
                <form method="GET">
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label">Date From</label>
                            <input type="date" name="date_from" class="form-control" value="<?= e($filter['date_from']) ?>">
                        </div>

                        <div class="col-md-3">
                            <label class="form-label">Date To</label>
                            <input type="date" name="date_to" class="form-control" value="<?= e($filter['date_to']) ?>">
                        </div>

                        <div class="col-md-2">
                            <label class="form-label">Month</label>
                            <select name="month" class="form-select">
                                <option value="">All Months</option>
                                <?php for ($m = 1; $m <= 12; $m++): ?>
                                    <option value="<?= $m ?>" <?= $filter['month'] === (string)$m ? 'selected' : '' ?>>
                                        <?= e(date('F', mktime(0, 0, 0, $m, 1))) ?>
                                    </option>
                                <?php endfor; ?>
                            </select>
                        </div>

                        <div class="col-md-2">
                            <label class="form-label">Year</label>
                            <select name="year" class="form-select">
                                <option value="">All Years</option>
                                <?php
                                $currentYear = (int)date('Y');
                                for ($y = $currentYear + 1; $y >= 2020; $y--):
                                ?>
                                    <option value="<?= $y ?>" <?= $filter['year'] === (string)$y ? 'selected' : '' ?>>
                                        <?= $y ?>
                                    </option>
                                <?php endfor; ?>
                            </select>
                        </div>

                        <div class="col-md-2">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                <option value="">All Status</option>
                                <option value="approved" <?= $filter['status'] === 'approved' ? 'selected' : '' ?>>Approved</option>
                                <option value="active" <?= $filter['status'] === 'active' ? 'selected' : '' ?>>Active</option>
                                <option value="overdue" <?= $filter['status'] === 'overdue' ? 'selected' : '' ?>>Overdue</option>
                            </select>
                        </div>

                        <div class="col-md-8">
                            <label class="form-label">Search</label>
                            <input
                                type="text"
                                name="search"
                                class="form-control"
                                value="<?= e($filter['search']) ?>"
                                placeholder="Loan No, customer name, or phone"
                            >
                        </div>

                        <div class="col-md-4 d-flex align-items-end gap-2 flex-wrap">
                            <button type="submit" class="btn btn-primary">
                                Search / Filter
                            </button>

                            <a href="<?= e(url('loans/unpaid_loans.php')) ?>" class="btn btn-light">
                                Reset
                            </a>

                            <button type="button" class="btn btn-outline-secondary" onclick="window.print()">
                                Print
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            <div class="mb-3 summary-actions">
                <span class="summary-chip">
                    Total Records: <?= $isSearching ? count($rows) : 0 ?>
                </span>

                <?php
                $excelQuery = $_GET;
                $excelQuery['export'] = 'excel';

                $pdfQuery = $_GET;
                $pdfQuery['export'] = 'pdf';
                ?>

                <?php if ($isSearching): ?>
                    <a class="summary-chip text-decoration-none" href="?<?= e(http_build_query($excelQuery)) ?>">
                        Export Excel
                    </a>

                    <a class="summary-chip text-decoration-none" target="_blank" href="?<?= e(http_build_query($pdfQuery)) ?>">
                        Export PDF
                    </a>
                <?php endif; ?>
            </div>

            <div class="portal-card">
                <div class="portal-card-body">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Loan No</th>
                                    <th>Customer</th>
                                    <th>Phone</th>
                                    <th>Branch</th>
                                    <th>Total Payable</th>
                                    <th>Total Paid</th>
                                    <th>Balance</th>
                                    <th>Status</th>
                                    <?php if ($loanDateCol): ?>
                                        <th>Date</th>
                                    <?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$isSearching): ?>
                                    <tr>
                                        <td colspan="<?= $loanDateCol ? 10 : 9 ?>" class="text-center text-muted py-4">
                                            Tafadhali fanya search ili kuona taarifa za mikopo.
                                        </td>
                                    </tr>
                                <?php elseif (!$rows): ?>
                                    <tr>
                                        <td colspan="<?= $loanDateCol ? 10 : 9 ?>" class="text-center text-muted py-4">
                                            Hakuna taarifa zilizopatikana kulingana na filter ulizochagua.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($rows as $i => $row): ?>
                                        <tr>
                                            <td><?= $i + 1 ?></td>
                                            <td><?= e((string)($row['loan_number'] ?? '')) ?></td>
                                            <td><?= e(trim((string)($row['first_name'] ?? '') . ' ' . (string)($row['middle_name'] ?? '') . ' ' . (string)($row['last_name'] ?? ''))) ?></td>
                                            <td><?= e((string)($row['phone'] ?? '')) ?></td>
                                            <td><?= e((string)($row['customer_branch'] ?? '')) ?></td>
                                            <td><?= moneyf($row['total_payable'] ?? 0) ?></td>
                                            <td><?= moneyf($row['total_paid'] ?? 0) ?></td>
                                            <td><strong><?= moneyf($row['calc_balance'] ?? 0) ?></strong></td>
                                            <td><?= e((string)($row['loan_status'] ?? '')) ?></td>
                                            <?php if ($loanDateCol): ?>
                                                <td><?= e((string)($row[$loanDateCol] ?? '')) ?></td>
                                            <?php endif; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <?php require_once __DIR__ . '/../includes/footer.php'; ?>
    </div>
</div>