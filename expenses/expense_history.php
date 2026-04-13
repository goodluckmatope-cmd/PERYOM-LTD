<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/permissions.php';

check_login();

if (
    !hasPermission($conn, 'manage_expenses') &&
    !hasPermission($conn, 'view_expenses') &&
    !hasPermission($conn, 'manage_finance') &&
    !isAdmin() &&
    !isAccountant()
) {
    set_flash('danger', 'Huna ruhusa ya kuona expense history.');
    redirect(url('dashboard.php'));
}

$pageTitle = 'Expense History';

$from   = trim((string)($_GET['from'] ?? date('Y-m-01')));
$to     = trim((string)($_GET['to'] ?? date('Y-m-d')));
$q      = trim((string)($_GET['q'] ?? ''));
$branch = trim((string)($_GET['branch_id'] ?? ''));
$export = trim((string)($_GET['export'] ?? ''));

$errors = [];
$rows = [];
$branches = [];
$totalExpenses = 0.0;

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
    $from = date('Y-m-01');
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
    $to = date('Y-m-d');
}

if (!has_table($conn, 'expenses')) {
    $errors[] = 'Expenses table haipo kwenye database.';
}

if (has_table($conn, 'branches') && table_has_column($conn, 'branches', 'id') && table_has_column($conn, 'branches', 'branch_name')) {
    $res = mysqli_query($conn, "SELECT id, branch_name FROM branches ORDER BY branch_name ASC");
    while ($res && $row = mysqli_fetch_assoc($res)) {
        $branches[] = $row;
    }
}

$hasBranchId      = has_table($conn, 'expenses') && table_has_column($conn, 'expenses', 'branch_id');
$hasTitle         = has_table($conn, 'expenses') && table_has_column($conn, 'expenses', 'title');
$hasCategory      = has_table($conn, 'expenses') && table_has_column($conn, 'expenses', 'category');
$hasAmount        = has_table($conn, 'expenses') && table_has_column($conn, 'expenses', 'amount');
$hasExpenseDate   = has_table($conn, 'expenses') && table_has_column($conn, 'expenses', 'expense_date');
$hasPaymentMethod = has_table($conn, 'expenses') && table_has_column($conn, 'expenses', 'payment_method');
$hasReferenceNo   = has_table($conn, 'expenses') && table_has_column($conn, 'expenses', 'reference_no');
$hasDescription   = has_table($conn, 'expenses') && table_has_column($conn, 'expenses', 'description');

if (empty($errors)) {
    if (!$hasTitle || !$hasAmount || !$hasExpenseDate) {
        $errors[] = 'Expenses table haina columns muhimu: title, amount, expense_date.';
    }
}

if (empty($errors)) {
    $where = ["e.expense_date BETWEEN ? AND ?"];
    $types = 'ss';
    $params = [$from, $to];

    $searchParts = ["e.title LIKE ?"];
    if ($hasCategory) {
        $searchParts[] = "e.category LIKE ?";
    }
    if ($hasReferenceNo) {
        $searchParts[] = "e.reference_no LIKE ?";
    }

    if ($q !== '') {
        $like = '%' . $q . '%';
        $where[] = '(' . implode(' OR ', $searchParts) . ')';

        $types .= 's';
        $params[] = $like;

        if ($hasCategory) {
            $types .= 's';
            $params[] = $like;
        }

        if ($hasReferenceNo) {
            $types .= 's';
            $params[] = $like;
        }
    }

    $hasBranchJoin = $hasBranchId && has_table($conn, 'branches') && table_has_column($conn, 'branches', 'id') && table_has_column($conn, 'branches', 'branch_name');

    if ($branch !== '' && $hasBranchId) {
        $where[] = "e.branch_id = ?";
        $types .= 'i';
        $params[] = (int)$branch;
    }

    $branchSelect = $hasBranchJoin ? "COALESCE(b.branch_name, '-') AS branch_name" : "'' AS branch_name";
    $branchJoin   = $hasBranchJoin ? "LEFT JOIN branches b ON b.id = e.branch_id" : "";

    $categorySelect      = $hasCategory ? "COALESCE(e.category, '') AS category" : "'' AS category";
    $paymentMethodSelect = $hasPaymentMethod ? "COALESCE(e.payment_method, '') AS payment_method" : "'' AS payment_method";
    $referenceSelect     = $hasReferenceNo ? "COALESCE(e.reference_no, '') AS reference_no" : "'' AS reference_no";
    $descriptionSelect   = $hasDescription ? "COALESCE(e.description, '') AS description" : "'' AS description";

    $sql = "
        SELECT 
            e.id,
            e.title,
            {$categorySelect},
            e.amount,
            e.expense_date,
            {$paymentMethodSelect},
            {$referenceSelect},
            {$descriptionSelect},
            {$branchSelect}
        FROM expenses e
        {$branchJoin}
        WHERE " . implode(' AND ', $where) . "
        ORDER BY e.expense_date DESC, e.id DESC
    ";

    $stmt = mysqli_prepare($conn, $sql);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);

        while ($result && $row = mysqli_fetch_assoc($result)) {
            $rows[] = $row;
            $totalExpenses += (float)($row['amount'] ?? 0);
        }

        mysqli_stmt_close($stmt);
    } else {
        $errors[] = 'Imeshindikana ku-load expense history.';
    }
}

/* =========================
   EXPORT EXCEL (CSV)
========================= */
if ($export === 'excel' && empty($errors)) {
    $filename = 'expense_history_' . $from . '_to_' . $to . '.csv';

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    $out = fopen('php://output', 'w');

    fputcsv($out, ['Expense History']);
    fputcsv($out, ['From', $from, 'To', $to]);
    fputcsv($out, ['Total Records', count($rows)]);
    fputcsv($out, ['Total Expenses', $totalExpenses]);
    fputcsv($out, []);

    fputcsv($out, ['Date', 'Title', 'Category', 'Branch', 'Method', 'Reference', 'Amount', 'Description']);

    foreach ($rows as $row) {
        fputcsv($out, [
            $row['expense_date'] ?? '',
            $row['title'] ?? '',
            $row['category'] ?? '',
            $row['branch_name'] ?? '',
            $row['payment_method'] ?? '',
            $row['reference_no'] ?? '',
            (float)($row['amount'] ?? 0),
            $row['description'] ?? '',
        ]);
    }

    fclose($out);
    exit;
}

/* =========================
   EXPORT PDF FRIENDLY PAGE
========================= */
if ($export === 'pdf' && empty($errors)) {
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title>Expense History PDF</title>
        <style>
            body{font-family:Arial,Helvetica,sans-serif;color:#111;font-size:12px;margin:24px}
            .head{margin-bottom:20px}
            .head h1{margin:0 0 6px;font-size:24px}
            .meta{color:#555;margin-bottom:16px}
            .summary{display:grid;grid-template-columns:repeat(2,1fr);gap:12px;margin-bottom:20px}
            .box{border:1px solid #ddd;padding:12px;border-radius:10px}
            .box strong{display:block;font-size:11px;color:#666;margin-bottom:6px;text-transform:uppercase}
            table{width:100%;border-collapse:collapse}
            th,td{border:1px solid #ddd;padding:8px;text-align:left;font-size:11px}
            th{background:#f3f4f6}
            .right{text-align:right}
            @media print {
                .no-print{display:none}
                body{margin:0;padding:10px}
            }
        </style>
    </head>
    <body>
        <div class="no-print" style="margin-bottom:16px;">
            <button onclick="window.print()">Print / Save as PDF</button>
        </div>

        <div class="head">
            <h1>Expense History</h1>
            <div class="meta">
                Period: <?= e(formatDate($from)) ?> - <?= e(formatDate($to)) ?><br>
                Generated By: <?= e(current_user_name()) ?><br>
                Generated On: <?= e(date('d M, Y H:i')) ?>
            </div>
        </div>

        <div class="summary">
            <div class="box"><strong>Total Records</strong><?= e(numv(count($rows))) ?></div>
            <div class="box"><strong>Total Expenses</strong><?= e(money($totalExpenses)) ?></div>
        </div>

        <table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Title</th>
                    <th>Category</th>
                    <th>Branch</th>
                    <th>Method</th>
                    <th>Reference</th>
                    <th class="right">Amount</th>
                    <th>Description</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="8">No expense records found.</td></tr>
                <?php else: ?>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <td><?= e(formatDate($row['expense_date'] ?? '')) ?></td>
                            <td><?= e($row['title'] ?? '-') ?></td>
                            <td><?= e($row['category'] ?: '-') ?></td>
                            <td><?= e($row['branch_name'] ?: '-') ?></td>
                            <td><?= e($row['payment_method'] ?: '-') ?></td>
                            <td><?= e($row['reference_no'] ?: '-') ?></td>
                            <td class="right"><?= e(money((float)($row['amount'] ?? 0))) ?></td>
                            <td><?= e($row['description'] ?: '-') ?></td>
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
.expense-page{padding:24px}
.expense-header{display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap;margin-bottom:22px}
.expense-title h1{margin:0;font-size:1.8rem;font-weight:800;color:#0f172a}
.expense-title p{margin:6px 0 0;color:#64748b}
.expense-card{background:#fff;border:1px solid #e8eef5;border-radius:24px;box-shadow:0 10px 35px rgba(15,23,42,.06);overflow:hidden}
.expense-card-header{padding:18px 22px;border-bottom:1px solid #edf2f7;background:linear-gradient(135deg,#fff8f1,#f8fbff)}
.expense-card-body{padding:22px}
.filters{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:14px}
.field-label{display:block;margin-bottom:8px;font-size:.92rem;font-weight:700;color:#334155}
.form-control,.form-select{min-height:48px;border-radius:14px!important;border:1px solid #dbe4ef!important;box-shadow:none!important}
.stats-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;margin:22px 0}
.stat-box{padding:18px;border-radius:20px;background:#fff;border:1px solid #e8eef5}
.stat-box .label{display:block;font-size:.8rem;color:#64748b;font-weight:700;text-transform:uppercase;margin-bottom:8px}
.stat-box .value{font-size:1.2rem;font-weight:800;color:#0f172a}
.btn-modern{display:inline-flex;align-items:center;justify-content:center;border:none;border-radius:14px;padding:12px 18px;font-weight:800;color:#fff;text-decoration:none}
.btn-primary-modern{background:linear-gradient(135deg,#0b3a6f,#0f766e)}
.btn-success-modern{background:linear-gradient(135deg,#166534,#15803d)}
.btn-danger-modern{background:linear-gradient(135deg,#991b1b,#dc2626)}
.btn-dark-modern{background:linear-gradient(135deg,#1f2937,#111827)}
.table-wrap{overflow:auto}
.table-modern{width:100%;border-collapse:collapse}
.table-modern th,.table-modern td{padding:13px 12px;border-bottom:1px solid #edf2f7;white-space:nowrap;vertical-align:top}
.table-modern th{font-size:.82rem;text-transform:uppercase;color:#64748b;background:#f8fafc}
.small-muted{font-size:.8rem;color:#64748b}
.action-row{display:flex;gap:10px;flex-wrap:wrap}
@media(max-width:991px){.filters{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:640px){.expense-page{padding:14px}.filters,.stats-grid{grid-template-columns:1fr}.expense-card-header,.expense-card-body{padding:16px}}
@media print {
    .sidebar,
    .portal-topbar,
    form,
    .action-row,
    button,
    .btn-modern {
        display:none !important;
    }
    .portal-main,.portal-content,.expense-page {
        margin:0 !important;
        padding:0 !important;
        width:100% !important;
    }
    .expense-card {
        box-shadow:none !important;
        border:1px solid #ddd !important;
    }
    body { background:#fff !important; }
}
</style>

<div class="portal-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="portal-main">
        <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

        <div class="portal-content expense-page">
            <div class="expense-header">
                <div class="expense-title">
                    <h1>Expense History</h1>
                    <p>Angalia matumizi yote yaliyowahi kurekodiwa, fanya filter, print, PDF, na Excel export.</p>
                </div>

                <div class="action-row">
                    <a href="<?= e(url('expenses/add_expenses.php')) ?>" class="btn-modern btn-primary-modern">Add Expense</a>
                    <a href="<?= e(url('expenses/expense_history.php?from=' . urlencode($from) . '&to=' . urlencode($to) . '&q=' . urlencode($q) . '&branch_id=' . urlencode($branch) . '&export=excel')) ?>" class="btn-modern btn-success-modern">Excel</a>
                    <a href="<?= e(url('expenses/expense_history.php?from=' . urlencode($from) . '&to=' . urlencode($to) . '&q=' . urlencode($q) . '&branch_id=' . urlencode($branch) . '&export=pdf')) ?>" target="_blank" class="btn-modern btn-danger-modern">PDF</a>
                    <button type="button" onclick="window.print()" class="btn-modern btn-dark-modern">Print</button>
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

            <div class="expense-card" style="margin-bottom:22px;">
                <div class="expense-card-header"><strong>Filter Expenses</strong></div>
                <div class="expense-card-body">
                    <form method="GET">
                        <div class="filters">
                            <div>
                                <label class="field-label">From</label>
                                <input type="date" name="from" class="form-control" value="<?= e($from) ?>">
                            </div>
                            <div>
                                <label class="field-label">To</label>
                                <input type="date" name="to" class="form-control" value="<?= e($to) ?>">
                            </div>
                            <div>
                                <label class="field-label">Search</label>
                                <input type="text" name="q" class="form-control" value="<?= e($q) ?>" placeholder="Title, category, ref...">
                            </div>
                            <div>
                                <label class="field-label">Branch</label>
                                <select name="branch_id" class="form-select">
                                    <option value="">All branches</option>
                                    <?php foreach ($branches as $b): ?>
                                        <option value="<?= (int)$b['id'] ?>" <?= (string)$branch === (string)$b['id'] ? 'selected' : '' ?>>
                                            <?= e($b['branch_name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div style="display:flex;align-items:end;gap:10px;">
                                <button class="btn-modern btn-primary-modern w-100">Filter</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <div class="stats-grid">
                <div class="stat-box">
                    <span class="label">Total Records</span>
                    <div class="value"><?= numv(count($rows)) ?></div>
                </div>
                <div class="stat-box">
                    <span class="label">Total Expenses</span>
                    <div class="value"><?= money($totalExpenses) ?></div>
                </div>
            </div>

            <div class="expense-card">
                <div class="expense-card-header"><strong>Expense Records</strong></div>
                <div class="expense-card-body">
                    <div class="table-wrap">
                        <table class="table-modern">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Title</th>
                                    <th>Category</th>
                                    <th>Branch</th>
                                    <th>Method</th>
                                    <th>Reference</th>
                                    <th>Amount</th>
                                    <th>Description</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($rows)): ?>
                                    <tr><td colspan="8">No expense records found.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($rows as $row): ?>
                                        <tr>
                                            <td><?= e(formatDate($row['expense_date'] ?? '')) ?></td>
                                            <td><strong><?= e($row['title'] ?? '-') ?></strong></td>
                                            <td><?= e($row['category'] ?: '-') ?></td>
                                            <td><?= e($row['branch_name'] ?: '-') ?></td>
                                            <td><?= e($row['payment_method'] ?: '-') ?></td>
                                            <td><?= e($row['reference_no'] ?: '-') ?></td>
                                            <td><?= money((float)($row['amount'] ?? 0)) ?></td>
                                            <td class="small-muted"><?= e($row['description'] ?: '-') ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="small-muted" style="margin-top:14px;">
                        Generated by <?= e(current_user_name()) ?> | <?= e(date('d M, Y H:i')) ?>
                    </div>
                </div>
            </div>
        </div>

        <?php require_once __DIR__ . '/../includes/footer.php'; ?>
    </div>
</div>