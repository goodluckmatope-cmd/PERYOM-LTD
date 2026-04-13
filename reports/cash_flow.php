<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/permissions.php';

check_login();

$pageTitle = 'Cash Flow';

$from = trim((string)($_GET['from'] ?? date('Y-m-01')));
$to   = trim((string)($_GET['to'] ?? date('Y-m-d')));

$errors = [];
$cashIn = 0.0;
$cashOut = 0.0;
$netCashFlow = 0.0;

if (has_table($conn, 'loan_repayments') && table_has_column($conn, 'loan_repayments', 'amount_paid') && table_has_column($conn, 'loan_repayments', 'payment_date')) {
    $stmt = mysqli_prepare($conn, "SELECT COALESCE(SUM(amount_paid),0) AS total_in FROM loan_repayments WHERE payment_date BETWEEN ? AND ?");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'ss', $from, $to);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $row = $result ? mysqli_fetch_assoc($result) : [];
        $cashIn = (float)($row['total_in'] ?? 0);
        mysqli_stmt_close($stmt);
    }
} else {
    $errors[] = 'loan_repayments table/columns hazipo vizuri.';
}

if (has_table($conn, 'expenses') && table_has_column($conn, 'expenses', 'amount') && table_has_column($conn, 'expenses', 'expense_date')) {
    $stmt = mysqli_prepare($conn, "SELECT COALESCE(SUM(amount),0) AS total_out FROM expenses WHERE expense_date BETWEEN ? AND ?");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'ss', $from, $to);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $row = $result ? mysqli_fetch_assoc($result) : [];
        $cashOut = (float)($row['total_out'] ?? 0);
        mysqli_stmt_close($stmt);
    }
} else {
    $errors[] = 'expenses table/columns hazipo vizuri.';
}

$netCashFlow = $cashIn - $cashOut;

require_once __DIR__ . '/../includes/header.php';
?>
<style>
.report-page{padding:24px}.report-header{margin-bottom:22px}.report-title h1{margin:0;font-size:1.8rem;font-weight:800;color:#0f172a}.report-title p{margin:6px 0 0;color:#64748b}.filters{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin-bottom:22px}.field-label{display:block;margin-bottom:8px;font-size:.92rem;font-weight:700;color:#334155}.form-control{min-height:48px;border-radius:14px!important;border:1px solid #dbe4ef!important;box-shadow:none!important}.btn-primary-modern{border:none;border-radius:14px;padding:12px 20px;font-weight:800;color:#fff;background:linear-gradient(135deg,#0b3a6f,#0f766e)}.stats-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px;margin-bottom:22px}.stat-box{padding:18px;border-radius:20px;background:#fff;border:1px solid #e8eef5;box-shadow:0 10px 35px rgba(15,23,42,.06)}.stat-box .label{display:block;font-size:.8rem;color:#64748b;font-weight:700;text-transform:uppercase;margin-bottom:8px}.stat-box .value{font-size:1.2rem;font-weight:800;color:#0f172a}.report-card{background:#fff;border:1px solid #e8eef5;border-radius:24px;box-shadow:0 10px 35px rgba(15,23,42,.06);overflow:hidden}.report-card-header{padding:18px 22px;border-bottom:1px solid #edf2f7;background:linear-gradient(135deg,#f8fbff,#f3fff8)}.report-card-body{padding:22px}@media(max-width:991px){.stats-grid,.filters{grid-template-columns:1fr}}@media(max-width:640px){.report-page{padding:14px}}
</style>

<div class="portal-layout">
<?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
<div class="portal-main">
<?php require_once __DIR__ . '/../includes/topbar.php'; ?>

<div class="portal-content report-page">
    <div class="report-header">
        <div class="report-title">
            <h1>Cash Flow</h1>
            <p>Muhtasari wa cash in, cash out, na net cash flow.</p>
        </div>
    </div>

    <?= display_flash(); ?>
    <?php if (!empty($errors)): ?><div class="alert alert-danger"><?php foreach ($errors as $error): ?><div><?= e($error) ?></div><?php endforeach; ?></div><?php endif; ?>

    <form method="GET" class="filters">
        <div>
            <label class="field-label">From</label>
            <input type="date" name="from" class="form-control" value="<?= e($from) ?>">
        </div>
        <div>
            <label class="field-label">To</label>
            <input type="date" name="to" class="form-control" value="<?= e($to) ?>">
        </div>
        <div style="display:flex;align-items:end;">
            <button class="btn btn-primary-modern w-100">Generate Report</button>
        </div>
    </form>

    <div class="stats-grid">
        <div class="stat-box"><span class="label">Cash In</span><div class="value"><?= money($cashIn) ?></div></div>
        <div class="stat-box"><span class="label">Cash Out</span><div class="value"><?= money($cashOut) ?></div></div>
        <div class="stat-box"><span class="label">Net Cash Flow</span><div class="value"><?= money($netCashFlow) ?></div></div>
    </div>

    <div class="report-card">
        <div class="report-card-header"><strong>Cash Flow Summary</strong></div>
        <div class="report-card-body">
            <p><strong>Period:</strong> <?= e(formatDate($from)) ?> - <?= e(formatDate($to)) ?></p>
            <p><strong>Total Cash In:</strong> <?= money($cashIn) ?></p>
            <p><strong>Total Cash Out:</strong> <?= money($cashOut) ?></p>
            <p><strong>Net Cash Flow:</strong> <?= money($netCashFlow) ?></p>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
</div>
</div>