<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/permissions.php';

check_login();

if (
    !hasPermission($conn, 'manage_loans') &&
    !hasPermission($conn, 'approve_loans') &&
    !isAdmin()
) {
    set_flash('danger', 'Huna ruhusa ya kuona topup requests.');
    redirect(url('dashboard.php'));
}

$pageTitle = 'Loan Topup Requests';

if (!function_exists('e')) {
    function e($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

$rows = [];

if (function_exists('has_table') ? has_table($conn, 'loan_topups') : true) {
    $sql = "
        SELECT 
            t.*,
            l.loan_number,
            COALESCE(c.first_name, '') AS first_name,
            COALESCE(c.last_name, '') AS last_name
        FROM loan_topups t
        LEFT JOIN loans l ON l.id = t.loan_id
        LEFT JOIN customers c ON c.id = l.customer_id
        ORDER BY t.id DESC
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
                <h2>Loan Topup Requests</h2>
                <p>Ona requests zote za topup pamoja na status zake.</p>
            </div>

            <?= display_flash(); ?>

            <div class="portal-card">
                <div class="portal-card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover">
                            <thead class="table-light">
                                <tr>
                                    <th>#</th>
                                    <th>Loan No</th>
                                    <th>Customer</th>
                                    <th>Branch</th>
                                    <th>Amount</th>
                                    <th>Date</th>
                                    <th>Status</th>
                                    <th>Reason</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($rows)): ?>
                                    <tr>
                                        <td colspan="9" class="text-center text-muted">Hakuna topup requests bado.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($rows as $i => $row): ?>
                                        <?php
                                            $status = strtolower(trim((string)($row['status'] ?? 'pending')));
                                            $badge = 'secondary';
                                            if ($status === 'pending') $badge = 'warning';
                                            elseif ($status === 'approved') $badge = 'success';
                                            elseif ($status === 'rejected') $badge = 'danger';
                                        ?>
                                        <tr>
                                            <td><?= $i + 1 ?></td>
                                            <td><?= e((string)($row['loan_number'] ?? '')) ?></td>
                                            <td><?= e(trim((string)($row['first_name'] ?? '') . ' ' . (string)($row['last_name'] ?? ''))) ?></td>
                                            <td><?= e((string)($row['branch_name'] ?? '')) ?></td>
                                            <td><?= e(number_format((float)($row['topup_amount'] ?? 0), 2)) ?></td>
                                            <td><?= e((string)($row['topup_date'] ?? '')) ?></td>
                                            <td><span class="badge bg-<?= e($badge) ?>"><?= e(ucfirst($status)) ?></span></td>
                                            <td><?= e((string)($row['reason'] ?? '')) ?></td>
                                            <td>
                                                <?php if ($status === 'pending' && (isAdmin() || hasPermission($conn, 'approve_loans'))): ?>
                                                    <a href="<?= e(url('loans/approve_topup.php?id=' . (int)$row['id'])) ?>" class="btn btn-sm btn-success">Approve</a>
                                                    <a href="<?= e(url('loans/reject_topup.php?id=' . (int)$row['id'])) ?>" class="btn btn-sm btn-danger">Reject</a>
                                                <?php else: ?>
                                                    <span class="text-muted">No Action</span>
                                                <?php endif; ?>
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