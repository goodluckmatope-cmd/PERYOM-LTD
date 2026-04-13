<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/permissions.php';
check_login();

if (!hasPermission($conn, 'view_loan_officer_dashboard')) {
    set_flash('danger', 'Huna ruhusa kufungua ukurasa huu.');
    redirect(url('dashboard.php'));
}

$pageTitle = 'Loan Officer Dashboard';
$fullName  = current_user_name();
$userRole  = current_user_role();

if (!function_exists('e')) {
    function e($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('has_table')) {
    function has_table(mysqli $conn, string $table): bool
    {
        $table = mysqli_real_escape_string($conn, $table);
        $sql = "SHOW TABLES LIKE '{$table}'";
        $res = mysqli_query($conn, $sql);
        return $res instanceof mysqli_result && mysqli_num_rows($res) > 0;
    }
}

if (!function_exists('table_has_column')) {
    function table_has_column(mysqli $conn, string $table, string $column): bool
    {
        $table = mysqli_real_escape_string($conn, $table);
        $column = mysqli_real_escape_string($conn, $column);
        $sql = "SHOW COLUMNS FROM `{$table}` LIKE '{$column}'";
        $res = mysqli_query($conn, $sql);
        return $res instanceof mysqli_result && mysqli_num_rows($res) > 0;
    }
}

if (!function_exists('find_first_existing_table')) {
    function find_first_existing_table(mysqli $conn, array $tables): ?string
    {
        foreach ($tables as $table) {
            if (has_table($conn, $table)) {
                return $table;
            }
        }
        return null;
    }
}

if (!function_exists('find_first_existing_column')) {
    function find_first_existing_column(mysqli $conn, string $table, array $columns): ?string
    {
        foreach ($columns as $column) {
            if (table_has_column($conn, $table, $column)) {
                return $column;
            }
        }
        return null;
    }
}

if (!function_exists('safe_scalar')) {
    function safe_scalar(mysqli $conn, string $sql)
    {
        $res = @mysqli_query($conn, $sql);
        if (!$res instanceof mysqli_result) {
            return 0;
        }

        $row = mysqli_fetch_row($res);
        return $row[0] ?? 0;
    }
}

if (!function_exists('today_date')) {
    function today_date(): string
    {
        return date('Y-m-d');
    }
}

if (!function_exists('month_start_date')) {
    function month_start_date(): string
    {
        return date('Y-m-01');
    }
}

if (!function_exists('approved_status_where')) {
    function approved_status_where(?string $column): string
    {
        if (!$column) {
            return '1=1';
        }

        return "("
            . "LOWER(TRIM(`{$column}`)) IN ('active','approved','disbursed','overdue','partial','running','open') "
            . "OR LOWER(TRIM(`{$column}`)) LIKE '%active%' "
            . "OR LOWER(TRIM(`{$column}`)) LIKE '%approve%' "
            . "OR LOWER(TRIM(`{$column}`)) LIKE '%disburs%' "
            . "OR LOWER(TRIM(`{$column}`)) LIKE '%overdue%' "
            . "OR LOWER(TRIM(`{$column}`)) LIKE '%running%' "
            . "OR LOWER(TRIM(`{$column}`)) LIKE '%open%'"
            . ")";
    }
}

if (!function_exists('pending_status_where')) {
    function pending_status_where(?string $column): string
    {
        if (!$column) {
            return '1=0';
        }

        return "("
            . "LOWER(TRIM(`{$column}`)) IN ('pending','pending approval','new') "
            . "OR LOWER(TRIM(`{$column}`)) LIKE '%pending%'"
            . ")";
    }
}

$customersTable = find_first_existing_table($conn, ['customers', 'tbl_customers', 'customer']);
$loansTable     = find_first_existing_table($conn, ['loans', 'tbl_loans', 'loan']);
$paymentsTable  = find_first_existing_table($conn, ['repayments', 'payments', 'loan_repayments', 'tbl_repayments']);

$today      = today_date();
$monthStart = month_start_date();

/*
|--------------------------------------------------------------------------
| CUSTOMERS
|--------------------------------------------------------------------------
*/
$totalCustomers = 0;
$todayCustomers = 0;
$monthCustomers = 0;

if ($customersTable) {
    $customerDateCol = find_first_existing_column($conn, $customersTable, ['created_at', 'registration_date', 'date_created', 'created_on']);

    $totalCustomers = (int) safe_scalar($conn, "SELECT COUNT(*) FROM `{$customersTable}`");

    if ($customerDateCol) {
        $todayCustomers = (int) safe_scalar($conn, "
            SELECT COUNT(*) FROM `{$customersTable}`
            WHERE DATE(`{$customerDateCol}`) = '{$today}'
        ");

        $monthCustomers = (int) safe_scalar($conn, "
            SELECT COUNT(*) FROM `{$customersTable}`
            WHERE DATE(`{$customerDateCol}`) >= '{$monthStart}'
        ");
    }
}

/*
|--------------------------------------------------------------------------
| LOANS
|--------------------------------------------------------------------------
*/
$totalLoans         = 0;
$totalApprovedLoans = 0;
$totalPendingLoans  = 0;
$todayLoansCount    = 0;
$monthLoansCount    = 0;
$todayApprovedLoans = 0;
$monthApprovedLoans = 0;
$totalOutstanding   = 0;
$overdueLoanCount   = 0;
$overdueLoanAmount  = 0;
$totalDisbursed     = 0;

if ($loansTable) {
    $loanStatusCol       = find_first_existing_column($conn, $loansTable, ['status', 'loan_status']);
    $loanAmountCol       = find_first_existing_column($conn, $loansTable, ['loan_amount', 'amount', 'principal_amount', 'principal', 'approved_amount', 'disbursed_amount', 'total_payable']);
    $loanBalanceCol      = find_first_existing_column($conn, $loansTable, ['balance', 'loan_balance', 'outstanding_balance', 'remaining_balance']);
    $loanRequestDateCol  = find_first_existing_column($conn, $loansTable, ['application_date', 'created_at', 'loan_date', 'date_created']);
    $loanApprovedDateCol = find_first_existing_column($conn, $loansTable, ['approved_at', 'disbursement_date', 'updated_at', 'created_at', 'application_date']);
    $loanDueDateCol      = find_first_existing_column($conn, $loansTable, ['due_date', 'next_due_date', 'maturity_date', 'first_due_date']);

    $approvedWhere = approved_status_where($loanStatusCol);
    $pendingWhere  = pending_status_where($loanStatusCol);

    $totalLoans         = (int) safe_scalar($conn, "SELECT COUNT(*) FROM `{$loansTable}`");
    $totalApprovedLoans = (int) safe_scalar($conn, "SELECT COUNT(*) FROM `{$loansTable}` WHERE {$approvedWhere}");
    $totalPendingLoans  = (int) safe_scalar($conn, "SELECT COUNT(*) FROM `{$loansTable}` WHERE {$pendingWhere}");

    if ($loanRequestDateCol) {
        $todayLoansCount = (int) safe_scalar($conn, "
            SELECT COUNT(*) FROM `{$loansTable}`
            WHERE DATE(`{$loanRequestDateCol}`) = '{$today}'
        ");

        $monthLoansCount = (int) safe_scalar($conn, "
            SELECT COUNT(*) FROM `{$loansTable}`
            WHERE DATE(`{$loanRequestDateCol}`) >= '{$monthStart}'
        ");
    }

    if ($loanApprovedDateCol) {
        $todayApprovedLoans = (int) safe_scalar($conn, "
            SELECT COUNT(*) FROM `{$loansTable}`
            WHERE DATE(`{$loanApprovedDateCol}`) = '{$today}'
              AND {$approvedWhere}
        ");

        $monthApprovedLoans = (int) safe_scalar($conn, "
            SELECT COUNT(*) FROM `{$loansTable}`
            WHERE DATE(`{$loanApprovedDateCol}`) >= '{$monthStart}'
              AND {$approvedWhere}
        ");
    }

    if ($loanAmountCol) {
        $totalDisbursed = (float) safe_scalar($conn, "
            SELECT COALESCE(SUM(`{$loanAmountCol}`),0)
            FROM `{$loansTable}`
            WHERE {$approvedWhere}
        ");
    }

    if ($loanBalanceCol) {
        $totalOutstanding = (float) safe_scalar($conn, "
            SELECT COALESCE(SUM(`{$loanBalanceCol}`),0)
            FROM `{$loansTable}`
            WHERE `{$loanBalanceCol}` > 0
              AND {$approvedWhere}
        ");
    }

    if ($loanDueDateCol && $loanBalanceCol) {
        $overdueLoanCount = (int) safe_scalar($conn, "
            SELECT COUNT(*) FROM `{$loansTable}`
            WHERE DATE(`{$loanDueDateCol}`) < '{$today}'
              AND `{$loanBalanceCol}` > 0
              AND {$approvedWhere}
        ");

        $overdueLoanAmount = (float) safe_scalar($conn, "
            SELECT COALESCE(SUM(`{$loanBalanceCol}`),0)
            FROM `{$loansTable}`
            WHERE DATE(`{$loanDueDateCol}`) < '{$today}'
              AND `{$loanBalanceCol}` > 0
              AND {$approvedWhere}
        ");
    }
}

/*
|--------------------------------------------------------------------------
| COLLECTIONS
|--------------------------------------------------------------------------
*/
$totalCollections = 0;
$todayCollections = 0;
$monthCollections = 0;

if ($paymentsTable) {
    $paymentAmountCol = find_first_existing_column($conn, $paymentsTable, ['amount', 'amount_paid', 'payment_amount', 'paid_amount']);
    $paymentDateCol   = find_first_existing_column($conn, $paymentsTable, ['payment_date', 'created_at', 'paid_at', 'date_created']);

    if ($paymentAmountCol) {
        $totalCollections = (float) safe_scalar($conn, "
            SELECT COALESCE(SUM(`{$paymentAmountCol}`),0)
            FROM `{$paymentsTable}`
        ");
    }

    if ($paymentAmountCol && $paymentDateCol) {
        $todayCollections = (float) safe_scalar($conn, "
            SELECT COALESCE(SUM(`{$paymentAmountCol}`),0)
            FROM `{$paymentsTable}`
            WHERE DATE(`{$paymentDateCol}`) = '{$today}'
        ");

        $monthCollections = (float) safe_scalar($conn, "
            SELECT COALESCE(SUM(`{$paymentAmountCol}`),0)
            FROM `{$paymentsTable}`
            WHERE DATE(`{$paymentDateCol}`) >= '{$monthStart}'
        ");
    }
}

require_once __DIR__ . '/../includes/header.php';
?>
<style>
    .mega-stat-card { padding:20px; height:100%; }
    .mega-stat-top { display:flex; align-items:center; justify-content:space-between; margin-bottom:14px; }
    .mega-stat-icon {
        width:54px; height:54px; border-radius:16px; background:#edf4fb; color:var(--portal-primary);
        display:flex; align-items:center; justify-content:center; font-size:20px;
    }
    .mega-stat-title { font-size:14px; font-weight:700; color:var(--portal-primary); margin-bottom:10px; }
    .mega-stat-main { font-size:28px; font-weight:800; color:#111827; line-height:1.1; margin-bottom:12px; }
    .mini-grid { display:grid; grid-template-columns:1fr 1fr; gap:10px; }
    .mini-box { background:#f8fafc; border:1px solid #e7edf4; border-radius:12px; padding:10px 12px; }
    .mini-box .label { font-size:11px; color:#64748b; margin-bottom:4px; }
    .mini-box .value { font-size:14px; font-weight:700; color:#0f172a; }
    .summary-strip {
        background:linear-gradient(135deg, #0b3a6f 0%, #082b52 100%);
        color:#fff; border-radius:18px; padding:22px; margin-bottom:24px;
        box-shadow:0 14px 32px rgba(15, 23, 42, 0.12);
    }
    .summary-strip .title { font-size:22px; font-weight:800; margin-bottom:6px; }
    .summary-strip .subtitle { color:rgba(255,255,255,0.78); font-size:13px; margin-bottom:18px; }
    .summary-strip-grid { display:grid; grid-template-columns:repeat(4, 1fr); gap:14px; }
    .summary-strip-box {
        background:rgba(255,255,255,0.10); border:1px solid rgba(255,255,255,0.12);
        border-radius:14px; padding:14px;
    }
    .summary-strip-box .label { font-size:12px; color:rgba(255,255,255,0.74); margin-bottom:6px; }
    .summary-strip-box .value { font-size:20px; font-weight:800; color:#fff; }

    @media (max-width: 991px) {
        .summary-strip-grid { grid-template-columns:repeat(2, 1fr); }
    }
    @media (max-width: 575px) {
        .summary-strip-grid, .mini-grid { grid-template-columns:1fr; }
    }
</style>

<div class="portal-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <div class="portal-main">
        <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

        <div class="portal-content">
            <div class="summary-strip">
                <div class="title">Loan Officer Snapshot</div>
                <div class="subtitle">Muhtasari wa maombi ya mikopo, approvals, collections na outstanding portfolio.</div>

                <div class="summary-strip-grid">
                    <div class="summary-strip-box">
                        <div class="label">Loan Requests Leo</div>
                        <div class="value"><?= e(numv($todayLoansCount)) ?></div>
                    </div>
                    <div class="summary-strip-box">
                        <div class="label">Approved Loans Leo</div>
                        <div class="value"><?= e(numv($todayApprovedLoans)) ?></div>
                    </div>
                    <div class="summary-strip-box">
                        <div class="label">Collections Leo</div>
                        <div class="value"><?= e(money($todayCollections)) ?></div>
                    </div>
                    <div class="summary-strip-box">
                        <div class="label">Outstanding</div>
                        <div class="value"><?= e(money($totalOutstanding)) ?></div>
                    </div>
                </div>
            </div>

            <div class="portal-page-header">
                <h2>Loan Officer Dashboard</h2>
                <p>Muhtasari wa customers, loan requests, approvals, collections na overdue performance.</p>
            </div>

            <div class="row g-4 mb-4">
                <div class="col-md-6 col-xl-4">
                    <div class="portal-card mega-stat-card">
                        <div class="mega-stat-top">
                            <div class="mega-stat-title">Customers</div>
                            <div class="mega-stat-icon"><i class="fa fa-users"></i></div>
                        </div>
                        <div class="mega-stat-main"><?= e(numv($totalCustomers)) ?></div>
                        <div class="mini-grid">
                            <div class="mini-box"><div class="label">Today</div><div class="value"><?= e(numv($todayCustomers)) ?></div></div>
                            <div class="mini-box"><div class="label">This Month</div><div class="value"><?= e(numv($monthCustomers)) ?></div></div>
                        </div>
                    </div>
                </div>

                <div class="col-md-6 col-xl-4">
                    <div class="portal-card mega-stat-card">
                        <div class="mega-stat-top">
                            <div class="mega-stat-title">Loan Requests</div>
                            <div class="mega-stat-icon"><i class="fa fa-file-circle-plus"></i></div>
                        </div>
                        <div class="mega-stat-main"><?= e(numv($totalLoans)) ?></div>
                        <div class="mini-grid">
                            <div class="mini-box"><div class="label">Today</div><div class="value"><?= e(numv($todayLoansCount)) ?></div></div>
                            <div class="mini-box"><div class="label">This Month</div><div class="value"><?= e(numv($monthLoansCount)) ?></div></div>
                        </div>
                    </div>
                </div>

                <div class="col-md-6 col-xl-4">
                    <div class="portal-card mega-stat-card">
                        <div class="mega-stat-top">
                            <div class="mega-stat-title">Approved Loans</div>
                            <div class="mega-stat-icon"><i class="fa fa-circle-check"></i></div>
                        </div>
                        <div class="mega-stat-main"><?= e(numv($totalApprovedLoans)) ?></div>
                        <div class="mini-grid">
                            <div class="mini-box"><div class="label">Today</div><div class="value"><?= e(numv($todayApprovedLoans)) ?></div></div>
                            <div class="mini-box"><div class="label">This Month</div><div class="value"><?= e(numv($monthApprovedLoans)) ?></div></div>
                        </div>
                    </div>
                </div>

                <div class="col-md-6 col-xl-4">
                    <div class="portal-card mega-stat-card">
                        <div class="mega-stat-top">
                            <div class="mega-stat-title">Pending Approvals</div>
                            <div class="mega-stat-icon"><i class="fa fa-clock"></i></div>
                        </div>
                        <div class="mega-stat-main"><?= e(numv($totalPendingLoans)) ?></div>
                        <div class="mini-grid">
                            <div class="mini-box"><div class="label">Total Disbursed</div><div class="value"><?= e(money($totalDisbursed)) ?></div></div>
                            <div class="mini-box"><div class="label">Outstanding</div><div class="value"><?= e(money($totalOutstanding)) ?></div></div>
                        </div>
                    </div>
                </div>

                <div class="col-md-6 col-xl-4">
                    <div class="portal-card mega-stat-card">
                        <div class="mega-stat-top">
                            <div class="mega-stat-title">Collections</div>
                            <div class="mega-stat-icon"><i class="fa fa-money-bill-wave"></i></div>
                        </div>
                        <div class="mega-stat-main"><?= e(money($totalCollections)) ?></div>
                        <div class="mini-grid">
                            <div class="mini-box"><div class="label">Today</div><div class="value"><?= e(money($todayCollections)) ?></div></div>
                            <div class="mini-box"><div class="label">This Month</div><div class="value"><?= e(money($monthCollections)) ?></div></div>
                        </div>
                    </div>
                </div>

                <div class="col-md-12 col-xl-4">
                    <div class="portal-card mega-stat-card">
                        <div class="mega-stat-top">
                            <div class="mega-stat-title">Overdue Pulse</div>
                            <div class="mega-stat-icon"><i class="fa fa-triangle-exclamation"></i></div>
                        </div>
                        <div class="mini-grid">
                            <div class="mini-box"><div class="label">Overdue Loans</div><div class="value"><?= e(numv($overdueLoanCount)) ?></div></div>
                            <div class="mini-box"><div class="label">Overdue Amount</div><div class="value"><?= e(money($overdueLoanAmount)) ?></div></div>
                            <div class="mini-box"><div class="label">Approved Today</div><div class="value"><?= e(numv($todayApprovedLoans)) ?></div></div>
                            <div class="mini-box"><div class="label">Requests Today</div><div class="value"><?= e(numv($todayLoansCount)) ?></div></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <?php require_once __DIR__ . '/../includes/footer.php'; ?>
    </div>
</div>