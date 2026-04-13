<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/audit_log.php';

check_login();

if (!isAdmin() && !hasPermission($conn, 'approve_loans')) {
    set_flash('danger', 'Huna ruhusa ya kureject topup.');
    redirect(url('dashboard.php'));
}

$topupId = (int)($_GET['id'] ?? 0);
if ($topupId <= 0) {
    set_flash('danger', 'Topup ID si sahihi.');
    redirect(url('loans/loan_topup_requests.php'));
}

$sql = "SELECT * FROM loan_topups WHERE id = ? LIMIT 1";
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
    $userId = (int)($_SESSION['user_id'] ?? 0);

    $rejectSql = "
        UPDATE loan_topups
        SET status = 'rejected',
            rejected_by = ?,
            action_date = NOW(),
            action_note = ?,
            updated_at = NOW()
        WHERE id = ?
        LIMIT 1
    ";
    $stmtReject = mysqli_prepare($conn, $rejectSql);

    if ($stmtReject) {
        mysqli_stmt_bind_param($stmtReject, 'isi', $userId, $actionNote, $topupId);

        if (mysqli_stmt_execute($stmtReject)) {
            mysqli_stmt_close($stmtReject);

            if (function_exists('audit_log')) {
                @audit_log(
                    $conn,
                    $userId,
                    'Rejected loan topup',
                    'Topup ID: ' . $topupId .
                    ' | Loan ID: ' . (int)$topup['loan_id'] .
                    ' | Amount: ' . number_format((float)$topup['topup_amount'], 2) .
                    ' | Branch: ' . (string)($topup['branch_name'] ?? '')
                );
            }

            set_flash('success', 'Topup request imereject successfully.');
            redirect(url('loans/loan_topup_requests.php'));
        }

        mysqli_stmt_close($stmtReject);
    }

    set_flash('danger', 'Imeshindikana kureject topup.');
    redirect(url('loans/loan_topup_requests.php'));
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="portal-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="portal-main">
        <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

        <div class="portal-content">
            <div class="portal-page-header">
                <h2>Reject Topup</h2>
                <p>Weka sababu ya kureject topup request hii.</p>
            </div>

            <div class="portal-card">
                <div class="portal-card-body">
                    <div class="mb-3"><strong>Loan ID:</strong> <?= (int)$topup['loan_id'] ?></div>
                    <div class="mb-3"><strong>Branch:</strong> <?= htmlspecialchars((string)($topup['branch_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="mb-3"><strong>Topup Amount:</strong> <?= number_format((float)$topup['topup_amount'], 2) ?></div>

                    <form method="POST">
                        <div class="mb-3">
                            <label class="form-label">Reject Note</label>
                            <textarea name="action_note" class="form-control" rows="3" placeholder="Reason for rejection" required></textarea>
                        </div>

                        <button type="submit" class="btn btn-danger">Confirm Reject</button>
                        <a href="<?= htmlspecialchars(url('loans/loan_topup_requests.php'), ENT_QUOTES, 'UTF-8') ?>" class="btn btn-light">Cancel</a>
                    </form>
                </div>
            </div>
        </div>

        <?php require_once __DIR__ . '/../includes/footer.php'; ?>
    </div>
</div>