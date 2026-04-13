<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
check_login();

$pageTitle = 'Customer History';

$customerId = (int)($_GET['customer_id'] ?? 0);
$customer = null;
$loans = [];
$repayments = [];
$followups = [];

if ($customerId > 0) {
    $stmt = mysqli_prepare($conn, "SELECT * FROM customers WHERE id = ? LIMIT 1");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $customerId);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $customer = mysqli_fetch_assoc($res) ?: null;
        mysqli_stmt_close($stmt);
    }

    $tableCheck = mysqli_query($conn, "SHOW TABLES LIKE 'loans'");
    if ($tableCheck && mysqli_num_rows($tableCheck) > 0) {
        $res = mysqli_query($conn, "SELECT * FROM loans WHERE customer_id = {$customerId} ORDER BY id DESC");
        if ($res) while ($r = mysqli_fetch_assoc($res)) $loans[] = $r;
    }

    $tableCheck = mysqli_query($conn, "SHOW TABLES LIKE 'repayments'");
    if ($tableCheck && mysqli_num_rows($tableCheck) > 0) {
        $res = mysqli_query($conn, "SELECT * FROM repayments WHERE customer_id = {$customerId} ORDER BY id DESC");
        if ($res) while ($r = mysqli_fetch_assoc($res)) $repayments[] = $r;
    }

    $tableCheck = mysqli_query($conn, "SHOW TABLES LIKE 'customer_followups'");
    if ($tableCheck && mysqli_num_rows($tableCheck) > 0) {
        $res = mysqli_query($conn, "SELECT * FROM customer_followups WHERE customer_id = {$customerId} ORDER BY id DESC");
        if ($res) while ($r = mysqli_fetch_assoc($res)) $followups[] = $r;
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
                <h2>Customer History</h2>
                <p>Loan, repayment na follow up history ya customer.</p>
            </div>

            <?php if (!$customer): ?>
                <div class="portal-card">
                    <div class="portal-card-body text-center text-muted py-5">
                        Customer hapatikani.
                    </div>
                </div>
            <?php else: ?>
                <div class="portal-card mb-4">
                    <div class="portal-card-body">
                        <h4 style="color:var(--portal-primary); font-weight:700;"><?= e((string)($customer['full_name'] ?? '')) ?></h4>
                        <div class="text-muted"><?= e((string)($customer['phone'] ?? '')) ?> | <?= e((string)($customer['branch'] ?? '')) ?></div>
                    </div>
                </div>

                <div class="portal-card mb-4">
                    <div class="portal-card-header"><h5>Loan History</h5></div>
                    <div class="portal-card-body">
                        <div class="table-responsive">
                            <table class="table table-bordered">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>Loan Amount</th>
                                        <th>Balance</th>
                                        <th>Status</th>
                                        <th>Date</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!$loans): ?>
                                        <tr><td colspan="5" class="text-center text-muted">No loans found.</td></tr>
                                    <?php else: foreach ($loans as $i => $loan): ?>
                                        <tr>
                                            <td><?= $i + 1 ?></td>
                                            <td><?= e(money($loan['loan_amount'] ?? $loan['amount'] ?? 0)) ?></td>
                                            <td><?= e(money($loan['balance'] ?? $loan['loan_balance'] ?? 0)) ?></td>
                                            <td><?= e((string)($loan['status'] ?? '')) ?></td>
                                            <td><?= e(formatDate((string)($loan['created_at'] ?? $loan['loan_date'] ?? ''))) ?></td>
                                        </tr>
                                    <?php endforeach; endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="portal-card mb-4">
                    <div class="portal-card-header"><h5>Repayment History</h5></div>
                    <div class="portal-card-body">
                        <div class="table-responsive">
                            <table class="table table-bordered">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>Amount</th>
                                        <th>Method</th>
                                        <th>Date</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!$repayments): ?>
                                        <tr><td colspan="4" class="text-center text-muted">No repayments found.</td></tr>
                                    <?php else: foreach ($repayments as $i => $rep): ?>
                                        <tr>
                                            <td><?= $i + 1 ?></td>
                                            <td><?= e(money($rep['amount'] ?? $rep['payment_amount'] ?? 0)) ?></td>
                                            <td><?= e((string)($rep['payment_method'] ?? '')) ?></td>
                                            <td><?= e(formatDate((string)($rep['payment_date'] ?? $rep['created_at'] ?? ''))) ?></td>
                                        </tr>
                                    <?php endforeach; endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="portal-card">
                    <div class="portal-card-header"><h5>Follow Up History</h5></div>
                    <div class="portal-card-body">
                        <div class="table-responsive">
                            <table class="table table-bordered">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>Note</th>
                                        <th>Next Follow Up</th>
                                        <th>Created</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!$followups): ?>
                                        <tr><td colspan="4" class="text-center text-muted">No follow ups found.</td></tr>
                                    <?php else: foreach ($followups as $i => $f): ?>
                                        <tr>
                                            <td><?= $i + 1 ?></td>
                                            <td><?= e((string)($f['note'] ?? '')) ?></td>
                                            <td><?= e(formatDate((string)($f['next_followup_date'] ?? ''))) ?></td>
                                            <td><?= e(formatDate((string)($f['created_at'] ?? ''))) ?></td>
                                        </tr>
                                    <?php endforeach; endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <?php require_once __DIR__ . '/../includes/footer.php'; ?>
    </div>
</div>