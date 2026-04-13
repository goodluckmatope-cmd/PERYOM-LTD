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
    set_flash('danger', 'Huna ruhusa ya kufungua expense categories.');
    redirect(url('dashboard.php'));
}

$pageTitle = 'Expense Categories';

$errors = [];
$rows = [];
$editingId = (int)($_GET['edit'] ?? 0);

$form = [
    'category_name' => '',
    'description'   => '',
    'is_active'     => '1',
];

if (!has_table($conn, 'expense_categories')) {
    $errors[] = 'expense_categories table haipo kwenye database.';
}

$hasCategoryName = has_table($conn, 'expense_categories') && table_has_column($conn, 'expense_categories', 'category_name');
$hasDescription  = has_table($conn, 'expense_categories') && table_has_column($conn, 'expense_categories', 'description');
$hasIsActive     = has_table($conn, 'expense_categories') && table_has_column($conn, 'expense_categories', 'is_active');
$hasCreatedAt    = has_table($conn, 'expense_categories') && table_has_column($conn, 'expense_categories', 'created_at');
$hasUpdatedAt    = has_table($conn, 'expense_categories') && table_has_column($conn, 'expense_categories', 'updated_at');

if (empty($errors)) {
    if (!$hasCategoryName) {
        $errors[] = 'expense_categories haina column ya category_name.';
    }
}

/* =========================
   TOGGLE ACTIVE / INACTIVE
========================= */
if (isset($_GET['toggle']) && empty($errors) && $hasIsActive) {
    $toggleId = (int)$_GET['toggle'];

    if ($toggleId > 0) {
        $stmt = mysqli_prepare($conn, "SELECT id, category_name, is_active FROM expense_categories WHERE id = ? LIMIT 1");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'i', $toggleId);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            $row = $result ? mysqli_fetch_assoc($result) : null;
            mysqli_stmt_close($stmt);

            if ($row) {
                $newStatus = ((int)$row['is_active'] === 1) ? 0 : 1;

                $sql = "UPDATE expense_categories SET is_active = ?" . ($hasUpdatedAt ? ", updated_at = NOW()" : "") . " WHERE id = ? LIMIT 1";
                $stmt2 = mysqli_prepare($conn, $sql);
                if ($stmt2) {
                    mysqli_stmt_bind_param($stmt2, 'ii', $newStatus, $toggleId);
                    if (mysqli_stmt_execute($stmt2)) {
                        if (function_exists('audit_log')) {
                            @audit_log(
                                $conn,
                                current_user_id(),
                                'Updated expense category status',
                                'Category ID: ' . $toggleId . ' | Name: ' . ($row['category_name'] ?? '') . ' | Status: ' . ($newStatus ? 'Active' : 'Inactive')
                            );
                        }

                        set_flash('success', 'Category status updated successfully.');
                    } else {
                        set_flash('danger', 'Imeshindikana kubadilisha status ya category.');
                    }
                    mysqli_stmt_close($stmt2);
                }
            }
        }
    }

    redirect(url('expenses/expense_categories.php'));
}

/* =========================
   LOAD EDIT DATA
========================= */
if ($editingId > 0 && empty($errors)) {
    $stmt = mysqli_prepare($conn, "
        SELECT id, category_name, " . ($hasDescription ? "description" : "'' AS description") . ", " . ($hasIsActive ? "is_active" : "1 AS is_active") . "
        FROM expense_categories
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
            $form['category_name'] = (string)($editRow['category_name'] ?? '');
            $form['description']   = (string)($editRow['description'] ?? '');
            $form['is_active']     = (string)((int)($editRow['is_active'] ?? 1));
        } else {
            set_flash('danger', 'Category haijapatikana.');
            redirect(url('expenses/expense_categories.php'));
        }
    }
}

/* =========================
   SAVE / UPDATE
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($errors)) {
    $saveId = (int)($_POST['id'] ?? 0);

    $form['category_name'] = trim((string)($_POST['category_name'] ?? ''));
    $form['description']   = trim((string)($_POST['description'] ?? ''));
    $form['is_active']     = (string)((int)($_POST['is_active'] ?? 1));

    $categoryName = $form['category_name'];
    $description  = $form['description'];
    $isActive     = $form['is_active'] === '0' ? 0 : 1;

    if ($categoryName === '') {
        $errors[] = 'Category name inahitajika.';
    }

    if (empty($errors)) {
        $checkSql = "SELECT id FROM expense_categories WHERE category_name = ? AND id != ? LIMIT 1";
        $checkStmt = mysqli_prepare($conn, $checkSql);

        if ($checkStmt) {
            mysqli_stmt_bind_param($checkStmt, 'si', $categoryName, $saveId);
            mysqli_stmt_execute($checkStmt);
            $checkResult = mysqli_stmt_get_result($checkStmt);
            $exists = $checkResult ? mysqli_fetch_assoc($checkResult) : null;
            mysqli_stmt_close($checkStmt);

            if ($exists) {
                $errors[] = 'Category name tayari ipo.';
            }
        }
    }

    if (empty($errors)) {
        if ($saveId > 0) {
            $updateParts = ["category_name = ?"];
            $types = 's';
            $params = [$categoryName];

            if ($hasDescription) {
                $updateParts[] = "description = ?";
                $types .= 's';
                $params[] = $description;
            }

            if ($hasIsActive) {
                $updateParts[] = "is_active = ?";
                $types .= 'i';
                $params[] = $isActive;
            }

            if ($hasUpdatedAt) {
                $updateParts[] = "updated_at = NOW()";
            }

            $types .= 'i';
            $params[] = $saveId;

            $sql = "UPDATE expense_categories SET " . implode(', ', $updateParts) . " WHERE id = ? LIMIT 1";
            $stmt = mysqli_prepare($conn, $sql);

            if ($stmt) {
                mysqli_stmt_bind_param($stmt, $types, ...$params);

                if (mysqli_stmt_execute($stmt)) {
                    if (function_exists('audit_log')) {
                        @audit_log(
                            $conn,
                            current_user_id(),
                            'Updated expense category',
                            'Category ID: ' . $saveId . ' | Name: ' . $categoryName
                        );
                    }

                    set_flash('success', 'Expense category updated successfully.');
                    mysqli_stmt_close($stmt);
                    redirect(url('expenses/expense_categories.php'));
                } else {
                    $errors[] = 'Imeshindikana ku-update expense category.';
                }

                mysqli_stmt_close($stmt);
            } else {
                $errors[] = 'Imeshindikana kuandaa query ya update.';
            }
        } else {
            $columns = ['category_name'];
            $values  = ['?'];
            $types   = 's';
            $params  = [$categoryName];

            if ($hasDescription) {
                $columns[] = 'description';
                $values[]  = '?';
                $types    .= 's';
                $params[]  = $description;
            }

            if ($hasIsActive) {
                $columns[] = 'is_active';
                $values[]  = '?';
                $types    .= 'i';
                $params[]  = $isActive;
            }

            if ($hasCreatedAt) {
                $columns[] = 'created_at';
                $values[]  = 'NOW()';
            }

            if ($hasUpdatedAt) {
                $columns[] = 'updated_at';
                $values[]  = 'NOW()';
            }

            $sql = "INSERT INTO expense_categories (" . implode(', ', $columns) . ") VALUES (" . implode(', ', $values) . ")";
            $stmt = mysqli_prepare($conn, $sql);

            if ($stmt) {
                mysqli_stmt_bind_param($stmt, $types, ...$params);

                if (mysqli_stmt_execute($stmt)) {
                    $newId = (int)mysqli_insert_id($conn);

                    if (function_exists('audit_log')) {
                        @audit_log(
                            $conn,
                            current_user_id(),
                            'Added expense category',
                            'Category ID: ' . $newId . ' | Name: ' . $categoryName
                        );
                    }

                    set_flash('success', 'Expense category added successfully.');
                    mysqli_stmt_close($stmt);
                    redirect(url('expenses/expense_categories.php'));
                } else {
                    $errors[] = 'Imeshindikana ku-save expense category.';
                }

                mysqli_stmt_close($stmt);
            } else {
                $errors[] = 'Imeshindikana kuandaa query ya insert.';
            }
        }
    }
}

/* =========================
   LOAD LIST
========================= */
if (empty($errors)) {
    $sql = "
        SELECT 
            id,
            category_name,
            " . ($hasDescription ? "description" : "'' AS description") . ",
            " . ($hasIsActive ? "is_active" : "1 AS is_active") . ",
            " . ($hasCreatedAt ? "created_at" : "NULL AS created_at") . "
        FROM expense_categories
        ORDER BY category_name ASC
    ";

    $res = mysqli_query($conn, $sql);
    while ($res && $row = mysqli_fetch_assoc($res)) {
        $rows[] = $row;
    }
}

require_once __DIR__ . '/../includes/header.php';
?>
<style>
.category-page{padding:24px}
.category-header{display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap;margin-bottom:22px}
.category-title h1{margin:0;font-size:1.8rem;font-weight:800;color:#0f172a}
.category-title p{margin:6px 0 0;color:#64748b}
.category-grid{display:grid;grid-template-columns:minmax(320px,.9fr) minmax(0,1.4fr);gap:22px}
.category-card{background:#fff;border:1px solid #e8eef5;border-radius:24px;box-shadow:0 10px 35px rgba(15,23,42,.06);overflow:hidden}
.category-card-header{padding:18px 22px;border-bottom:1px solid #edf2f7;background:linear-gradient(135deg,#fff8f1,#f8fbff)}
.category-card-body{padding:22px}
.field-label{display:block;margin-bottom:8px;font-size:.92rem;font-weight:700;color:#334155}
.form-control,.form-select{min-height:50px;border-radius:16px!important;border:1px solid #dbe4ef!important;box-shadow:none!important}
textarea.form-control{min-height:120px;resize:vertical}
.action-row{display:flex;gap:10px;flex-wrap:wrap;margin-top:20px}
.btn-modern{display:inline-flex;align-items:center;justify-content:center;border:none;border-radius:14px;padding:12px 18px;font-weight:800;color:#fff;text-decoration:none}
.btn-primary-modern{background:linear-gradient(135deg,#0b3a6f,#0f766e)}
.btn-success-modern{background:linear-gradient(135deg,#166534,#15803d)}
.btn-warning-modern{background:linear-gradient(135deg,#b45309,#f59e0b)}
.btn-dark-modern{background:linear-gradient(135deg,#1f2937,#111827)}
.table-wrap{overflow:auto}
.table-modern{width:100%;border-collapse:collapse}
.table-modern th,.table-modern td{padding:13px 12px;border-bottom:1px solid #edf2f7;vertical-align:top}
.table-modern th{font-size:.82rem;text-transform:uppercase;color:#64748b;background:#f8fafc;white-space:nowrap}
.badge-soft{display:inline-flex;align-items:center;padding:6px 10px;border-radius:999px;font-size:.78rem;font-weight:800}
.badge-soft.active{background:#dcfce7;color:#166534}
.badge-soft.inactive{background:#fee2e2;color:#991b1b}
.small-muted{font-size:.8rem;color:#64748b}
@media(max-width:991px){.category-grid{grid-template-columns:1fr}}
@media(max-width:640px){.category-page{padding:14px}.category-card-header,.category-card-body{padding:16px}}
</style>

<div class="portal-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="portal-main">
        <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

        <div class="portal-content category-page">
            <div class="category-header">
                <div class="category-title">
                    <h1>Expense Categories</h1>
                    <p>Tengeneza na simamia categories za matumizi kama Rent, Transport, Salary, Office, na nyingine.</p>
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

            <div class="category-grid">
                <div class="category-card">
                    <div class="category-card-header">
                        <strong><?= $editingId > 0 ? 'Edit Expense Category' : 'Add Expense Category' ?></strong>
                    </div>
                    <div class="category-card-body">
                        <form method="POST" autocomplete="off">
                            <?php if ($editingId > 0): ?>
                                <input type="hidden" name="id" value="<?= $editingId ?>">
                            <?php endif; ?>

                            <div class="mb-3">
                                <label class="field-label">Category Name</label>
                                <input
                                    type="text"
                                    name="category_name"
                                    class="form-control"
                                    value="<?= e($form['category_name']) ?>"
                                    placeholder="e.g Rent, Transport, Salary"
                                    required
                                >
                            </div>

                            <div class="mb-3">
                                <label class="field-label">Description</label>
                                <textarea
                                    name="description"
                                    class="form-control"
                                    placeholder="Optional description..."
                                ><?= e($form['description']) ?></textarea>
                            </div>

                            <?php if ($hasIsActive): ?>
                                <div class="mb-3">
                                    <label class="field-label">Status</label>
                                    <select name="is_active" class="form-select">
                                        <option value="1" <?= $form['is_active'] === '1' ? 'selected' : '' ?>>Active</option>
                                        <option value="0" <?= $form['is_active'] === '0' ? 'selected' : '' ?>>Inactive</option>
                                    </select>
                                </div>
                            <?php endif; ?>

                            <div class="action-row">
                                <button type="submit" class="btn-modern btn-primary-modern">
                                    <?= $editingId > 0 ? 'Update Category' : 'Save Category' ?>
                                </button>

                                <?php if ($editingId > 0): ?>
                                    <a href="<?= e(url('expenses/expense_categories.php')) ?>" class="btn-modern btn-dark-modern">Cancel Edit</a>
                                <?php endif; ?>

                                <a href="<?= e(url('expenses/add_expenses.php')) ?>" class="btn-modern btn-success-modern">Go to Add Expense</a>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="category-card">
                    <div class="category-card-header">
                        <strong>Expense Category List</strong>
                    </div>
                    <div class="category-card-body">
                        <div class="table-wrap">
                            <table class="table-modern">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>Category Name</th>
                                        <th>Description</th>
                                        <th>Status</th>
                                        <th>Created</th>
                                        <th style="min-width:180px;">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($rows)): ?>
                                        <tr>
                                            <td colspan="6">No expense categories found.</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php $n = 1; ?>
                                        <?php foreach ($rows as $row): ?>
                                            <?php $active = (int)($row['is_active'] ?? 1) === 1; ?>
                                            <tr>
                                                <td><?= $n++ ?></td>
                                                <td><strong><?= e($row['category_name'] ?? '-') ?></strong></td>
                                                <td class="small-muted"><?= e($row['description'] ?: '-') ?></td>
                                                <td>
                                                    <span class="badge-soft <?= $active ? 'active' : 'inactive' ?>">
                                                        <?= $active ? 'Active' : 'Inactive' ?>
                                                    </span>
                                                </td>
                                                <td><?= e(formatDateTime($row['created_at'] ?? '')) ?></td>
                                                <td>
                                                    <div class="action-row">
                                                        <a href="<?= e(url('expenses/expense_categories.php?edit=' . (int)$row['id'])) ?>" class="btn-modern btn-warning-modern">Edit</a>

                                                        <?php if ($hasIsActive): ?>
                                                            <a href="<?= e(url('expenses/expense_categories.php?toggle=' . (int)$row['id'])) ?>" class="btn-modern btn-dark-modern">
                                                                <?= $active ? 'Disable' : 'Enable' ?>
                                                            </a>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="small-muted" style="margin-top:14px;">
                            Total Categories: <?= e(numv(count($rows))) ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <?php require_once __DIR__ . '/../includes/footer.php'; ?>
    </div>
</div>