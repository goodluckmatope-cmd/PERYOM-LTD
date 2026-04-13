<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
check_login();

$pageTitle = 'Apply Loan';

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

if (!function_exists('has_column')) {
    function has_column(mysqli $conn, string $table, string $column): bool
    {
        $tableSafe  = mysqli_real_escape_string($conn, $table);
        $columnSafe = mysqli_real_escape_string($conn, $column);
        $sql = "SHOW COLUMNS FROM `{$tableSafe}` LIKE '{$columnSafe}'";
        $res = mysqli_query($conn, $sql);
        return $res && mysqli_num_rows($res) > 0;
    }
}

if (!function_exists('upload_loan_document')) {
    function upload_loan_document(string $fieldName, string $prefix): ?string
    {
        if (!isset($_FILES[$fieldName]) || !is_array($_FILES[$fieldName])) {
            return null;
        }

        $file = $_FILES[$fieldName];

        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return null;
        }

        $allowed = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx'];
        $original = (string)($file['name'] ?? '');
        $tmpPath  = (string)($file['tmp_name'] ?? '');
        $ext      = strtolower(pathinfo($original, PATHINFO_EXTENSION));

        if (!in_array($ext, $allowed, true)) {
            return null;
        }

        $uploadDir = __DIR__ . '/../uploads/loans/';
        if (!is_dir($uploadDir)) {
            @mkdir($uploadDir, 0777, true);
        }

        if (!is_dir($uploadDir)) {
            return null;
        }

        $newName = $prefix . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $dest = $uploadDir . $newName;

        if (!move_uploaded_file($tmpPath, $dest)) {
            return null;
        }

        return $newName;
    }
}

$customers = [];
$loanProducts = [];

if (has_table($conn, 'customers')) {
    $sqlCustomers = "SELECT id, first_name, middle_name, last_name, phone FROM customers ORDER BY id DESC";
    $resCustomers = mysqli_query($conn, $sqlCustomers);
    if ($resCustomers) {
        while ($row = mysqli_fetch_assoc($resCustomers)) {
            $customers[] = $row;
        }
    }
}

if (has_table($conn, 'loan_products')) {
    $sqlProducts = "SELECT id, product_name, interest_rate, duration_value, duration_type FROM loan_products ORDER BY id DESC";
    $resProducts = mysqli_query($conn, $sqlProducts);
    if ($resProducts) {
        while ($row = mysqli_fetch_assoc($resProducts)) {
            $loanProducts[] = $row;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $customer_id       = (int)($_POST['customer_id'] ?? 0);
    $loan_product_id   = (int)($_POST['loan_product_id'] ?? 0);
    $principal_amount  = (float)($_POST['principal_amount'] ?? 0);
    $interest_rate     = (float)($_POST['interest_rate'] ?? 0);
    $duration_value    = (int)($_POST['duration_value'] ?? 0);
    $repayment_cycle   = trim((string)($_POST['repayment_cycle'] ?? ''));
    $application_date  = trim((string)($_POST['application_date'] ?? date('Y-m-d')));
    $first_due_date    = trim((string)($_POST['first_due_date'] ?? ''));
    $collateral_name   = trim((string)($_POST['collateral_name'] ?? ''));
    $collateral_value  = (float)($_POST['collateral_value'] ?? 0);
    $guarantor_name    = trim((string)($_POST['guarantor_name'] ?? ''));
    $guarantor_phone   = trim((string)($_POST['guarantor_phone'] ?? ''));
    $notes             = trim((string)($_POST['notes'] ?? ''));
    $branch            = trim((string)($_POST['branch'] ?? ''));
    $branch_name       = trim((string)($_POST['branch_name'] ?? ''));
    $branch_id         = (int)($_POST['branch_id'] ?? 0);
    $created_at        = date('Y-m-d H:i:s');

    if ($customer_id <= 0 || $principal_amount <= 0 || $interest_rate < 0 || $duration_value <= 0 || $repayment_cycle === '') {
        set_flash('danger', 'Jaza taarifa zote muhimu za mkopo.');
        redirect(url('loans/apply_loan.php'));
    }

    if ($first_due_date === '') {
        $first_due_date = $application_date;
    }

    if (!has_table($conn, 'loans')) {
        set_flash('danger', 'Table ya loans haipo bado.');
        redirect(url('loans/apply_loan.php'));
    }

    $bank_statement_doc = upload_loan_document('bank_statement_doc', 'bank_statement');
    $contract_doc       = upload_loan_document('contract_doc', 'contract');
    $other_doc          = upload_loan_document('other_doc', 'other_doc');

    if (
        (isset($_FILES['bank_statement_doc']) && ($_FILES['bank_statement_doc']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE && $bank_statement_doc === null) ||
        (isset($_FILES['contract_doc']) && ($_FILES['contract_doc']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE && $contract_doc === null) ||
        (isset($_FILES['other_doc']) && ($_FILES['other_doc']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE && $other_doc === null)
    ) {
        set_flash('danger', 'Moja ya document imeshindikana ku-upload au file type hairuhusiwi.');
        redirect(url('loans/apply_loan.php'));
    }

    $loan_number     = 'LN-' . date('Ymd') . '-' . random_int(1000, 9999);
    $total_interest  = ($principal_amount * $interest_rate / 100);
    $total_payable   = $principal_amount + $total_interest;
    $installment_amt = $duration_value > 0 ? ($total_payable / $duration_value) : 0;
    $loan_status     = 'pending';

    $branchFinal     = $branch !== '' ? $branch : $branch_name;
    $branchNameFinal = $branch_name !== '' ? $branch_name : $branch;

    $fields = [
        'loan_number',
        'customer_id',
        'loan_product_id',
        'principal_amount',
        'interest_rate',
        'duration_value',
        'repayment_cycle',
        'application_date',
        'first_due_date',
        'collateral_name',
        'collateral_value',
        'guarantor_name',
        'guarantor_phone',
        'notes',
        'total_interest',
        'total_payable',
        'loan_status',
        'created_at'
    ];

    $types = 'siiddissssdssddsss';

    $values = [
        $loan_number,
        $customer_id,
        $loan_product_id,
        $principal_amount,
        $interest_rate,
        $duration_value,
        $repayment_cycle,
        $application_date,
        $first_due_date,
        $collateral_name,
        $collateral_value,
        $guarantor_name,
        $guarantor_phone,
        $notes,
        $total_interest,
        $total_payable,
        $loan_status,
        $created_at
    ];

    if (has_column($conn, 'loans', 'branch')) {
        $fields[] = 'branch';
        $types   .= 's';
        $values[] = $branchFinal;
    }

    if (has_column($conn, 'loans', 'branch_name')) {
        $fields[] = 'branch_name';
        $types   .= 's';
        $values[] = $branchNameFinal;
    }

    if (has_column($conn, 'loans', 'branch_id')) {
        $fields[] = 'branch_id';
        $types   .= 'i';
        $values[] = $branch_id;
    }

    if (has_column($conn, 'loans', 'bank_statement_doc')) {
        $fields[] = 'bank_statement_doc';
        $types   .= 's';
        $values[] = $bank_statement_doc;
    }

    if (has_column($conn, 'loans', 'contract_doc')) {
        $fields[] = 'contract_doc';
        $types   .= 's';
        $values[] = $contract_doc;
    }

    if (has_column($conn, 'loans', 'other_doc')) {
        $fields[] = 'other_doc';
        $types   .= 's';
        $values[] = $other_doc;
    }

    if (has_column($conn, 'loans', 'installment_amount')) {
        $fields[] = 'installment_amount';
        $types   .= 'd';
        $values[] = $installment_amt;
    }

    $placeholders = implode(', ', array_fill(0, count($fields), '?'));
    $fieldSql = implode(', ', $fields);

    $sql = "INSERT INTO loans ({$fieldSql}) VALUES ({$placeholders})";
    $stmt = mysqli_prepare($conn, $sql);

    if (!$stmt) {
        set_flash('danger', 'Database query error. Angalia structure ya table loans.');
        redirect(url('loans/apply_loan.php'));
    }

    mysqli_stmt_bind_param($stmt, $types, ...$values);

    if (!mysqli_stmt_execute($stmt)) {
        $error = mysqli_stmt_error($stmt);
        mysqli_stmt_close($stmt);
        set_flash('danger', 'Imeshindikana kuhifadhi loan application. ' . $error);
        redirect(url('loans/apply_loan.php'));
    }

    $loan_id = (int)mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if ($loan_id > 0 && has_table($conn, 'repayment_schedule')) {
        $remaining = round($total_payable, 2);
        $perInstallment = round($installment_amt, 2);

        $baseDate = new DateTime($first_due_date !== '' ? $first_due_date : $application_date);

        for ($i = 1; $i <= $duration_value; $i++) {
            if ($i === 1) {
                $dueDate = clone $baseDate;
            } else {
                $dueDate = clone $baseDate;
                if ($repayment_cycle === 'daily') {
                    $dueDate->modify('+' . ($i - 1) . ' day');
                } elseif ($repayment_cycle === 'weekly') {
                    $dueDate->modify('+' . ($i - 1) . ' week');
                } else {
                    $dueDate->modify('+' . ($i - 1) . ' month');
                }
            }

            $expectedAmount = ($i === $duration_value) ? round($remaining, 2) : $perInstallment;
            $remaining = round($remaining - $expectedAmount, 2);
            if ($remaining < 0) {
                $remaining = 0;
            }

            $scheduleFields = [
                'loan_id',
                'installment_no',
                'due_date',
                'expected_amount',
                'amount_paid',
                'balance',
                'status',
                'created_at'
            ];

            $scheduleTypes = 'iisdddss';
            $zeroPaid = 0.00;
            $status = 'Unpaid';
            $dueDateStr = $dueDate->format('Y-m-d');

            $scheduleValues = [
                $loan_id,
                $i,
                $dueDateStr,
                $expectedAmount,
                $zeroPaid,
                $expectedAmount,
                $status,
                $created_at
            ];

            if (has_column($conn, 'repayment_schedule', 'branch')) {
                $scheduleFields[] = 'branch';
                $scheduleTypes   .= 's';
                $scheduleValues[] = $branchFinal;
            }

            if (has_column($conn, 'repayment_schedule', 'branch_name')) {
                $scheduleFields[] = 'branch_name';
                $scheduleTypes   .= 's';
                $scheduleValues[] = $branchNameFinal;
            }

            if (has_column($conn, 'repayment_schedule', 'branch_id')) {
                $scheduleFields[] = 'branch_id';
                $scheduleTypes   .= 'i';
                $scheduleValues[] = $branch_id;
            }

            $schedulePlaceholders = implode(', ', array_fill(0, count($scheduleFields), '?'));
            $scheduleSql = "INSERT INTO repayment_schedule (" . implode(', ', $scheduleFields) . ") VALUES ({$schedulePlaceholders})";

            $scheduleStmt = mysqli_prepare($conn, $scheduleSql);
            if ($scheduleStmt) {
                mysqli_stmt_bind_param($scheduleStmt, $scheduleTypes, ...$scheduleValues);
                mysqli_stmt_execute($scheduleStmt);
                mysqli_stmt_close($scheduleStmt);
            }
        }
    }

    set_flash('success', 'Loan application imehifadhiwa successfully pamoja na calculator preview na branch.');
    redirect(url('loans/loan_list.php'));
}

require_once __DIR__ . '/../includes/header.php';
?>
<style>
    .calc-card {
        border: 1px solid rgba(15, 23, 42, 0.08);
        border-radius: 16px;
        background: #fff;
        box-shadow: 0 10px 30px rgba(15, 23, 42, 0.06);
        overflow: hidden;
    }

    .calc-card-header {
        padding: 16px 18px;
        border-bottom: 1px solid rgba(15, 23, 42, 0.06);
        background: linear-gradient(135deg, rgba(13,110,253,0.08), rgba(25,135,84,0.05));
    }

    .calc-card-header h5 {
        margin: 0;
        font-weight: 700;
    }

    .calc-card-body {
        padding: 18px;
    }

    .summary-mini-card {
        border-radius: 14px;
        padding: 14px;
        background: #f8fafc;
        border: 1px solid rgba(15, 23, 42, 0.06);
        height: 100%;
    }

    .summary-mini-card .label {
        font-size: 12px;
        color: #64748b;
        margin-bottom: 6px;
    }

    .summary-mini-card .value {
        font-size: 20px;
        font-weight: 800;
        color: #0f172a;
    }

    .schedule-table-wrap {
        overflow-x: auto;
    }

    .schedule-table th {
        white-space: nowrap;
        font-size: 13px;
    }

    .schedule-table td {
        white-space: nowrap;
        font-size: 13px;
        vertical-align: middle;
    }

    .preview-note {
        font-size: 13px;
        color: #64748b;
    }
</style>

<div class="portal-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="portal-main">
        <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

        <div class="portal-content">
            <div class="portal-page-header">
                <h2>Apply Loan</h2>
                <p>Ongeza ombi jipya la mkopo kwa mteja pamoja na supporting documents, branch, na calculator preview.</p>
            </div>

            <?= display_flash(); ?>

            <div class="portal-card">
                <div class="portal-card-body">
                    <form method="POST" enctype="multipart/form-data" id="loanForm">
                        <div class="row g-4">
                            <div class="col-12">
                                <h5 class="mb-3" style="color: var(--portal-primary); font-weight:700;">Loan Information</h5>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Customer *</label>
                                <select name="customer_id" class="form-select" required>
                                    <option value="">Select Customer</option>
                                    <?php foreach ($customers as $customer): ?>
                                        <option value="<?= (int)$customer['id'] ?>">
                                            <?= e(trim(($customer['first_name'] ?? '') . ' ' . ($customer['middle_name'] ?? '') . ' ' . ($customer['last_name'] ?? ''))) ?>
                                            - <?= e((string)($customer['phone'] ?? '')) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Loan Product</label>
                                <select name="loan_product_id" class="form-select" id="loan_product_id">
                                    <option value="0">Select Product</option>
                                    <?php foreach ($loanProducts as $product): ?>
                                        <option
                                            value="<?= (int)$product['id'] ?>"
                                            data-interest="<?= e((string)($product['interest_rate'] ?? '0')) ?>"
                                            data-duration="<?= e((string)($product['duration_value'] ?? '')) ?>"
                                        >
                                            <?= e((string)($product['product_name'] ?? '')) ?> - <?= e((string)($product['interest_rate'] ?? '0')) ?>%
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Principal Amount *</label>
                                <input type="number" step="0.01" min="0" name="principal_amount" id="principal_amount" class="form-control" required>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Interest Rate (%) *</label>
                                <input type="number" step="0.01" min="0" name="interest_rate" id="interest_rate" class="form-control" required>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Duration / Installments *</label>
                                <input type="number" min="1" name="duration_value" id="duration_value" class="form-control" required>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Repayment Cycle *</label>
                                <select name="repayment_cycle" id="repayment_cycle" class="form-select" required>
                                    <option value="">Select Cycle</option>
                                    <option value="daily">Daily</option>
                                    <option value="weekly">Weekly</option>
                                    <option value="monthly">Monthly</option>
                                </select>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Application Date *</label>
                                <input type="date" name="application_date" id="application_date" class="form-control" value="<?= e(date('Y-m-d')) ?>" required>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">First Due Date *</label>
                                <input type="date" name="first_due_date" id="first_due_date" class="form-control" value="<?= e(date('Y-m-d')) ?>" required>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Branch</label>
                                <input type="text" name="branch" class="form-control" placeholder="Mfano Tunduru / Manyara">
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Branch Name</label>
                                <select name="branch_name" class="form-select">
                                    <option value="">Select Branch Name</option>
                                    <option value="Tunduru">Tunduru</option>
                                    <option value="Manyara">Manyara</option>
                                </select>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Branch ID</label>
                                <input type="number" name="branch_id" class="form-control" placeholder="Optional branch id">
                            </div>

                            <div class="col-12">
                                <div class="calc-card mt-2">
                                    <div class="calc-card-header">
                                        <h5>Loan Calculator & Schedule Preview</h5>
                                    </div>
                                    <div class="calc-card-body">
                                        <div class="row g-3 mb-3">
                                            <div class="col-md-3">
                                                <div class="summary-mini-card">
                                                    <div class="label">Principal</div>
                                                    <div class="value" id="preview_principal">TZS 0.00</div>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="summary-mini-card">
                                                    <div class="label">Total Interest</div>
                                                    <div class="value" id="preview_interest">TZS 0.00</div>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="summary-mini-card">
                                                    <div class="label">Total Payable</div>
                                                    <div class="value" id="preview_total">TZS 0.00</div>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="summary-mini-card">
                                                    <div class="label">Each Installment</div>
                                                    <div class="value" id="preview_installment">TZS 0.00</div>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                                            <h6 class="mb-0" style="font-weight:700;">Repayment Schedule</h6>
                                            <div class="preview-note">Ratiba itaonekana hapa kabla ya kusave loan.</div>
                                        </div>

                                        <div class="schedule-table-wrap">
                                            <table class="table table-bordered table-striped schedule-table mb-0">
                                                <thead class="table-light">
                                                    <tr>
                                                        <th>#</th>
                                                        <th>Due Date</th>
                                                        <th>Installment</th>
                                                        <th>Expected Amount</th>
                                                        <th>Remaining After Payment</th>
                                                    </tr>
                                                </thead>
                                                <tbody id="schedule_preview_body">
                                                    <tr>
                                                        <td colspan="5" class="text-center text-muted">Jaza principal, interest, duration, cycle na first due date ili kuona schedule.</td>
                                                    </tr>
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="col-12 mt-2">
                                <h5 class="mb-3" style="color: var(--portal-primary); font-weight:700;">Collateral & Guarantor</h5>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Collateral Name</label>
                                <input type="text" name="collateral_name" class="form-control">
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Collateral Value</label>
                                <input type="number" step="0.01" min="0" name="collateral_value" class="form-control">
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Guarantor Name</label>
                                <input type="text" name="guarantor_name" class="form-control">
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Guarantor Phone</label>
                                <input type="text" name="guarantor_phone" class="form-control">
                            </div>

                            <div class="col-12 mt-2">
                                <h5 class="mb-3" style="color: var(--portal-primary); font-weight:700;">Loan Documents</h5>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Bank Statement</label>
                                <input type="file" name="bank_statement_doc" class="form-control" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx">
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Contract / Mkataba</label>
                                <input type="file" name="contract_doc" class="form-control" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx">
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Other Supporting Document</label>
                                <input type="file" name="other_doc" class="form-control" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx">
                            </div>

                            <div class="col-12">
                                <label class="form-label">Notes</label>
                                <textarea name="notes" rows="4" class="form-control" placeholder="Any additional notes"></textarea>
                            </div>
                        </div>

                        <div class="mt-4 d-flex gap-2 flex-wrap">
                            <button type="submit" class="btn btn-primary">Submit Loan Application</button>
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
document.addEventListener('DOMContentLoaded', function () {
    const productSelect = document.getElementById('loan_product_id');
    const principalInput = document.getElementById('principal_amount');
    const interestInput = document.getElementById('interest_rate');
    const durationInput = document.getElementById('duration_value');
    const cycleInput = document.getElementById('repayment_cycle');
    const applicationDateInput = document.getElementById('application_date');
    const firstDueDateInput = document.getElementById('first_due_date');

    const previewPrincipal = document.getElementById('preview_principal');
    const previewInterest = document.getElementById('preview_interest');
    const previewTotal = document.getElementById('preview_total');
    const previewInstallment = document.getElementById('preview_installment');
    const scheduleBody = document.getElementById('schedule_preview_body');

    function formatMoney(value) {
        const number = Number(value || 0);
        return 'TZS ' + number.toLocaleString('en-US', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function addDays(date, days) {
        const d = new Date(date);
        d.setDate(d.getDate() + days);
        return d;
    }

    function addWeeks(date, weeks) {
        return addDays(date, weeks * 7);
    }

    function addMonths(date, months) {
        const d = new Date(date);
        const day = d.getDate();
        d.setMonth(d.getMonth() + months);
        if (d.getDate() < day) {
            d.setDate(0);
        }
        return d;
    }

    function formatDate(date) {
        const y = date.getFullYear();
        const m = String(date.getMonth() + 1).padStart(2, '0');
        const d = String(date.getDate()).padStart(2, '0');
        return y + '-' + m + '-' + d;
    }

    function calculatePreview() {
        const principal = parseFloat(principalInput.value || '0');
        const interestRate = parseFloat(interestInput.value || '0');
        const duration = parseInt(durationInput.value || '0', 10);
        const cycle = cycleInput.value;
        const firstDueDate = firstDueDateInput.value || applicationDateInput.value;

        const totalInterest = principal * (interestRate / 100);
        const totalPayable = principal + totalInterest;
        const installment = duration > 0 ? totalPayable / duration : 0;

        previewPrincipal.textContent = formatMoney(principal);
        previewInterest.textContent = formatMoney(totalInterest);
        previewTotal.textContent = formatMoney(totalPayable);
        previewInstallment.textContent = formatMoney(installment);

        if (!principal || !duration || !cycle || !firstDueDate) {
            scheduleBody.innerHTML = `
                <tr>
                    <td colspan="5" class="text-center text-muted">
                        Jaza principal, interest, duration, cycle na first due date ili kuona schedule.
                    </td>
                </tr>
            `;
            return;
        }

        let rows = '';
        let remaining = totalPayable;
        const perInstallment = Number(installment.toFixed(2));
        const baseDate = new Date(firstDueDate);

        for (let i = 1; i <= duration; i++) {
            let dueDate;

            if (i === 1) {
                dueDate = new Date(baseDate);
            } else {
                if (cycle === 'daily') {
                    dueDate = addDays(baseDate, i - 1);
                } else if (cycle === 'weekly') {
                    dueDate = addWeeks(baseDate, i - 1);
                } else {
                    dueDate = addMonths(baseDate, i - 1);
                }
            }

            let expectedAmount = (i === duration) ? Number(remaining.toFixed(2)) : perInstallment;
            remaining = Number((remaining - expectedAmount).toFixed(2));
            if (remaining < 0) remaining = 0;

            rows += `
                <tr>
                    <td>${i}</td>
                    <td>${formatDate(dueDate)}</td>
                    <td>${i} / ${duration}</td>
                    <td>${formatMoney(expectedAmount)}</td>
                    <td>${formatMoney(remaining)}</td>
                </tr>
            `;
        }

        scheduleBody.innerHTML = rows;
    }

    if (productSelect) {
        productSelect.addEventListener('change', function () {
            const selected = this.options[this.selectedIndex];
            const interest = selected.getAttribute('data-interest');
            const duration = selected.getAttribute('data-duration');

            if (interestInput && interest !== null && interest !== '') {
                interestInput.value = interest;
            }

            if (durationInput && duration !== null && duration !== '') {
                durationInput.value = duration;
            }

            calculatePreview();
        });
    }

    [principalInput, interestInput, durationInput, cycleInput, applicationDateInput, firstDueDateInput].forEach(function (el) {
        if (el) {
            el.addEventListener('input', calculatePreview);
            el.addEventListener('change', calculatePreview);
        }
    });

    calculatePreview();
});
</script>