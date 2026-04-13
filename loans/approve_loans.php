<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/audit_log.php';

check_login();

$pageTitle = 'Approve Loans';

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

if (!function_exists('table_has_column')) {
    function table_has_column(mysqli $conn, string $table, string $column): bool
    {
        $table = mysqli_real_escape_string($conn, $table);
        $column = mysqli_real_escape_string($conn, $column);
        $q = mysqli_query($conn, "SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
        return $q && mysqli_num_rows($q) > 0;
    }
}

if (!hasPermission($conn, 'approve_loans') && !isAdmin()) {
    set_flash('danger', 'Huna ruhusa ya kuapprove loans.');
    redirect(url('dashboard.php'));
}

/*
|--------------------------------------------------------------------------
| HANDLE LOAN APPROVE / REJECT
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_POST['form_type'] ?? '') === 'loan_action')) {
    $loan_id        = (int)($_POST['loan_id'] ?? 0);
    $action         = trim((string)($_POST['action'] ?? ''));
    $reject_reason  = trim((string)($_POST['reject_reason'] ?? ''));
    $approvedAt     = date('Y-m-d H:i:s');

    if ($loan_id <= 0 || !in_array($action, ['approve', 'reject'], true)) {
        set_flash('danger', 'Taarifa za approval si sahihi.');
        redirect(url('loans/approve_loans.php'));
    }

    if (!has_table($conn, 'loans')) {
        set_flash('danger', 'Table ya loans haipo.');
        redirect(url('loans/approve_loans.php'));
    }

    if ($action === 'reject' && $reject_reason === '') {
        set_flash('danger', 'Andika sababu ya kukataa loan.');
        redirect(url('loans/approve_loans.php'));
    }

    $newStatus = $action === 'approve' ? 'approved' : 'rejected';

    $hasRejectReasonCol = table_has_column($conn, 'loans', 'reject_reason');
    $hasApprovedAtCol   = table_has_column($conn, 'loans', 'approved_at');
    $hasApprovedByCol   = table_has_column($conn, 'loans', 'approved_by');

    if ($hasRejectReasonCol && $hasApprovedAtCol && $hasApprovedByCol) {
        $approvedBy = (int)($_SESSION['user_id'] ?? 0);

        $sql = "UPDATE loans 
                SET loan_status = ?, approved_at = ?, approved_by = ?, reject_reason = ?
                WHERE id = ?";

        $stmt = mysqli_prepare($conn, $sql);
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'ssisi', $newStatus, $approvedAt, $approvedBy, $reject_reason, $loan_id);
            if (mysqli_stmt_execute($stmt)) {
                mysqli_stmt_close($stmt);

                if (function_exists('audit_log')) {
                    @audit_log(
                        $conn,
                        (int)($_SESSION['user_id'] ?? 0),
                        ucfirst($action) . ' loan',
                        'Loan ID: ' . $loan_id . ' | Status: ' . $newStatus
                    );
                }

                set_flash('success', 'Loan status imebadilishwa successfully.');
                redirect(url('loans/approve_loans.php'));
            }
            mysqli_stmt_close($stmt);
        }
    } elseif ($hasRejectReasonCol && $hasApprovedAtCol) {
        $sql = "UPDATE loans 
                SET loan_status = ?, approved_at = ?, reject_reason = ?
                WHERE id = ?";

        $stmt = mysqli_prepare($conn, $sql);
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'sssi', $newStatus, $approvedAt, $reject_reason, $loan_id);
            if (mysqli_stmt_execute($stmt)) {
                mysqli_stmt_close($stmt);

                if (function_exists('audit_log')) {
                    @audit_log(
                        $conn,
                        (int)($_SESSION['user_id'] ?? 0),
                        ucfirst($action) . ' loan',
                        'Loan ID: ' . $loan_id . ' | Status: ' . $newStatus
                    );
                }

                set_flash('success', 'Loan status imebadilishwa successfully.');
                redirect(url('loans/approve_loans.php'));
            }
            mysqli_stmt_close($stmt);
        }
    } elseif ($hasApprovedAtCol) {
        $sql = "UPDATE loans 
                SET loan_status = ?, approved_at = ?
                WHERE id = ?";

        $stmt = mysqli_prepare($conn, $sql);
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'ssi', $newStatus, $approvedAt, $loan_id);
            if (mysqli_stmt_execute($stmt)) {
                mysqli_stmt_close($stmt);

                if (function_exists('audit_log')) {
                    @audit_log(
                        $conn,
                        (int)($_SESSION['user_id'] ?? 0),
                        ucfirst($action) . ' loan',
                        'Loan ID: ' . $loan_id . ' | Status: ' . $newStatus
                    );
                }

                set_flash('success', 'Loan status imebadilishwa successfully.');
                redirect(url('loans/approve_loans.php'));
            }
            mysqli_stmt_close($stmt);
        }
    }

    set_flash('danger', 'Imeshindikana kufanya update ya loan.');
    redirect(url('loans/approve_loans.php'));
}

/*
|--------------------------------------------------------------------------
| HANDLE TOPUP APPROVE / REJECT
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_POST['form_type'] ?? '') === 'topup_action')) {
    $topup_id      = (int)($_POST['topup_id'] ?? 0);
    $action        = trim((string)($_POST['action'] ?? ''));
    $action_note   = trim((string)($_POST['action_note'] ?? ''));
    $userId        = (int)($_SESSION['user_id'] ?? 0);

    if ($topup_id <= 0 || !in_array($action, ['approve', 'reject'], true)) {
        set_flash('danger', 'Taarifa za topup action si sahihi.');
        redirect(url('loans/approve_loans.php'));
    }

    if (!has_table($conn, 'loan_topups')) {
        set_flash('danger', 'Table ya loan_topups haipo.');
        redirect(url('loans/approve_loans.php'));
    }

    if ($action === 'reject' && $action_note === '') {
        set_flash('danger', 'Andika sababu ya kukataa topup.');
        redirect(url('loans/approve_loans.php'));
    }

    $topup = null;
    $stmtTopup = mysqli_prepare($conn, "SELECT * FROM loan_topups WHERE id = ? LIMIT 1");
    if ($stmtTopup) {
        mysqli_stmt_bind_param($stmtTopup, 'i', $topup_id);
        mysqli_stmt_execute($stmtTopup);
        $resTopup = mysqli_stmt_get_result($stmtTopup);
        $topup = $resTopup ? mysqli_fetch_assoc($resTopup) : null;
        mysqli_stmt_close($stmtTopup);
    }

    if (!$topup) {
        set_flash('danger', 'Topup request haijapatikana.');
        redirect(url('loans/approve_loans.php'));
    }

    if (strtolower(trim((string)($topup['status'] ?? 'pending'))) !== 'pending') {
        set_flash('danger', 'Topup hii tayari imeshafanyiwa action.');
        redirect(url('loans/approve_loans.php'));
    }

    mysqli_begin_transaction($conn);

    try {
        if ($action === 'approve') {
            $loanId = (int)($topup['loan_id'] ?? 0);
            $amount = (float)($topup['topup_amount'] ?? 0);

            if ($loanId <= 0 || $amount <= 0) {
                throw new Exception('Topup data si sahihi kwa approval.');
            }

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
                throw new Exception('Imeshindikana kuupdate loan baada ya approval ya topup.');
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
                throw new Exception('Imeshindikana kuandaa query ya approval ya topup.');
            }

            mysqli_stmt_bind_param($stmtApprove, 'isi', $userId, $action_note, $topup_id);

            if (!mysqli_stmt_execute($stmtApprove)) {
                throw new Exception('Imeshindikana kuapprove topup.');
            }
            mysqli_stmt_close($stmtApprove);

            if (function_exists('audit_log')) {
                @audit_log(
                    $conn,
                    $userId,
                    'Approved loan topup',
                    'Topup ID: ' . $topup_id .
                    ' | Loan ID: ' . (int)($topup['loan_id'] ?? 0) .
                    ' | Branch: ' . (string)($topup['branch_name'] ?? '') .
                    ' | Amount: ' . number_format((float)($topup['topup_amount'] ?? 0), 2)
                );
            }

            mysqli_commit($conn);
            set_flash('success', 'Topup imeapprove successfully na loan imeongezwa.');
            redirect(url('loans/approve_loans.php'));
        }

        if ($action === 'reject') {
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
            if (!$stmtReject) {
                throw new Exception('Imeshindikana kuandaa query ya rejection ya topup.');
            }

            mysqli_stmt_bind_param($stmtReject, 'isi', $userId, $action_note, $topup_id);

            if (!mysqli_stmt_execute($stmtReject)) {
                throw new Exception('Imeshindikana kureject topup.');
            }
            mysqli_stmt_close($stmtReject);

            if (function_exists('audit_log')) {
                @audit_log(
                    $conn,
                    $userId,
                    'Rejected loan topup',
                    'Topup ID: ' . $topup_id .
                    ' | Loan ID: ' . (int)($topup['loan_id'] ?? 0) .
                    ' | Branch: ' . (string)($topup['branch_name'] ?? '') .
                    ' | Amount: ' . number_format((float)($topup['topup_amount'] ?? 0), 2)
                );
            }

            mysqli_commit($conn);
            set_flash('success', 'Topup request imereject successfully.');
            redirect(url('loans/approve_loans.php'));
        }

        throw new Exception('Action haijatambulika.');
    } catch (Throwable $e) {
        mysqli_rollback($conn);
        set_flash('danger', $e->getMessage());
        redirect(url('loans/approve_loans.php'));
    }
}

/*
|--------------------------------------------------------------------------
| FETCH PENDING LOANS
|--------------------------------------------------------------------------
*/
$rows = [];

if (has_table($conn, 'loans') && has_table($conn, 'customers')) {
    $sql = "SELECT l.*,
                   c.full_name,
                   c.first_name,
                   c.middle_name,
                   c.last_name,
                   c.phone,
                   c.branch,
                   c.national_id,
                   c.occupation,
                   c.photo
            FROM loans l
            LEFT JOIN customers c ON c.id = l.customer_id
            WHERE l.loan_status = 'pending'
            ORDER BY l.id DESC";

    $res = mysqli_query($conn, $sql);
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $rows[] = $row;
        }
    }
}

/*
|--------------------------------------------------------------------------
| FETCH PENDING TOPUPS
|--------------------------------------------------------------------------
*/
$topupRows = [];

if (has_table($conn, 'loan_topups') && has_table($conn, 'loans') && has_table($conn, 'customers')) {
    $sqlTopups = "
        SELECT 
            t.*,
            l.loan_number,
            COALESCE(l.principal_amount, 0) AS current_principal,
            COALESCE(l.total_payable, 0) AS current_total_payable,
            COALESCE(l.balance, 0) AS current_balance,
            c.full_name,
            c.first_name,
            c.middle_name,
            c.last_name,
            c.phone
        FROM loan_topups t
        LEFT JOIN loans l ON l.id = t.loan_id
        LEFT JOIN customers c ON c.id = l.customer_id
        WHERE LOWER(TRIM(t.status)) = 'pending'
        ORDER BY t.id DESC
    ";

    $resTopups = mysqli_query($conn, $sqlTopups);
    if ($resTopups) {
        while ($row = mysqli_fetch_assoc($resTopups)) {
            $topupRows[] = $row;
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>
<style>
    .loan-summary-box {
        background: #f8fafc;
        border: 1px solid #e7edf5;
        border-radius: 14px;
        padding: 12px;
        min-width: 180px;
    }

    .loan-summary-box .label {
        font-size: 11px;
        color: #64748b;
        margin-bottom: 4px;
        text-transform: uppercase;
        font-weight: 700;
    }

    .loan-summary-box .value {
        font-size: 14px;
        color: #0f172a;
        font-weight: 700;
    }

    .customer-mini {
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .customer-mini-avatar {
        width: 42px;
        height: 42px;
        border-radius: 50%;
        background: #0b3a6f;
        color: #fff;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 14px;
        font-weight: 800;
        overflow: hidden;
        flex-shrink: 0;
    }

    .customer-mini-avatar img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }

    .customer-mini-name {
        font-weight: 700;
        color: #0f172a;
    }

    .customer-mini-sub {
        font-size: 12px;
        color: #64748b;
    }

    .doc-link {
        display: inline-block;
        padding: 6px 10px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 700;
        text-decoration: none;
        background: rgba(11,58,111,0.10);
        color: #0b3a6f;
        border: 1px solid rgba(11,58,111,0.14);
        margin: 2px 4px 2px 0;
    }

    .decision-box {
        border: 1px solid #e7edf5;
        border-radius: 14px;
        padding: 14px;
        background: #fff;
    }

    .reject-textarea {
        min-height: 90px;
    }

    .section-divider {
        margin: 26px 0 18px;
        padding: 14px 18px;
        border-radius: 16px;
        background: linear-gradient(135deg, #f8fbff 0%, #f9fff8 100%);
        border: 1px solid #e6eef8;
    }

    .section-divider h4 {
        margin: 0 0 4px;
        font-size: 18px;
        font-weight: 800;
        color: #0f172a;
    }

    .section-divider p {
        margin: 0;
        color: #64748b;
        font-size: 13px;
    }
</style>

<div class="portal-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="portal-main">
        <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

        <div class="portal-content">
            <div class="portal-page-header">
                <h2>Approve Loans</h2>
                <p>Thibitisha au kataa maombi ya mkopo na topup requests baada ya kuangalia taarifa zote muhimu.</p>
            </div>

            <?= display_flash(); ?>

            <div class="portal-card">
                <div class="portal-card-body">

                    <?php if (!$rows): ?>
                        <div class="text-center text-muted py-5">No pending loans found.</div>
                    <?php else: ?>
                        <div class="row g-4">
                            <?php foreach ($rows as $row): ?>
                                <?php
                                    $loanId = (int)($row['id'] ?? 0);
                                    $fullName = trim((string)($row['full_name'] ?? trim(($row['first_name'] ?? '') . ' ' . ($row['middle_name'] ?? '') . ' ' . ($row['last_name'] ?? ''))));
                                    $initial = strtoupper(substr($fullName !== '' ? $fullName : 'C', 0, 1));
                                    $photo = trim((string)($row['photo'] ?? ''));
                                ?>
                                <div class="col-12">
                                    <div class="portal-card" style="border:1px solid #e5edf5;">
                                        <div class="portal-card-body">
                                            <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap mb-3">
                                                <div class="customer-mini">
                                                    <div class="customer-mini-avatar">
                                                        <?php if ($photo !== '' && file_exists(__DIR__ . '/../uploads/customers/' . $photo)): ?>
                                                            <img src="<?= e(url('uploads/customers/' . $photo)) ?>" alt="Customer">
                                                        <?php else: ?>
                                                            <?= e($initial) ?>
                                                        <?php endif; ?>
                                                    </div>
                                                    <div>
                                                        <div class="customer-mini-name"><?= e($fullName) ?></div>
                                                        <div class="customer-mini-sub"><?= e((string)($row['phone'] ?? '')) ?> | <?= e((string)($row['branch'] ?? '')) ?></div>
                                                        <div class="customer-mini-sub">Loan No: <?= e((string)($row['loan_number'] ?? '')) ?></div>
                                                    </div>
                                                </div>

                                                <div>
                                                    <a href="<?= e(url('customers/customer_statement.php?customer_id=' . (int)($row['customer_id'] ?? 0))) ?>" class="btn btn-sm btn-outline-primary">
                                                        View Customer
                                                    </a>
                                                </div>
                                            </div>

                                            <div class="d-flex gap-3 flex-wrap mb-3">
                                                <div class="loan-summary-box">
                                                    <div class="label">Principal</div>
                                                    <div class="value"><?= number_format((float)($row['principal_amount'] ?? 0), 2) ?></div>
                                                </div>

                                                <div class="loan-summary-box">
                                                    <div class="label">Interest Rate</div>
                                                    <div class="value"><?= number_format((float)($row['interest_rate'] ?? 0), 2) ?>%</div>
                                                </div>

                                                <div class="loan-summary-box">
                                                    <div class="label">Total Payable</div>
                                                    <div class="value"><?= number_format((float)($row['total_payable'] ?? 0), 2) ?></div>
                                                </div>

                                                <div class="loan-summary-box">
                                                    <div class="label">Application Date</div>
                                                    <div class="value"><?= e((string)($row['application_date'] ?? '')) ?></div>
                                                </div>

                                                <div class="loan-summary-box">
                                                    <div class="label">Repayment Cycle</div>
                                                    <div class="value"><?= e((string)($row['repayment_cycle'] ?? '')) ?></div>
                                                </div>

                                                <div class="loan-summary-box">
                                                    <div class="label">Duration</div>
                                                    <div class="value"><?= e((string)($row['duration_value'] ?? '')) ?></div>
                                                </div>
                                            </div>

                                            <div class="row g-3 mb-3">
                                                <div class="col-md-4">
                                                    <div class="decision-box">
                                                        <div class="fw-bold mb-2">Collateral</div>
                                                        <div><strong>Name:</strong> <?= e((string)($row['collateral_name'] ?? '')) ?></div>
                                                        <div><strong>Value:</strong> <?= number_format((float)($row['collateral_value'] ?? 0), 2) ?></div>
                                                    </div>
                                                </div>

                                                <div class="col-md-4">
                                                    <div class="decision-box">
                                                        <div class="fw-bold mb-2">Guarantor</div>
                                                        <div><strong>Name:</strong> <?= e((string)($row['guarantor_name'] ?? '')) ?></div>
                                                        <div><strong>Phone:</strong> <?= e((string)($row['guarantor_phone'] ?? '')) ?></div>
                                                    </div>
                                                </div>

                                                <div class="col-md-4">
                                                    <div class="decision-box">
                                                        <div class="fw-bold mb-2">Customer Snapshot</div>
                                                        <div><strong>Occupation:</strong> <?= e((string)($row['occupation'] ?? '')) ?></div>
                                                        <div><strong>NIDA:</strong> <?= e((string)($row['national_id'] ?? '')) ?></div>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="decision-box mb-3">
                                                <div class="fw-bold mb-2">Loan Documents</div>

                                                <?php if (!empty($row['bank_statement_doc'])): ?>
                                                    <a class="doc-link" target="_blank" href="<?= e(url('uploads/loans/' . (string)$row['bank_statement_doc'])) ?>">
                                                        View Bank Statement
                                                    </a>
                                                <?php endif; ?>

                                                <?php if (!empty($row['contract_doc'])): ?>
                                                    <a class="doc-link" target="_blank" href="<?= e(url('uploads/loans/' . (string)$row['contract_doc'])) ?>">
                                                        View Contract
                                                    </a>
                                                <?php endif; ?>

                                                <?php if (!empty($row['other_doc'])): ?>
                                                    <a class="doc-link" target="_blank" href="<?= e(url('uploads/loans/' . (string)$row['other_doc'])) ?>">
                                                        View Other Document
                                                    </a>
                                                <?php endif; ?>

                                                <?php if (empty($row['bank_statement_doc']) && empty($row['contract_doc']) && empty($row['other_doc'])): ?>
                                                    <div class="text-muted">No documents uploaded for this loan.</div>
                                                <?php endif; ?>
                                            </div>

                                            <div class="decision-box mb-3">
                                                <div class="fw-bold mb-2">Loan Notes</div>
                                                <div><?= nl2br(e((string)($row['notes'] ?? ''))) ?></div>
                                            </div>

                                            <div class="row g-3">
                                                <div class="col-md-4">
                                                    <form method="POST">
                                                        <input type="hidden" name="form_type" value="loan_action">
                                                        <input type="hidden" name="loan_id" value="<?= $loanId ?>">
                                                        <input type="hidden" name="action" value="approve">
                                                        <button type="submit" class="btn btn-success w-100">
                                                            Approve Loan
                                                        </button>
                                                    </form>
                                                </div>

                                                <div class="col-md-8">
                                                    <form method="POST">
                                                        <input type="hidden" name="form_type" value="loan_action">
                                                        <input type="hidden" name="loan_id" value="<?= $loanId ?>">
                                                        <input type="hidden" name="action" value="reject">

                                                        <label class="form-label fw-bold">Reason for Rejection</label>
                                                        <textarea name="reject_reason" class="form-control reject-textarea" placeholder="Andika sababu ya kukataa loan hii..."></textarea>

                                                        <div class="mt-2">
                                                            <button type="submit" class="btn btn-danger">
                                                                Reject Loan
                                                            </button>
                                                        </div>
                                                    </form>
                                                </div>
                                            </div>

                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <div class="section-divider">
                        <h4>Pending Topup Requests</h4>
                        <p>Hapa chini utaona topup requests zote zinazosubiri approval au rejection pamoja na branch zao.</p>
                    </div>

                    <?php if (!$topupRows): ?>
                        <div class="text-center text-muted py-4">No pending topup requests found.</div>
                    <?php else: ?>
                        <div class="row g-4">
                            <?php foreach ($topupRows as $topup): ?>
                                <?php
                                    $topupId   = (int)($topup['id'] ?? 0);
                                    $fullName2 = trim((string)($topup['full_name'] ?? trim(($topup['first_name'] ?? '') . ' ' . ($topup['middle_name'] ?? '') . ' ' . ($topup['last_name'] ?? ''))));
                                    $initial2  = strtoupper(substr($fullName2 !== '' ? $fullName2 : 'C', 0, 1));
                                ?>
                                <div class="col-12">
                                    <div class="portal-card" style="border:1px solid #e5edf5;">
                                        <div class="portal-card-body">
                                            <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap mb-3">
                                                <div class="customer-mini">
                                                    <div class="customer-mini-avatar">
                                                        <?= e($initial2) ?>
                                                    </div>
                                                    <div>
                                                        <div class="customer-mini-name"><?= e($fullName2) ?></div>
                                                        <div class="customer-mini-sub"><?= e((string)($topup['phone'] ?? '')) ?> | Branch: <?= e((string)($topup['branch_name'] ?? '')) ?></div>
                                                        <div class="customer-mini-sub">Loan No: <?= e((string)($topup['loan_number'] ?? '')) ?></div>
                                                    </div>
                                                </div>

                                                <div>
                                                    <a href="<?= e(url('customers/customer_statement.php?customer_id=' . (int)($topup['customer_id'] ?? 0))) ?>" class="btn btn-sm btn-outline-primary">
                                                        View Customer
                                                    </a>
                                                </div>
                                            </div>

                                            <div class="d-flex gap-3 flex-wrap mb-3">
                                                <div class="loan-summary-box">
                                                    <div class="label">Current Principal</div>
                                                    <div class="value"><?= number_format((float)($topup['current_principal'] ?? 0), 2) ?></div>
                                                </div>

                                                <div class="loan-summary-box">
                                                    <div class="label">Current Total Payable</div>
                                                    <div class="value"><?= number_format((float)($topup['current_total_payable'] ?? 0), 2) ?></div>
                                                </div>

                                                <div class="loan-summary-box">
                                                    <div class="label">Current Balance</div>
                                                    <div class="value"><?= number_format((float)($topup['current_balance'] ?? 0), 2) ?></div>
                                                </div>

                                                <div class="loan-summary-box">
                                                    <div class="label">Topup Amount</div>
                                                    <div class="value"><?= number_format((float)($topup['topup_amount'] ?? 0), 2) ?></div>
                                                </div>

                                                <div class="loan-summary-box">
                                                    <div class="label">Topup Date</div>
                                                    <div class="value"><?= e((string)($topup['topup_date'] ?? '')) ?></div>
                                                </div>

                                                <div class="loan-summary-box">
                                                    <div class="label">Branch</div>
                                                    <div class="value"><?= e((string)($topup['branch_name'] ?? '')) ?></div>
                                                </div>
                                            </div>

                                            <div class="decision-box mb-3">
                                                <div class="fw-bold mb-2">Topup Reason</div>
                                                <div><?= nl2br(e((string)($topup['reason'] ?? ''))) ?></div>
                                            </div>

                                            <div class="decision-box mb-3">
                                                <div class="fw-bold mb-2">Topup Notes</div>
                                                <div><?= nl2br(e((string)($topup['notes'] ?? ''))) ?></div>
                                            </div>

                                            <div class="row g-3">
                                                <div class="col-md-4">
                                                    <form method="POST">
                                                        <input type="hidden" name="form_type" value="topup_action">
                                                        <input type="hidden" name="topup_id" value="<?= $topupId ?>">
                                                        <input type="hidden" name="action" value="approve">
                                                        <button type="submit" class="btn btn-success w-100">
                                                            Approve Topup
                                                        </button>
                                                    </form>
                                                </div>

                                                <div class="col-md-8">
                                                    <form method="POST">
                                                        <input type="hidden" name="form_type" value="topup_action">
                                                        <input type="hidden" name="topup_id" value="<?= $topupId ?>">
                                                        <input type="hidden" name="action" value="reject">

                                                        <label class="form-label fw-bold">Reason for Rejection</label>
                                                        <textarea name="action_note" class="form-control reject-textarea" placeholder="Andika sababu ya kukataa topup hii..."></textarea>

                                                        <div class="mt-2">
                                                            <button type="submit" class="btn btn-danger">
                                                                Reject Topup
                                                            </button>
                                                        </div>
                                                    </form>
                                                </div>
                                            </div>

                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                </div>
            </div>
        </div>

        <?php require_once __DIR__ . '/../includes/footer.php'; ?>
    </div>
</div>