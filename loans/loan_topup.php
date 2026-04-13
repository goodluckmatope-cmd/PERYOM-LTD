<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/audit_log.php';

check_login();

if (
    !hasPermission($conn, 'manage_loans') &&
    !hasPermission($conn, 'approve_loans') &&
    !isAdmin()
) {
    set_flash('danger', 'Huna ruhusa ya kufungua Loan Topup.');
    redirect(url('dashboard.php'));
}

$pageTitle = 'Loan Topup';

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
        $tableSafe  = mysqli_real_escape_string($conn, $table);
        $columnSafe = mysqli_real_escape_string($conn, $column);
        $sql = "SHOW COLUMNS FROM `{$table}` LIKE '{$columnSafe}'";
        $res = mysqli_query($conn, $sql);
        return $res && mysqli_num_rows($res) > 0;
    }
}

if (!function_exists('current_user_id')) {
    function current_user_id(): int
    {
        return (int)($_SESSION['user_id'] ?? 0);
    }
}

$loan_id_prefill = (int)($_GET['loan_id'] ?? 0);
$loans    = [];
$branches = [];
$errors   = [];

if (!has_table($conn, 'loan_topups')) {
    $errors[] = 'Table ya loan_topups haipo bado.';
}

if (has_table($conn, 'branches')) {
    $branchNameCol = table_has_column($conn, 'branches', 'branch_name')
        ? 'branch_name'
        : (table_has_column($conn, 'branches', 'name') ? 'name' : null);

    if ($branchNameCol) {
        $branchSql = "
            SELECT id, `{$branchNameCol}` AS branch_name
            FROM branches
            " . (table_has_column($conn, 'branches', 'status') ? "WHERE LOWER(TRIM(status)) = 'active'" : "") . "
            ORDER BY `{$branchNameCol}` ASC
        ";
        $branchRes = mysqli_query($conn, $branchSql);
        if ($branchRes) {
            while ($row = mysqli_fetch_assoc($branchRes)) {
                $branches[] = $row;
            }
        }
    }
}

if (has_table($conn, 'loans') && has_table($conn, 'customers')) {
    $sql = "
        SELECT 
            l.id,
            l.loan_number,
            COALESCE(l.principal_amount, 0) AS principal_amount,
            COALESCE(l.total_payable, 0) AS total_payable,
            COALESCE(l.balance, 0) AS balance,
            l.loan_status,
            " . (table_has_column($conn, 'loans', 'branch_id') ? "COALESCE(l.branch_id, 0)" : "0") . " AS branch_id,
            " . (table_has_column($conn, 'loans', 'branch_name') ? "COALESCE(l.branch_name, '')" : "''") . " AS branch_name,
            c.first_name,
            c.middle_name,
            c.last_name
        FROM loans l
        LEFT JOIN customers c ON c.id = l.customer_id
        WHERE LOWER(TRIM(l.loan_status)) IN ('approved','active','overdue')
        ORDER BY l.id DESC
    ";
    $res = mysqli_query($conn, $sql);
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $loans[] = $row;
        }
    }
}

$form = [
    'loan_id'      => (string)$loan_id_prefill,
    'branch_id'    => '',
    'topup_amount' => '',
    'topup_date'   => date('Y-m-d'),
    'reason'       => '',
    'notes'        => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form['loan_id']      = trim((string)($_POST['loan_id'] ?? ''));
    $form['branch_id']    = trim((string)($_POST['branch_id'] ?? ''));
    $form['topup_amount'] = trim((string)($_POST['topup_amount'] ?? ''));
    $form['topup_date']   = trim((string)($_POST['topup_date'] ?? date('Y-m-d')));
    $form['reason']       = trim((string)($_POST['reason'] ?? ''));
    $form['notes']        = trim((string)($_POST['notes'] ?? ''));

    $loan_id      = (int)$form['loan_id'];
    $branch_id    = (int)$form['branch_id'];
    $topup_amount = (float)$form['topup_amount'];
    $topup_date   = $form['topup_date'];
    $reason       = $form['reason'];
    $notes        = $form['notes'];
    $created_at   = date('Y-m-d H:i:s');

    if ($loan_id <= 0) {
        $errors[] = 'Chagua loan sahihi.';
    }

    if ($branch_id <= 0) {
        $errors[] = 'Chagua branch.';
    }

    if ($topup_amount <= 0) {
        $errors[] = 'Weka topup amount sahihi.';
    }

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $topup_date)) {
        $errors[] = 'Topup date sio sahihi.';
    }

    $branch_name = '';
    if ($branch_id > 0 && has_table($conn, 'branches')) {
        $branchNameCol = table_has_column($conn, 'branches', 'branch_name')
            ? 'branch_name'
            : (table_has_column($conn, 'branches', 'name') ? 'name' : null);

        if ($branchNameCol) {
            $stmtBranch = mysqli_prepare($conn, "SELECT `{$branchNameCol}` AS branch_name FROM branches WHERE id = ? LIMIT 1");
            if ($stmtBranch) {
                mysqli_stmt_bind_param($stmtBranch, 'i', $branch_id);
                mysqli_stmt_execute($stmtBranch);
                $resBranch = mysqli_stmt_get_result($stmtBranch);
                $rowBranch = $resBranch ? mysqli_fetch_assoc($resBranch) : null;
                mysqli_stmt_close($stmtBranch);

                if (!$rowBranch) {
                    $errors[] = 'Branch uliyochagua haijapatikana.';
                } else {
                    $branch_name = trim((string)$rowBranch['branch_name']);
                }
            }
        }
    }

    $loanExists = false;
    if ($loan_id > 0 && has_table($conn, 'loans')) {
        $stmtLoan = mysqli_prepare($conn, "SELECT id FROM loans WHERE id = ? LIMIT 1");
        if ($stmtLoan) {
            mysqli_stmt_bind_param($stmtLoan, 'i', $loan_id);
            mysqli_stmt_execute($stmtLoan);
            $resLoan = mysqli_stmt_get_result($stmtLoan);
            $loanExists = $resLoan && mysqli_fetch_assoc($resLoan);
            mysqli_stmt_close($stmtLoan);
        }

        if (!$loanExists) {
            $errors[] = 'Loan uliyochagua haijapatikana.';
        }
    }

    if (empty($errors)) {
        $sql = "INSERT INTO loan_topups (
                    loan_id,
                    branch_id,
                    branch_name,
                    topup_amount,
                    topup_date,
                    reason,
                    notes,
                    status,
                    requested_by,
                    created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, 'pending', ?, ?)";

        $stmt = mysqli_prepare($conn, $sql);
        if ($stmt) {
            $userId = current_user_id();

            mysqli_stmt_bind_param(
                $stmt,
                'iisdsssis',
                $loan_id,
                $branch_id,
                $branch_name,
                $topup_amount,
                $topup_date,
                $reason,
                $notes,
                $userId,
                $created_at
            );

            if (mysqli_stmt_execute($stmt)) {
                $topupId = (int)mysqli_insert_id($conn);
                mysqli_stmt_close($stmt);

                if (function_exists('audit_log')) {
                    @audit_log(
                        $conn,
                        $userId,
                        'Loan topup request created',
                        'Topup ID: ' . $topupId .
                        ' | Loan ID: ' . $loan_id .
                        ' | Branch: ' . $branch_name .
                        ' | Amount: ' . number_format($topup_amount, 2)
                    );
                }

                set_flash('success', 'Loan topup request imehifadhiwa successfully kama pending.');
                redirect(url('loans/loan_topup_requests.php'));
            } else {
                $errors[] = 'Imeshindikana kuhifadhi loan topup request.';
                mysqli_stmt_close($stmt);
            }
        } else {
            $errors[] = 'Database query error. Angalia structure ya table loan_topups.';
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
                <h2>Loan Topup</h2>
                <p>Omba topup kwenye mkopo uliopo tayari. Request itaenda pending kusubiri approval.</p>
            </div>

            <?= display_flash(); ?>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                    <strong>Tafadhali rekebisha haya:</strong>
                    <ul style="margin:10px 0 0 18px;">
                        <?php foreach ($errors as $error): ?>
                            <li><?= e($error) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <div class="portal-card">
                <div class="portal-card-body">
                    <form method="POST">
                        <div class="row g-4">
                            <div class="col-12">
                                <h5 class="mb-3" style="color: var(--portal-primary); font-weight:700;">Topup Details</h5>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Select Loan *</label>
                                <select name="loan_id" id="loan_id" class="form-select" required>
                                    <option value="">Select Loan</option>
                                    <?php foreach ($loans as $loan): ?>
                                        <?php
                                            $loanCustomer = trim(($loan['first_name'] ?? '') . ' ' . ($loan['middle_name'] ?? '') . ' ' . ($loan['last_name'] ?? ''));
                                        ?>
                                        <option
                                            value="<?= (int)$loan['id'] ?>"
                                            data-branch-id="<?= e((string)($loan['branch_id'] ?? 0)) ?>"
                                            <?= $form['loan_id'] === (string)$loan['id'] ? 'selected' : '' ?>
                                        >
                                            <?= e((string)($loan['loan_number'] ?? '')) ?> -
                                            <?= e($loanCustomer) ?> -
                                            Principal <?= e(number_format((float)($loan['principal_amount'] ?? 0), 2)) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-3">
                                <label class="form-label">Branch *</label>
                                <select name="branch_id" id="branch_id" class="form-select" required>
                                    <option value="">Select Branch</option>
                                    <?php foreach ($branches as $branch): ?>
                                        <option value="<?= (int)$branch['id'] ?>" <?= $form['branch_id'] === (string)$branch['id'] ? 'selected' : '' ?>>
                                            <?= e((string)$branch['branch_name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-3">
                                <label class="form-label">Topup Amount *</label>
                                <input
                                    type="number"
                                    step="0.01"
                                    min="0.01"
                                    name="topup_amount"
                                    class="form-control"
                                    value="<?= e($form['topup_amount']) ?>"
                                    required
                                >
                            </div>

                            <div class="col-md-3">
                                <label class="form-label">Topup Date *</label>
                                <input
                                    type="date"
                                    name="topup_date"
                                    class="form-control"
                                    value="<?= e($form['topup_date']) ?>"
                                    required
                                >
                            </div>

                            <div class="col-md-9">
                                <label class="form-label">Reason</label>
                                <input
                                    type="text"
                                    name="reason"
                                    class="form-control"
                                    value="<?= e($form['reason']) ?>"
                                    placeholder="Reason for topup"
                                >
                            </div>

                            <div class="col-12">
                                <label class="form-label">Notes</label>
                                <textarea
                                    name="notes"
                                    class="form-control"
                                    rows="3"
                                    placeholder="Additional notes"
                                ><?= e($form['notes']) ?></textarea>
                            </div>
                        </div>

                        <div class="mt-4 d-flex gap-2 flex-wrap">
                            <button type="submit" class="btn btn-primary">Submit Topup Request</button>
                            <a href="<?= e(url('loans/loan_topup_requests.php')) ?>" class="btn btn-light">View Requests</a>
                            <a href="<?= e(url('loans/loan_list.php')) ?>" class="btn btn-light">Back to Loan List</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <?php require_once __DIR__ . '/../includes/footer.php'; ?>
    </div>
</div>

<script>
(function () {
    const loanSelect = document.getElementById('loan_id');
    const branchSelect = document.getElementById('branch_id');

    if (!loanSelect || !branchSelect) return;

    function autoSelectBranch() {
        const option = loanSelect.options[loanSelect.selectedIndex];
        if (!option || !option.value) return;
        if (branchSelect.value) return;

        const branchId = option.dataset.branchId || '';
        if (!branchId) return;

        const found = Array.from(branchSelect.options).find(opt => opt.value === branchId);
        if (found) {
            branchSelect.value = branchId;
        }
    }

    loanSelect.addEventListener('change', autoSelectBranch);
    autoSelectBranch();
})();
</script>