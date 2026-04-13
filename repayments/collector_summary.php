<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
check_login();

$pageTitle = 'Collector Summary';

if (!function_exists('e')) {
    function e($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

$dateFrom = trim((string)($_GET['date_from'] ?? date('Y-m-01')));
$dateTo   = trim((string)($_GET['date_to'] ?? date('Y-m-d')));

$rows = [];

$sql = "
    SELECT
        received_by,
        COUNT(*) AS total_transactions,
        SUM(amount_paid) AS total_amount,
        SUM(penalty_paid) AS total_penalty
    FROM loan_repayments
    WHERE payment_date BETWEEN ? AND ?
    GROUP BY received_by
    ORDER BY total_amount DESC
";

$stmt = mysqli_prepare($conn, $sql);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, 'ss', $dateFrom, $dateTo);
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
                <h2>Collector Summary</h2>
                <p>Summary ya collections kwa kila collector/staff.</p>
            </div>

            <?= display_flash(); ?>

            <div class="portal-card mb-4">
                <div class="portal-card-body">
                    <form method="GET" class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">From</label>
                            <input type="date" name="date_from" class="form-control" value="<?= e($dateFrom) ?>">
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">To</label>
                            <input type="date" name="date_to" class="form-control" value="<?= e($dateTo) ?>">
                        </div>

                        <div class="col-md-2 d-flex align-items-end">
                            <button class="btn btn-primary w-100">View</button>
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
                                    <th>Collector ID</th>
                                    <th>Total Transactions</th>
                                    <th>Total Amount</th>
                                    <th>Total Penalty</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$rows): ?>
                                    <tr>
                                        <td colspan="5" class="text-center text-muted py-4">No collector summary found.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($rows as $i => $row): ?>
                                        <tr>
                                            <td><?= $i + 1 ?></td>
                                            <td><?= e((string)($row['received_by'] ?? 'N/A')) ?></td>
                                            <td><?= number_format((int)($row['total_transactions'] ?? 0)) ?></td>
                                            <td><?= number_format((float)($row['total_amount'] ?? 0), 2) ?></td>
                                            <td><?= number_format((float)($row['total_penalty'] ?? 0), 2) ?></td>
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