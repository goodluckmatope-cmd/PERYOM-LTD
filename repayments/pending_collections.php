<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
check_login();

$pageTitle = 'Pending Collections';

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
        WHERE COALESCE(l.total_paid, 0) < COALESCE(l.total_payable, 0)
          AND l.loan_status IN ('approved','active','overdue')
        ORDER BY l.id DESC
    ";

    $res = mysqli_query($conn, $sql);
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $rows[] = $row;
        }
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
                <h2>Pending Collections</h2>
                <p>Mikopo yote yenye balance ambayo bado haijafungwa.</p>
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
                                    <th>Total Payable</th>
                                    <th>Total Paid</th>
                                    <th>Balance</th>
                                    <th>Next Due Date</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$rows): ?>
                                    <tr>
                                        <td colspan="10" class="text-center text-muted py-4">No pending collections found.</td>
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
                                            <td><?= number_format($totalPayable, 2) ?></td>
                                            <td><?= number_format($totalPaid, 2) ?></td>
                                            <td><strong><?= number_format($balance, 2) ?></strong></td>
                                            <td><?= e((string)($row['next_due_date'] ?? '')) ?></td>
                                            <td><?= e((string)($row['loan_status'] ?? '')) ?></td>
                                            <td>
                                                <a href="<?= e(url('repayments/record_payment.php?loan_id=' . (int)$row['id'])) ?>" class="btn btn-sm btn-primary">Receive</a>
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