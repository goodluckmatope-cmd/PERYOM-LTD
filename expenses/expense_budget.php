<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/audit_log.php';

check_login();

if (
    !hasPermission($conn, 'manage_expenses') &&
    !hasPermission($conn, 'manage_finance') &&
    !isAdmin() &&
    !isAccountant()
) {
    set_flash('danger', 'Huna ruhusa ya kusimamia expense budget.');
    redirect(url('dashboard.php'));
}

$pageTitle = 'Expense Budget';

$errors = [];
$rows = [];
$branches = [];
$categories = [];
$editingId = (int)($_GET['edit'] ?? 0);

$form = [
    'budget_name'   => '',
    'branch_id'     => '',
    'category_id'   => '',
    'category_name' => '',
    'budget_amount' => '',
    'period_type'   => 'monthly',
    'start_date'    => date('Y-m-01'),
    'end_date'      => date('Y-m-t'),
    'status'        => 'active',
    'notes'         => '',
];

if (!has_table($conn, 'expense_budgets')) {
    $errors[] = 'expense_budgets table haipo kwenye database.';
}

if (has_table($conn, 'branches') && table_has_column($conn, 'branches', 'id') && table_has_column($conn, 'branches', 'branch_name')) {
    $res = mysqli_query($conn, "SELECT id, branch_name FROM branches ORDER BY branch_name ASC");
    while ($res && $row = mysqli_fetch_assoc($res)) {
        $branches[] = $row;
    }
}

if (has_table($conn, 'expense_categories') && table_has_column($conn, 'expense_categories', 'id') && table_has_column($conn, 'expense_categories', 'category_name')) {
    $res = mysqli_query($conn, "SELECT id, category_name FROM expense_categories WHERE is_active = 1 ORDER BY category_name ASC");
    while ($res && $row = mysqli_fetch_assoc($res)) {
        $categories[] = $row;
    }
}

if (empty($errors) && $editingId > 0) {
    $stmt = mysqli_prepare($conn, "
        SELECT *
        FROM expense_budgets
        WHERE id = ?
        LIMIT 1
    ");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $editingId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $editRow = $result ? mysqli_fetch_assoc($result) : null;
        mysqli_stmt_close($stmt);

        if ($editRow) {
            $form['budget_name']   = (string)($editRow['budget_name'] ?? '');
            $form['branch_id']     = (string)($editRow['branch_id'] ?? '');
            $form['category_id']   = (string)($editRow['category_id'] ?? '');
            $form['category_name'] = (string)($editRow['category_name'] ?? '');
            $form['budget_amount'] = (string)($editRow['budget_amount'] ?? '');
            $form['period_type']   = (string)($editRow['period_type'] ?? 'monthly');
            $form['start_date']    = (string)($editRow['start_date'] ?? date('Y-m-01'));
            $form['end_date']      = (string)($editRow['end_date'] ?? date('Y-m-t'));
            $form['status']        = (string)($editRow['status'] ?? 'active');
            $form['notes']         = (string)($editRow['notes'] ?? '');
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($errors)) {
    $saveId = (int)($_POST['id'] ?? 0);

    $form['budget_name']   = trim((string)($_POST['budget_name'] ?? ''));
    $form['branch_id']     = trim((string)($_POST['branch_id'] ?? ''));
    $form['category_id']   = trim((string)($_POST['category_id'] ?? ''));
    $form['category_name'] = trim((string)($_POST['category_name'] ?? ''));
    $form['budget_amount'] = trim((string)($_POST['budget_amount'] ?? ''));
    $form['period_type']   = trim((string)($_POST['period_type'] ?? 'monthly'));
    $form['start_date']    = trim((string)($_POST['start_date'] ?? date('Y-m-01')));
    $form['end_date']      = trim((string)($_POST['end_date'] ?? date('Y-m-t')));
    $form['status']        = trim((string)($_POST['status'] ?? 'active'));
    $form['notes']         = trim((string)($_POST['notes'] ?? ''));

    $budgetName   = $form['budget_name'];
    $branchId     = $form['branch_id'] === '' ? null : (int)$form['branch_id'];
    $categoryId   = $form['category_id'] === '' ? null : (int)$form['category_id'];
    $categoryName = $form['category_name'];
    $budgetAmount = (float)$form['budget_amount'];
    $periodType   = in_array($form['period_type'], ['monthly', 'custom'], true) ? $form['period_type'] : 'monthly';
    $startDate    = $form['start_date'];
    $endDate      = $form['end_date'];
    $status       = in_array($form['status'], ['active', 'inactive'], true) ? $form['status'] : 'active';
    $notes        = $form['notes'];

    if ($budgetName === '') {
        $errors[] = 'Budget name inahitajika.';
    }

    if ($budgetAmount <= 0) {
        $errors[] = 'Budget amount lazima iwe kubwa kuliko zero.';
    }

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
        $errors[] = 'Start date sio sahihi.';
    }

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
        $errors[] = 'End date sio sahihi.';
    }

    if ($startDate > $endDate) {
        $errors[] = 'Start date haiwezi kuwa kubwa kuliko end date.';
    }

    if ($categoryName === '' && $categoryId !== null) {
        foreach ($categories as $cat) {
            if ((int)$cat['id'] === $categoryId) {
                $categoryName = (string)$cat['category_name'];
                break;
            }
        }
    }

    if (empty($errors)) {
        if ($saveId > 0) {
            $sql = "
                UPDATE expense_budgets
                SET budget_name = ?, branch_id = ?, category_id = ?, category_name = ?, budget_amount = ?,
                    period_type = ?, start_date = ?, end_date = ?, status = ?, notes = ?, updated_at = NOW()
                WHERE id = ?
                LIMIT 1
            ";
            $stmt = mysqli_prepare($conn, $sql);
            if ($stmt) {
                $branchValue = $branchId ?? 0;
                $categoryValue = $categoryId ?? 0;

                mysqli_stmt_bind_param(
                    $stmt,
                    'siisdsssssi',
                    $budgetName,
                    $branchValue,
                    $categoryValue,
                    $categoryName,
                    $budgetAmount,
                    $periodType,
                    $startDate,
                    $endDate,
                    $status,
                    $notes,
                    $saveId
                );

                if (mysqli_stmt_execute($stmt)) {
                    if (function_exists('audit_log')) {
                        @audit_log(
                            $conn,
                            current_user_id(),
                            'Updated expense budget',
                            'Budget ID: ' . $saveId . ' | Name: ' . $budgetName
                        );
                    }
                    set_flash('success', 'Expense budget updated successfully.');
                    mysqli_stmt_close($stmt);
                    redirect(url('expenses/expense_budget.php'));
                } else {
                    $errors[] = 'Imeshindikana ku-update budget.';
                    mysqli_stmt_close($stmt);
                }
            }
        } else {
            $sql = "
                INSERT INTO expense_budgets (
                    budget_name, branch_id, category_id, category_name, budget_amount,
                    period_type, start_date, end_date, status, notes, created_by, created_at, updated_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
            ";
            $stmt = mysqli_prepare($conn, $sql);
            if ($stmt) {
                $branchValue = $branchId ?? 0;
                $categoryValue = $categoryId ?? 0;
                $createdBy = current_user_id();

                mysqli_stmt_bind_param(
                    $stmt,
                    'siisdsssssi',
                    $budgetName,
                    $branchValue,
                    $categoryValue,
                    $categoryName,
                    $budgetAmount,
                    $periodType,
                    $startDate,
                    $endDate,
                    $status,
                    $notes,
                    $createdBy
                );

                if (mysqli_stmt_execute($stmt)) {
                    $newId = (int)mysqli_insert_id($conn);
                    if (function_exists('audit_log')) {
                        @audit_log(
                            $conn,
                            current_user_id(),
                            'Added expense budget',
                            'Budget ID: ' . $newId . ' | Name: ' . $budgetName
                        );
                    }
                    set_flash('success', 'Expense budget added successfully.');
                    mysqli_stmt_close($stmt);
                    redirect(url('expenses/expense_budget.php'));
                } else {
                    $errors[] = 'Imeshindikana ku-save budget.';
                    mysqli_stmt_close($stmt);
                }
            }
        }
    }
}

/* =========================
   LIST + USED AMOUNT
========================= */
if (empty($errors)) {
    $hasBranchJoin = has_table($conn, 'branches') && table_has_column($conn, 'branches', 'id') && table_has_column($conn, 'branches', 'branch_name');

    $sql = "
        SELECT 
            b.*,
            " . ($hasBranchJoin ? "COALESCE(br.branch_name, '-') AS branch_name" : "'' AS branch_name") . "
        FROM expense_budgets b
        " . ($hasBranchJoin ? "LEFT JOIN branches br ON br.id = b.branch_id" : "") . "
        ORDER BY b.start_date DESC, b.id DESC
    ";

    $res = mysqli_query($conn, $sql);
    while ($res && $row = mysqli_fetch_assoc($res)) {
        $usedAmount = 0.0;

        if (has_table($conn, 'expenses') && table_has_column($conn, 'expenses', 'amount') && table_has_column($conn, 'expenses', 'expense_date')) {
            $where = ["expense_date BETWEEN ? AND ?"];
            $types = 'ss';
            $params = [
                (string)$row['start_date'],
                (string)$row['end_date']
            ];

            if (!empty($row['branch_id']) && table_has_column($conn, 'expenses', 'branch_id')) {
                $where[] = "branch_id = ?";
                $types .= 'i';
                $params[] = (int)$row['branch_id'];
            }

            if (!empty($row['category_id']) && table_has_column($conn, 'expenses', 'category_id')) {
                $where[] = "category_id = ?";
                $types .= 'i';
                $params[] = (int)$row['category_id'];
            } elseif (!empty($row['category_name']) && table_has_column($conn, 'expenses', 'category')) {
                $where[] = "category = ?";
                $types .= 's';
                $params[] = (string)$row['category_name'];
            }

            $sumSql = "SELECT COALESCE(SUM(amount),0) AS used_amount FROM expenses WHERE " . implode(' AND ', $where);
            $sumStmt = mysqli_prepare($conn, $sumSql);
            if ($sumStmt) {
                mysqli_stmt_bind_param($sumStmt, $types, ...$params);
                mysqli_stmt_execute($sumStmt);
                $sumResult = mysqli_stmt_get_result($sumStmt);
                $sumRow = $sumResult ? mysqli_fetch_assoc($sumResult) : null;
                $usedAmount = (float)($sumRow['used_amount'] ?? 0);
                mysqli_stmt_close($sumStmt);
            }
        }

        $row['used_amount'] = $usedAmount;
        $row['remaining_amount'] = (float)$row['budget_amount'] - $usedAmount;
        $row['budget_reached'] = $usedAmount >= (float)$row['budget_amount'];
        $rows[] = $row;
    }
}

require_once __DIR__ . '/../includes/header.php';
?>
<style>
.budget-page{padding:24px}
.budget-header{display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap;margin-bottom:22px}
.budget-title h1{margin:0;font-size:1.8rem;font-weight:800;color:#0f172a}
.budget-title p{margin:6px 0 0;color:#64748b}
.budget-grid{display:grid;grid-template-columns:minmax(320px,.95fr) minmax(0,1.45fr);gap:22px}
.budget-card{background:#fff;border:1px solid #e8eef5;border-radius:24px;box-shadow:0 10px 35px rgba(15,23,42,.06);overflow:hidden}
.budget-card-header{padding:18px 22px;border-bottom:1px solid #edf2f7;background:linear-gradient(135deg,#fff8f1,#f8fbff)}
.budget-card-body{padding:22px}
.field-label{display:block;margin-bottom:8px;font-size:.92rem;font-weight:700;color:#334155}
.form-control,.form-select{min-height:50px;border-radius:16px!important;border:1px solid #dbe4ef!important;box-shadow:none!important}
textarea.form-control{min-height:110px;resize:vertical}
.action-row{display:flex;gap:10px;flex-wrap:wrap;margin-top:20px}
.btn-modern{display:inline-flex;align-items:center;justify-content:center;border:none;border-radius:14px;padding:12px 18px;font-weight:800;color:#fff;text-decoration:none}
.btn-primary-modern{background:linear-gradient(135deg,#0b3a6f,#0f766e)}
.btn-dark-modern{background:linear-gradient(135deg,#1f2937,#111827)}
.btn-warning-modern{background:linear-gradient(135deg,#b45309,#f59e0b)}
.table-wrap{overflow:auto}
.table-modern{width:100%;border-collapse:collapse}
.table-modern th,.table-modern td{padding:13px 12px;border-bottom:1px solid #edf2f7;vertical-align:top;white-space:nowrap}
.table-modern th{font-size:.82rem;text-transform:uppercase;color:#64748b;background:#f8fafc}
.badge-soft{display:inline-flex;align-items:center;padding:6px 10px;border-radius:999px;font-size:.78rem;font-weight:800}
.badge-soft.ok{background:#dcfce7;color:#166534}
.badge-soft.stop{background:#fee2e2;color:#991b1b}
.badge-soft.mid{background:#fef3c7;color:#92400e}
.small-muted{font-size:.8rem;color:#64748b}
@media(max-width:991px){.budget-grid{grid-template-columns:1fr}}
@media(max-width:640px){.budget-page{padding:14px}.budget-card-header,.budget-card-body{padding:16px}}
</style>

<div class="portal-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="portal-main">
        <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

        <div class="portal-content budget-page">
            <div class="budget-header">
                <div class="budget-title">
                    <h1>Expense Budget</h1>
                    <p>Weka kikomo cha matumizi kwa branch au category ili expenses zisizidi kiwango kilichowekwa.</p>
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

            <div class="budget-grid">
                <div class="budget-card">
                    <div class="budget-card-header">
                        <strong><?= $editingId > 0 ? 'Edit Expense Budget' : 'Add Expense Budget' ?></strong>
                    </div>
                    <div class="budget-card-body">
                        <form method="POST" autocomplete="off">
                            <?php if ($editingId > 0): ?>
                                <input type="hidden" name="id" value="<?= $editingId ?>">
                            <?php endif; ?>

                            <div class="mb-3">
                                <label class="field-label">Budget Name</label>
                                <input type="text" name="budget_name" class="form-control" value="<?= e($form['budget_name']) ?>" placeholder="e.g Monthly Office Budget" required>
                            </div>

                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="field-label">Branch</label>
                                    <select name="branch_id" class="form-select">
                                        <option value="">All / Not specific</option>
                                        <?php foreach ($branches as $branch): ?>
                                            <option value="<?= (int)$branch['id'] ?>" <?= (string)$form['branch_id'] === (string)$branch['id'] ? 'selected' : '' ?>>
                                                <?= e($branch['branch_name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="col-md-6">
                                    <label class="field-label">Category</label>
                                    <select name="category_id" class="form-select">
                                        <option value="">All / Not specific</option>
                                        <?php foreach ($categories as $cat): ?>
                                            <option value="<?= (int)$cat['id'] ?>" <?= (string)$form['category_id'] === (string)$cat['id'] ? 'selected' : '' ?>>
                                                <?= e($cat['category_name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <div class="mb-3 mt-3">
                                <label class="field-label">Category Name Fallback</label>
                                <input type="text" name="category_name" class="form-control" value="<?= e($form['category_name']) ?>" placeholder="e.g Rent, Transport">
                            </div>

                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="field-label">Budget Amount</label>
                                    <input type="number" step="0.01" min="0.01" name="budget_amount" class="form-control" value="<?= e($form['budget_amount']) ?>" required>
                                </div>

                                <div class="col-md-4">
                                    <label class="field-label">Period Type</label>
                                    <select name="period_type" class="form-select">
                                        <option value="monthly" <?= $form['period_type'] === 'monthly' ? 'selected' : '' ?>>Monthly</option>
                                        <option value="custom" <?= $form['period_type'] === 'custom' ? 'selected' : '' ?>>Custom</option>
                                    </select>
                                </div>

                                <div class="col-md-4">
                                    <label class="field-label">Status</label>
                                    <select name="status" class="form-select">
                                        <option value="active" <?= $form['status'] === 'active' ? 'selected' : '' ?>>Active</option>
                                        <option value="inactive" <?= $form['status'] === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                                    </select>
                                </div>
                            </div>

                            <div class="row g-3 mt-1">
                                <div class="col-md-6">
                                    <label class="field-label">Start Date</label>
                                    <input type="date" name="start_date" class="form-control" value="<?= e($form['start_date']) ?>" required>
                                </div>

                                <div class="col-md-6">
                                    <label class="field-label">End Date</label>
                                    <input type="date" name="end_date" class="form-control" value="<?= e($form['end_date']) ?>" required>
                                </div>
                            </div>

                            <div class="mb-3 mt-3">
                                <label class="field-label">Notes</label>
                                <textarea name="notes" class="form-control" placeholder="Optional notes..."><?= e($form['notes']) ?></textarea>
                            </div>

                            <div class="action-row">
                                <button type="submit" class="btn-modern btn-primary-modern">
                                    <?= $editingId > 0 ? 'Update Budget' : 'Save Budget' ?>
                                </button>

                                <?php if ($editingId > 0): ?>
                                    <a href="<?= e(url('expenses/expense_budget.php')) ?>" class="btn-modern btn-dark-modern">Cancel Edit</a>
                                <?php endif; ?>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="budget-card">
                    <div class="budget-card-header">
                        <strong>Budget List</strong>
                    </div>
                    <div class="budget-card-body">
                        <div class="table-wrap">
                            <table class="table-modern">
                                <thead>
                                    <tr>
                                        <th>Budget</th>
                                        <th>Branch</th>
                                        <th>Category</th>
                                        <th>Period</th>
                                        <th>Budget</th>
                                        <th>Used</th>
                                        <th>Remaining</th>
                                        <th>Status</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($rows)): ?>
                                        <tr><td colspan="9">No expense budgets found.</td></tr>
                                    <?php else: ?>
                                        <?php foreach ($rows as $row): ?>
                                            <?php
                                            $remaining = (float)$row['remaining_amount'];
                                            $used = (float)$row['used_amount'];
                                            $limit = (float)$row['budget_amount'];

                                            $badgeClass = 'ok';
                                            $label = 'Safe';

                                            if ($used >= $limit) {
                                                $badgeClass = 'stop';
                                                $label = 'Limit Reached';
                                            } elseif ($used >= ($limit * 0.8)) {
                                                $badgeClass = 'mid';
                                                $label = 'Near Limit';
                                            }
                                            ?>
                                            <tr>
                                                <td>
                                                    <strong><?= e($row['budget_name'] ?? '-') ?></strong>
                                                    <div class="small-muted"><?= e($row['status'] ?? '-') ?></div>
                                                </td>
                                                <td><?= e($row['branch_name'] ?: '-') ?></td>
                                                <td><?= e($row['category_name'] ?: '-') ?></td>
                                                <td><?= e(formatDate($row['start_date'] ?? '')) ?> - <?= e(formatDate($row['end_date'] ?? '')) ?></td>
                                                <td><?= money((float)$row['budget_amount']) ?></td>
                                                <td><?= money($used) ?></td>
                                                <td><?= money($remaining) ?></td>
                                                <td><span class="badge-soft <?= $badgeClass ?>"><?= e($label) ?></span></td>
                                                <td>
                                                    <a href="<?= e(url('expenses/expense_budget.php?edit=' . (int)$row['id'])) ?>" class="btn-modern btn-warning-modern">Edit</a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="small-muted" style="margin-top:14px;">
                            Budget ikifika kiwango, expense mpya inaweza kukataliwa kwenye Add Expense page.
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <?php require_once __DIR__ . '/../includes/footer.php'; ?>
    </div>
</div>