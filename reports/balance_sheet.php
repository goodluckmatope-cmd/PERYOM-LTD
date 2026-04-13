<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/permissions.php';

check_login();

$pageTitle = 'Balance Sheet';

$errors = [];

$totalCash = 0.0;
$totalLoanBook = 0.0;
$totalAssets = 0.0;
$totalCapital = 0.0;
$totalLiabilities = 0.0;
$equity = 0.0;

if (!has_table($conn, 'loans')) {
    $errors[] = 'loans table haipo.';
}
if (!has_table($conn, 'capital')) {
    $errors[] = 'capital table haipo.';
}

if (empty($errors)) {
    if (table_has_column($conn, 'loans', 'balance')) {
        $res = mysqli_query($conn, "SELECT COALESCE(SUM(balance),0) AS total_balance FROM loans WHERE loan_status IN ('active','approved','overdue')");
        $row = $res ? mysqli_fetch_assoc($res) : [];
        $totalLoanBook = (float)($row['total_balance'] ?? 0);
    }

    if (has_table($conn, 'loan_repayments') && table_has_column($conn, 'loan_repayments', 'amount_paid')) {
        $res = mysqli_query($conn, "SELECT COALESCE(SUM(amount_paid),0) AS total_cash FROM loan_repayments");
        $row = $res ? mysqli_fetch_assoc($res) : [];
        $totalCash = (float)($row['total_cash'] ?? 0);
    }

    if (table_has_column($conn, 'capital', 'amount')) {
        $res = mysqli_query($conn, "SELECT COALESCE(SUM(amount),0) AS total_capital FROM capital");
        $row = $res ? mysqli_fetch_assoc($res) : [];
        $totalCapital = (float)($row['total_capital'] ?? 0);
    }

    $totalAssets = $totalCash + $totalLoanBook;
    $totalLiabilities = 0;
    $equity = $totalAssets - $totalLiabilities;
}

require_once __DIR__ . '/../includes/header.php';
?>
<style>
.report-page{padding:24px}.report-header{margin-bottom:22px}.report-title h1{margin:0;font-size:1.8rem;font-weight:800;color:#0f172a}.report-title p{margin:6px 0 0;color:#64748b}.stats-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px;margin-bottom:22px}.stat-box{padding:18px;border-radius:20px;background:#fff;border:1px solid #e8eef5;box-shadow:0 10px 35px rgba(15,23,42,.06)}.stat-box .label{display:block;font-size:.8rem;color:#64748b;font-weight:700;text-transform:uppercase;margin-bottom:8px}.stat-box .value{font-size:1.2rem;font-weight:800;color:#0f172a}.report-card{background:#fff;border:1px solid #e8eef5;border-radius:24px;box-shadow:0 10px 35px rgba(15,23,42,.06);overflow:hidden}.report-card-header{padding:18px 22px;border-bottom:1px solid #edf2f7;background:linear-gradient(135deg,#f8fbff,#f3fff8)}.report-card-body{padding:22px}.table-modern{width:100%;border-collapse:collapse}.table-modern th,.table-modern td{padding:13px 12px;border-bottom:1px solid #edf2f7}.table-modern th{font-size:.82rem;text-transform:uppercase;color:#64748b;background:#f8fafc}@media(max-width:991px){.stats-grid{grid-template-columns:1fr}}@media(max-width:640px){.report-page{padding:14px}}
</style>

<div class="portal-layout">
<?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
<div class="portal-main">
<?php require_once __DIR__ . '/../includes/topbar.php'; ?>

<div class="portal-content report-page">
    <div class="report-header">
        <div class="report-title">
            <h1>Balance Sheet</h1>
            <p>Muonekano wa assets, capital, na equity ya taasisi kwa sasa.</p>
        </div>
    </div>

    <?= display_flash(); ?>
    <?php if (!empty($errors)): ?><div class="alert alert-danger"><?php foreach ($errors as $error): ?><div><?= e($error) ?></div><?php endforeach; ?></div><?php endif; ?>

    <div class="stats-grid">
        <div class="stat-box"><span class="label">Total Assets</span><div class="value"><?= money($totalAssets) ?></div></div>
        <div class="stat-box"><span class="label">Total Capital</span><div class="value"><?= money($totalCapital) ?></div></div>
        <div class="stat-box"><span class="label">Equity</span><div class="value"><?= money($equity) ?></div></div>
    </div>

    <div class="report-card">
        <div class="report-card-header"><strong>Balance Sheet Summary</strong></div>
        <div class="report-card-body">
            <table class="table-modern">
                <thead>
                    <tr>
                        <th>Section</th>
                        <th>Item</th>
                        <th>Amount</th>
                    </tr>
                </thead>
                <tbody>
                    <tr><td>Assets</td><td>Cash / Collections Held</td><td><?= money($totalCash) ?></td></tr>
                    <tr><td>Assets</td><td>Outstanding Loan Book</td><td><?= money($totalLoanBook) ?></td></tr>
                    <tr><td><strong>Total Assets</strong></td><td></td><td><strong><?= money($totalAssets) ?></strong></td></tr>
                    <tr><td>Liabilities</td><td>Current Liabilities</td><td><?= money($totalLiabilities) ?></td></tr>
                    <tr><td>Equity</td><td>Capital / Owner Funds</td><td><?= money($totalCapital) ?></td></tr>
                    <tr><td><strong>Net Equity</strong></td><td></td><td><strong><?= money($equity) ?></strong></td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
</div>
</div>