<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/permissions.php';

check_login();

$pageTitle = 'Loan Portfolio';

$errors = [];
$totalLoans = 0;
$totalPrincipal = 0.0;
$totalPayable = 0.0;
$totalPaid = 0.0;
$totalBalance = 0.0;
$activeLoans = 0;
$overdueLoans = 0;
$closedLoans = 0;
$loanRows = [];

if (!has_table($conn, 'loans')) {
    $errors[] = 'Table ya loans haipo.';
}

if (empty($errors)) {
    $needed = ['loan_number', 'loan_status', 'principal_amount', 'total_payable', 'total_paid', 'balance'];
    foreach ($needed as $col) {
        if (!table_has_column($conn, 'loans', $col)) {
            $errors[] = "Loans table haina column: {$col}";
        }
    }
}

if (empty($errors)) {
    $sql = "
        SELECT 
            COUNT(*) AS total_loans,
            COALESCE(SUM(principal_amount),0) AS total_principal,
            COALESCE(SUM(total_payable),0) AS total_payable,
            COALESCE(SUM(total_paid),0) AS total_paid,
            COALESCE(SUM(balance),0) AS total_balance,
            SUM(CASE WHEN loan_status IN ('active','approved') THEN 1 ELSE 0 END) AS active_loans,
            SUM(CASE WHEN loan_status = 'overdue' THEN 1 ELSE 0 END) AS overdue_loans,
            SUM(CASE WHEN loan_status IN ('closed','paid') THEN 1 ELSE 0 END) AS closed_loans
        FROM loans
    ";
    $res = mysqli_query($conn, $sql);
    $sum = $res ? mysqli_fetch_assoc($res) : [];

    $totalLoans     = (int)($sum['total_loans'] ?? 0);
    $totalPrincipal = (float)($sum['total_principal'] ?? 0);
    $totalPayable   = (float)($sum['total_payable'] ?? 0);
    $totalPaid      = (float)($sum['total_paid'] ?? 0);
    $totalBalance   = (float)($sum['total_balance'] ?? 0);
    $activeLoans    = (int)($sum['active_loans'] ?? 0);
    $overdueLoans   = (int)($sum['overdue_loans'] ?? 0);
    $closedLoans    = (int)($sum['closed_loans'] ?? 0);

    $hasCustomerId = table_has_column($conn, 'loans', 'customer_id') && has_table($conn, 'customers');

    $sql = "
        SELECT l.loan_number, l.loan_status, l.principal_amount, l.total_payable, l.total_paid, l.balance,
               " . ($hasCustomerId ? "CONCAT(COALESCE(c.first_name,''), ' ', COALESCE(c.last_name,''))" : "''") . " AS customer_name
        FROM loans l
        " . ($hasCustomerId ? "LEFT JOIN customers c ON c.id = l.customer_id" : "") . "
        ORDER BY l.id DESC
        LIMIT 25
    ";
    $res = mysqli_query($conn, $sql);
    while ($res && $row = mysqli_fetch_assoc($res)) {
        $loanRows[] = $row;
    }
}

require_once __DIR__ . '/../includes/header.php';
?>
<style>
.report-page{padding:24px}.report-header{display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;margin-bottom:22px}.report-title h1{margin:0;font-size:1.8rem;font-weight:800;color:#0f172a}.report-title p{margin:6px 0 0;color:#64748b}.stats-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:16px;margin-bottom:22px}.stat-box{padding:18px;border-radius:20px;background:#fff;border:1px solid #e8eef5;box-shadow:0 10px 35px rgba(15,23,42,.06)}.stat-box .label{display:block;font-size:.8rem;color:#64748b;font-weight:700;text-transform:uppercase;margin-bottom:8px}.stat-box .value{font-size:1.2rem;font-weight:800;color:#0f172a}.report-card{background:#fff;border:1px solid #e8eef5;border-radius:24px;box-shadow:0 10px 35px rgba(15,23,42,.06);overflow:hidden}.report-card-header{padding:18px 22px;border-bottom:1px solid #edf2f7;background:linear-gradient(135deg,#f8fbff,#f3fff8)}.report-card-body{padding:22px}.table-wrap{overflow:auto}.table-modern{width:100%;border-collapse:collapse}.table-modern th,.table-modern td{padding:13px 12px;border-bottom:1px solid #edf2f7;white-space:nowrap}.table-modern th{font-size:.82rem;text-transform:uppercase;color:#64748b;background:#f8fafc}.badge-soft{padding:6px 10px;border-radius:999px;font-size:.78rem;font-weight:800}.b-active{background:#dbeafe;color:#1d4ed8}.b-overdue{background:#fee2e2;color:#991b1b}.b-paid{background:#dcfce7;color:#166534}.b-other{background:#f1f5f9;color:#475569}@media(max-width:991px){.stats-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:640px){.report-page{padding:14px}.stats-grid{grid-template-columns:1fr}}
</style>

<div class="portal-layout">
<?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
<div class="portal-main">
<?php require_once __DIR__ . '/../includes/topbar.php'; ?>

<div class="portal-content report-page">
    <div class="report-header">
        <div class="report-title">
            <h1>Loan Portfolio</h1>
            <p>Muonekano wa jumla wa mikopo yote, balances, collections, na hali ya portfolio.</p>
        </div>
    </div>

    <?= display_flash(); ?>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger"><?php foreach ($errors as $error): ?><div><?= e($error) ?></div><?php endforeach; ?></div>
    <?php endif; ?>

    <div class="stats-grid">
        <div class="stat-box"><span class="label">Total Loans</span><div class="value"><?= numv($totalLoans) ?></div></div>
        <div class="stat-box"><span class="label">Total Principal</span><div class="value"><?= money($totalPrincipal) ?></div></div>
        <div class="stat-box"><span class="label">Total Paid</span><div class="value"><?= money($totalPaid) ?></div></div>
        <div class="stat-box"><span class="label">Total Outstanding</span><div class="value"><?= money($totalBalance) ?></div></div>
        <div class="stat-box"><span class="label">Total Payable</span><div class="value"><?= money($totalPayable) ?></div></div>
        <div class="stat-box"><span class="label">Active Loans</span><div class="value"><?= numv($activeLoans) ?></div></div>
        <div class="stat-box"><span class="label">Overdue Loans</span><div class="value"><?= numv($overdueLoans) ?></div></div>
        <div class="stat-box"><span class="label">Closed / Paid</span><div class="value"><?= numv($closedLoans) ?></div></div>
    </div>

    <div class="report-card">
        <div class="report-card-header"><strong>Recent Loan Portfolio Records</strong></div>
        <div class="report-card-body">
            <div class="table-wrap">
                <table class="table-modern">
                    <thead>
                        <tr>
                            <th>Loan No</th>
                            <th>Customer</th>
                            <th>Status</th>
                            <th>Principal</th>
                            <th>Total Payable</th>
                            <th>Total Paid</th>
                            <th>Balance</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($loanRows)): ?>
                            <tr><td colspan="7">No loan records found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($loanRows as $row): ?>
                                <?php
                                $status = strtolower((string)($row['loan_status'] ?? ''));
                                $badgeClass = 'b-other';
                                if (in_array($status, ['active','approved'], true)) $badgeClass = 'b-active';
                                elseif ($status === 'overdue') $badgeClass = 'b-overdue';
                                elseif (in_array($status, ['paid','closed'], true)) $badgeClass = 'b-paid';
                                ?>
                                <tr>
                                    <td><?= e($row['loan_number'] ?? '-') ?></td>
                                    <td><?= e(trim((string)($row['customer_name'] ?? '-'))) ?></td>
                                    <td><span class="badge-soft <?= $badgeClass ?>"><?= e(ucfirst($status ?: 'unknown')) ?></span></td>
                                    <td><?= money((float)($row['principal_amount'] ?? 0)) ?></td>
                                    <td><?= money((float)($row['total_payable'] ?? 0)) ?></td>
                                    <td><?= money((float)($row['total_paid'] ?? 0)) ?></td>
                                    <td><?= money((float)($row['balance'] ?? 0)) ?></td>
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