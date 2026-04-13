<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/permissions.php';

check_login();

$pageTitle = 'Income Statement';

$from = trim((string)($_GET['from'] ?? date('Y-m-01')));
$to   = trim((string)($_GET['to'] ?? date('Y-m-d')));

$errors = [];
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
    $from = date('Y-m-01');
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
    $to = date('Y-m-d');
}

$income = 0.0; // INTEREST ONLY
$expenses = 0.0;
$netProfit = 0.0;
$totalPrincipalCollected = 0.0;
$totalInterestCollected = 0.0;
$totalOtherIncome = 0.0;
$expenseRows = [];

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
        $sql = "SHOW TABLES LIKE '{$safe}'";
        $res = mysqli_query($conn, $sql);
        return $res instanceof mysqli_result && mysqli_num_rows($res) > 0;
    }
}

if (!function_exists('table_has_column')) {
    function table_has_column(mysqli $conn, string $table, string $column): bool
    {
        $tableSafe  = mysqli_real_escape_string($conn, $table);
        $columnSafe = mysqli_real_escape_string($conn, $column);
        $sql = "SHOW COLUMNS FROM `{$tableSafe}` LIKE '{$columnSafe}'";
        $res = mysqli_query($conn, $sql);
        return $res instanceof mysqli_result && mysqli_num_rows($res) > 0;
    }
}

if (!has_table($conn, 'loan_repayments')) {
    $errors[] = 'Table ya loan_repayments haipo.';
}
if (!has_table($conn, 'expenses')) {
    $errors[] = 'Table ya expenses haipo.';
}

if (empty($errors)) {
    $hasPaymentDate    = table_has_column($conn, 'loan_repayments', 'payment_date');
    $hasInterestPaid   = table_has_column($conn, 'loan_repayments', 'interest_paid');
    $hasPrincipalPaid  = table_has_column($conn, 'loan_repayments', 'principal_paid');
    $hasAmountPaid     = table_has_column($conn, 'loan_repayments', 'amount_paid');

    if (!$hasPaymentDate) {
        $errors[] = 'loan_repayments haina column ya payment_date.';
    } else {
        /*
        |--------------------------------------------------------------------------
        | INTEREST INCOME ONLY
        |--------------------------------------------------------------------------
        */
        if ($hasInterestPaid) {
            $sql = "
                SELECT COALESCE(SUM(interest_paid),0) AS total_interest_income
                FROM loan_repayments
                WHERE payment_date BETWEEN ? AND ?
            ";
            $stmt = mysqli_prepare($conn, $sql);
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'ss', $from, $to);
                mysqli_stmt_execute($stmt);
                $result = mysqli_stmt_get_result($stmt);
                $row = $result ? mysqli_fetch_assoc($result) : null;
                $totalInterestCollected = (float)($row['total_interest_income'] ?? 0);
                mysqli_stmt_close($stmt);
            }
        } else {
            $errors[] = 'loan_repayments haina column ya interest_paid. Income statement itahitaji interest_paid ili income iwe interest tuu.';
        }

        /*
        |--------------------------------------------------------------------------
        | PRINCIPAL COLLECTED
        |--------------------------------------------------------------------------
        */
        if ($hasPrincipalPaid) {
            $sql = "
                SELECT COALESCE(SUM(principal_paid),0) AS total_principal
                FROM loan_repayments
                WHERE payment_date BETWEEN ? AND ?
            ";
            $stmt = mysqli_prepare($conn, $sql);
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'ss', $from, $to);
                mysqli_stmt_execute($stmt);
                $result = mysqli_stmt_get_result($stmt);
                $row = $result ? mysqli_fetch_assoc($result) : null;
                $totalPrincipalCollected = (float)($row['total_principal'] ?? 0);
                mysqli_stmt_close($stmt);
            }
        } elseif ($hasAmountPaid && $hasInterestPaid) {
            $sql = "
                SELECT COALESCE(SUM(amount_paid - interest_paid),0) AS total_principal
                FROM loan_repayments
                WHERE payment_date BETWEEN ? AND ?
            ";
            $stmt = mysqli_prepare($conn, $sql);
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'ss', $from, $to);
                mysqli_stmt_execute($stmt);
                $result = mysqli_stmt_get_result($stmt);
                $row = $result ? mysqli_fetch_assoc($result) : null;
                $totalPrincipalCollected = (float)($row['total_principal'] ?? 0);
                mysqli_stmt_close($stmt);
            }
        }

        /*
        |--------------------------------------------------------------------------
        | INCOME = INTEREST ONLY
        |--------------------------------------------------------------------------
        */
        $income = $totalInterestCollected;
    }

    /*
    |--------------------------------------------------------------------------
    | EXPENSES
    |--------------------------------------------------------------------------
    */
    $hasExpenseAmount = table_has_column($conn, 'expenses', 'amount');
    $hasExpenseDate   = table_has_column($conn, 'expenses', 'expense_date');
    $hasExpenseTitle  = table_has_column($conn, 'expenses', 'title')
        ? 'title'
        : (table_has_column($conn, 'expenses', 'expense_name') ? 'expense_name' : null);
    $hasExpenseCat    = table_has_column($conn, 'expenses', 'category')
        ? 'category'
        : (table_has_column($conn, 'expenses', 'expense_category') ? 'expense_category' : null);

    if (!$hasExpenseAmount || !$hasExpenseDate) {
        $errors[] = 'expenses table haina columns muhimu za amount au expense_date.';
    } else {
        $sql = "
            SELECT COALESCE(SUM(amount),0) AS total_expenses
            FROM expenses
            WHERE expense_date BETWEEN ? AND ?
        ";
        $stmt = mysqli_prepare($conn, $sql);
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'ss', $from, $to);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            $row = $result ? mysqli_fetch_assoc($result) : null;
            $expenses = (float)($row['total_expenses'] ?? 0);
            mysqli_stmt_close($stmt);
        }

        $selectTitle = $hasExpenseTitle ? "`{$hasExpenseTitle}`" : "''";
        $selectCat   = $hasExpenseCat ? "`{$hasExpenseCat}`" : "''";

        $sql = "
            SELECT {$selectTitle} AS expense_title, {$selectCat} AS expense_category, amount, expense_date
            FROM expenses
            WHERE expense_date BETWEEN ? AND ?
            ORDER BY expense_date DESC, id DESC
            LIMIT 20
        ";
        $stmt = mysqli_prepare($conn, $sql);
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'ss', $from, $to);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            while ($result && $r = mysqli_fetch_assoc($result)) {
                $expenseRows[] = $r;
            }
            mysqli_stmt_close($stmt);
        }
    }
}

$netProfit = $income - $expenses;
$totalOtherIncome = 0.0;

require_once __DIR__ . '/../includes/header.php';
?>
<style>
.report-page{padding:24px}
.report-header{display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;margin-bottom:22px}
.report-title h1{margin:0;font-size:1.8rem;font-weight:800;color:#0f172a}
.report-title p{margin:6px 0 0;color:#64748b}
.report-card{background:#fff;border:1px solid #e8eef5;border-radius:24px;box-shadow:0 10px 35px rgba(15,23,42,.06);overflow:hidden}
.report-card-header{padding:18px 22px;border-bottom:1px solid #edf2f7;background:linear-gradient(135deg,#f8fbff,#f3fff8)}
.report-card-body{padding:22px}
.stats-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:16px;margin-bottom:22px}
.stat-box{padding:18px;border-radius:20px;background:linear-gradient(135deg,#fbfdff,#f8fafc);border:1px solid #edf2f7}
.stat-box .label{display:block;font-size:.8rem;color:#64748b;font-weight:700;text-transform:uppercase;letter-spacing:.04em;margin-bottom:8px}
.stat-box .value{font-size:1.2rem;font-weight:800;color:#0f172a}
.filters{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.field-label{display:block;margin-bottom:8px;font-size:.92rem;font-weight:700;color:#334155}
.form-control{min-height:48px;border-radius:14px!important;border:1px solid #dbe4ef!important;box-shadow:none!important}
.btn-primary-modern{border:none;border-radius:14px;padding:12px 20px;font-weight:800;color:#fff;background:linear-gradient(135deg,#0b3a6f,#0f766e)}
.table-wrap{overflow:auto}
.table-modern{width:100%;border-collapse:collapse}
.table-modern th,.table-modern td{padding:13px 12px;border-bottom:1px solid #edf2f7;white-space:nowrap}
.table-modern th{font-size:.82rem;text-transform:uppercase;letter-spacing:.04em;color:#64748b;background:#f8fafc}
.badge-profit{padding:6px 10px;border-radius:999px;font-size:.78rem;font-weight:800}
.badge-profit.good{background:#dcfce7;color:#166534}
.badge-profit.bad{background:#fee2e2;color:#991b1b}
@media(max-width:991px){.stats-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.filters{grid-template-columns:1fr}}
@media(max-width:640px){.report-page{padding:14px}.stats-grid{grid-template-columns:1fr}}
</style>

<div class="portal-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="portal-main">
        <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

        <div class="portal-content report-page">
            <div class="report-header">
                <div class="report-title">
                    <h1>Income Statement</h1>
                    <p>Muhtasari wa interest income, principal collected, matumizi, na profit kwa kipindi ulichochagua.</p>
                </div>
            </div>

            <?= display_flash(); ?>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                    <?php foreach ($errors as $error): ?>
                        <div><?= e($error) ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="report-card" style="margin-bottom:22px;">
                <div class="report-card-header"><strong>Filter Report</strong></div>
                <div class="report-card-body">
                    <form method="GET">
                        <div class="filters">
                            <div>
                                <label class="field-label">From Date</label>
                                <input type="date" name="from" class="form-control" value="<?= e($from) ?>">
                            </div>
                            <div>
                                <label class="field-label">To Date</label>
                                <input type="date" name="to" class="form-control" value="<?= e($to) ?>">
                            </div>
                            <div style="display:flex;align-items:end;">
                                <button class="btn btn-primary-modern w-100">Generate Report</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <div class="stats-grid">
                <div class="stat-box">
                    <span class="label">Interest Income</span>
                    <div class="value"><?= money($totalInterestCollected) ?></div>
                </div>
                <div class="stat-box">
                    <span class="label">Principal Collected</span>
                    <div class="value"><?= money($totalPrincipalCollected) ?></div>
                </div>
                <div class="stat-box">
                    <span class="label">Total Expenses</span>
                    <div class="value"><?= money($expenses) ?></div>
                </div>
                <div class="stat-box">
                    <span class="label">Net Profit / Loss</span>
                    <div class="value"><?= money($netProfit) ?></div>
                </div>
            </div>

            <div class="report-card" style="margin-bottom:22px;">
                <div class="report-card-header"><strong>Statement Summary</strong></div>
                <div class="report-card-body">
                    <div class="table-wrap">
                        <table class="table-modern">
                            <thead>
                                <tr>
                                    <th>Item</th>
                                    <th>Amount</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td>Interest Income</td>
                                    <td><?= money($totalInterestCollected) ?></td>
                                    <td><span class="badge-profit good">Income</span></td>
                                </tr>
                                <tr>
                                    <td>Principal Collected</td>
                                    <td><?= money($totalPrincipalCollected) ?></td>
                                    <td><span class="badge-profit good">Collected Capital</span></td>
                                </tr>
                                <tr>
                                    <td>Operating Expenses</td>
                                    <td><?= money($expenses) ?></td>
                                    <td><span class="badge-profit bad">Expense</span></td>
                                </tr>
                                <tr>
                                    <td><strong>Net Result (Interest - Expenses)</strong></td>
                                    <td><strong><?= money($netProfit) ?></strong></td>
                                    <td>
                                        <span class="badge-profit <?= $netProfit >= 0 ? 'good' : 'bad' ?>">
                                            <?= $netProfit >= 0 ? 'Profit' : 'Loss' ?>
                                        </span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="report-card">
                <div class="report-card-header"><strong>Recent Expenses</strong></div>
                <div class="report-card-body">
                    <div class="table-wrap">
                        <table class="table-modern">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Expense</th>
                                    <th>Category</th>
                                    <th>Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($expenseRows)): ?>
                                    <tr><td colspan="4">No expense records found in this period.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($expenseRows as $row): ?>
                                        <tr>
                                            <td><?= e(formatDate($row['expense_date'] ?? '')) ?></td>
                                            <td><?= e((string)($row['expense_title'] ?? 'Expense')) ?></td>
                                            <td><?= e((string)($row['expense_category'] ?? '-')) ?></td>
                                            <td><?= money((float)($row['amount'] ?? 0)) ?></td>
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