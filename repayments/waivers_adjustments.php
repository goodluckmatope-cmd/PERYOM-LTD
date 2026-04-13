<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
check_login();

$pageTitle = 'Waivers & Adjustments';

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
        ORDER BY l.id DESC
    ";
    $loanRes = mysqli_query($conn, $loanSql);
    if ($loanRes) {
        while ($row = mysqli_fetch_assoc($loanRes)) {
            $loans[] = $row;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $loan_id          = (int)($_POST['loan_id'] ?? 0);
    $adjustment_type  = trim((string)($_POST['adjustment_type'] ?? ''));
    $amount           = (float)($_POST['amount'] ?? 0);
    $reason           = trim((string)($_POST['reason'] ?? ''));

    if ($loan_id <= 0 || $amount <= 0 || $adjustment_type === '') {
        set_flash('danger', 'Jaza taarifa zote muhimu.');
        redirect(url('repayments/waivers_adjustments.php'));
    }

    if (has_table($conn, 'waivers_adjustments')) {
        $sql = "INSERT INTO waivers_adjustments (
                    loan_id,
                    adjustment_type,
                    amount,
                    reason,
                    created_at
                ) VALUES (?, ?, ?, ?, NOW())";

        $stmt = mysqli_prepare($conn, $sql);
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'isds', $loan_id, $adjustment_type, $amount, $reason);

            if (mysqli_stmt_execute($stmt)) {
                mysqli_stmt_close($stmt);

                if ($adjustment_type === 'waiver' || $adjustment_type === 'balance_adjustment') {
                    mysqli_query(
                        $conn,
                        "UPDATE loans
                         SET total_payable = GREATEST(COALESCE(total_payable,0) - " . (float)$amount . ", 0),
                             balance = GREATEST((COALESCE(total_payable,0) - " . (float)$amount . ") - COALESCE(total_paid,0), 0)
                         WHERE id = " . (int)$loan_id
                    );
                }

                if ($adjustment_type === 'penalty_remove') {
                    mysqli_query(
                        $conn,
                        "UPDATE loans
                         SET penalty_amount = GREATEST(COALESCE(penalty_amount,0) - " . (float)$amount . ", 0),
                             total_payable = GREATEST(COALESCE(total_payable,0) - " . (float)$amount . ", 0),
                             balance = GREATEST((COALESCE(total_payable,0) - " . (float)$amount . ") - COALESCE(total_paid,0), 0)
                         WHERE id = " . (int)$loan_id
                    );
                }

                set_flash('success', 'Waiver/adjustment imehifadhiwa successfully.');
                redirect(url('repayments/waivers_adjustments.php'));
            }

            mysqli_stmt_close($stmt);
        }
    }

    set_flash('danger', 'Imeshindikana kuhifadhi adjustment.');
    redirect(url('repayments/waivers_adjustments.php'));
}

$history = [];
if (has_table($conn, 'waivers_adjustments') && has_table($conn, 'loans')) {
    $sql = "
        SELECT
            w.*,
            l.loan_number
        FROM waivers_adjustments w
        LEFT JOIN loans l ON l.id = w.loan_id
        ORDER BY w.id DESC
    ";
    $res = mysqli_query($conn, $sql);
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $history[] = $row;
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
                <h2>Waivers & Adjustments</h2>
                <p>Waive penalty au adjust balance ya loan.</p>
            </div>

            <?= display_flash(); ?>

            <div class="portal-card mb-4">
                <div class="portal-card-body">
                    <form method="POST">
                        <div class="row g-3">
                            <div class="col-md-5">
                                <label class="form-label">Loan</label>
                                <select name="loan_id" class="form-select" required>
                                    <option value="">Select Loan</option>
                                    <?php foreach ($loans as $loan): ?>
                                        <option value="<?= (int)$loan['id'] ?>">
                                            <?= e((string)($loan['loan_number'] ?? '')) ?> -
                                            <?= e(trim(($loan['first_name'] ?? '') . ' ' . ($loan['middle_name'] ?? '') . ' ' . ($loan['last_name'] ?? ''))) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-3">
                                <label class="form-label">Type</label>
                                <select name="adjustment_type" class="form-select" required>
                                    <option value="">Select Type</option>
                                    <option value="waiver">Waiver</option>
                                    <option value="penalty_remove">Penalty Remove</option>
                                    <option value="balance_adjustment">Balance Adjustment</option>
                                </select>
                            </div>

                            <div class="col-md-2">
                                <label class="form-label">Amount</label>
                                <input type="number" step="0.01" min="0" name="amount" class="form-control" required>
                            </div>

                            <div class="col-md-2">
                                <label class="form-label">Action</label>
                                <button type="submit" class="btn btn-primary w-100">Save</button>
                            </div>

                            <div class="col-12">
                                <label class="form-label">Reason</label>
                                <textarea name="reason" rows="3" class="form-control"></textarea>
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
                                    <th>Type</th>
                                    <th>Amount</th>
                                    <th>Reason</th>
                                    <th>Date</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$history): ?>
                                    <tr>
                                        <td colspan="6" class="text-center text-muted py-4">No adjustments found.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($history as $i => $row): ?>
                                        <tr>
                                            <td><?= $i + 1 ?></td>
                                            <td><?= e((string)($row['loan_number'] ?? '')) ?></td>
                                            <td><?= e((string)($row['adjustment_type'] ?? '')) ?></td>
                                            <td><?= number_format((float)($row['amount'] ?? 0), 2) ?></td>
                                            <td><?= e((string)($row['reason'] ?? '')) ?></td>
                                            <td><?= e((string)($row['created_at'] ?? '')) ?></td>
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