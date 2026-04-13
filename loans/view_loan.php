<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
check_login();

$pageTitle = 'View Loan';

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
        $table  = mysqli_real_escape_string($conn, $table);
        $column = mysqli_real_escape_string($conn, $column);
        $q = mysqli_query($conn, "SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
        return $q && mysqli_num_rows($q) > 0;
    }
}

$id = (int)($_GET['id'] ?? 0);
$loan = null;

if ($id <= 0) {
    set_flash('danger', 'Loan ID si sahihi.');
    redirect(url('loans/loan_list.php'));
}

if (!has_table($conn, 'loans')) {
    set_flash('danger', 'Table ya loans haipo.');
    redirect(url('loans/loan_list.php'));
}

$hasUsers = has_table($conn, 'users');
$hasApprovedBy = table_has_column($conn, 'loans', 'approved_by');

$selectApprovedBy = ($hasUsers && $hasApprovedBy)
    ? ", u.full_name AS approved_by_name"
    : ", '' AS approved_by_name";

$joinUsers = ($hasUsers && $hasApprovedBy)
    ? " LEFT JOIN users u ON u.id = l.approved_by "
    : "";

$sql = "SELECT l.*,
               c.full_name,
               c.first_name,
               c.middle_name,
               c.last_name,
               c.phone,
               c.email,
               c.branch,
               c.national_id,
               c.occupation,
               c.business_name,
               c.photo
               {$selectApprovedBy}
        FROM loans l
        LEFT JOIN customers c ON c.id = l.customer_id
        {$joinUsers}
        WHERE l.id = ?
        LIMIT 1";

$stmt = mysqli_prepare($conn, $sql);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $loan = mysqli_fetch_assoc($res) ?: null;
    mysqli_stmt_close($stmt);
}

if (!$loan) {
    set_flash('danger', 'Loan hapatikani.');
    redirect(url('loans/loan_list.php'));
}

require_once __DIR__ . '/../includes/header.php';
?>
<style>
    .info-grid {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 14px;
    }

    .info-box {
        background: #f8fafc;
        border: 1px solid #e7edf5;
        border-radius: 14px;
        padding: 14px;
    }

    .info-box .label {
        font-size: 11px;
        color: #64748b;
        margin-bottom: 6px;
        text-transform: uppercase;
        font-weight: 700;
    }

    .info-box .value {
        font-size: 14px;
        color: #0f172a;
        font-weight: 700;
    }

    .doc-link {
        display: inline-block;
        padding: 8px 12px;
        border-radius: 999px;
        font-size: 12px;
        font-weight: 700;
        text-decoration: none;
        background: rgba(11,58,111,0.10);
        color: #0b3a6f;
        border: 1px solid rgba(11,58,111,0.14);
        margin: 4px 8px 4px 0;
    }

    .loan-status {
        display: inline-block;
        padding: 7px 12px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 800;
        text-transform: uppercase;
    }

    .status-pending {
        background: rgba(245, 158, 11, 0.12);
        color: #b45309;
        border: 1px solid rgba(245, 158, 11, 0.18);
    }

    .status-approved,
    .status-active {
        background: rgba(16, 185, 129, 0.12);
        color: #047857;
        border: 1px solid rgba(16, 185, 129, 0.18);
    }

    .status-rejected {
        background: rgba(239, 68, 68, 0.12);
        color: #b91c1c;
        border: 1px solid rgba(239, 68, 68, 0.18);
    }

    .status-overdue {
        background: rgba(249, 115, 22, 0.12);
        color: #c2410c;
        border: 1px solid rgba(249, 115, 22, 0.18);
    }

    .status-closed {
        background: rgba(107, 114, 128, 0.12);
        color: #4b5563;
        border: 1px solid rgba(107, 114, 128, 0.18);
    }

    @media (max-width: 991px) {
        .info-grid {
            grid-template-columns: 1fr 1fr;
        }
    }

    @media (max-width: 575px) {
        .info-grid {
            grid-template-columns: 1fr;
        }
    }
</style>

<div class="portal-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="portal-main">
        <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

        <div class="portal-content">
            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                <div class="portal-page-header mb-0">
                    <h2>View Loan</h2>
                    <p>Angalia taarifa zote za mkopo, customer, documents na approval.</p>
                </div>

                <div class="d-flex gap-2 flex-wrap">
                    <a href="<?= e(url('customers/customer_statement.php?customer_id=' . (int)($loan['customer_id'] ?? 0))) ?>" class="btn btn-outline-primary">
                        View Customer
                    </a>
                    <a href="<?= e(url('loans/loan_list.php')) ?>" class="btn btn-light">
                        Back to Loan List
                    </a>
                </div>
            </div>

            <?php
                $loanStatus = strtolower((string)($loan['loan_status'] ?? 'pending'));
                $statusClass = match ($loanStatus) {
                    'pending' => 'status-pending',
                    'approved', 'active' => 'status-approved',
                    'rejected' => 'status-rejected',
                    'overdue' => 'status-overdue',
                    'closed' => 'status-closed',
                    default => 'status-pending',
                };
            ?>

            <div class="portal-card mb-4">
                <div class="portal-card-body">
                    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3">
                        <div>
                            <h4 style="margin-bottom:6px; color:var(--portal-primary); font-weight:800;">
                                <?= e((string)($loan['loan_number'] ?? '')) ?>
                            </h4>
                            <div><strong>Customer:</strong> <?= e(trim((string)($loan['full_name'] ?? trim(($loan['first_name'] ?? '') . ' ' . ($loan['middle_name'] ?? '') . ' ' . ($loan['last_name'] ?? ''))))) ?></div>
                            <div><strong>Phone:</strong> <?= e((string)($loan['phone'] ?? '')) ?></div>
                            <div><strong>Branch:</strong> <?= e((string)($loan['branch'] ?? '')) ?></div>
                        </div>

                        <div>
                            <span class="loan-status <?= e($statusClass) ?>">
                                <?= e((string)($loan['loan_status'] ?? '')) ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="portal-card mb-4">
                <div class="portal-card-header">
                    <h5>Loan Details</h5>
                </div>
                <div class="portal-card-body">
                    <div class="info-grid">
                        <div class="info-box">
                            <div class="label">Principal Amount</div>
                            <div class="value"><?= number_format((float)($loan['principal_amount'] ?? 0), 2) ?></div>
                        </div>

                        <div class="info-box">
                            <div class="label">Interest Rate</div>
                            <div class="value"><?= number_format((float)($loan['interest_rate'] ?? 0), 2) ?>%</div>
                        </div>

                        <div class="info-box">
                            <div class="label">Total Payable</div>
                            <div class="value"><?= number_format((float)($loan['total_payable'] ?? 0), 2) ?></div>
                        </div>

                        <div class="info-box">
                            <div class="label">Application Date</div>
                            <div class="value"><?= e((string)($loan['application_date'] ?? '')) ?></div>
                        </div>

                        <div class="info-box">
                            <div class="label">First Due Date</div>
                            <div class="value"><?= e((string)($loan['first_due_date'] ?? '')) ?></div>
                        </div>

                        <div class="info-box">
                            <div class="label">Repayment Cycle</div>
                            <div class="value"><?= e((string)($loan['repayment_cycle'] ?? '')) ?></div>
                        </div>

                        <div class="info-box">
                            <div class="label">Duration</div>
                            <div class="value"><?= e((string)($loan['duration_value'] ?? '')) ?></div>
                        </div>

                        <div class="info-box">
                            <div class="label">Collateral Name</div>
                            <div class="value"><?= e((string)($loan['collateral_name'] ?? '')) ?></div>
                        </div>

                        <div class="info-box">
                            <div class="label">Collateral Value</div>
                            <div class="value"><?= number_format((float)($loan['collateral_value'] ?? 0), 2) ?></div>
                        </div>

                        <div class="info-box">
                            <div class="label">Guarantor Name</div>
                            <div class="value"><?= e((string)($loan['guarantor_name'] ?? '')) ?></div>
                        </div>

                        <div class="info-box">
                            <div class="label">Guarantor Phone</div>
                            <div class="value"><?= e((string)($loan['guarantor_phone'] ?? '')) ?></div>
                        </div>

                        <div class="info-box">
                            <div class="label">Approved By</div>
                            <div class="value">
                                <?= !empty($loan['approved_by_name']) ? e((string)$loan['approved_by_name']) . ' (Admin)' : 'Not yet approved' ?>
                            </div>
                        </div>

                        <div class="info-box">
                            <div class="label">Approved At</div>
                            <div class="value"><?= e((string)($loan['approved_at'] ?? '')) ?></div>
                        </div>

                        <div class="info-box" style="grid-column: 1 / -1;">
                            <div class="label">Notes</div>
                            <div class="value"><?= nl2br(e((string)($loan['notes'] ?? ''))) ?></div>
                        </div>

                        <div class="info-box" style="grid-column: 1 / -1;">
                            <div class="label">Reject Reason</div>
                            <div class="value"><?= e((string)($loan['reject_reason'] ?? '')) ?></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="portal-card">
                <div class="portal-card-header">
                    <h5>Loan Documents</h5>
                </div>
                <div class="portal-card-body">
                    <?php if (!empty($loan['bank_statement_doc'])): ?>
                        <a class="doc-link" target="_blank" href="<?= e(url('uploads/loans/' . (string)$loan['bank_statement_doc'])) ?>">
                            View Bank Statement
                        </a>
                    <?php endif; ?>

                    <?php if (!empty($loan['contract_doc'])): ?>
                        <a class="doc-link" target="_blank" href="<?= e(url('uploads/loans/' . (string)$loan['contract_doc'])) ?>">
                            View Contract
                        </a>
                    <?php endif; ?>

                    <?php if (!empty($loan['other_doc'])): ?>
                        <a class="doc-link" target="_blank" href="<?= e(url('uploads/loans/' . (string)$loan['other_doc'])) ?>">
                            View Other Document
                        </a>
                    <?php endif; ?>

                    <?php if (empty($loan['bank_statement_doc']) && empty($loan['contract_doc']) && empty($loan['other_doc'])): ?>
                        <div class="text-muted">No loan documents uploaded.</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <?php require_once __DIR__ . '/../includes/footer.php'; ?>
    </div>
</div>