<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/permissions.php';

$currentPath = currentRequestPath();

/*
|--------------------------------------------------------------------------
| RESOLVE DASHBOARD HOME BY PERMISSION
|--------------------------------------------------------------------------
*/
$dashboardHome = '/peryom/dashboard.php';

if (hasPermission($conn, 'view_admin_dashboard')) {
    $dashboardHome = '/peryom/dashboard/admin.php';
} elseif (hasPermission($conn, 'view_accountant_dashboard')) {
    $dashboardHome = '/peryom/dashboard/accountant.php';
} elseif (hasPermission($conn, 'view_loan_officer_dashboard')) {
    $dashboardHome = '/peryom/dashboard/loan_officer.php';
}

/*
|--------------------------------------------------------------------------
| OPEN STATES
|--------------------------------------------------------------------------
*/
$dashboardOpen  = (strpos($currentPath, '/dashboard/') !== false || $currentPath === '/peryom/dashboard.php');
$customersOpen  = strpos($currentPath, '/customers/') !== false;
$loansOpen      = strpos($currentPath, '/loans/') !== false;
$repaymentsOpen = strpos($currentPath, '/repayments/') !== false;
$expensesOpen   = strpos($currentPath, '/expenses/') !== false;
$reportsOpen    = strpos($currentPath, '/reports/') !== false;
$staffOpen      = strpos($currentPath, '/staff/') !== false;
$settingsOpen   = strpos($currentPath, '/settings/') !== false;
$capitalOpen    = strpos($currentPath, '/capital/') !== false;
$assetOpen      = strpos($currentPath, '/asset/') !== false || strpos($currentPath, '/assets/') !== false;

/*
|--------------------------------------------------------------------------
| HELPERS
|--------------------------------------------------------------------------
*/
$canViewAdminDashboard       = hasPermission($conn, 'view_admin_dashboard') || isAdmin();
$canViewAccountantDashboard  = hasPermission($conn, 'view_accountant_dashboard');
$canViewLoanOfficerDashboard = hasPermission($conn, 'view_loan_officer_dashboard');

$canManageCustomers  = hasPermission($conn, 'manage_customers');
$canManageLoans      = hasPermission($conn, 'manage_loans');
$canApproveLoans     = hasPermission($conn, 'approve_loans');
$canManageRepayments = hasPermission($conn, 'manage_repayments') || hasPermission($conn, 'record_repayments');
$canManageExpenses   = hasPermission($conn, 'manage_expenses') || hasPermission($conn, 'add_expenses') || isAdmin();
$canViewReports      = hasPermission($conn, 'view_reports') || isAdmin();
$canManageStaff      = hasPermission($conn, 'manage_staff') || isAdmin();
$canManageSettings   = hasPermission($conn, 'manage_settings') || isAdmin();
$canManageCapital    = hasPermission($conn, 'manage_capital') || isAdmin();
$canManageAssets     = hasPermission($conn, 'manage_assets') || isAdmin();
?>

<style>
    :root {
        --sidebar-width: 285px;
        --bg-dark: #0b3a6f;
        --bg-dark-2: #082b52;
        --bg-hover: rgba(255,255,255,0.10);
        --bg-submenu: rgba(0,0,0,0.12);
        --accent: #d8a73c;
        --text-main: #f8fbff;
        --text-muted: rgba(255,255,255,0.72);
        --border-soft: rgba(255,255,255,0.10);
        --active-bg: rgba(216,167,60,0.14);
        --active-border: #d8a73c;
        --danger-soft: rgba(239,68,68,0.14);
    }

    .sidebar {
        width: var(--sidebar-width);
        background: linear-gradient(180deg, var(--bg-dark) 0%, var(--bg-dark-2) 100%);
        height: 100vh;
        position: fixed;
        left: 0;
        top: 0;
        color: var(--text-main);
        display: flex;
        flex-direction: column;
        z-index: 1000;
        box-shadow: 8px 0 24px rgba(15, 23, 42, 0.12);
    }

    .brand-box {
        padding: 22px 20px 18px;
        text-align: center;
        border-bottom: 1px solid var(--border-soft);
    }

    .brand-logo {
        width: 56px;
        height: 56px;
        background: var(--accent);
        color: var(--bg-dark);
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: 800;
        font-size: 24px;
        border-radius: 16px;
        margin: 0 auto 12px;
        box-shadow: 0 8px 20px rgba(216, 167, 60, 0.25);
    }

    .brand-box h4 {
        margin: 0;
        font-size: 18px;
        font-weight: 700;
        letter-spacing: 0.5px;
    }

    .brand-box small {
        color: var(--text-muted);
        font-size: 12px;
    }

    .brand-badge {
        margin-top: 10px;
        display: inline-block;
        font-size: 11px;
        font-weight: 700;
        color: #fff;
        background: rgba(255,255,255,0.10);
        border: 1px solid rgba(255,255,255,0.12);
        padding: 6px 10px;
        border-radius: 999px;
    }

    .sidebar-scroll {
        flex: 1;
        overflow-y: auto;
        padding: 14px 0 18px;
    }

    .sidebar-scroll::-webkit-scrollbar {
        width: 5px;
    }

    .sidebar-scroll::-webkit-scrollbar-thumb {
        background: rgba(255,255,255,0.18);
        border-radius: 20px;
    }

    .nav-header {
        padding: 18px 22px 8px;
        font-size: 11px;
        font-weight: 700;
        color: rgba(255,255,255,0.45);
        text-transform: uppercase;
        letter-spacing: 1.2px;
    }

    .nav-link-custom,
    .dropdown-btn {
        display: flex;
        align-items: center;
        justify-content: space-between;
        width: 100%;
        padding: 12px 18px;
        background: none;
        border: none;
        color: var(--text-muted);
        text-decoration: none;
        font-size: 14px;
        font-weight: 600;
        transition: 0.2s ease;
        cursor: pointer;
        border-left: 3px solid transparent;
    }

    .nav-link-custom:hover,
    .dropdown-btn:hover {
        background: var(--bg-hover);
        color: #fff;
    }

    .nav-link-custom.active,
    .dropdown-btn.open {
        background: var(--active-bg);
        color: #fff;
        border-left-color: var(--active-border);
    }

    .left-group {
        display: flex;
        align-items: center;
        gap: 12px;
        min-width: 0;
    }

    .nav-icon {
        width: 20px;
        text-align: center;
        font-size: 15px;
        flex-shrink: 0;
    }

    .nav-text {
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .submenu {
        background: var(--bg-submenu);
        display: none;
        margin: 2px 0 6px;
    }

    .submenu a {
        display: block;
        padding: 10px 18px 10px 50px;
        color: var(--text-muted);
        text-decoration: none;
        font-size: 13px;
        font-weight: 500;
        transition: 0.2s ease;
        border-left: 3px solid transparent;
    }

    .submenu a:hover {
        color: #fff;
        background: rgba(255,255,255,0.05);
    }

    .submenu a.active {
        color: #fff;
        background: rgba(216,167,60,0.10);
        border-left-color: var(--accent);
    }

    .dropdown-arrow {
        transition: transform 0.25s ease;
        font-size: 10px;
        color: inherit;
        flex-shrink: 0;
    }

    .dropdown-arrow.rotate {
        transform: rotate(180deg);
    }

    .sidebar-divider {
        height: 1px;
        background: var(--border-soft);
        margin: 16px 18px;
    }

    .quick-box {
        margin: 10px 16px 0;
        padding: 14px;
        border-radius: 14px;
        background: rgba(255,255,255,0.08);
        border: 1px solid rgba(255,255,255,0.10);
    }

    .quick-box-title {
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        color: rgba(255,255,255,0.55);
        margin-bottom: 10px;
        letter-spacing: 1px;
    }

    .quick-actions {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 8px;
    }

    .quick-actions a {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        text-decoration: none;
        color: #fff;
        background: rgba(255,255,255,0.08);
        border: 1px solid rgba(255,255,255,0.08);
        border-radius: 10px;
        padding: 10px;
        font-size: 12px;
        font-weight: 700;
    }

    .quick-actions a:hover {
        background: rgba(255,255,255,0.14);
    }

    .logout-link {
        color: #fecaca !important;
    }

    .logout-link:hover {
        background: var(--danger-soft) !important;
        color: #fff !important;
    }

    .sidebar-user {
        border-top: 1px solid var(--border-soft);
        padding: 14px 18px 18px;
        background: rgba(0,0,0,0.08);
    }

    .sidebar-user .name {
        font-size: 13px;
        font-weight: 700;
        color: #fff;
        margin-bottom: 2px;
    }

    .sidebar-user .role {
        font-size: 11px;
        color: var(--text-muted);
        text-transform: capitalize;
    }

    @media (max-width: 991px) {
        .sidebar {
            width: 100%;
            max-width: 310px;
        }
    }
</style>

<aside class="sidebar">
    <div class="brand-box">
        <div class="brand-logo">P</div>
        <h4>PERYOM LTD</h4>
        <small>Microfinance System</small>
        <div class="brand-badge">Executive Portal</div>
    </div>

    <div class="sidebar-scroll">
        <div class="nav-header">Overview</div>

        <a href="<?= e($dashboardHome) ?>" class="nav-link-custom <?= $dashboardOpen ? 'active' : '' ?>">
            <span class="left-group">
                <span class="nav-icon"><i class="fa fa-gauge-high"></i></span>
                <span class="nav-text">Dashboard Home</span>
            </span>
        </a>

        <?php if ($canViewReports): ?>
            <a href="/peryom/reports/collection_report.php" class="nav-link-custom <?= activeClass($currentPath, '/peryom/reports/collection_report.php') ?>">
                <span class="left-group">
                    <span class="nav-icon"><i class="fa fa-calendar-day"></i></span>
                    <span class="nav-text">Today Summary</span>
                </span>
            </a>
        <?php endif; ?>

        <?php if ($canManageLoans || $canApproveLoans): ?>
            <a href="/peryom/loans/overdue_loans.php" class="nav-link-custom <?= activeClass($currentPath, '/peryom/loans/overdue_loans.php') ?>">
                <span class="left-group">
                    <span class="nav-icon"><i class="fa fa-triangle-exclamation"></i></span>
                    <span class="nav-text">Overdue Alerts</span>
                </span>
            </a>
        <?php endif; ?>

        <div class="nav-header">Core Operations</div>

        <?php if ($canManageCustomers): ?>
            <div class="nav-item">
                <button type="button" class="dropdown-btn <?= $customersOpen ? 'open' : '' ?>" aria-expanded="<?= $customersOpen ? 'true' : 'false' ?>">
                    <span class="left-group">
                        <span class="nav-icon"><i class="fa fa-users"></i></span>
                        <span class="nav-text">Customers</span>
                    </span>
                    <span class="dropdown-arrow <?= $customersOpen ? 'rotate' : '' ?>">
                        <i class="fa fa-chevron-down"></i>
                    </span>
                </button>

                <div class="submenu" style="<?= $customersOpen ? 'display:block;' : '' ?>">
                    <a href="/peryom/customers/add_customer.php" class="<?= activeClass($currentPath, '/peryom/customers/add_customer.php') ?>">Add New Customer</a>
                    <a href="/peryom/customers/customer_list.php" class="<?= activeClass($currentPath, '/peryom/customers/customer_list.php') ?>">Customer List</a>
                    <a href="/peryom/customers/customer_statement.php" class="<?= activeClass($currentPath, '/peryom/customers/customer_statement.php') ?>">Customer Statement</a>
                    <a href="/peryom/customers/customer_groups.php" class="<?= activeClass($currentPath, '/peryom/customers/customer_groups.php') ?>">Customer Groups</a>
                    <a href="/peryom/customers/guarantors.php" class="<?= activeClass($currentPath, '/peryom/customers/guarantors.php') ?>">Guarantors</a>
                    <a href="/peryom/customers/active_customers.php" class="<?= activeClass($currentPath, '/peryom/customers/active_customers.php') ?>">Active Customers</a>
                    <a href="/peryom/customers/inactive_customers.php" class="<?= activeClass($currentPath, '/peryom/customers/inactive_customers.php') ?>">Inactive Customers</a>
                    <a href="/peryom/customers/customer_documents.php" class="<?= activeClass($currentPath, '/peryom/customers/customer_documents.php') ?>">Customer Documents</a>
                    <a href="/peryom/customers/customer_followups.php" class="<?= activeClass($currentPath, '/peryom/customers/customer_followups.php') ?>">Follow Up Notes</a>
                    <a href="/peryom/customers/blacklisted_customers.php" class="<?= activeClass($currentPath, '/peryom/customers/blacklisted_customers.php') ?>">Blacklisted Customers</a>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($canManageLoans || $canApproveLoans): ?>
            <div class="nav-item">
                <button type="button" class="dropdown-btn <?= $loansOpen ? 'open' : '' ?>" aria-expanded="<?= $loansOpen ? 'true' : 'false' ?>">
                    <span class="left-group">
                        <span class="nav-icon"><i class="fa fa-file-invoice-dollar"></i></span>
                        <span class="nav-text">Loans</span>
                    </span>
                    <span class="dropdown-arrow <?= $loansOpen ? 'rotate' : '' ?>">
                        <i class="fa fa-chevron-down"></i>
                    </span>
                </button>

                <div class="submenu" style="<?= $loansOpen ? 'display:block;' : '' ?>">
                    <?php if ($canManageLoans): ?>
                        <a href="/peryom/loans/apply_loan.php" class="<?= activeClass($currentPath, '/peryom/loans/apply_loan.php') ?>">Apply Loan</a>
                        <a href="/peryom/loans/loan_topup.php" class="<?= activeClass($currentPath, '/peryom/loans/loan_topup.php') ?>">Loan Topup</a>
                    <?php endif; ?>
                    <a href="/peryom/loans/loan_list.php" class="<?= activeClass($currentPath, '/peryom/loans/loan_list.php') ?>">Loan List</a>
                    <a href="/peryom/loans/unpaid_loans.php" class="<?= activeClass($currentPath, '/peryom/loans/unpaid_loans.php') ?>">Unpaid Loans</a>
                    <a href="/peryom/loans/overdue_loans.php" class="<?= activeClass($currentPath, '/peryom/loans/overdue_loans.php') ?>">Overdue Loans</a>
                    <?php if ($canApproveLoans): ?>
                        <a href="/peryom/loans/approve_loans.php" class="<?= activeClass($currentPath, '/peryom/loans/approve_loans.php') ?>">Approve Loans</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($canManageRepayments || $canManageLoans || isAdmin()): ?>
            <div class="nav-item">
                <button type="button" class="dropdown-btn <?= $repaymentsOpen ? 'open' : '' ?>" aria-expanded="<?= $repaymentsOpen ? 'true' : 'false' ?>">
                    <span class="left-group">
                        <span class="nav-icon"><i class="fa fa-cash-register"></i></span>
                        <span class="nav-text">Payments</span>
                    </span>
                    <span class="dropdown-arrow <?= $repaymentsOpen ? 'rotate' : '' ?>">
                        <i class="fa fa-chevron-down"></i>
                    </span>
                </button>

                <div class="submenu" style="<?= $repaymentsOpen ? 'display:block;' : '' ?>">
                    <a href="/peryom/repayments/record_payment.php" class="<?= activeClass($currentPath, '/peryom/repayments/record_payment.php') ?>">Add Repayment</a>
                    <a href="/peryom/repayments/payment_history.php" class="<?= activeClass($currentPath, '/peryom/repayments/payment_history.php') ?>">Payment History</a>
                    <a href="/peryom/repayments/due_today.php" class="<?= activeClass($currentPath, '/peryom/repayments/due_today.php') ?>">Due Today</a>
                    <a href="/peryom/repayments/overdue_collections.php" class="<?= activeClass($currentPath, '/peryom/repayments/overdue_collections.php') ?>">Overdue Collections</a>
                    <a href="/peryom/repayments/partial_payments.php" class="<?= activeClass($currentPath, '/peryom/repayments/partial_payments.php') ?>">Partial Payments</a>
                    <a href="/peryom/repayments/pending_collections.php" class="<?= activeClass($currentPath, '/peryom/repayments/pending_collections.php') ?>">Pending Collections</a>
                    <a href="/peryom/repayments/unknown_payment.php" class="<?= activeClass($currentPath, '/peryom/repayments/unknown_payment.php') ?>">Unknown Payments</a>
                    <a href="/peryom/repayments/allocate_unknown_payments.php" class="<?= activeClass($currentPath, '/peryom/repayments/allocate_unknown_payments.php') ?>">Allocate Unknown</a>
                    <a href="/peryom/repayments/opening_balance.php" class="<?= activeClass($currentPath, '/peryom/repayments/opening_balance.php') ?>">Opening Balance</a>
                    <a href="/peryom/repayments/payment_reversals.php" class="<?= activeClass($currentPath, '/peryom/repayments/payment_reversals.php') ?>">Payment Reversals</a>
                    <a href="/peryom/repayments/waivers_adjustments.php" class="<?= activeClass($currentPath, '/peryom/repayments/waivers_adjustments.php') ?>">Waivers & Adjustments</a>
                    <a href="/peryom/repayments/daily_collections.php" class="<?= activeClass($currentPath, '/peryom/repayments/daily_collections.php') ?>">Daily Collections</a>
                    <a href="/peryom/repayments/collector_summary.php" class="<?= activeClass($currentPath, '/peryom/repayments/collector_summary.php') ?>">Collector Summary</a>
                    <a href="/peryom/repayments/customer_statement.php" class="<?= activeClass($currentPath, '/peryom/repayments/customer_statement.php') ?>">Customer Statement</a>
                    <a href="/peryom/repayments/print_receipt.php" class="<?= activeClass($currentPath, '/peryom/repayments/print_receipt.php') ?>">Print Receipt</a>
                </div>
            </div>
        <?php endif; ?>

        <div class="nav-header">Finance & Admin</div>

        <?php if ($canManageExpenses): ?>
            <div class="nav-item">
                <button type="button" class="dropdown-btn <?= $expensesOpen ? 'open' : '' ?>" aria-expanded="<?= $expensesOpen ? 'true' : 'false' ?>">
                    <span class="left-group">
                        <span class="nav-icon"><i class="fa fa-wallet"></i></span>
                        <span class="nav-text">Expenses</span>
                    </span>
                    <span class="dropdown-arrow <?= $expensesOpen ? 'rotate' : '' ?>">
                        <i class="fa fa-chevron-down"></i>
                    </span>
                </button>
                <div class="submenu" style="<?= $expensesOpen ? 'display:block;' : '' ?>">
                    <a href="/peryom/expenses/add_expenses.php" class="<?= activeClass($currentPath, '/peryom/expenses/add_expenses.php') ?>">Add Expense</a>
                    <a href="/peryom/expenses/expense_history.php" class="<?= activeClass($currentPath, '/peryom/expenses/expense_history.php') ?>">Expense History</a>
                    <a href="/peryom/expenses/expense_categories.php" class="<?= activeClass($currentPath, '/peryom/expenses/expense_categories.php') ?>">Expense Categories</a>
                    <a href="/peryom/expenses/expense_budget.php" class="<?= activeClass($currentPath, '/peryom/expenses/expense_budget.php') ?>">Expense Budget</a>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($canManageCapital): ?>
            <div class="nav-item">
                <button type="button" class="dropdown-btn <?= $capitalOpen ? 'open' : '' ?>" aria-expanded="<?= $capitalOpen ? 'true' : 'false' ?>">
                    <span class="left-group">
                        <span class="nav-icon"><i class="fa fa-building-columns"></i></span>
                        <span class="nav-text">Capital</span>
                    </span>
                    <span class="dropdown-arrow <?= $capitalOpen ? 'rotate' : '' ?>">
                        <i class="fa fa-chevron-down"></i>
                    </span>
                </button>
                <div class="submenu" style="<?= $capitalOpen ? 'display:block;' : '' ?>">
                    <a href="/peryom/capital/add_capital.php" class="<?= activeClass($currentPath, '/peryom/capital/add_capital.php') ?>">Add Capital</a>
                    <a href="/peryom/capital/" class="<?= activeClass($currentPath, '/peryom/capital/', false) ?>">Capital Records</a>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($canManageAssets): ?>
            <a href="/peryom/asset/" class="nav-link-custom <?= activeClass($currentPath, '/peryom/asset/', false) ?>">
                <span class="left-group">
                    <span class="nav-icon"><i class="fa fa-boxes-stacked"></i></span>
                    <span class="nav-text">Assets</span>
                </span>
            </a>
        <?php endif; ?>

        <?php if ($canManageSettings): ?>
            <div class="nav-item">
                <button type="button" class="dropdown-btn <?= $settingsOpen ? 'open' : '' ?>" aria-expanded="<?= $settingsOpen ? 'true' : 'false' ?>">
                    <span class="left-group">
                        <span class="nav-icon"><i class="fa fa-cogs"></i></span>
                        <span class="nav-text">Settings</span>
                    </span>
                    <span class="dropdown-arrow <?= $settingsOpen ? 'rotate' : '' ?>">
                        <i class="fa fa-chevron-down"></i>
                    </span>
                </button>
                <div class="submenu" style="<?= $settingsOpen ? 'display:block;' : '' ?>">
                    <a href="/peryom/settings/settings.php" class="<?= activeClass($currentPath, '/peryom/settings/settings.php') ?>">General Settings</a>
                    <a href="/peryom/settings/company_profile.php" class="<?= activeClass($currentPath, '/peryom/settings/company_profile.php') ?>">Company Profile</a>
                    <a href="/peryom/settings/branches.php" class="<?= activeClass($currentPath, '/peryom/settings/branches.php') ?>">Branches</a>
                    <a href="/peryom/settings/loan_products.php" class="<?= activeClass($currentPath, '/peryom/settings/loan_products.php') ?>">Loan Products</a>
                    <a href="/peryom/settings/expense_categories.php" class="<?= activeClass($currentPath, '/peryom/settings/expense_categories.php') ?>">Expense Categories</a>
                    <a href="/peryom/settings/sms_templates.php" class="<?= activeClass($currentPath, '/peryom/settings/sms_templates.php') ?>">SMS Templates</a>
                    <a href="/peryom/settings/system_preferences.php" class="<?= activeClass($currentPath, '/peryom/settings/system_preferences.php') ?>">System Preferences</a>
                    <a href="/peryom/settings/backup_restore.php" class="<?= activeClass($currentPath, '/peryom/settings/backup_restore.php') ?>">Backup & Restore</a>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($canViewReports): ?>
            <div class="nav-header">Reports</div>

            <div class="nav-item">
                <button type="button" class="dropdown-btn <?= $reportsOpen ? 'open' : '' ?>" aria-expanded="<?= $reportsOpen ? 'true' : 'false' ?>">
                    <span class="left-group">
                        <span class="nav-icon"><i class="fa fa-chart-pie"></i></span>
                        <span class="nav-text">Reports</span>
                    </span>
                    <span class="dropdown-arrow <?= $reportsOpen ? 'rotate' : '' ?>">
                        <i class="fa fa-chevron-down"></i>
                    </span>
                </button>
                <div class="submenu" style="<?= $reportsOpen ? 'display:block;' : '' ?>">
                    <a href="/peryom/reports/income_statement.php" class="<?= activeClass($currentPath, '/peryom/reports/income_statement.php') ?>">Income Statement</a>
                    <a href="/peryom/reports/loan_portfolio.php" class="<?= activeClass($currentPath, '/peryom/reports/loan_portfolio.php') ?>">Loan Portfolio</a>
                    <a href="/peryom/reports/collection_report.php" class="<?= activeClass($currentPath, '/peryom/reports/collection_report.php') ?>">Collections</a>
                    <a href="/peryom/reports/balance_sheet.php" class="<?= activeClass($currentPath, '/peryom/reports/balance_sheet.php') ?>">Balance Sheet</a>
                    <a href="/peryom/reports/cash_flow.php" class="<?= activeClass($currentPath, '/peryom/reports/cash_flow.php') ?>">Cash Flow</a>
                    <a href="/peryom/reports/branch_performance.php" class="<?= activeClass($currentPath, '/peryom/reports/branch_performance.php') ?>">Branch Performance</a>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($canManageStaff): ?>
            <div class="nav-header">System Admin</div>

            <div class="nav-item">
                <button type="button" class="dropdown-btn <?= $staffOpen ? 'open' : '' ?>" aria-expanded="<?= $staffOpen ? 'true' : 'false' ?>">
                    <span class="left-group">
                        <span class="nav-icon"><i class="fa fa-users-gear"></i></span>
                        <span class="nav-text">Staff Management</span>
                    </span>
                    <span class="dropdown-arrow <?= $staffOpen ? 'rotate' : '' ?>">
                        <i class="fa fa-chevron-down"></i>
                    </span>
                </button>
                <div class="submenu" style="<?= $staffOpen ? 'display:block;' : '' ?>">
                    <a href="/peryom/staff/staff_list.php" class="<?= activeClass($currentPath, '/peryom/staff/staff_list.php') ?>">Staff List</a>
                    <a href="/peryom/staff/roles_permissions.php" class="<?= activeClass($currentPath, '/peryom/staff/roles_permissions.php') ?>">Roles & Permissions</a>
                </div>
            </div>
        <?php endif; ?>

        <div class="quick-box">
            <div class="quick-box-title">Quick Actions</div>
            <div class="quick-actions">
                <?php if ($canManageCustomers): ?>
                    <a href="/peryom/customers/add_customer.php"><i class="fa fa-user-plus"></i><span>Customer</span></a>
                <?php endif; ?>
                <?php if ($canManageLoans): ?>
                    <a href="/peryom/loans/apply_loan.php"><i class="fa fa-file-circle-plus"></i><span>Loan</span></a>
                <?php endif; ?>
                <?php if ($canManageRepayments || isAdmin()): ?>
                    <a href="/peryom/repayments/record_payment.php"><i class="fa fa-money-check-dollar"></i><span>Payment</span></a>
                <?php endif; ?>
                <?php if ($canViewReports): ?>
                    <a href="/peryom/reports/collection_report.php"><i class="fa fa-chart-line"></i><span>Report</span></a>
                <?php endif; ?>
            </div>
        </div>

        <div class="sidebar-divider"></div>

        <a href="/peryom/logout.php" class="nav-link-custom logout-link">
            <span class="left-group">
                <span class="nav-icon"><i class="fa fa-right-from-bracket"></i></span>
                <span class="nav-text">Logout</span>
            </span>
        </a>
    </div>

    <div class="sidebar-user">
        <div class="name"><?= e(current_user_name()) ?></div>
        <div class="role"><?= e(str_replace('_', ' ', current_user_role())) ?></div>
    </div>
</aside>

<script>
    document.querySelectorAll('.dropdown-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const submenu = this.nextElementSibling;
            const arrow = this.querySelector('.dropdown-arrow');
            const isOpen = submenu.style.display === 'block';

            submenu.style.display = isOpen ? 'none' : 'block';
            this.classList.toggle('open', !isOpen);
            this.setAttribute('aria-expanded', !isOpen ? 'true' : 'false');

            if (arrow) {
                arrow.classList.toggle('rotate', !isOpen);
            }
        });
    });
</script>