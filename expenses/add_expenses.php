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
    !hasPermission($conn, 'add_expenses') &&
    !hasPermission($conn, 'manage_finance') &&
    !isAdmin() &&
    !isAccountant()
) {
    set_flash('danger', 'Huna ruhusa ya kuongeza expense.');
    redirect(url('dashboard.php'));
}

$pageTitle = 'Add Expense';

$errors = [];
$branches = [];
$categories = [];

$form = [
    'branch_id'       => '',
    'category_id'     => '',
    'title'           => '',
    'category'        => '',
    'amount'          => '',
    'expense_date'    => date('Y-m-d'),
    'payment_method'  => 'Cash',
    'reference_no'    => '',
    'description'     => '',
];

if (!has_table($conn, 'expenses')) {
    $errors[] = 'Expenses table haipo kwenye database.';
}

if (has_table($conn, 'branches')) {
    $res = mysqli_query($conn, "SELECT id, branch_name FROM branches ORDER BY branch_name ASC");
    while ($res && $row = mysqli_fetch_assoc($res)) {
        $branches[] = $row;
    }
}

if (has_table($conn, 'expense_categories')) {
    $res = mysqli_query($conn, "SELECT id, category_name FROM expense_categories WHERE is_active = 1 ORDER BY category_name ASC");
    while ($res && $row = mysqli_fetch_assoc($res)) {
        $categories[] = $row;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form['branch_id']      = trim((string)($_POST['branch_id'] ?? ''));
    $form['category_id']    = trim((string)($_POST['category_id'] ?? ''));
    $form['title']          = trim((string)($_POST['title'] ?? ''));
    $form['category']       = trim((string)($_POST['category'] ?? ''));
    $form['amount']         = trim((string)($_POST['amount'] ?? ''));
    $form['expense_date']   = trim((string)($_POST['expense_date'] ?? date('Y-m-d')));
    $form['payment_method'] = trim((string)($_POST['payment_method'] ?? 'Cash'));
    $form['reference_no']   = trim((string)($_POST['reference_no'] ?? ''));
    $form['description']    = trim((string)($_POST['description'] ?? ''));

    $branchId      = $form['branch_id'] === '' ? null : (int)$form['branch_id'];
    $categoryId    = $form['category_id'] === '' ? null : (int)$form['category_id'];
    $title         = $form['title'];
    $category      = $form['category'];
    $amount        = (float)$form['amount'];
    $expenseDate   = $form['expense_date'];
    $paymentMethod = $form['payment_method'];
    $referenceNo   = $form['reference_no'];
    $description   = $form['description'];
    $createdBy     = current_user_id();

    $allowedMethods = ['Cash', 'Mobile Money', 'Bank', 'Cheque', 'Transfer'];

    if ($title === '') {
        $errors[] = 'Expense title inahitajika.';
    }

    if ($amount <= 0) {
        $errors[] = 'Amount lazima iwe kubwa kuliko zero.';
    }

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $expenseDate)) {
        $errors[] = 'Expense date sio sahihi.';
    }

    if (!in_array($paymentMethod, $allowedMethods, true)) {
        $errors[] = 'Payment method sio sahihi.';
    }

    if (empty($category) && $categoryId) {
        foreach ($categories as $cat) {
            if ((int)$cat['id'] === $categoryId) {
                $category = (string)$cat['category_name'];
                break;
            }
        }
    }

    if (empty($errors)) {
        $hasBranchId      = table_has_column($conn, 'expenses', 'branch_id');
        $hasCategoryId    = table_has_column($conn, 'expenses', 'category_id');
        $hasTitle         = table_has_column($conn, 'expenses', 'title');
        $hasCategory      = table_has_column($conn, 'expenses', 'category');
        $hasAmount        = table_has_column($conn, 'expenses', 'amount');
        $hasExpenseDate   = table_has_column($conn, 'expenses', 'expense_date');
        $hasPaymentMethod = table_has_column($conn, 'expenses', 'payment_method');
        $hasReferenceNo   = table_has_column($conn, 'expenses', 'reference_no');
        $hasDescription   = table_has_column($conn, 'expenses', 'description');
        $hasApprovedBy    = table_has_column($conn, 'expenses', 'approved_by');
        $hasCreatedBy     = table_has_column($conn, 'expenses', 'created_by');
        $hasCreatedAt     = table_has_column($conn, 'expenses', 'created_at');
        $hasUpdatedAt     = table_has_column($conn, 'expenses', 'updated_at');

        $columns = [];
        $values  = [];
        $types   = '';
        $params  = [];

        if ($hasBranchId) {
            $columns[] = 'branch_id';
            $values[]  = '?';
            $types    .= 'i';
            $params[]  = $branchId ?? 0;
        }

        if ($hasCategoryId) {
            $columns[] = 'category_id';
            $values[]  = '?';
            $types    .= 'i';
            $params[]  = $categoryId ?? 0;
        }

        if ($hasTitle) {
            $columns[] = 'title';
            $values[]  = '?';
            $types    .= 's';
            $params[]  = $title;
        }

        if ($hasCategory) {
            $columns[] = 'category';
            $values[]  = '?';
            $types    .= 's';
            $params[]  = $category;
        }

        if ($hasAmount) {
            $columns[] = 'amount';
            $values[]  = '?';
            $types    .= 'd';
            $params[]  = $amount;
        }

        if ($hasExpenseDate) {
            $columns[] = 'expense_date';
            $values[]  = '?';
            $types    .= 's';
            $params[]  = $expenseDate;
        }

        if ($hasPaymentMethod) {
            $columns[] = 'payment_method';
            $values[]  = '?';
            $types    .= 's';
            $params[]  = $paymentMethod;
        }

        if ($hasReferenceNo) {
            $columns[] = 'reference_no';
            $values[]  = '?';
            $types    .= 's';
            $params[]  = $referenceNo;
        }

        if ($hasDescription) {
            $columns[] = 'description';
            $values[]  = '?';
            $types    .= 's';
            $params[]  = $description;
        }

        if ($hasApprovedBy) {
            $columns[] = 'approved_by';
            $values[]  = '?';
            $types    .= 'i';
            $params[]  = (isAdmin() || isAccountant()) ? $createdBy : 0;
        }

        if ($hasCreatedBy) {
            $columns[] = 'created_by';
            $values[]  = '?';
            $types    .= 'i';
            $params[]  = $createdBy;
        }

        if ($hasCreatedAt) {
            $columns[] = 'created_at';
            $values[]  = 'NOW()';
        }

        $sql = "INSERT INTO expenses (" . implode(', ', $columns) . ") VALUES (" . implode(', ', $values) . ")";
        $stmt = mysqli_prepare($conn, $sql);

        if (!$stmt) {
            $errors[] = 'Imeshindikana kuandaa query ya expense.';
        } else {
            mysqli_stmt_bind_param($stmt, $types, ...$params);

            if (mysqli_stmt_execute($stmt)) {
                $expenseId = (int)mysqli_insert_id($conn);

                if (function_exists('audit_log')) {
                    @audit_log(
                        $conn,
                        current_user_id(),
                        'Added expense',
                        'Expense ID: ' . $expenseId . ' | Title: ' . $title . ' | Amount: ' . $amount
                    );
                }

                set_flash('success', 'Expense imeongezwa successfully.');
                redirect(url('expenses/expense_history.php'));
            } else {
                $errors[] = 'Imeshindikana ku-save expense.';
            }

            mysqli_stmt_close($stmt);
        }
    }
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
.field-label{display:block;margin-bottom:8px;font-size:.92rem;font-weight:700;color:#334155}
.form-control,.form-select{min-height:50px;border-radius:16px!important;border:1px solid #dbe4ef!important;box-shadow:none!important}
textarea.form-control{min-height:120px;resize:vertical}
.action-row{display:flex;gap:10px;flex-wrap:wrap;margin-top:20px}
.btn-modern{display:inline-flex;align-items:center;justify-content:center;border:none;border-radius:14px;padding:12px 18px;font-weight:800;color:#fff;text-decoration:none}
.btn-primary-modern{background:linear-gradient(135deg,#0b3a6f,#0f766e)}
.btn-dark-modern{background:linear-gradient(135deg,#1f2937,#111827)}
@media(max-width:640px){.expense-page{padding:14px}.expense-card-header,.expense-card-body{padding:16px}}
</style>

<div class="portal-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="portal-main">
        <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

        <div class="portal-content expense-page">
            <div class="expense-header">
                <div class="expense-title">
                    <h1>Add Expense</h1>
                    <p>Ongeza matumizi mapya ya biashara kwa usalama na mpangilio wa kitaalamu.</p>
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

            <div class="expense-card">
                <div class="expense-card-header">
                    <strong>Expense Entry Form</strong>
                </div>
                <div class="expense-card-body">
                    <form method="POST" autocomplete="off">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="field-label">Branch</label>
                                <select name="branch_id" class="form-select">
                                    <option value="">Select branch</option>
                                    <?php foreach ($branches as $branch): ?>
                                        <option value="<?= (int)$branch['id'] ?>" <?= (string)$form['branch_id'] === (string)$branch['id'] ? 'selected' : '' ?>>
                                            <?= e($branch['branch_name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-6">
                                <label class="field-label">Expense Category</label>
                                <select name="category_id" class="form-select">
                                    <option value="">Select category</option>
                                    <?php foreach ($categories as $cat): ?>
                                        <option value="<?= (int)$cat['id'] ?>" <?= (string)$form['category_id'] === (string)$cat['id'] ? 'selected' : '' ?>>
                                            <?= e($cat['category_name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-6">
                                <label class="field-label">Expense Title</label>
                                <input type="text" name="title" class="form-control" value="<?= e($form['title']) ?>" placeholder="e.g Office Rent" required>
                            </div>

                            <div class="col-md-6">
                                <label class="field-label">Category Name</label>
                                <input type="text" name="category" class="form-control" value="<?= e($form['category']) ?>" placeholder="e.g Rent, Transport, Salary">
                            </div>

                            <div class="col-md-4">
                                <label class="field-label">Amount</label>
                                <input type="number" step="0.01" min="0.01" name="amount" class="form-control" value="<?= e($form['amount']) ?>" required>
                            </div>

                            <div class="col-md-4">
                                <label class="field-label">Expense Date</label>
                                <input type="date" name="expense_date" class="form-control" value="<?= e($form['expense_date']) ?>" required>
                            </div>

                            <div class="col-md-4">
                                <label class="field-label">Payment Method</label>
                                <select name="payment_method" class="form-select" required>
                                    <?php foreach (['Cash','Mobile Money','Bank','Cheque','Transfer'] as $m): ?>
                                        <option value="<?= e($m) ?>" <?= $form['payment_method'] === $m ? 'selected' : '' ?>>
                                            <?= e($m) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-6">
                                <label class="field-label">Reference No</label>
                                <input type="text" name="reference_no" class="form-control" value="<?= e($form['reference_no']) ?>" placeholder="Receipt / Transaction Ref">
                            </div>

                            <div class="col-md-6">
                                <label class="field-label">Recorded By</label>
                                <input type="text" class="form-control" value="<?= e(current_user_name()) ?>" readonly>
                            </div>

                            <div class="col-12">
                                <label class="field-label">Description</label>
                                <textarea name="description" class="form-control" placeholder="Optional notes kuhusu expense hii..."><?= e($form['description']) ?></textarea>
                            </div>
                        </div>

                        <div class="action-row">
                            <button type="submit" class="btn-modern btn-primary-modern">Save Expense</button>
                            <a href="<?= e(url('expenses/expense_history.php')) ?>" class="btn-modern btn-dark-modern">Expense History</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <?php require_once __DIR__ . '/../includes/footer.php'; ?>
    </div>
</div>