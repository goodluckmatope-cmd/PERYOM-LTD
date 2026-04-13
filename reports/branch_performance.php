<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/permissions.php';

check_login();

$pageTitle = 'Branch Performance';

$errors = [];
$rows = [];

$hasBranches = has_table($conn, 'branches');
$hasLoans    = has_table($conn, 'loans');

if (!$hasBranches) {
    $errors[] = 'branches table haipo.';
}
if (!$hasLoans) {
    $errors[] = 'loans table haipo.';
}

if (empty($errors)) {
    $needLoanCols = ['branch_id', 'principal_amount', 'total_paid', 'balance'];
    foreach ($needLoanCols as $col) {
        if (!table_has_column($conn, 'loans', $col)) {
            $errors[] = "loans table haina column: {$col}";
        }
    }

    $branchNameCol = table_has_column($conn, 'branches', 'branch_name') ? 'branch_name' : (table_has_column($conn, 'branches', 'name') ? 'name' : null);
    if (!$branchNameCol) {
        $errors[] = 'branches table haina branch_name au name.';
    }
}

if (empty($errors)) {
    $sql = "
        SELECT 
            b.id,
            b.{$branchNameCol} AS branch_name,
            COUNT(l.id) AS total_loans,
            COALESCE(SUM(l.principal_amount),0) AS total_principal,
            COALESCE(SUM(l.total_paid),0) AS total_paid,
            COALESCE(SUM(l.balance),0) AS total_balance
        FROM branches b
        LEFT JOIN loans l ON l.branch_id = b.id
        GROUP BY b.id, b.{$branchNameCol}
        ORDER BY b.{$branchNameCol} ASC
    ";
    $res = mysqli_query($conn, $sql);
    while ($res && $row = mysqli_fetch_assoc($res)) {
        $rows[] = $row;
    }
}

require_once __DIR__ . '/../includes/header.php';
?>
<style>
.report-page{padding:24px}.report-header{margin-bottom:22px}.report-title h1{margin:0;font-size:1.8rem;font-weight:800;color:#0f172a}.report-title p{margin:6px 0 0;color:#64748b}.report-card{background:#fff;border:1px solid #e8eef5;border-radius:24px;box-shadow:0 10px 35px rgba(15,23,42,.06);overflow:hidden}.report-card-header{padding:18px 22px;border-bottom:1px solid #edf2f7;background:linear-gradient(135deg,#f8fbff,#f3fff8)}.report-card-body{padding:22px}.table-wrap{overflow:auto}.table-modern{width:100%;border-collapse:collapse}.table-modern th,.table-modern td{padding:13px 12px;border-bottom:1px solid #edf2f7;white-space:nowrap}.table-modern th{font-size:.82rem;text-transform:uppercase;color:#64748b;background:#f8fafc}@media(max-width:640px){.report-page{padding:14px}}
</style>

<div class="portal-layout">
<?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
<div class="portal-main">
<?php require_once __DIR__ . '/../includes/topbar.php'; ?>

<div class="portal-content report-page">
    <div class="report-header">
        <div class="report-title">
            <h1>Branch Performance</h1>
            <p>Performance ya kila branch kwa mikopo, collections, na outstanding balances.</p>
        </div>
    </div>

    <?= display_flash(); ?>
    <?php if (!empty($errors)): ?><div class="alert alert-danger"><?php foreach ($errors as $error): ?><div><?= e($error) ?></div><?php endforeach; ?></div><?php endif; ?>

    <div class="report-card">
        <div class="report-card-header"><strong>Branch Summary</strong></div>
        <div class="report-card-body">
            <div class="table-wrap">
                <table class="table-modern">
                    <thead>
                        <tr>
                            <th>Branch</th>
                            <th>Total Loans</th>
                            <th>Total Principal</th>
                            <th>Total Paid</th>
                            <th>Outstanding Balance</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($rows)): ?>
                            <tr><td colspan="5">No branch performance records found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($rows as $row): ?>
                                <tr>
                                    <td><?= e($row['branch_name'] ?? '-') ?></td>
                                    <td><?= numv((float)($row['total_loans'] ?? 0)) ?></td>
                                    <td><?= money((float)($row['total_principal'] ?? 0)) ?></td>
                                    <td><?= money((float)($row['total_paid'] ?? 0)) ?></td>
                                    <td><?= money((float)($row['total_balance'] ?? 0)) ?></td>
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