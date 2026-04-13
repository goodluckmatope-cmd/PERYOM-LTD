<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/audit_log.php';

check_login();

if (!isAdmin() && !hasPermission($conn, 'approve_loans')) {
    set_flash('danger', 'Huna ruhusa ya kuapprove topup.');
    redirect(url('dashboard.php'));
}

if (!function_exists('table_has_column')) {
    function table_has_column(mysqli $conn, string $table, string $column): bool
    {
        $columnSafe = mysqli_real_escape_string($conn, $column);
        $sql = "SHOW COLUMNS FROM `{$table}` LIKE '{$columnSafe}'";
        $res = mysqli_query($conn, $sql);
        return $res && mysqli_num_rows($res) > 0;
    }
}

$topupId = (int)($_GET['id'] ?? 0);
if ($topupId <= 0) {
    set_flash('danger', 'Topup ID si sahihi.');
    redirect(url('loans/loan_topup_requests.php'));
}

$sql = "
    SELECT *
    FROM loan_topups
    WHERE id = ?
    LIMIT 1
";

$stmt = mysqli_prepare($conn, $sql);
$topup = null;

if ($stmt) {
    mysqli_stmt_bind_param($stmt, 'i', $topupId);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $topup = $res ? mysqli_fetch_assoc($res) : null;
    mysqli_stmt_close($stmt);
}

if (!$topup) {
    set_flash('danger', 'Topup request haijapatikana.');
    redirect(url('loans/loan_topup_requests.php'));
}

if (strtolower(trim((string)$topup['status'])) !== 'pending') {
    set_flash('danger', 'Topup hii tayari imeshafanyiwa action.');
    redirect(url('loans/loan_topup_requests.php'));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $actionNote = trim((string)($_POST['action_note'] ?? ''));
    $loanId = (int)$topup['loan_id'];
    $amount = (float)$topup['topup_amount'];
    $userId = (int)($_SESSION['user_id'] ?? 0);

    mysqli_begin_transaction($conn);

    try {
        $updateLoanParts = [
            'principal_amount = principal_amount + ?',
            'total_payable = total_payable + ?'
        ];

        if (table_has_column($conn, 'loans', 'balance')) {
            $updateLoanParts[] = 'balance = balance + ?';
            $loanSql = "UPDATE loans SET " . implode(', ', $updateLoanParts) . " WHERE id = ? LIMIT 1";
            $stmtLoan = mysqli_prepare($conn, $loanSql);
            if (!$stmtLoan) {
                throw new Exception('Imeshindikana kuandaa query ya kuupdate loan.');
            }
            mysqli_stmt_bind_param($stmtLoan, 'dddi', $amount, $amount, $amount, $loanId);
        } else {
            $loanSql = "UPDATE loans SET " . implode(', ', $updateLoanParts) . " WHERE id = ? LIMIT 1";
            $stmtLoan = mysqli_prepare($conn, $loanSql);
            if (!$stmtLoan) {
                throw new Exception('Imeshindikana kuandaa query ya kuupdate loan.');
            }
            mysqli_stmt_bind_param($stmtLoan, 'ddi', $amount, $amount, $loanId);
        }

        if (!mysqli_stmt_execute($stmtLoan)) {
            throw new Exception('Imeshindikana kuupdate loan baada ya approval.');
        }
        mysqli_stmt_close($stmtLoan);

        $approveSql = "
            UPDATE loan_topups
            SET status = 'approved',
                approved_by = ?,
                action_date = NOW(),
                action_note = ?,
                updated_at = NOW()
            WHERE id = ?
            LIMIT 1
        ";
        $stmtApprove = mysqli_prepare($conn, $approveSql);
        if (!$stmtApprove) {
            throw new Exception('Imeshindikana kuandaa query ya approval.');
        }
        mysqli_stmt_bind_param($stmtApprove, 'isi', $userId, $actionNote, $topupId);

        if (!mysqli_stmt_execute($stmtApprove)) {
            throw new Exception('Imeshindikana kuapprove topup.');
        }
        mysqli_stmt_close($stmtApprove);

        if (function_exists('audit_log')) {
            @audit_log(
                $conn,
                $userId,
                'Approved loan topup',
                'Topup ID: ' . $topupId .
                ' | Loan ID: ' . $loanId .
                ' | Amount: ' . number_format($amount, 2) .
                ' | Branch: ' . (string)($topup['branch_name'] ?? '')
            );
        }

        mysqli_commit($conn);
        set_flash('success', 'Topup imeapprove successfully na loan imeongezwa.');
        redirect(url('loans/loan_topup_requests.php'));
    } catch (Throwable $e) {
        mysqli_rollback($conn);
        set_flash('danger', $e->getMessage());
        redirect(url('loans/loan_topup_requests.php'));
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
                <h2>Approve Topup</h2>
                <p>Thibitisha approval ya topup request hii.</p>
            </div>

            <div class="portal-card">
                <div class="portal-card-body">
                    <div class="mb-3"><strong>Loan ID:</strong> <?= (int)$topup['loan_id'] ?></div>
                    <div class="mb-3"><strong>Branch:</strong> <?= htmlspecialchars((string)($topup['branch_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="mb-3"><strong>Topup Amount:</strong> <?= number_format((float)$topup['topup_amount'], 2) ?></div>
                    <div class="mb-3"><strong>Reason:</strong> <?= htmlspecialchars((string)($topup['reason'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>

                    <form method="POST">
                        <div class="mb-3">
                            <label class="form-label">Approval Note</label>
                            <textarea name="action_note" class="form-control" rows="3" placeholder="Optional note"></textarea>
                        </div>

                        <button type="submit" class="btn btn-success">Confirm Approve</button>
                        <a href="<?= htmlspecialchars(url('loans/loan_topup_requests.php'), ENT_QUOTES, 'UTF-8') ?>" class="btn btn-light">Cancel</a>
                    </form>
                </div>
            </div>
        </div>

        <?php require_once __DIR__ . '/../includes/footer.php'; ?>
    </div>
</div>