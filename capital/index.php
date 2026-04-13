<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/permissions.php';

check_login();

if (!isAdmin()) {
    set_flash('danger', 'Huna ruhusa ya kuona capital records.');
    redirect(url('dashboard.php'));
}

$pageTitle = 'Capital Records';

$from   = trim((string)($_GET['from'] ?? date('Y-m-01')));
$to     = trim((string)($_GET['to'] ?? date('Y-m-d')));
$q      = trim((string)($_GET['q'] ?? ''));
$branch = trim((string)($_GET['branch_id'] ?? ''));
$export = trim((string)($_GET['export'] ?? ''));

$errors = [];
$rows = [];
$branches = [];
$totalCapital = 0.0;
$totalRecords = 0;

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
    $from = date('Y-m-01');
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
    $to = date('Y-m-d');
}

if (!has_table($conn, 'capital')) {
    $errors[] = 'Capital table haipo kwenye database.';
}

if (has_table($conn, 'branches') && table_has_column($conn, 'branches', 'id') && table_has_column($conn, 'branches', 'branch_name')) {
    $res = mysqli_query($conn, "SELECT id, branch_name FROM branches ORDER BY branch_name ASC");
    while ($res && $row = mysqli_fetch_assoc($res)) {
        $branches[] = $row;
    }
}

$hasBranchId    = has_table($conn, 'capital') && table_has_column($conn, 'capital', 'branch_id');
$hasSourceName  = has_table($conn, 'capital') && table_has_column($conn, 'capital', 'source_name');
$hasAmount      = has_table($conn, 'capital') && table_has_column($conn, 'capital', 'amount');
$hasCapitalDate = has_table($conn, 'capital') && table_has_column($conn, 'capital', 'capital_date');
$hasNotes       = has_table($conn, 'capital') && table_has_column($conn, 'capital', 'notes');
$hasStatus      = has_table($conn, 'capital') && table_has_column($conn, 'capital', 'status');

if (empty($errors)) {
    if (!$hasSourceName || !$hasAmount || !$hasCapitalDate) {
        $errors[] = 'Capital table haina columns muhimu: source_name, amount, capital_date.';
    }
}

if (empty($errors)) {
    $where = ["c.capital_date BETWEEN ? AND ?"];
    $types = 'ss';
    $params = [$from, $to];

    if ($q !== '') {
        $where[] = "(c.source_name LIKE ? OR c.notes LIKE ?)";
        $types .= 'ss';
        $like = '%' . $q . '%';
        $params[] = $like;
        $params[] = $like;
    }

    $hasBranchJoin = $hasBranchId && has_table($conn, 'branches') && table_has_column($conn, 'branches', 'id') && table_has_column($conn, 'branches', 'branch_name');

    if ($branch !== '' && $hasBranchId) {
        $where[] = "c.branch_id = ?";
        $types .= 'i';
        $params[] = (int)$branch;
    }

    $branchSelect = $hasBranchJoin ? "COALESCE(b.branch_name, '-') AS branch_name" : "'' AS branch_name";
    $branchJoin = $hasBranchJoin ? "LEFT JOIN branches b ON b.id = c.branch_id" : "";
    $notesSelect = $hasNotes ? "COALESCE(c.notes, '') AS notes" : "'' AS notes";
    $statusSelect = $hasStatus ? "COALESCE(c.status, '') AS status" : "'' AS status";

    $sql = "
        SELECT 
            c.id,
            c.source_name,
            c.amount,
            c.capital_date,
            {$notesSelect},
            {$statusSelect},
            {$branchSelect}
        FROM capital c
        {$branchJoin}
        WHERE " . implode(' AND ', $where) . "
        ORDER BY c.capital_date DESC, c.id DESC
    ";

    $stmt = mysqli_prepare($conn, $sql);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);

        while ($result && $row = mysqli_fetch_assoc($result)) {
            $rows[] = $row;
            $totalCapital += (float)($row['amount'] ?? 0);
        }

        $totalRecords = count($rows);
        mysqli_stmt_close($stmt);
    } else {
        $errors[] = 'Imeshindikana ku-load capital records.';
    }
}

/* =========================
   EXPORT EXCEL
========================= */
if ($export === 'excel' && empty($errors)) {
    $filename = 'capital_records_' . $from . '_to_' . $to . '.csv';

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    $out = fopen('php://output', 'w');

    fputcsv($out, ['Capital Records']);
    fputcsv($out, ['From', $from, 'To', $to]);
    fputcsv($out, ['Total Records', $totalRecords]);
    fputcsv($out, ['Total Capital', $totalCapital]);
    fputcsv($out, []);
    fputcsv($out, ['Date', 'Source Name', 'Branch', 'Status', 'Amount', 'Notes']);

    foreach ($rows as $row) {
        fputcsv($out, [
            $row['capital_date'] ?? '',
            $row['source_name'] ?? '',
            $row['branch_name'] ?? '',
            $row['status'] ?? '',
            (float)($row['amount'] ?? 0),
            $row['notes'] ?? '',
        ]);
    }

    fclose($out);
    exit;
}

/* =========================
   EXPORT PDF-FRIENDLY
========================= */
if ($export === 'pdf' && empty($errors)) {
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title>Capital Records PDF</title>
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
            @media print {.no-print{display:none}body{margin:0;padding:10px}}
        </style>
    </head>
    <body>
        <div class="no-print" style="margin-bottom:16px;">
            <button onclick="window.print()">Print / Save as PDF</button>
        </div>

        <div class="head">
            <h1>Capital Records</h1>
            <div class="meta">
                Period: <?= e(formatDate($from)) ?> - <?= e(formatDate($to)) ?><br>
                Generated By: <?= e(current_user_name()) ?><br>
                Generated On: <?= e(date('d M, Y H:i')) ?>
            </div>
        </div>

        <div class="summary">
            <div class="box"><strong>Total Records</strong><?= e(numv($totalRecords)) ?></div>
            <div class="box"><strong>Total Capital</strong><?= e(money($totalCapital)) ?></div>
        </div>

        <table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Source Name</th>
                    <th>Branch</th>
                    <th>Status</th>
                    <th class="right">Amount</th>
                    <th>Notes</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="6">No capital records found.</td></tr>
                <?php else: ?>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <td><?= e(formatDate($row['capital_date'] ?? '')) ?></td>
                            <td><?= e($row['source_name'] ?? '-') ?></td>
                            <td><?= e($row['branch_name'] ?: '-') ?></td>
                            <td><?= e($row['status'] ?: '-') ?></td>
                            <td class="right"><?= e(money((float)($row['amount'] ?? 0))) ?></td>
                            <td><?= e($row['notes'] ?: '-') ?></td>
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
.capital-page{padding:24px}
.capital-header{display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap;margin-bottom:22px}
.capital-title h1{margin:0;font-size:1.9rem;font-weight:800;color:#0f172a}
.capital-title p{margin:6px 0 0;color:#64748b}
.capital-card{background:#fff;border:1px solid #e8eef5;border-radius:24px;box-shadow:0 10px 35px rgba(15,23,42,.06);overflow:hidden}
.capital-card-header{padding:18px 22px;border-bottom:1px solid #edf2f7;background:linear-gradient(135deg,#ecfeff,#f8fafc)}
.capital-card-body{padding:22px}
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
.action-row{display:flex;gap:10px;flex-wrap:wrap}
.small-muted{font-size:.8rem;color:#64748b}
@media(max-width:991px){.filters{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:640px){.capital-page{padding:14px}.filters,.stats-grid{grid-template-columns:1fr}.capital-card-header,.capital-card-body{padding:16px}}
@media print {
    .sidebar,.portal-topbar,form,.action-row,button,.btn-modern{display:none !important}
    .portal-main,.portal-content,.capital-page{margin:0 !important;padding:0 !important;width:100% !important}
    .capital-card{box-shadow:none !important;border:1px solid #ddd !important}
    body{background:#fff !important}
}
</style>

<div class="portal-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="portal-main">
        <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

        <div class="portal-content capital-page">
            <div class="capital-header">
                <div class="capital-title">
                    <h1>Capital Records</h1>
                    <p>Angalia mtaji wote uliowekwa, fanya filter, print, PDF, na Excel export.</p>
                </div>

                <div class="action-row">
                    <a href="<?= e(url('capital/add_capital.php')) ?>" class="btn-modern btn-primary-modern">Add Capital</a>
                    <a href="<?= e(url('capital/index.php?from=' . urlencode($from) . '&to=' . urlencode($to) . '&q=' . urlencode($q) . '&branch_id=' . urlencode($branch) . '&export=excel')) ?>" class="btn-modern btn-success-modern">Excel</a>
                    <a href="<?= e(url('capital/index.php?from=' . urlencode($from) . '&to=' . urlencode($to) . '&q=' . urlencode($q) . '&branch_id=' . urlencode($branch) . '&export=pdf')) ?>" target="_blank" class="btn-modern btn-danger-modern">PDF</a>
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

            <div class="capital-card" style="margin-bottom:22px;">
                <div class="capital-card-header"><strong>Filter Capital</strong></div>
                <div class="capital-card-body">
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
                                <input type="text" name="q" class="form-control" value="<?= e($q) ?>" placeholder="Source or notes...">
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
                            <div style="display:flex;align-items:end;">
                                <button class="btn-modern btn-primary-modern w-100">Filter</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <div class="stats-grid">
                <div class="stat-box">
                    <span class="label">Total Records</span>
                    <div class="value"><?= numv($totalRecords) ?></div>
                </div>
                <div class="stat-box">
                    <span class="label">Total Capital</span>
                    <div class="value"><?= money($totalCapital) ?></div>
                </div>
            </div>

            <div class="capital-card">
                <div class="capital-card-header"><strong>Capital Records List</strong></div>
                <div class="capital-card-body">
                    <div class="table-wrap">
                        <table class="table-modern">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Source Name</th>
                                    <th>Branch</th>
                                    <th>Status</th>
                                    <th>Amount</th>
                                    <th>Notes</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($rows)): ?>
                                    <tr><td colspan="6">No capital records found.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($rows as $row): ?>
                                        <tr>
                                            <td><?= e(formatDate($row['capital_date'] ?? '')) ?></td>
                                            <td><strong><?= e($row['source_name'] ?? '-') ?></strong></td>
                                            <td><?= e($row['branch_name'] ?: '-') ?></td>
                                            <td><?= e($row['status'] ?: '-') ?></td>
                                            <td><?= money((float)($row['amount'] ?? 0)) ?></td>
                                            <td class="small-muted"><?= e($row['notes'] ?: '-') ?></td>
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