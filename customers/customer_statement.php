<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
check_login();

$pageTitle = 'Customer Statement';

$customerId = (int)($_GET['customer_id'] ?? 0);
$customer   = null;
$loans      = [];
$repayments = [];
$documents  = [];
$followups  = [];

if (!function_exists('has_table')) {
    function has_table(mysqli $conn, string $table): bool
    {
        $table = mysqli_real_escape_string($conn, $table);
        $sql   = "SHOW TABLES LIKE '{$table}'";
        $res   = mysqli_query($conn, $sql);
        return $res instanceof mysqli_result && mysqli_num_rows($res) > 0;
    }
}

if (!function_exists('table_has_column')) {
    function table_has_column(mysqli $conn, string $table, string $column): bool
    {
        $table  = mysqli_real_escape_string($conn, $table);
        $column = mysqli_real_escape_string($conn, $column);
        $sql    = "SHOW COLUMNS FROM `{$table}` LIKE '{$column}'";
        $res    = mysqli_query($conn, $sql);
        return $res instanceof mysqli_result && mysqli_num_rows($res) > 0;
    }
}

if (!function_exists('safe_fetch_all')) {
    function safe_fetch_all(mysqli $conn, string $sql): array
    {
        $rows = [];
        $res = @mysqli_query($conn, $sql);
        if (!$res instanceof mysqli_result) {
            return $rows;
        }

        while ($row = mysqli_fetch_assoc($res)) {
            $rows[] = $row;
        }

        return $rows;
    }
}

if ($customerId > 0 && has_table($conn, 'customers')) {
    $stmt = mysqli_prepare($conn, "SELECT * FROM customers WHERE id = ? LIMIT 1");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $customerId);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $customer = mysqli_fetch_assoc($res) ?: null;
        mysqli_stmt_close($stmt);
    }
}

if ($customer && has_table($conn, 'loans') && table_has_column($conn, 'loans', 'customer_id')) {
    $loans = safe_fetch_all($conn, "SELECT * FROM loans WHERE customer_id = {$customerId} ORDER BY id DESC");
}

if ($customer && has_table($conn, 'repayments') && table_has_column($conn, 'repayments', 'customer_id')) {
    $repayments = safe_fetch_all($conn, "SELECT * FROM repayments WHERE customer_id = {$customerId} ORDER BY id DESC");
} elseif ($customer && has_table($conn, 'loan_repayments') && table_has_column($conn, 'loan_repayments', 'customer_id')) {
    $repayments = safe_fetch_all($conn, "SELECT * FROM loan_repayments WHERE customer_id = {$customerId} ORDER BY id DESC");
}

if ($customer && has_table($conn, 'customer_documents') && table_has_column($conn, 'customer_documents', 'customer_id')) {
    $documents = safe_fetch_all($conn, "SELECT * FROM customer_documents WHERE customer_id = {$customerId} ORDER BY id DESC");
}

if ($customer && has_table($conn, 'customer_followups') && table_has_column($conn, 'customer_followups', 'customer_id')) {
    $followups = safe_fetch_all($conn, "SELECT * FROM customer_followups WHERE customer_id = {$customerId} ORDER BY id DESC");
}

$totalLoanAmount = 0;
$totalLoanBalance = 0;
$totalRepayments = 0;

foreach ($loans as $loan) {
    $totalLoanAmount += (float)($loan['loan_amount'] ?? $loan['amount'] ?? $loan['principal_amount'] ?? 0);
    $totalLoanBalance += (float)($loan['balance'] ?? $loan['loan_balance'] ?? $loan['outstanding_balance'] ?? 0);
}

foreach ($repayments as $repayment) {
    $totalRepayments += (float)($repayment['amount'] ?? $repayment['payment_amount'] ?? $repayment['paid_amount'] ?? 0);
}

require_once __DIR__ . '/../includes/header.php';
?>
<style>
    .profile-hero {
        padding: 22px;
    }

    .profile-head {
        display: flex;
        gap: 18px;
        align-items: center;
        flex-wrap: wrap;
    }

    .profile-photo {
        width: 110px;
        height: 110px;
        border-radius: 18px;
        object-fit: cover;
        border: 3px solid #e7edf5;
        background: #f8fafc;
    }

    .profile-photo-fallback {
        width: 110px;
        height: 110px;
        border-radius: 18px;
        background: var(--portal-primary);
        color: #fff;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 34px;
        font-weight: 800;
        border: 3px solid #e7edf5;
    }

    .profile-name {
        font-size: 28px;
        font-weight: 800;
        color: var(--portal-primary);
        margin-bottom: 4px;
    }

    .profile-sub {
        color: #64748b;
        font-size: 14px;
        margin-bottom: 2px;
    }

    .stat-box {
        padding: 18px;
        border-radius: 16px;
        border: 1px solid #dbe4ee;
        background: #fff;
        box-shadow: 0 10px 24px rgba(15,23,42,0.04);
        height: 100%;
    }

    .stat-box .label {
        font-size: 12px;
        color: #64748b;
        margin-bottom: 8px;
    }

    .stat-box .value {
        font-size: 24px;
        font-weight: 800;
        color: var(--portal-primary);
    }

    .status-pill {
        display: inline-block;
        padding: 7px 12px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 800;
        text-transform: uppercase;
    }

    .status-active {
        background: rgba(16,185,129,0.12);
        color: #047857;
        border: 1px solid rgba(16,185,129,0.18);
    }

    .status-inactive {
        background: rgba(107,114,128,0.12);
        color: #4b5563;
        border: 1px solid rgba(107,114,128,0.18);
    }

    .status-blocked,
    .status-blacklisted {
        background: rgba(239,68,68,0.12);
        color: #b91c1c;
        border: 1px solid rgba(239,68,68,0.18);
    }

    .statement-tabs {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
        margin-bottom: 18px;
    }

    .statement-tab-btn {
        border: 1px solid #dbe4ee;
        background: #fff;
        color: #475569;
        border-radius: 999px;
        padding: 10px 16px;
        font-size: 13px;
        font-weight: 700;
        cursor: pointer;
        transition: .2s ease;
    }

    .statement-tab-btn.active {
        background: var(--portal-primary);
        color: #fff;
        border-color: var(--portal-primary);
    }

    .statement-tab-pane {
        display: none;
    }

    .statement-tab-pane.active {
        display: block;
    }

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
        letter-spacing: .6px;
    }

    .info-box .value {
        font-size: 14px;
        color: #0f172a;
        font-weight: 700;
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

        .profile-name {
            font-size: 22px;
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
                    <h2>Customer Statement</h2>
                    <p>Profile, guarantor, loans, repayments, documents na follow up notes.</p>
                </div>

                <a href="<?= e(url('customers/customer_list.php')) ?>" class="btn btn-light">
                    Back to Customer List
                </a>
            </div>

            <div class="portal-card mb-4">
                <div class="portal-card-body">
                    <form method="GET" class="row g-2">
                        <div class="col-md-10">
                            <input
                                type="number"
                                name="customer_id"
                                class="form-control"
                                placeholder="Enter Customer ID"
                                value="<?= e((string)$customerId) ?>"
                            >
                        </div>
                        <div class="col-md-2">
                            <button class="btn btn-primary w-100">Load Statement</button>
                        </div>
                    </form>
                </div>
            </div>

            <?php if (!$customer): ?>
                <div class="portal-card">
                    <div class="portal-card-body text-center text-muted py-5">
                        Hakuna customer aliyepatikana. Weka Customer ID sahihi.
                    </div>
                </div>
            <?php else: ?>
                <?php
                    $photo = trim((string)($customer['photo'] ?? ''));
                    $fullName = trim((string)($customer['full_name'] ?? ''));
                    $initial = strtoupper(substr($fullName !== '' ? $fullName : 'C', 0, 1));
                    $statusValue = strtolower((string)($customer['status'] ?? 'active'));

                    $statusClass = match ($statusValue) {
                        'active' => 'status-active',
                        'inactive' => 'status-inactive',
                        'blocked', 'blacklisted' => 'status-blocked',
                        default => 'status-inactive',
                    };
                ?>

                <div class="portal-card mb-4">
                    <div class="profile-hero">
                        <div class="profile-head">
                            <?php if ($photo !== '' && file_exists(__DIR__ . '/../uploads/customers/' . $photo)): ?>
                                <img src="<?= e(url('uploads/customers/' . $photo)) ?>" alt="Customer Photo" class="profile-photo">
                            <?php else: ?>
                                <div class="profile-photo-fallback"><?= e($initial) ?></div>
                            <?php endif; ?>

                            <div>
                                <div class="profile-name"><?= e($fullName) ?></div>
                                <div class="profile-sub"><?= e((string)($customer['phone'] ?? '')) ?><?= !empty($customer['alt_phone']) ? ' / ' . e((string)$customer['alt_phone']) : '' ?></div>
                                <div class="profile-sub"><?= e((string)($customer['email'] ?? '')) ?></div>
                                <div class="profile-sub"><?= e((string)($customer['branch'] ?? '')) ?></div>
                                <div class="mt-2">
                                    <span class="status-pill <?= e($statusClass) ?>">
                                        <?= e((string)($customer['status'] ?? '')) ?>
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-md-4">
                        <div class="stat-box">
                            <div class="label">Total Loan Amount</div>
                            <div class="value"><?= e(money($totalLoanAmount)) ?></div>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="stat-box">
                            <div class="label">Total Repayments</div>
                            <div class="value"><?= e(money($totalRepayments)) ?></div>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="stat-box">
                            <div class="label">Outstanding Balance</div>
                            <div class="value"><?= e(money($totalLoanBalance)) ?></div>
                        </div>
                    </div>
                </div>

                <div class="statement-tabs">
                    <button class="statement-tab-btn active" data-tab="profile">Profile</button>
                    <button class="statement-tab-btn" data-tab="loans">Loans</button>
                    <button class="statement-tab-btn" data-tab="repayments">Repayments</button>
                    <button class="statement-tab-btn" data-tab="documents">Documents</button>
                    <button class="statement-tab-btn" data-tab="followups">Follow Ups</button>
                </div>

                <div class="statement-tab-pane active" id="tab-profile">
                    <div class="portal-card">
                        <div class="portal-card-header">
                            <h5>Customer Profile</h5>
                        </div>
                        <div class="portal-card-body">
                            <div class="info-grid">
                                <div class="info-box">
                                    <div class="label">First Name</div>
                                    <div class="value"><?= e((string)($customer['first_name'] ?? '')) ?></div>
                                </div>

                                <div class="info-box">
                                    <div class="label">Middle Name</div>
                                    <div class="value"><?= e((string)($customer['middle_name'] ?? '')) ?></div>
                                </div>

                                <div class="info-box">
                                    <div class="label">Last Name</div>
                                    <div class="value"><?= e((string)($customer['last_name'] ?? '')) ?></div>
                                </div>

                                <div class="info-box">
                                    <div class="label">Gender</div>
                                    <div class="value"><?= e((string)($customer['gender'] ?? '')) ?></div>
                                </div>

                                <div class="info-box">
                                    <div class="label">Date of Birth</div>
                                    <div class="value"><?= e(formatDate((string)($customer['dob'] ?? ''))) ?></div>
                                </div>

                                <div class="info-box">
                                    <div class="label">NIDA</div>
                                    <div class="value"><?= e((string)($customer['national_id'] ?? '')) ?></div>
                                </div>

                                <div class="info-box">
                                    <div class="label">Region</div>
                                    <div class="value"><?= e((string)($customer['region_name'] ?? '')) ?></div>
                                </div>

                                <div class="info-box">
                                    <div class="label">District</div>
                                    <div class="value"><?= e((string)($customer['district_name'] ?? '')) ?></div>
                                </div>

                                <div class="info-box">
                                    <div class="label">Ward / Village</div>
                                    <div class="value">
                                        <?= e((string)($customer['ward_name'] ?? '')) ?>
                                        <?= !empty($customer['village_name']) ? ' / ' . e((string)$customer['village_name']) : '' ?>
                                    </div>
                                </div>

                                <div class="info-box">
                                    <div class="label">Occupation</div>
                                    <div class="value"><?= e((string)($customer['occupation'] ?? '')) ?></div>
                                </div>

                                <div class="info-box">
                                    <div class="label">Business / Workplace</div>
                                    <div class="value"><?= e((string)($customer['business_name'] ?? '')) ?></div>
                                </div>

                                <div class="info-box">
                                    <div class="label">Address</div>
                                    <div class="value"><?= e((string)($customer['address'] ?? '')) ?></div>
                                </div>

                                <div class="info-box">
                                    <div class="label">Guarantor Name</div>
                                    <div class="value"><?= e((string)($customer['guarantor_name'] ?? '')) ?></div>
                                </div>

                                <div class="info-box">
                                    <div class="label">Guarantor Phone</div>
                                    <div class="value"><?= e((string)($customer['guarantor_phone'] ?? '')) ?></div>
                                </div>

                                <div class="info-box">
                                    <div class="label">Relationship</div>
                                    <div class="value"><?= e((string)($customer['guarantor_relationship'] ?? '')) ?></div>
                                </div>

                                <div class="info-box">
                                    <div class="label">Guarantor NIDA</div>
                                    <div class="value"><?= e((string)($customer['guarantor_nida'] ?? '')) ?></div>
                                </div>

                                <div class="info-box">
                                    <div class="label">Next of Kin</div>
                                    <div class="value"><?= e((string)($customer['next_of_kin_name'] ?? '')) ?></div>
                                </div>

                                <div class="info-box">
                                    <div class="label">Next of Kin Phone</div>
                                    <div class="value"><?= e((string)($customer['next_of_kin_phone'] ?? '')) ?></div>
                                </div>

                                <div class="info-box" style="grid-column: 1 / -1;">
                                    <div class="label">Notes</div>
                                    <div class="value"><?= e((string)($customer['notes'] ?? '')) ?></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="statement-tab-pane" id="tab-loans">
                    <div class="portal-card">
                        <div class="portal-card-header">
                            <h5>Loan History</h5>
                        </div>
                        <div class="portal-card-body">
                            <div class="table-responsive">
                                <table class="table table-hover align-middle">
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
                                            <tr><td colspan="5" class="text-center text-muted">No loan records found.</td></tr>
                                        <?php else: ?>
                                            <?php foreach ($loans as $i => $loan): ?>
                                                <tr>
                                                    <td><?= $i + 1 ?></td>
                                                    <td><?= e(money($loan['loan_amount'] ?? $loan['amount'] ?? $loan['principal_amount'] ?? 0)) ?></td>
                                                    <td><?= e(money($loan['balance'] ?? $loan['loan_balance'] ?? $loan['outstanding_balance'] ?? 0)) ?></td>
                                                    <td><?= e((string)($loan['status'] ?? $loan['loan_status'] ?? '')) ?></td>
                                                    <td><?= e(formatDate((string)($loan['disbursement_date'] ?? $loan['created_at'] ?? $loan['loan_date'] ?? ''))) ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="statement-tab-pane" id="tab-repayments">
                    <div class="portal-card">
                        <div class="portal-card-header">
                            <h5>Repayment History</h5>
                        </div>
                        <div class="portal-card-body">
                            <div class="table-responsive">
                                <table class="table table-hover align-middle">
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
                                            <tr><td colspan="4" class="text-center text-muted">No repayment records found.</td></tr>
                                        <?php else: ?>
                                            <?php foreach ($repayments as $i => $repayment): ?>
                                                <tr>
                                                    <td><?= $i + 1 ?></td>
                                                    <td><?= e(money($repayment['amount'] ?? $repayment['payment_amount'] ?? $repayment['paid_amount'] ?? 0)) ?></td>
                                                    <td><?= e((string)($repayment['payment_method'] ?? $repayment['method'] ?? '')) ?></td>
                                                    <td><?= e(formatDate((string)($repayment['payment_date'] ?? $repayment['created_at'] ?? ''))) ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="statement-tab-pane" id="tab-documents">
                    <div class="portal-card">
                        <div class="portal-card-header">
                            <h5>Customer Documents</h5>
                        </div>
                        <div class="portal-card-body">
                            <div class="table-responsive">
                                <table class="table table-hover align-middle">
                                    <thead>
                                        <tr>
                                            <th>#</th>
                                            <th>Type</th>
                                            <th>File</th>
                                            <th>Uploaded</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (!$documents): ?>
                                            <tr><td colspan="4" class="text-center text-muted">No documents found.</td></tr>
                                        <?php else: ?>
                                            <?php foreach ($documents as $i => $doc): ?>
                                                <tr>
                                                    <td><?= $i + 1 ?></td>
                                                    <td><?= e((string)($doc['document_type'] ?? '')) ?></td>
                                                    <td><?= e((string)($doc['file_name'] ?? '')) ?></td>
                                                    <td><?= e(formatDate((string)($doc['created_at'] ?? ''))) ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="statement-tab-pane" id="tab-followups">
                    <div class="portal-card">
                        <div class="portal-card-header">
                            <h5>Follow Up / Notes</h5>
                        </div>
                        <div class="portal-card-body">
                            <div class="table-responsive">
                                <table class="table table-hover align-middle">
                                    <thead>
                                        <tr>
                                            <th>#</th>
                                            <th>Note</th>
                                            <th>Next Date</th>
                                            <th>Created</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (!$followups): ?>
                                            <tr><td colspan="4" class="text-center text-muted">No follow up notes found.</td></tr>
                                        <?php else: ?>
                                            <?php foreach ($followups as $i => $f): ?>
                                                <tr>
                                                    <td><?= $i + 1 ?></td>
                                                    <td><?= e((string)($f['note'] ?? '')) ?></td>
                                                    <td><?= e(formatDate((string)($f['next_followup_date'] ?? ''))) ?></td>
                                                    <td><?= e(formatDate((string)($f['created_at'] ?? ''))) ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <?php require_once __DIR__ . '/../includes/footer.php'; ?>
    </div>
</div>

<script>
    document.querySelectorAll('.statement-tab-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            const tab = this.getAttribute('data-tab');

            document.querySelectorAll('.statement-tab-btn').forEach(function(b) {
                b.classList.remove('active');
            });

            document.querySelectorAll('.statement-tab-pane').forEach(function(pane) {
                pane.classList.remove('active');
            });

            this.classList.add('active');
            const target = document.getElementById('tab-' + tab);
            if (target) {
                target.classList.add('active');
            }
        });
    });
</script>