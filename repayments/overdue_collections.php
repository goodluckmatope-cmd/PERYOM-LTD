<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
check_login();

$pageTitle = 'Overdue Collections';

if (!function_exists('e')) {
    function e($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('has_table')) {
    function has_table(mysqli $conn, string $table): bool
    {
        $safe = mysqli_real_escape_string($conn, $table);
        $q = mysqli_query($conn, "SHOW TABLES LIKE '{$safe}'");
        return $q && mysqli_num_rows($q) > 0;
    }
}

$rows = [];
$today = date('Y-m-d');

if (has_table($conn, 'loans') && has_table($conn, 'customers')) {
    $sql = "
        SELECT
            l.*,
            c.first_name,
            c.middle_name,
            c.last_name,
            c.phone
        FROM loans l
        LEFT JOIN customers c ON c.id = l.customer_id
        WHERE l.next_due_date < ?
          AND l.loan_status IN ('active','overdue')
          AND (l.total_paid IS NULL OR l.total_paid < l.total_payable)
        ORDER BY l.next_due_date ASC, l.id DESC
    ";

    $stmt = mysqli_prepare($conn, $sql);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 's', $today);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);

        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = $row;
        }

        mysqli_stmt_close($stmt);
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
                <h2>Overdue Collections</h2>
                <p>Wateja waliochelewa malipo ya mkopo.</p>
            </div>

            <?= display_flash(); ?>

            <div class="portal-card">
                <div class="portal-card-body">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Loan No</th>
                                    <th>Customer</th>
                                    <th>Phone</th>
                                    <th>Next Due Date</th>
                                    <th>Total Payable</th>
                                    <th>Total Paid</th>
                                    <th>Balance</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$rows): ?>
                                    <tr>
                                        <td colspan="10" class="text-center text-muted py-4">No overdue collections found.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($rows as $i => $row): ?>
                                        <?php
                                            $totalPayable = (float)($row['total_payable'] ?? 0);
                                            $totalPaid = (float)($row['total_paid'] ?? 0);
                                            $balance = $totalPayable - $totalPaid;
                                        ?>
                                        <tr>
                                            <td><?= $i + 1 ?></td>
                                            <td><?= e((string)($row['loan_number'] ?? '')) ?></td>
                                            <td><?= e(trim(($row['first_name'] ?? '') . ' ' . ($row['middle_name'] ?? '') . ' ' . ($row['last_name'] ?? ''))) ?></td>
                                            <td><?= e((string)($row['phone'] ?? '')) ?></td>
                                            <td><?= e((string)($row['next_due_date'] ?? '')) ?></td>
                                            <td><?= number_format($totalPayable, 2) ?></td>
                                            <td><?= number_format($totalPaid, 2) ?></td>
                                            <td><strong><?= number_format($balance, 2) ?></strong></td>
                                            <td><?= e((string)($row['loan_status'] ?? '')) ?></td>
                                            <td>
                                                <a href="<?= e(url('repayments/record_payment.php?loan_id=' . (int)$row['id'])) ?>" class="btn btn-sm btn-danger">Collect</a>
                                            </td>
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