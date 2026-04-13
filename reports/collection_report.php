<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/permissions.php';

check_login();

$pageTitle = 'Collections Report';

$from   = trim((string)($_GET['from'] ?? date('Y-m-01')));
$to     = trim((string)($_GET['to'] ?? date('Y-m-d')));
$export = trim((string)($_GET['export'] ?? ''));

$errors = [];
$totalCollections = 0.0;
$totalTransactions = 0;
$cashCollections = 0.0;
$mobileCollections = 0.0;
$bankCollections = 0.0;
$chequeCollections = 0.0;
$transferCollections = 0.0;
$rows = [];

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
    $from = date('Y-m-01');
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
    $to = date('Y-m-d');
}

if (!has_table($conn, 'loan_repayments')) {
    $errors[] = 'loan_repayments table haipo.';
}
if (!has_table($conn, 'loans')) {
    $errors[] = 'loans table haipo.';
}
if (!has_table($conn, 'customers')) {
    $errors[] = 'customers table haipo.';
}

$repaymentCols = ['amount_paid', 'payment_date', 'payment_method', 'loan_id'];
$loanCols = ['id', 'loan_number', 'customer_id'];
$customerCols = ['id', 'first_name', 'last_name'];

if (empty($errors)) {
    foreach ($repaymentCols as $col) {
        if (!table_has_column($conn, 'loan_repayments', $col)) {
            $errors[] = "loan_repayments haina column: {$col}";
        }
    }

    foreach ($loanCols as $col) {
        if (!table_has_column($conn, 'loans', $col)) {
            $errors[] = "loans haina column: {$col}";
        }
    }

    foreach ($customerCols as $col) {
        if (!table_has_column($conn, 'customers', $col)) {
            $errors[] = "customers haina column: {$col}";
        }
    }
}

if (empty($errors)) {
    $sql = "
        SELECT 
            COUNT(*) AS total_transactions,
            COALESCE(SUM(r.amount_paid),0) AS total_collections,
            COALESCE(SUM(CASE WHEN r.payment_method='Cash' THEN r.amount_paid ELSE 0 END),0) AS cash_total,
            COALESCE(SUM(CASE WHEN r.payment_method='Mobile Money' THEN r.amount_paid ELSE 0 END),0) AS mobile_total,
            COALESCE(SUM(CASE WHEN r.payment_method='Bank' THEN r.amount_paid ELSE 0 END),0) AS bank_total,
            COALESCE(SUM(CASE WHEN r.payment_method='Cheque' THEN r.amount_paid ELSE 0 END),0) AS cheque_total,
            COALESCE(SUM(CASE WHEN r.payment_method='Transfer' THEN r.amount_paid ELSE 0 END),0) AS transfer_total
        FROM loan_repayments r
        WHERE r.payment_date BETWEEN ? AND ?
    ";

    $stmt = mysqli_prepare($conn, $sql);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'ss', $from, $to);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $sum = $result ? mysqli_fetch_assoc($result) : null;
        mysqli_stmt_close($stmt);

        $totalTransactions  = (int)($sum['total_transactions'] ?? 0);
        $totalCollections   = (float)($sum['total_collections'] ?? 0);
        $cashCollections    = (float)($sum['cash_total'] ?? 0);
        $mobileCollections  = (float)($sum['mobile_total'] ?? 0);
        $bankCollections    = (float)($sum['bank_total'] ?? 0);
        $chequeCollections  = (float)($sum['cheque_total'] ?? 0);
        $transferCollections= (float)($sum['transfer_total'] ?? 0);
    }

    $sql = "
        SELECT 
            r.id,
            r.payment_date,
            r.amount_paid,
            r.payment_method,
            COALESCE(r.reference_no, '') AS reference_no,
            COALESCE(r.notes, '') AS notes,
            COALESCE(l.loan_number, '-') AS loan_number,
            TRIM(CONCAT(COALESCE(c.first_name, ''), ' ', COALESCE(c.last_name, ''))) AS customer_name
        FROM loan_repayments r
        LEFT JOIN loans l ON l.id = r.loan_id
        LEFT JOIN customers c ON c.id = l.customer_id
        WHERE r.payment_date BETWEEN ? AND ?
        ORDER BY r.payment_date DESC, r.id DESC
    ";

    $stmt = mysqli_prepare($conn, $sql);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'ss', $from, $to);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        while ($result && $r = mysqli_fetch_assoc($result)) {
            $rows[] = $r;
        }
        mysqli_stmt_close($stmt);
    }
}

/* =========================
   EXPORT EXCEL (CSV)
========================= */
if ($export === 'excel' && empty($errors)) {
    $filename = 'collections_report_' . $from . '_to_' . $to . '.csv';

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    $out = fopen('php://output', 'w');

    fputcsv($out, ['Collections Report']);
    fputcsv($out, ['From', $from, 'To', $to]);
    fputcsv($out, []);
    fputcsv($out, ['Total Collections', $totalCollections]);
    fputcsv($out, ['Total Transactions', $totalTransactions]);
    fputcsv($out, ['Cash', $cashCollections]);
    fputcsv($out, ['Mobile Money', $mobileCollections]);
    fputcsv($out, ['Bank', $bankCollections]);
    fputcsv($out, ['Cheque', $chequeCollections]);
    fputcsv($out, ['Transfer', $transferCollections]);
    fputcsv($out, []);
    fputcsv($out, ['Date', 'Customer Name', 'Loan Number', 'Method', 'Reference', 'Amount', 'Notes']);

    foreach ($rows as $row) {
        fputcsv($out, [
            $row['payment_date'] ?? '',
            $row['customer_name'] ?? '',
            $row['loan_number'] ?? '',
            $row['payment_method'] ?? '',
            $row['reference_no'] ?? '',
            (float)($row['amount_paid'] ?? 0),
            $row['notes'] ?? '',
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
        <title>Collections Report PDF</title>
        <style>
            body{font-family:Arial,Helvetica,sans-serif;color:#111;font-size:12px;margin:24px}
            .head{margin-bottom:20px}
            .head h1{margin:0 0 6px;font-size:24px}
            .meta{color:#555;margin-bottom:16px}
            .summary{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-bottom:20px}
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
            <h1>Collections Report</h1>
            <div class="meta">
                Period: <?= e(formatDate($from)) ?> - <?= e(formatDate($to)) ?><br>
                Generated By: <?= e(current_user_name()) ?><br>
                Generated On: <?= e(date('d M, Y H:i')) ?>
            </div>
        </div>

        <div class="summary">
            <div class="box"><strong>Total Collections</strong><?= e(money($totalCollections)) ?></div>
            <div class="box"><strong>Total Transactions</strong><?= e(numv($totalTransactions)) ?></div>
            <div class="box"><strong>Cash</strong><?= e(money($cashCollections)) ?></div>
            <div class="box"><strong>Mobile Money</strong><?= e(money($mobileCollections)) ?></div>
            <div class="box"><strong>Bank</strong><?= e(money($bankCollections)) ?></div>
            <div class="box"><strong>Cheque + Transfer</strong><?= e(money($chequeCollections + $transferCollections)) ?></div>
        </div>

        <table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Customer Name</th>
                    <th>Loan No</th>
                    <th>Method</th>
                    <th>Reference</th>
                    <th class="right">Amount</th>
                    <th>Notes</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="7">No collections found.</td></tr>
                <?php else: ?>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <td><?= e(formatDate($row['payment_date'] ?? '')) ?></td>
                            <td><?= e($row['customer_name'] ?: '-') ?></td>
                            <td><?= e($row['loan_number'] ?? '-') ?></td>
                            <td><?= e($row['payment_method'] ?? '-') ?></td>
                            <td><?= e($row['reference_no'] ?? '-') ?></td>
                            <td class="right"><?= e(money((float)($row['amount_paid'] ?? 0))) ?></td>
                            <td><?= e($row['notes'] ?? '-') ?></td>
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
.report-page{padding:24px}
.report-header{display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;margin-bottom:22px}
.report-title h1{margin:0;font-size:1.8rem;font-weight:800;color:#0f172a}
.report-title p{margin:6px 0 0;color:#64748b}
.report-card{background:#fff;border:1px solid #e8eef5;border-radius:24px;box-shadow:0 10px 35px rgba(15,23,42,.06);overflow:hidden}
.report-card-header{padding:18px 22px;border-bottom:1px solid #edf2f7;background:linear-gradient(135deg,#f8fbff,#f3fff8)}
.report-card-body{padding:22px}
.stats-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:16px;margin-bottom:22px}
.stat-box{padding:18px;border-radius:20px;background:#fff;border:1px solid #e8eef5}
.stat-box .label{display:block;font-size:.8rem;color:#64748b;font-weight:700;text-transform:uppercase;margin-bottom:8px}
.stat-box .value{font-size:1.18rem;font-weight:800;color:#0f172a}
.filters{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px}
.field-label{display:block;margin-bottom:8px;font-size:.92rem;font-weight:700;color:#334155}
.form-control{min-height:48px;border-radius:14px!important;border:1px solid #dbe4ef!important;box-shadow:none!important}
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
@media(max-width:991px){.stats-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.filters{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:640px){.report-page{padding:14px}.stats-grid,.filters{grid-template-columns:1fr}}
</style>

<div class="portal-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="portal-main">
        <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

        <div class="portal-content report-page">
            <div class="report-header">
                <div class="report-title">
                    <h1>Collections Report</h1>
                    <p>Ufuatiliaji wa malipo yote yaliyopokelewa, pamoja na jina la mteja, export, na print.</p>
                </div>

                <div class="action-row">
                    <a href="<?= e(url('reports/collection_report.php?from=' . urlencode($from) . '&to=' . urlencode($to) . '&export=excel')) ?>" class="btn-modern btn-success-modern">
                        Excel
                    </a>
                    <a href="<?= e(url('reports/collection_report.php?from=' . urlencode($from) . '&to=' . urlencode($to) . '&export=pdf')) ?>" target="_blank" class="btn-modern btn-danger-modern">
                        PDF
                    </a>
                    <button type="button" onclick="window.print()" class="btn-modern btn-dark-modern">
                        Print
                    </button>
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
                <div class="report-card-header"><strong>Filter Collections</strong></div>
                <div class="report-card-body">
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
                            <div style="display:flex;align-items:end;">
                                <button class="btn-modern btn-primary-modern w-100">Generate Report</button>
                            </div>
                            <div style="display:flex;align-items:end;">
                                <a href="<?= e(url('reports/collection_report.php')) ?>" class="btn-modern btn-dark-modern w-100">Reset</a>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <div class="stats-grid">
                <div class="stat-box">
                    <span class="label">Total Collections</span>
                    <div class="value"><?= money($totalCollections) ?></div>
                </div>
                <div class="stat-box">
                    <span class="label">Transactions</span>
                    <div class="value"><?= numv($totalTransactions) ?></div>
                </div>
                <div class="stat-box">
                    <span class="label">Cash</span>
                    <div class="value"><?= money($cashCollections) ?></div>
                </div>
                <div class="stat-box">
                    <span class="label">Mobile + Bank</span>
                    <div class="value"><?= money($mobileCollections + $bankCollections) ?></div>
                </div>
            </div>

            <div class="report-card">
                <div class="report-card-header"><strong>Recent Collections</strong></div>
                <div class="report-card-body">
                    <div class="table-wrap">
                        <table class="table-modern">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Customer Name</th>
                                    <th>Loan No</th>
                                    <th>Method</th>
                                    <th>Reference</th>
                                    <th>Amount</th>
                                    <th>Notes</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($rows)): ?>
                                    <tr><td colspan="7">No collections found.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($rows as $row): ?>
                                        <tr>
                                            <td><?= e(formatDate($row['payment_date'] ?? '')) ?></td>
                                            <td>
                                                <strong><?= e($row['customer_name'] ?: '-') ?></strong>
                                            </td>
                                            <td><?= e($row['loan_number'] ?? '-') ?></td>
                                            <td><?= e($row['payment_method'] ?? '-') ?></td>
                                            <td><?= e($row['reference_no'] ?: '-') ?></td>
                                            <td><?= money((float)($row['amount_paid'] ?? 0)) ?></td>
                                            <td>
                                                <div><?= e($row['notes'] ?: '-') ?></div>
                                            </td>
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

<style>
@media print {
    .sidebar,
    .portal-topbar,
    .report-card form,
    .action-row,
    .btn,
    button,
    .nav-header,
    .dropdown-btn,
    .submenu {
        display: none !important;
    }

    .portal-main,
    .portal-content,
    .report-page {
        margin: 0 !important;
        padding: 0 !important;
        width: 100% !important;
    }

    .report-card {
        box-shadow: none !important;
        border: 1px solid #ddd !important;
    }

    body {
        background: #fff !important;
    }
}
</style>