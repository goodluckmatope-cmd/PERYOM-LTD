<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
check_login();

$pageTitle = 'Allocate Unknown Payments';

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

$loans = [];
$unknownRows = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $unknown_id = (int)($_POST['unknown_id'] ?? 0);
    $loan_id    = (int)($_POST['loan_id'] ?? 0);

    if ($unknown_id <= 0 || $loan_id <= 0) {
        set_flash('danger', 'Chagua unknown payment na loan sahihi.');
        redirect(url('repayments/allocate_unknown_payments.php'));
    }

    $unknownSql = "SELECT * FROM unknown_payments WHERE id = ? AND allocated_status = 'pending' LIMIT 1";
    $stmtUnknown = mysqli_prepare($conn, $unknownSql);

    if ($stmtUnknown) {
        mysqli_stmt_bind_param($stmtUnknown, 'i', $unknown_id);
        mysqli_stmt_execute($stmtUnknown);
        $unknownRes = mysqli_stmt_get_result($stmtUnknown);
        $unknown = mysqli_fetch_assoc($unknownRes);
        mysqli_stmt_close($stmtUnknown);

        if ($unknown) {
            $amount = (float)($unknown['amount'] ?? 0);
            $paymentDate = (string)($unknown['payment_date'] ?? date('Y-m-d'));
            $referenceNo = (string)($unknown['reference_no'] ?? '');
            $notes = 'Allocated from unknown payment';

            if (has_table($conn, 'loan_repayments')) {
                $repaySql = "INSERT INTO loan_repayments (
                                loan_id,
                                payment_date,
                                amount_paid,
                                payment_method,
                                reference_no,
                                notes,
                                created_at
                             ) VALUES (?, ?, ?, ?, ?, ?, NOW())";

                $paymentMethod = 'Unknown Allocation';

                $stmtRepay = mysqli_prepare($conn, $repaySql);
                if ($stmtRepay) {
                    mysqli_stmt_bind_param(
                        $stmtRepay,
                        'isdsss',
                        $loan_id,
                        $paymentDate,
                        $amount,
                        $paymentMethod,
                        $referenceNo,
                        $notes
                    );

                    if (mysqli_stmt_execute($stmtRepay)) {
                        mysqli_stmt_close($stmtRepay);

                        mysqli_query(
                            $conn,
                            "UPDATE unknown_payments
                             SET allocated_status = 'allocated'
                             WHERE id = " . (int)$unknown_id
                        );

                        mysqli_query(
                            $conn,
                            "UPDATE loans
                             SET total_paid = COALESCE(total_paid, 0) + " . (float)$amount . ",
                                 balance = COALESCE(total_payable, 0) - (COALESCE(total_paid, 0) + " . (float)$amount . ")
                             WHERE id = " . (int)$loan_id
                        );

                        set_flash('success', 'Unknown payment ime-allocate successfully.');
                        redirect(url('repayments/allocate_unknown_payments.php'));
                    }

                    mysqli_stmt_close($stmtRepay);
                }
            }
        }

        set_flash('danger', 'Imeshindikana ku-allocate unknown payment.');
        redirect(url('repayments/allocate_unknown_payments.php'));
    }
}

if (has_table($conn, 'loans') && has_table($conn, 'customers')) {
    $loanSql = "
        SELECT
            l.id,
            l.loan_number,
            c.first_name,
            c.middle_name,
            c.last_name
        FROM loans l
        LEFT JOIN customers c ON c.id = l.customer_id
        WHERE l.loan_status IN ('approved','active','overdue')
        ORDER BY l.id DESC
    ";

    $loanRes = mysqli_query($conn, $loanSql);
    if ($loanRes) {
        while ($row = mysqli_fetch_assoc($loanRes)) {
            $loans[] = $row;
        }
    }
}

if (has_table($conn, 'unknown_payments')) {
    $unknownSql = "
        SELECT *
        FROM unknown_payments
        WHERE allocated_status = 'pending'
        ORDER BY id DESC
    ";

    $unknownRes = mysqli_query($conn, $unknownSql);
    if ($unknownRes) {
        while ($row = mysqli_fetch_assoc($unknownRes)) {
            $unknownRows[] = $row;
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
                <h2>Allocate Unknown Payments</h2>
                <p>Unganisha malipo yasiyojulikana na loan sahihi.</p>
            </div>

            <?= display_flash(); ?>

            <div class="portal-card mb-4">
                <div class="portal-card-body">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Payer Name</th>
                                    <th>Phone</th>
                                    <th>Amount</th>
                                    <th>Payment Date</th>
                                    <th>Reference</th>
                                    <th>Allocate To Loan</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$unknownRows): ?>
                                    <tr>
                                        <td colspan="7" class="text-center text-muted py-4">No pending unknown payments found.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($unknownRows as $i => $row): ?>
                                        <tr>
                                            <td><?= $i + 1 ?></td>
                                            <td><?= e((string)($row['payer_name'] ?? '')) ?></td>
                                            <td><?= e((string)($row['phone'] ?? '')) ?></td>
                                            <td><?= number_format((float)($row['amount'] ?? 0), 2) ?></td>
                                            <td><?= e((string)($row['payment_date'] ?? '')) ?></td>
                                            <td><?= e((string)($row['reference_no'] ?? '')) ?></td>
                                            <td>
                                                <form method="POST" class="d-flex gap-2 flex-wrap">
                                                    <input type="hidden" name="unknown_id" value="<?= (int)$row['id'] ?>">

                                                    <select name="loan_id" class="form-select" required style="min-width:240px;">
                                                        <option value="">Select Loan</option>
                                                        <?php foreach ($loans as $loan): ?>
                                                            <option value="<?= (int)$loan['id'] ?>">
                                                                <?= e((string)($loan['loan_number'] ?? '')) ?> -
                                                                <?= e(trim(($loan['first_name'] ?? '') . ' ' . ($loan['middle_name'] ?? '') . ' ' . ($loan['last_name'] ?? ''))) ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>

                                                    <button type="submit" class="btn btn-success btn-sm">Allocate</button>
                                                </form>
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