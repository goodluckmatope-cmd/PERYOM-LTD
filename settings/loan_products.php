<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
check_login();

if (!isAdmin() && !hasPermission($conn, 'manage_settings')) {
    set_flash('danger', 'Huna ruhusa kufungua ukurasa huu.');
    redirect(url('dashboard.php'));
}

$pageTitle = 'Loan Products';

if (!function_exists('e')) {
    function e($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $product_name    = trim((string)($_POST['product_name'] ?? ''));
    $product_code    = trim((string)($_POST['product_code'] ?? ''));
    $interest_rate   = (float)($_POST['interest_rate'] ?? 0);
    $duration_value  = (int)($_POST['duration_value'] ?? 1);
    $duration_type   = trim((string)($_POST['duration_type'] ?? 'months'));
    $repayment_cycle = trim((string)($_POST['repayment_cycle'] ?? 'monthly'));
    $processing_fee  = (float)($_POST['processing_fee'] ?? 0);
    $penalty_rate    = (float)($_POST['penalty_rate'] ?? 0);
    $description     = trim((string)($_POST['description'] ?? ''));
    $status          = trim((string)($_POST['status'] ?? 'active'));

    if ($product_name === '') {
        set_flash('danger', 'Jaza product name.');
        redirect(url('settings/loan_products.php'));
    }

    $stmt = mysqli_prepare($conn, "
        INSERT INTO loan_products (
            product_name, product_code, interest_rate, duration_value, duration_type,
            repayment_cycle, processing_fee, penalty_rate, description, status, created_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
    ");

    if ($stmt) {
        mysqli_stmt_bind_param(
            $stmt,
            'ssdissddss',
            $product_name,
            $product_code,
            $interest_rate,
            $duration_value,
            $duration_type,
            $repayment_cycle,
            $processing_fee,
            $penalty_rate,
            $description,
            $status
        );
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        set_flash('success', 'Loan product imeongezwa successfully.');
        redirect(url('settings/loan_products.php'));
    }

    set_flash('danger', 'Imeshindikana kuhifadhi loan product.');
    redirect(url('settings/loan_products.php'));
}

$rows = [];
$res = mysqli_query($conn, "SELECT * FROM loan_products ORDER BY id DESC");
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $rows[] = $row;
    }
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="portal-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="portal-main">
        <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

        <div class="portal-content">
            <div class="portal-page-header">
                <h2>Loan Products</h2>
                <p>Weka aina za mikopo, interest na duration.</p>
            </div>

            <?= display_flash(); ?>

            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="portal-card">
                        <div class="portal-card-header">
                            <h5>Add Loan Product</h5>
                        </div>
                        <div class="portal-card-body">
                            <form method="POST">
                                <div class="mb-3">
                                    <label class="form-label">Product Name</label>
                                    <input type="text" name="product_name" class="form-control" required>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Product Code</label>
                                    <input type="text" name="product_code" class="form-control">
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Interest Rate (%)</label>
                                    <input type="number" step="0.01" name="interest_rate" class="form-control" value="0">
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Duration Value</label>
                                    <input type="number" name="duration_value" class="form-control" value="1">
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Duration Type</label>
                                    <select name="duration_type" class="form-select">
                                        <option value="days">Days</option>
                                        <option value="weeks">Weeks</option>
                                        <option value="months" selected>Months</option>
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Repayment Cycle</label>
                                    <select name="repayment_cycle" class="form-select">
                                        <option value="daily">Daily</option>
                                        <option value="weekly">Weekly</option>
                                        <option value="monthly" selected>Monthly</option>
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Processing Fee</label>
                                    <input type="number" step="0.01" name="processing_fee" class="form-control" value="0">
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Penalty Rate</label>
                                    <input type="number" step="0.01" name="penalty_rate" class="form-control" value="0">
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

                                <button type="submit" class="btn btn-primary w-100">Save Product</button>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-lg-8">
                    <div class="portal-card">
                        <div class="portal-card-header">
                            <h5>Loan Products List</h5>
                        </div>
                        <div class="portal-card-body">
                            <div class="table-responsive">
                                <table class="table table-hover align-middle">
                                    <thead>
                                        <tr>
                                            <th>#</th>
                                            <th>Product</th>
                                            <th>Interest</th>
                                            <th>Duration</th>
                                            <th>Cycle</th>
                                            <th>Charges</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (!$rows): ?>
                                            <tr><td colspan="7" class="text-center text-muted py-4">No loan products found.</td></tr>
                                        <?php else: ?>
                                            <?php foreach ($rows as $i => $row): ?>
                                                <tr>
                                                    <td><?= $i + 1 ?></td>
                                                    <td>
                                                        <strong><?= e((string)$row['product_name']) ?></strong><br>
                                                        <small class="text-muted"><?= e((string)($row['product_code'] ?? '')) ?></small>
                                                    </td>
                                                    <td><?= number_format((float)$row['interest_rate'], 2) ?>%</td>
                                                    <td><?= e((string)$row['duration_value']) ?> <?= e((string)$row['duration_type']) ?></td>
                                                    <td><?= e((string)$row['repayment_cycle']) ?></td>
                                                    <td>
                                                        Processing: <?= number_format((float)$row['processing_fee'], 2) ?><br>
                                                        <small class="text-muted">Penalty: <?= number_format((float)$row['penalty_rate'], 2) ?></small>
                                                    </td>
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