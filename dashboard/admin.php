<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
check_login();

if (!isAdmin()) {
    set_flash('danger', 'Huna ruhusa kufungua ukurasa huu.');
    redirect(url('dashboard.php'));
}

$pageTitle = 'Admin Dashboard';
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

if (!function_exists('sql_status_in')) {
    function sql_status_in(string $column, array $statuses): string
    {
        $clean = array_map(static function ($item): string {
            return "'" . addslashes(strtolower(trim((string)$item))) . "'";
        }, $statuses);

        return "LOWER(TRIM(`{$column}`)) IN (" . implode(', ', $clean) . ")";
    }
}

if (!function_exists('branch_like_clause')) {
    function branch_like_clause(string $column, string $branchName): string
    {
        $branchName = addslashes($branchName);
        return "LOWER(CAST(`{$column}` AS CHAR)) LIKE LOWER('%{$branchName}%')";
    }
}

/*
|--------------------------------------------------------------------------
| TABLE RESOLUTION
|--------------------------------------------------------------------------
*/
$customersTable = find_first_existing_table($conn, ['customers', 'tbl_customers', 'customer']);
$loansTable     = find_first_existing_table($conn, ['loans', 'tbl_loans', 'loan']);
$paymentsTable  = find_first_existing_table($conn, ['repayments', 'payments', 'loan_repayments', 'tbl_repayments']);
$expensesTable  = find_first_existing_table($conn, ['expenses', 'tbl_expenses', 'expense']);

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
$customerBranchCol = null;

if ($customersTable) {
    $customerDateCol   = find_first_existing_column($conn, $customersTable, ['created_at', 'registration_date', 'date_created', 'created_on']);
    $customerBranchCol = find_first_existing_column($conn, $customersTable, ['branch', 'branch_name', 'branch_id']);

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
$totalLoans          = 0;
$totalApprovedLoans  = 0;
$totalPendingLoans   = 0;
$totalClosedLoans    = 0;
$totalRejectedLoans  = 0;

$totalDisbursed      = 0;
$todayDisbursed      = 0;
$monthDisbursed      = 0;
$totalOutstanding    = 0;
$overdueLoanCount    = 0;
$overdueLoanAmount   = 0;
$todayLoansCount     = 0;
$monthLoansCount     = 0;
$todayApprovedLoans  = 0;
$monthApprovedLoans  = 0;

$loanBranchCol       = null;
$loanAmountCol       = null;
$loanBalanceCol      = null;
$loanStatusCol       = null;
$loanRequestDateCol  = null;
$loanApprovedDateCol = null;
$loanDueDateCol      = null;

if ($loansTable) {
    $loanStatusCol       = find_first_existing_column($conn, $loansTable, ['status', 'loan_status']);
    $loanAmountCol       = find_first_existing_column($conn, $loansTable, ['loan_amount', 'amount', 'principal_amount', 'principal', 'total_payable']);
    $loanBalanceCol      = find_first_existing_column($conn, $loansTable, ['balance', 'loan_balance', 'outstanding_balance', 'remaining_balance']);
    $loanRequestDateCol  = find_first_existing_column($conn, $loansTable, ['application_date', 'created_at', 'loan_date', 'date_created']);
    $loanApprovedDateCol = find_first_existing_column($conn, $loansTable, ['approved_at', 'disbursement_date', 'updated_at', 'created_at']);
    $loanDueDateCol      = find_first_existing_column($conn, $loansTable, ['due_date', 'next_due_date', 'maturity_date', 'first_due_date']);
    $loanBranchCol       = find_first_existing_column($conn, $loansTable, ['branch', 'branch_name', 'branch_id']);

    $totalLoans = (int) safe_scalar($conn, "SELECT COUNT(*) FROM `{$loansTable}`");

    if ($loanStatusCol) {
        $approvedWhere = sql_status_in($loanStatusCol, ['active', 'approved', 'disbursed']);
        $pendingWhere  = sql_status_in($loanStatusCol, ['pending', 'pending approval', 'new']);
        $closedWhere   = sql_status_in($loanStatusCol, ['closed', 'completed', 'paid']);
        $rejectedWhere = sql_status_in($loanStatusCol, ['rejected', 'declined', 'cancelled', 'canceled']);

        $totalApprovedLoans = (int) safe_scalar($conn, "SELECT COUNT(*) FROM `{$loansTable}` WHERE {$approvedWhere}");
        $totalPendingLoans  = (int) safe_scalar($conn, "SELECT COUNT(*) FROM `{$loansTable}` WHERE {$pendingWhere}");
        $totalClosedLoans   = (int) safe_scalar($conn, "SELECT COUNT(*) FROM `{$loansTable}` WHERE {$closedWhere}");
        $totalRejectedLoans = (int) safe_scalar($conn, "SELECT COUNT(*) FROM `{$loansTable}` WHERE {$rejectedWhere}");
    } else {
        $totalApprovedLoans = $totalLoans;
    }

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

    if ($loanApprovedDateCol && $loanStatusCol) {
        $approvedWhere = sql_status_in($loanStatusCol, ['active', 'approved', 'disbursed']);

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
        if ($loanStatusCol) {
            $approvedWhere = sql_status_in($loanStatusCol, ['active', 'approved', 'disbursed']);

            $totalDisbursed = (float) safe_scalar($conn, "
                SELECT COALESCE(SUM(`{$loanAmountCol}`),0)
                FROM `{$loansTable}`
                WHERE {$approvedWhere}
            ");

            if ($loanApprovedDateCol) {
                $todayDisbursed = (float) safe_scalar($conn, "
                    SELECT COALESCE(SUM(`{$loanAmountCol}`),0)
                    FROM `{$loansTable}`
                    WHERE DATE(`{$loanApprovedDateCol}`) = '{$today}'
                      AND {$approvedWhere}
                ");

                $monthDisbursed = (float) safe_scalar($conn, "
                    SELECT COALESCE(SUM(`{$loanAmountCol}`),0)
                    FROM `{$loansTable}`
                    WHERE DATE(`{$loanApprovedDateCol}`) >= '{$monthStart}'
                      AND {$approvedWhere}
                ");
            }
        } else {
            $totalDisbursed = (float) safe_scalar($conn, "SELECT COALESCE(SUM(`{$loanAmountCol}`),0) FROM `{$loansTable}`");
        }
    }

    if ($loanBalanceCol) {
        if ($loanStatusCol) {
            $approvedWhere = sql_status_in($loanStatusCol, ['active', 'approved', 'disbursed']);

            $totalOutstanding = (float) safe_scalar($conn, "
                SELECT COALESCE(SUM(`{$loanBalanceCol}`),0)
                FROM `{$loansTable}`
                WHERE `{$loanBalanceCol}` > 0
                  AND {$approvedWhere}
            ");
        } else {
            $totalOutstanding = (float) safe_scalar($conn, "
                SELECT COALESCE(SUM(`{$loanBalanceCol}`),0)
                FROM `{$loansTable}`
                WHERE `{$loanBalanceCol}` > 0
            ");
        }
    } elseif ($loanAmountCol && $loanStatusCol) {
        $approvedWhere = sql_status_in($loanStatusCol, ['active', 'approved', 'disbursed']);

        $totalOutstanding = (float) safe_scalar($conn, "
            SELECT COALESCE(SUM(`{$loanAmountCol}`),0)
            FROM `{$loansTable}`
            WHERE {$approvedWhere}
        ");
    }

    if ($loanDueDateCol && $loanBalanceCol && $loanStatusCol) {
        $approvedWhere = sql_status_in($loanStatusCol, ['active', 'approved', 'disbursed']);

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
| COLLECTIONS / INTEREST
|--------------------------------------------------------------------------
*/
$totalCollections    = 0;
$todayCollections    = 0;
$monthCollections    = 0;
$totalInterestEarned = 0;
$todayInterestEarned = 0;
$monthInterestEarned = 0;
$todayCashIn         = 0;

$paymentAmountCol    = null;
$paymentDateCol      = null;
$paymentInterestCol  = null;
$paymentBranchCol    = null;
$paymentLoanIdCol    = null;

if ($paymentsTable) {
    $paymentAmountCol   = find_first_existing_column($conn, $paymentsTable, ['amount', 'amount_paid', 'payment_amount', 'paid_amount']);
    $paymentDateCol     = find_first_existing_column($conn, $paymentsTable, ['payment_date', 'created_at', 'paid_at', 'date_created']);
    $paymentInterestCol = find_first_existing_column($conn, $paymentsTable, ['interest_paid', 'interest_amount', 'interest', 'profit']);
    $paymentBranchCol   = find_first_existing_column($conn, $paymentsTable, ['branch', 'branch_name', 'branch_id']);
    $paymentLoanIdCol   = find_first_existing_column($conn, $paymentsTable, ['loan_id']);

    if ($paymentAmountCol) {
        $totalCollections = (float) safe_scalar($conn, "
            SELECT COALESCE(SUM(`{$paymentAmountCol}`),0) FROM `{$paymentsTable}`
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

        $todayCashIn = $todayCollections;
    }

    if ($paymentInterestCol) {
        $totalInterestEarned = (float) safe_scalar($conn, "
            SELECT COALESCE(SUM(`{$paymentInterestCol}`),0)
            FROM `{$paymentsTable}`
        ");

        if ($paymentDateCol) {
            $todayInterestEarned = (float) safe_scalar($conn, "
                SELECT COALESCE(SUM(`{$paymentInterestCol}`),0)
                FROM `{$paymentsTable}`
                WHERE DATE(`{$paymentDateCol}`) = '{$today}'
            ");

            $monthInterestEarned = (float) safe_scalar($conn, "
                SELECT COALESCE(SUM(`{$paymentInterestCol}`),0)
                FROM `{$paymentsTable}`
                WHERE DATE(`{$paymentDateCol}`) >= '{$monthStart}'
            ");
        }
    }
}

/*
|--------------------------------------------------------------------------
| EXPENSES
|--------------------------------------------------------------------------
*/
$totalExpenses = 0;
$todayExpenses = 0;
$monthExpenses = 0;

if ($expensesTable) {
    $expenseAmountCol = find_first_existing_column($conn, $expensesTable, ['amount', 'expense_amount', 'total_amount']);
    $expenseDateCol   = find_first_existing_column($conn, $expensesTable, ['expense_date', 'created_at', 'date_created']);

    if ($expenseAmountCol) {
        $totalExpenses = (float) safe_scalar($conn, "
            SELECT COALESCE(SUM(`{$expenseAmountCol}`),0) FROM `{$expensesTable}`
        ");
    }

    if ($expenseAmountCol && $expenseDateCol) {
        $todayExpenses = (float) safe_scalar($conn, "
            SELECT COALESCE(SUM(`{$expenseAmountCol}`),0)
            FROM `{$expensesTable}`
            WHERE DATE(`{$expenseDateCol}`) = '{$today}'
        ");

        $monthExpenses = (float) safe_scalar($conn, "
            SELECT COALESCE(SUM(`{$expenseAmountCol}`),0)
            FROM `{$expensesTable}`
            WHERE DATE(`{$expenseDateCol}`) >= '{$monthStart}'
        ");
    }
}

/*
|--------------------------------------------------------------------------
| CASH POSITION
|--------------------------------------------------------------------------
*/
$cashPosition = ($totalCollections - $totalExpenses - $totalDisbursed);

/*
|--------------------------------------------------------------------------
| BRANCH SUMMARY
|--------------------------------------------------------------------------
*/
if (!function_exists('branch_summary_full')) {
    function branch_summary_full(
        mysqli $conn,
        string $branchName,
        ?string $customersTable,
        ?string $customerBranchCol,
        ?string $loansTable,
        ?string $loanBranchCol,
        ?string $loanStatusCol,
        ?string $loanBalanceCol,
        ?string $paymentsTable,
        ?string $paymentAmountCol,
        ?string $paymentBranchCol,
        ?string $paymentLoanIdCol,
        ?string $paymentDateCol,
        ?string $expensesTable,
        ?string $expenseAmountCol,
        ?string $expenseBranchCol,
        string $today,
        string $monthStart
    ): array {
        $summary = [
            'customers' => 0,
            'loans' => 0,
            'collections' => 0,
            'outstanding' => 0,
        ];

        if ($customersTable && $customerBranchCol) {
            $summary['customers'] = (int) safe_scalar($conn, "
                SELECT COUNT(*) FROM `{$customersTable}`
                WHERE " . branch_like_clause($customerBranchCol, $branchName) . "
            ");
        }

        if ($loansTable && $loanBranchCol) {
            $loanWhere = branch_like_clause($loanBranchCol, $branchName);

            if ($loanStatusCol) {
                $loanWhere .= " AND " . sql_status_in($loanStatusCol, ['active', 'approved', 'disbursed']);
            }

            $summary['loans'] = (int) safe_scalar($conn, "
                SELECT COUNT(*) FROM `{$loansTable}`
                WHERE {$loanWhere}
            ");

            if ($loanBalanceCol) {
                $summary['outstanding'] = (float) safe_scalar($conn, "
                    SELECT COALESCE(SUM(`{$loanBalanceCol}`),0)
                    FROM `{$loansTable}`
                    WHERE {$loanWhere}
                      AND `{$loanBalanceCol}` > 0
                ");
            }
        }

        if ($paymentsTable && $paymentAmountCol) {
            if ($paymentBranchCol) {
                $summary['collections'] = (float) safe_scalar($conn, "
                    SELECT COALESCE(SUM(`{$paymentAmountCol}`),0)
                    FROM `{$paymentsTable}`
                    WHERE " . branch_like_clause($paymentBranchCol, $branchName) . "
                ");
            } elseif ($paymentLoanIdCol && $loansTable && $loanBranchCol) {
                $summary['collections'] = (float) safe_scalar($conn, "
                    SELECT COALESCE(SUM(p.`{$paymentAmountCol}`),0)
                    FROM `{$paymentsTable}` p
                    INNER JOIN `{$loansTable}` l ON l.id = p.`{$paymentLoanIdCol}`
                    WHERE LOWER(CAST(l.`{$loanBranchCol}` AS CHAR)) LIKE LOWER('%" . addslashes($branchName) . "%')
                ");
            }
        }

        return $summary;
    }
}

$tunduruSummary = branch_summary_full(
    $conn,
    'Tunduru',
    $customersTable,
    $customerBranchCol,
    $loansTable,
    $loanBranchCol,
    $loanStatusCol,
    $loanBalanceCol,
    $paymentsTable,
    $paymentAmountCol,
    $paymentBranchCol,
    $paymentLoanIdCol,
    $paymentDateCol,
    $expensesTable,
    null,
    null,
    $today,
    $monthStart
);

$manyaraSummary = branch_summary_full(
    $conn,
    'Manyara',
    $customersTable,
    $customerBranchCol,
    $loansTable,
    $loanBranchCol,
    $loanStatusCol,
    $loanBalanceCol,
    $paymentsTable,
    $paymentAmountCol,
    $paymentBranchCol,
    $paymentLoanIdCol,
    $paymentDateCol,
    $expensesTable,
    null,
    null,
    $today,
    $monthStart
);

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
    .branch-card { padding:20px; height:100%; }
    .branch-card h5 { margin:0 0 14px; color:var(--portal-primary); font-weight:800; }
    .quick-metrics { display:grid; grid-template-columns:repeat(2, 1fr); gap:10px; }
    .quick-metric { background:#f8fafc; border:1px solid #e8eef5; border-radius:12px; padding:12px; }
    .quick-metric .label { font-size:11px; color:#64748b; margin-bottom:4px; }
    .quick-metric .value { font-size:15px; font-weight:800; color:#111827; }

    @media (max-width: 991px) {
        .summary-strip-grid { grid-template-columns:repeat(2, 1fr); }
    }
    @media (max-width: 575px) {
        .summary-strip-grid, .quick-metrics, .mini-grid { grid-template-columns:1fr; }
    }
</style>

<div class="portal-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <div class="portal-main">
        <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

        <div class="portal-content">
            <div class="summary-strip">
                <div class="title">Executive Daily Snapshot</div>
                <div class="subtitle">Muhtasari wa leo kwa admin dashboard ya kiwango cha juu.</div>

                <div class="summary-strip-grid">
                    <div class="summary-strip-box">
                        <div class="label">Makusanyo ya Leo</div>
                        <div class="value"><?= e(money($todayCollections)) ?></div>
                    </div>
                    <div class="summary-strip-box">
                        <div class="label">Approved Loans Leo</div>
                        <div class="value"><?= e(numv($todayApprovedLoans)) ?></div>
                    </div>
                    <div class="summary-strip-box">
                        <div class="label">Interest ya Leo</div>
                        <div class="value"><?= e(money($todayInterestEarned)) ?></div>
                    </div>
                    <div class="summary-strip-box">
                        <div class="label">Cash Position</div>
                        <div class="value"><?= e(money($cashPosition)) ?></div>
                    </div>
                </div>
            </div>

            <div class="portal-page-header">
                <h2>Dashboard Overview</h2>
                <p>Muhtasari mkubwa wa customers, loans zilizo approved, collections, interest, expenses, branches na daily operations.</p>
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
                            <div class="mega-stat-title">Loans</div>
                            <div class="mega-stat-icon"><i class="fa fa-file-invoice-dollar"></i></div>
                        </div>
                        <div class="mega-stat-main"><?= e(numv($totalApprovedLoans)) ?></div>
                        <div class="mini-grid">
                            <div class="mini-box"><div class="label">Approved / Active</div><div class="value"><?= e(numv($totalApprovedLoans)) ?></div></div>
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
                            <div class="mini-box"><div class="label">Closed</div><div class="value"><?= e(numv($totalClosedLoans)) ?></div></div>
                            <div class="mini-box"><div class="label">Rejected</div><div class="value"><?= e(numv($totalRejectedLoans)) ?></div></div>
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

                <div class="col-md-6 col-xl-4">
                    <div class="portal-card mega-stat-card">
                        <div class="mega-stat-top">
                            <div class="mega-stat-title">Disbursed / Approved Value</div>
                            <div class="mega-stat-icon"><i class="fa fa-hand-holding-dollar"></i></div>
                        </div>
                        <div class="mega-stat-main"><?= e(money($totalDisbursed)) ?></div>
                        <div class="mini-grid">
                            <div class="mini-box"><div class="label">Today</div><div class="value"><?= e(money($todayDisbursed)) ?></div></div>
                            <div class="mini-box"><div class="label">This Month</div><div class="value"><?= e(money($monthDisbursed)) ?></div></div>
                        </div>
                    </div>
                </div>

                <div class="col-md-6 col-xl-4">
                    <div class="portal-card mega-stat-card">
                        <div class="mega-stat-top">
                            <div class="mega-stat-title">Outstanding Balance</div>
                            <div class="mega-stat-icon"><i class="fa fa-scale-balanced"></i></div>
                        </div>
                        <div class="mega-stat-main"><?= e(money($totalOutstanding)) ?></div>
                        <div class="mini-grid">
                            <div class="mini-box"><div class="label">Overdue Loans</div><div class="value"><?= e(numv($overdueLoanCount)) ?></div></div>
                            <div class="mini-box"><div class="label">Overdue Amount</div><div class="value"><?= e(money($overdueLoanAmount)) ?></div></div>
                        </div>
                    </div>
                </div>

                <div class="col-md-6 col-xl-4">
                    <div class="portal-card mega-stat-card">
                        <div class="mega-stat-top">
                            <div class="mega-stat-title">Interest Earned</div>
                            <div class="mega-stat-icon"><i class="fa fa-percent"></i></div>
                        </div>
                        <div class="mega-stat-main"><?= e(money($totalInterestEarned)) ?></div>
                        <div class="mini-grid">
                            <div class="mini-box"><div class="label">Today</div><div class="value"><?= e(money($todayInterestEarned)) ?></div></div>
                            <div class="mini-box"><div class="label">This Month</div><div class="value"><?= e(money($monthInterestEarned)) ?></div></div>
                        </div>
                    </div>
                </div>

                <div class="col-md-6 col-xl-4">
                    <div class="portal-card mega-stat-card">
                        <div class="mega-stat-top">
                            <div class="mega-stat-title">Expenses</div>
                            <div class="mega-stat-icon"><i class="fa fa-wallet"></i></div>
                        </div>
                        <div class="mega-stat-main"><?= e(money($totalExpenses)) ?></div>
                        <div class="mini-grid">
                            <div class="mini-box"><div class="label">Today</div><div class="value"><?= e(money($todayExpenses)) ?></div></div>
                            <div class="mini-box"><div class="label">This Month</div><div class="value"><?= e(money($monthExpenses)) ?></div></div>
                        </div>
                    </div>
                </div>

                <div class="col-md-12 col-xl-4">
                    <div class="portal-card mega-stat-card">
                        <div class="mega-stat-top">
                            <div class="mega-stat-title">Operations Pulse</div>
                            <div class="mega-stat-icon"><i class="fa fa-bolt"></i></div>
                        </div>
                        <div class="mini-grid">
                            <div class="mini-box"><div class="label">Customers Today</div><div class="value"><?= e(numv($todayCustomers)) ?></div></div>
                            <div class="mini-box"><div class="label">Loan Requests Today</div><div class="value"><?= e(numv($todayLoansCount)) ?></div></div>
                            <div class="mini-box"><div class="label">Approved Loans Today</div><div class="value"><?= e(numv($todayApprovedLoans)) ?></div></div>
                            <div class="mini-box"><div class="label">Interest Today</div><div class="value"><?= e(money($todayInterestEarned)) ?></div></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row g-4 mb-4">
                <div class="col-lg-6">
                    <div class="portal-card branch-card">
                        <h5>Tunduru Branch</h5>
                        <div class="quick-metrics">
                            <div class="quick-metric"><div class="label">Customers</div><div class="value"><?= e(numv($tunduruSummary['customers'])) ?></div></div>
                            <div class="quick-metric"><div class="label">Approved Loans</div><div class="value"><?= e(numv($tunduruSummary['loans'])) ?></div></div>
                            <div class="quick-metric"><div class="label">Collections</div><div class="value"><?= e(money($tunduruSummary['collections'])) ?></div></div>
                            <div class="quick-metric"><div class="label">Outstanding</div><div class="value"><?= e(money($tunduruSummary['outstanding'])) ?></div></div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="portal-card branch-card">
                        <h5>Manyara Branch</h5>
                        <div class="quick-metrics">
                            <div class="quick-metric"><div class="label">Customers</div><div class="value"><?= e(numv($manyaraSummary['customers'])) ?></div></div>
                            <div class="quick-metric"><div class="label">Approved Loans</div><div class="value"><?= e(numv($manyaraSummary['loans'])) ?></div></div>
                            <div class="quick-metric"><div class="label">Collections</div><div class="value"><?= e(money($manyaraSummary['collections'])) ?></div></div>
                            <div class="quick-metric"><div class="label">Outstanding</div><div class="value"><?= e(money($manyaraSummary['outstanding'])) ?></div></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <?php require_once __DIR__ . '/../includes/footer.php'; ?>
    </div>
</div>