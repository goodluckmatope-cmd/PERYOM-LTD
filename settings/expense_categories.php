<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
check_login();

if (!isAdmin() && !hasPermission($conn, 'manage_settings') && !hasPermission($conn, 'manage_expenses')) {
    set_flash('danger', 'Huna ruhusa kufungua ukurasa huu.');
    redirect(url('dashboard.php'));
}

$pageTitle = 'Expense Categories';

if (!function_exists('e')) {
    function e($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

$search = trim((string)($_GET['search'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $category_name = trim((string)($_POST['category_name'] ?? ''));
    $category_code = trim((string)($_POST['category_code'] ?? ''));
    $description   = trim((string)($_POST['description'] ?? ''));
    $status        = trim((string)($_POST['status'] ?? 'active'));

    if ($category_name === '') {
        set_flash('danger', 'Jaza category name.');
        redirect(url('settings/expense_categories.php'));
    }

    $stmt = mysqli_prepare($conn, "
        INSERT INTO expense_categories (
            category_name, category_code, description, status, created_at
        ) VALUES (?, ?, ?, ?, NOW())
    ");

    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'ssss', $category_name, $category_code, $description, $status);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        set_flash('success', 'Expense category imeongezwa successfully.');
        redirect(url('settings/expense_categories.php'));
    }

    set_flash('danger', 'Imeshindikana kuhifadhi expense category.');
    redirect(url('settings/expense_categories.php'));
}

$rows = [];
$sql = "SELECT * FROM expense_categories WHERE 1=1";
$params = [];
$types = '';

if ($search !== '') {
    $sql .= " AND (
        category_name LIKE ?
        OR category_code LIKE ?
        OR description LIKE ?
    )";
    $like = '%' . $search . '%';
    $params = [$like, $like, $like];
    $types = 'sss';
}

$sql .= " ORDER BY id DESC";

$stmt = mysqli_prepare($conn, $sql);
if ($stmt) {
    if (!empty($params)) {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($res)) {
        $rows[] = $row;
    }
    mysqli_stmt_close($stmt);
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="portal-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="portal-main">
        <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

        <div class="portal-content">
            <div class="portal-page-header">
                <h2>Expense Categories</h2>
                <p>Unda categories za matumizi ili reports ziwe safi.</p>
            </div>

            <?= display_flash(); ?>

            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="portal-card">
                        <div class="portal-card-header">
                            <h5>Add Category</h5>
                        </div>
                        <div class="portal-card-body">
                            <form method="POST">
                                <div class="mb-3">
                                    <label class="form-label">Category Name</label>
                                    <input type="text" name="category_name" class="form-control" required>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Category Code</label>
                                    <input type="text" name="category_code" class="form-control">
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Description</label>
                                    <textarea name="description" rows="3" class="form-control"></textarea>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Status</label>
                                    <select name="status" class="form-select">
                                        <option value="active">Active</option>
                                        <option value="inactive">Inactive</option>
                                    </select>
                                </div>

                                <button type="submit" class="btn btn-primary w-100">Save Category</button>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-lg-8">
                    <div class="portal-card">
                        <div class="portal-card-header">
                            <h5>Expense Categories List</h5>
                        </div>
                        <div class="portal-card-body">
                            <form method="GET" class="row g-2 mb-3">
                                <div class="col-md-10">
                                    <input type="text" name="search" class="form-control" placeholder="Search category" value="<?= e($search) ?>">
                                </div>
                                <div class="col-md-2">
                                    <button class="btn btn-primary w-100">Search</button>
                                </div>
                            </form>

                            <div class="table-responsive">
                                <table class="table table-hover align-middle">
                                    <thead>
                                        <tr>
                                            <th>#</th>
                                            <th>Category</th>
                                            <th>Code</th>
                                            <th>Description</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (!$rows): ?>
                                            <tr><td colspan="5" class="text-center text-muted py-4">No categories found.</td></tr>
                                        <?php else: ?>
                                            <?php foreach ($rows as $i => $row): ?>
                                                <tr>
                                                    <td><?= $i + 1 ?></td>
                                                    <td><strong><?= e((string)$row['category_name']) ?></strong></td>
                                                    <td><?= e((string)($row['category_code'] ?? '')) ?></td>
                                                    <td><?= e((string)($row['description'] ?? '')) ?></td>
                                                    <td><?= e((string)$row['status']) ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <?php require_once __DIR__ . '/../includes/footer.php'; ?>
    </div>
</div>