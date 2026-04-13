<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
check_login();

$pageTitle = 'Daily Collections';

if (!function_exists('e')) {
    function e($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

$selectedDate = trim((string)($_GET['date'] ?? date('Y-m-d')));
$rows = [];
$total = 0.0;

$sql = "
    SELECT
        r.*,
        l.loan_number,
        c.first_name,
        c.middle_name,
        c.last_name
    FROM loan_repayments r
    LEFT JOIN loans l ON l.id = r.loan_id
    LEFT JOIN customers c ON c.id = l.customer_id
    WHERE r.payment_date = ?
    ORDER BY r.id DESC
";

$stmt = mysqli_prepare($conn, $sql);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, 's', $selectedDate);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);

    while ($row = mysqli_fetch_assoc($res)) {
        $rows[] = $row;
        $total += (float)($row['amount_paid'] ?? 0);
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
                <h2>Daily Collections</h2>
                <p>Ripoti ya makusanyo ya siku husika.</p>
            </div>

            <?= display_flash(); ?>

            <div class="portal-card mb-4">
                <div class="portal-card-body">
                    <form method="GET" class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Select Date</label>
                            <input type="date" name="date" class="form-control" value="<?= e($selectedDate) ?>">
                        </div>

                        <div class="col-md-2 d-flex align-items-end">
                            <button class="btn btn-primary w-100">View</button>
                        </div>

                        <div class="col-md-6 d-flex align-items-end">
                            <div class="alert alert-success w-100 mb-0">
                                <strong>Total Collections:</strong> <?= number_format($total, 2) ?>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <div class="portal-card">
                <div class="portal-card-body">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Loan No</th>
                                    <th>Customer</th>
                                    <th>Amount</th>
                                    <th>Method</th>
                                    <th>Reference</th>
                                    <th>Date</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$rows): ?>
                                    <tr>
                                        <td colspan="7" class="text-center text-muted py-4">No collections found for selected date.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($rows as $i => $row): ?>
                                        <tr>
                                            <td><?= $i + 1 ?></td>
                                            <td><?= e((string)($row['loan_number'] ?? '')) ?></td>
                                            <td><?= e(trim(($row['first_name'] ?? '') . ' ' . ($row['middle_name'] ?? '') . ' ' . ($row['last_name'] ?? ''))) ?></td>
                                            <td><?= number_format((float)($row['amount_paid'] ?? 0), 2) ?></td>
                                            <td><?= e((string)($row['payment_method'] ?? '')) ?></td>
                                            <td><?= e((string)($row['reference_no'] ?? '')) ?></td>
                                            <td><?= e((string)($row['payment_date'] ?? '')) ?></td>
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