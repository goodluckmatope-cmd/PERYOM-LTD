<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/audit_log.php';

check_login();

if (
    !hasPermission($conn, 'manage_repayments') &&
    !hasPermission($conn, 'record_repayments') &&
    !hasPermission($conn, 'manage_loans') &&
    !isAdmin()
) {
    set_flash('danger', 'Huna ruhusa ya kurekodi malipo.');
    redirect(url('dashboard.php'));
}

$pageTitle = 'Record Payment';

$repaymentTable = 'loan_repayments';
$loanTable      = 'loans';
$customerTable  = 'customers';
$branchesTable  = 'branches';

if (!function_exists('e')) {
    function e($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('safe_money')) {
    function safe_money($value): float
    {
        return round((float)$value, 2);
    }
}

if (!function_exists('normalize_status')) {
    function normalize_status(?string $status): string
    {
        return strtolower(trim((string)$status));
    }
}

if (!function_exists('real_loan_balance')) {
    function real_loan_balance(array $loan): float
    {
        $totalPayable = safe_money($loan['total_payable'] ?? 0);
        $totalPaid    = safe_money($loan['total_paid'] ?? 0);
        $dbBalance    = safe_money($loan['balance'] ?? 0);

        $computed = safe_money($totalPayable - $totalPaid);
        if ($computed < 0) {
            $computed = 0.00;
        }

        if ($totalPayable > 0) {
            return $computed;
        }

        return max(0, $dbBalance);
    }
}

/*
|--------------------------------------------------------------------------
| NEW LOGIC:
| Kila payment igawanywe kwa uwiano wa principal + interest
|--------------------------------------------------------------------------
*/
if (!function_exists('guess_interest_component')) {
    function guess_interest_component(array $loan, float $amountPaid): array
    {
        $amountPaid = safe_money($amountPaid);

        if ($amountPaid <= 0) {
            return [
                'interest_paid'   => 0.00,
                'principal_paid'  => 0.00,
                'interest_ratio'  => 0.00,
                'principal_ratio' => 0.00,
            ];
        }

        $principal    = safe_money($loan['principal_amount'] ?? 0);
        $totalPayable = safe_money($loan['total_payable'] ?? 0);

        if ($principal < 0) {
            $principal = 0.00;
        }

        if ($totalPayable <= 0) {
            return [
                'interest_paid'   => 0.00,
                'principal_paid'  => $amountPaid,
                'interest_ratio'  => 0.00,
                'principal_ratio' => 1.00,
            ];
        }

        $totalInterest = safe_money($totalPayable - $principal);

        if ($totalInterest < 0) {
            $totalInterest = 0.00;
        }

        if ($totalInterest <= 0 || $principal <= 0) {
            return [
                'interest_paid'   => 0.00,
                'principal_paid'  => $amountPaid,
                'interest_ratio'  => 0.00,
                'principal_ratio' => 1.00,
            ];
        }

        $principalRatio = $principal / $totalPayable;
        $interestRatio  = $totalInterest / $totalPayable;

        if ($principalRatio < 0) {
            $principalRatio = 0;
        }

        if ($interestRatio < 0) {
            $interestRatio = 0;
        }

        $ratioSum = $principalRatio + $interestRatio;

        if ($ratioSum <= 0) {
            return [
                'interest_paid'   => 0.00,
                'principal_paid'  => $amountPaid,
                'interest_ratio'  => 0.00,
                'principal_ratio' => 1.00,
            ];
        }

        $principalRatio = $principalRatio / $ratioSum;
        $interestRatio  = $interestRatio / $ratioSum;

        $interestPaid  = safe_money($amountPaid * $interestRatio);
        $principalPaid = safe_money($amountPaid - $interestPaid);

        $difference = safe_money($amountPaid - ($interestPaid + $principalPaid));
        if ($difference != 0.00) {
            $principalPaid = safe_money($principalPaid + $difference);
        }

        if ($interestPaid < 0) {
            $interestPaid = 0.00;
        }

        if ($principalPaid < 0) {
            $principalPaid = 0.00;
        }

        return [
            'interest_paid'   => safe_money($interestPaid),
            'principal_paid'  => safe_money($principalPaid),
            'interest_ratio'  => round($interestRatio, 6),
            'principal_ratio' => round($principalRatio, 6),
        ];
    }
}

if (!function_exists('branch_name_column')) {
    function branch_name_column(mysqli $conn, string $table): ?string
    {
        if (!function_exists('table_has_column')) {
            return null;
        }

        if (table_has_column($conn, $table, 'branch_name')) {
            return 'branch_name';
        }

        if (table_has_column($conn, $table, 'name')) {
            return 'name';
        }

        return null;
    }
}

if (!function_exists('branch_status_column')) {
    function branch_status_column(mysqli $conn, string $table): ?string
    {
        if (!function_exists('table_has_column')) {
            return null;
        }

        if (table_has_column($conn, $table, 'status')) {
            return 'status';
        }

        if (table_has_column($conn, $table, 'is_active')) {
            return 'is_active';
        }

        return null;
    }
}

if (!has_table($conn, $loanTable)) {
    set_flash('danger', 'Loans table haipo kwenye database.');
    redirect(url('dashboard.php'));
}

if (!has_table($conn, $customerTable)) {
    set_flash('danger', 'Customers table haipo kwenye database.');
    redirect(url('dashboard.php'));
}

if (!has_table($conn, $repaymentTable)) {
    set_flash('danger', 'Loan repayments table haipo kwenye database.');
    redirect(url('dashboard.php'));
}

/*
|--------------------------------------------------------------------------
| REPAYMENT TABLE COLUMNS
|--------------------------------------------------------------------------
*/
$hasReferenceNo    = table_has_column($conn, $repaymentTable, 'reference_no');
$hasNotes          = table_has_column($conn, $repaymentTable, 'notes');
$hasCreatedBy      = table_has_column($conn, $repaymentTable, 'created_by');
$hasCreatedAt      = table_has_column($conn, $repaymentTable, 'created_at');
$hasInterestPaid   = table_has_column($conn, $repaymentTable, 'interest_paid');
$hasPrincipalPaid  = table_has_column($conn, $repaymentTable, 'principal_paid');
$hasBranch         = table_has_column($conn, $repaymentTable, 'branch');
$hasBranchName     = table_has_column($conn, $repaymentTable, 'branch_name');
$hasBranchId       = table_has_column($conn, $repaymentTable, 'branch_id');

/*
|--------------------------------------------------------------------------
| LOANS TABLE COLUMNS
|--------------------------------------------------------------------------
*/
$hasPaymentStatus  = table_has_column($conn, $loanTable, 'payment_status');
$hasUpdatedAt      = table_has_column($conn, $loanTable, 'updated_at');
$hasBalance        = table_has_column($conn, $loanTable, 'balance');
$hasTotalPaid      = table_has_column($conn, $loanTable, 'total_paid');
$hasTotalPayable   = table_has_column($conn, $loanTable, 'total_payable');
$hasLoanStatus     = table_has_column($conn, $loanTable, 'loan_status');
$hasLoanNumber     = table_has_column($conn, $loanTable, 'loan_number');
$hasCustomerId     = table_has_column($conn, $loanTable, 'customer_id');
$hasPrincipalAmt   = table_has_column($conn, $loanTable, 'principal_amount');
$hasLoanBranch     = table_has_column($conn, $loanTable, 'branch');
$hasLoanBranchName = table_has_column($conn, $loanTable, 'branch_name');
$hasLoanBranchId   = table_has_column($conn, $loanTable, 'branch_id');

/*
|--------------------------------------------------------------------------
| BRANCHES TABLE
|--------------------------------------------------------------------------
*/
$branches = [];
$hasBranchesTable = has_table($conn, $branchesTable);
$branchNameCol    = $hasBranchesTable ? branch_name_column($conn, $branchesTable) : null;
$branchStatusCol  = $hasBranchesTable ? branch_status_column($conn, $branchesTable) : null;

if ($hasBranchesTable && $branchNameCol) {
    $branchSql = "
        SELECT 
            id,
            `{$branchNameCol}` AS branch_name
        FROM `{$branchesTable}`
    ";

    if ($branchStatusCol === 'status') {
        $branchSql .= " WHERE LOWER(TRIM(`status`)) = 'active' ";
    } elseif ($branchStatusCol === 'is_active') {
        $branchSql .= " WHERE `is_active` = 1 ";
    }

    $branchSql .= " ORDER BY `{$branchNameCol}` ASC ";

    $branchRes = mysqli_query($conn, $branchSql);
    if ($branchRes) {
        while ($row = mysqli_fetch_assoc($branchRes)) {
            $branches[] = $row;
        }
    }
}

$errors = [];
$loans  = [];

$form = [
    'loan_id'       => '',
    'branch_id'     => '',
    'amount_paid'   => '',
    'payment_date'  => date('Y-m-d'),
    'method'        => 'Cash',
    'reference_no'  => '',
    'notes'         => '',
];

if (!$hasTotalPaid || !$hasTotalPayable || !$hasBalance || !$hasLoanStatus || !$hasLoanNumber || !$hasCustomerId) {
    $errors[] = 'Loans table haina baadhi ya columns muhimu: loan_number, customer_id, loan_status, total_payable, total_paid, balance.';
}

if (empty($errors)) {
    $loanSql = "
        SELECT 
            l.id,
            l.loan_number,
            l.loan_status,
            COALESCE(l.total_payable, 0) AS total_payable,
            COALESCE(l.total_paid, 0) AS total_paid,
            COALESCE(l.balance, 0) AS balance,
            " . ($hasPrincipalAmt ? "COALESCE(l.principal_amount, 0)" : "0") . " AS principal_amount,
            " . ($hasLoanBranch ? "COALESCE(l.branch, '')" : "''") . " AS branch,
            " . ($hasLoanBranchName ? "COALESCE(l.branch_name, '')" : "''") . " AS branch_name,
            " . ($hasLoanBranchId ? "COALESCE(l.branch_id, 0)" : "0") . " AS branch_id,
            COALESCE(c.first_name, '') AS first_name,
            COALESCE(c.last_name, '') AS last_name,
            COALESCE(c.phone, '') AS phone
        FROM `{$loanTable}` l
        LEFT JOIN `{$customerTable}` c ON c.id = l.customer_id
        WHERE LOWER(TRIM(l.loan_status)) IN ('active', 'approved', 'overdue')
        ORDER BY l.id DESC
    ";

    $loanRes = mysqli_query($conn, $loanSql);
    if ($loanRes) {
        while ($row = mysqli_fetch_assoc($loanRes)) {
            $row['real_balance'] = real_loan_balance($row);
            if ((float)$row['real_balance'] > 0) {
                $alloc = guess_interest_component($row, (float)$row['real_balance']);
                $row['interest_hint'] = $alloc['interest_paid'];
                $row['principal_hint'] = $alloc['principal_paid'];
                $row['interest_ratio'] = $alloc['interest_ratio'] ?? 0;
                $row['principal_ratio'] = $alloc['principal_ratio'] ?? 0;
                $loans[] = $row;
            }
        }
    } else {
        $errors[] = 'Imeshindikana kusoma loans kutoka database.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form['loan_id']      = trim((string)($_POST['loan_id'] ?? ''));
    $form['branch_id']    = trim((string)($_POST['branch_id'] ?? ''));
    $form['amount_paid']  = trim((string)($_POST['amount_paid'] ?? ''));
    $form['payment_date'] = trim((string)($_POST['payment_date'] ?? date('Y-m-d')));
    $form['method']       = trim((string)($_POST['method'] ?? 'Cash'));
    $form['reference_no'] = trim((string)($_POST['reference_no'] ?? ''));
    $form['notes']        = trim((string)($_POST['notes'] ?? ''));

    $loanId      = (int)$form['loan_id'];
    $branchId    = (int)$form['branch_id'];
    $amountPaid  = safe_money($form['amount_paid']);
    $paymentDate = $form['payment_date'];
    $method      = $form['method'];
    $referenceNo = $form['reference_no'];
    $notes       = $form['notes'];

    $allowedMethods = ['Cash', 'Mobile Money', 'Bank', 'Cheque', 'Transfer'];

    if ($loanId <= 0) {
        $errors[] = 'Tafadhali chagua loan.';
    }

    if ($amountPaid <= 0) {
        $errors[] = 'Amount paid lazima iwe kubwa kuliko zero.';
    }

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $paymentDate)) {
        $errors[] = 'Payment date sio sahihi.';
    }

    if (!in_array($method, $allowedMethods, true)) {
        $errors[] = 'Payment method sio sahihi.';
    }

    $selectedLoan = null;

    if ($loanId > 0) {
        $loanDetailSql = "
            SELECT 
                l.id,
                l.loan_number,
                l.loan_status,
                COALESCE(l.total_payable, 0) AS total_payable,
                COALESCE(l.total_paid, 0) AS total_paid,
                COALESCE(l.balance, 0) AS balance,
                " . ($hasPrincipalAmt ? "COALESCE(l.principal_amount, 0)" : "0") . " AS principal_amount,
                " . ($hasLoanBranch ? "COALESCE(l.branch, '')" : "''") . " AS branch,
                " . ($hasLoanBranchName ? "COALESCE(l.branch_name, '')" : "''") . " AS branch_name,
                " . ($hasLoanBranchId ? "COALESCE(l.branch_id, 0)" : "0") . " AS branch_id,
                COALESCE(c.first_name, '') AS first_name,
                COALESCE(c.last_name, '') AS last_name
            FROM `{$loanTable}` l
            LEFT JOIN `{$customerTable}` c ON c.id = l.customer_id
            WHERE l.id = ?
            LIMIT 1
        ";

        $stmt = mysqli_prepare($conn, $loanDetailSql);

        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'i', $loanId);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            $selectedLoan = $result ? mysqli_fetch_assoc($result) : null;
            mysqli_stmt_close($stmt);
        }

        if (!$selectedLoan) {
            $errors[] = 'Loan uliyochagua haijapatikana.';
        } else {
            $loanStatus = normalize_status($selectedLoan['loan_status'] ?? '');
            $currentBalance = real_loan_balance($selectedLoan);

            if (!in_array($loanStatus, ['active', 'approved', 'overdue'], true)) {
                $errors[] = 'Loan hii haiko tayari kupokea malipo.';
            }

            if ($currentBalance <= 0) {
                $errors[] = 'Loan hii tayari imelipwa yote.';
            }

            if ($amountPaid > 0 && $currentBalance > 0 && $amountPaid > $currentBalance) {
                $errors[] = 'Amount paid haiwezi kuzidi balance iliyobaki.';
            }
        }
    }

    $branchNameForSave = '';
    $branchTextForSave = '';

    if ($hasBranchesTable && $branchNameCol) {
        if ($branchId <= 0) {
            $errors[] = 'Tafadhali chagua branch iliyopokea malipo.';
        } else {
            $branchStmt = mysqli_prepare($conn, "SELECT `{$branchNameCol}` AS branch_name FROM `{$branchesTable}` WHERE id = ? LIMIT 1");
            if ($branchStmt) {
                mysqli_stmt_bind_param($branchStmt, 'i', $branchId);
                mysqli_stmt_execute($branchStmt);
                $branchRes = mysqli_stmt_get_result($branchStmt);
                $branchRow = $branchRes ? mysqli_fetch_assoc($branchRes) : null;
                mysqli_stmt_close($branchStmt);

                if (!$branchRow) {
                    $errors[] = 'Branch uliyochagua haijapatikana.';
                } else {
                    $branchNameForSave = trim((string)($branchRow['branch_name'] ?? ''));
                    $branchTextForSave = $branchNameForSave;
                }
            } else {
                $errors[] = 'Imeshindikana kuandaa branch query.';
            }
        }
    } elseif ($selectedLoan) {
        $branchTextForSave = trim((string)($selectedLoan['branch'] ?? ''));
        $branchNameForSave = trim((string)($selectedLoan['branch_name'] ?? ''));
        $branchId = (int)($selectedLoan['branch_id'] ?? 0);
    }

    if (empty($errors) && $selectedLoan) {
        $currentTotalPaid = safe_money($selectedLoan['total_paid']);
        $totalPayable     = safe_money($selectedLoan['total_payable']);
        $currentBalance   = real_loan_balance($selectedLoan);

        if ($amountPaid > $currentBalance) {
            $amountPaid = $currentBalance;
        }

        $allocation = guess_interest_component($selectedLoan, $amountPaid);
        $interestPaid  = safe_money($allocation['interest_paid']);
        $principalPaid = safe_money($allocation['principal_paid']);

        if ($branchTextForSave === '') {
            $branchTextForSave = trim((string)($selectedLoan['branch'] ?? ''));
        }

        if ($branchNameForSave === '') {
            $branchNameForSave = trim((string)($selectedLoan['branch_name'] ?? ''));
        }

        if ($branchId <= 0) {
            $branchId = (int)($selectedLoan['branch_id'] ?? 0);
        }

        $newTotalPaid = safe_money($currentTotalPaid + $amountPaid);
        $newBalance   = safe_money($totalPayable - $newTotalPaid);

        if ($newBalance < 0) {
            $newBalance = 0.00;
        }

        if ($newBalance <= 0.00) {
            $paymentStatus = 'paid';
            $newLoanStatus = 'closed';
        } elseif ($newTotalPaid > 0) {
            $paymentStatus = 'partial';
            $newLoanStatus = normalize_status($selectedLoan['loan_status']) === 'approved'
                ? 'active'
                : $selectedLoan['loan_status'];
        } else {
            $paymentStatus = 'unpaid';
            $newLoanStatus = $selectedLoan['loan_status'];
        }

        mysqli_begin_transaction($conn);

        try {
            $columns = ['loan_id', 'amount_paid', 'payment_date', 'payment_method'];
            $values  = ['?', '?', '?', '?'];
            $types   = 'idss';
            $params  = [$loanId, $amountPaid, $paymentDate, $method];

            if ($hasInterestPaid) {
                $columns[] = 'interest_paid';
                $values[]  = '?';
                $types    .= 'd';
                $params[]  = $interestPaid;
            }

            if ($hasPrincipalPaid) {
                $columns[] = 'principal_paid';
                $values[]  = '?';
                $types    .= 'd';
                $params[]  = $principalPaid;
            }

            if ($hasBranch) {
                $columns[] = 'branch';
                $values[]  = '?';
                $types    .= 's';
                $params[]  = $branchTextForSave !== '' ? $branchTextForSave : $branchNameForSave;
            }

            if ($hasBranchName) {
                $columns[] = 'branch_name';
                $values[]  = '?';
                $types    .= 's';
                $params[]  = $branchNameForSave !== '' ? $branchNameForSave : $branchTextForSave;
            }

            if ($hasBranchId) {
                $columns[] = 'branch_id';
                $values[]  = '?';
                $types    .= 'i';
                $params[]  = $branchId;
            }

            if ($hasReferenceNo) {
                $columns[] = 'reference_no';
                $values[]  = '?';
                $types    .= 's';
                $params[]  = $referenceNo;
            }

            if ($hasNotes) {
                $columns[] = 'notes';
                $values[]  = '?';
                $types    .= 's';
                $params[]  = $notes;
            }

            if ($hasCreatedBy) {
                $columns[] = 'created_by';
                $values[]  = '?';
                $types    .= 'i';
                $params[]  = current_user_id();
            }

            if ($hasCreatedAt) {
                $columns[] = 'created_at';
                $values[]  = 'NOW()';
            }

            $insertSql = "
                INSERT INTO `{$repaymentTable}` (" . implode(', ', $columns) . ")
                VALUES (" . implode(', ', $values) . ")
            ";

            $insertStmt = mysqli_prepare($conn, $insertSql);
            if (!$insertStmt) {
                throw new Exception('Imeshindikana kuandaa query ya ku-save payment.');
            }

            mysqli_stmt_bind_param($insertStmt, $types, ...$params);

            if (!mysqli_stmt_execute($insertStmt)) {
                throw new Exception('Imeshindikana ku-save payment.');
            }

            $paymentId = (int) mysqli_insert_id($conn);
            mysqli_stmt_close($insertStmt);

            $updateParts  = ['total_paid = ?', 'balance = ?'];
            $updateTypes  = 'ddi';
            $updateParams = [$newTotalPaid, $newBalance, $loanId];

            if ($hasPaymentStatus) {
                $updateParts[] = 'payment_status = ?';
                $updateTypes   = 'ddsi';
                $updateParams  = [$newTotalPaid, $newBalance, $paymentStatus, $loanId];
            }

            if ($hasLoanStatus) {
                if ($hasPaymentStatus) {
                    $updateParts[] = 'loan_status = ?';
                    $updateTypes   = 'ddssi';
                    $updateParams  = [$newTotalPaid, $newBalance, $paymentStatus, $newLoanStatus, $loanId];
                } else {
                    $updateParts[] = 'loan_status = ?';
                    $updateTypes   = 'ddsi';
                    $updateParams  = [$newTotalPaid, $newBalance, $newLoanStatus, $loanId];
                }
            }

            if ($hasUpdatedAt) {
                $updateParts[] = 'updated_at = NOW()';
            }

            $updateSql = "
                UPDATE `{$loanTable}`
                SET " . implode(', ', $updateParts) . "
                WHERE id = ?
                LIMIT 1
            ";

            $updateStmt = mysqli_prepare($conn, $updateSql);
            if (!$updateStmt) {
                throw new Exception('Imeshindikana kuandaa query ya ku-update loan.');
            }

            mysqli_stmt_bind_param($updateStmt, $updateTypes, ...$updateParams);

            if (!mysqli_stmt_execute($updateStmt)) {
                throw new Exception('Imeshindikana ku-update balance ya loan.');
            }

            mysqli_stmt_close($updateStmt);

            if (function_exists('audit_log')) {
                @audit_log(
                    $conn,
                    current_user_id(),
                    'Recorded payment',
                    'Loan ID: ' . $loanId .
                    ' | Branch ID: ' . $branchId .
                    ' | Branch: ' . ($branchNameForSave !== '' ? $branchNameForSave : $branchTextForSave) .
                    ' | Amount: ' . $amountPaid .
                    ' | Interest: ' . $interestPaid .
                    ' | Principal: ' . $principalPaid .
                    ' | Payment ID: ' . $paymentId
                );
            }

            mysqli_commit($conn);

            set_flash('success', 'Malipo yamehifadhiwa successfully.');
            redirect(url('repayments/print_receipt.php?id=' . $paymentId));
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            $errors[] = $e->getMessage();
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<style>
    .payment-page {
        padding: 24px;
    }

    .payment-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 14px;
        flex-wrap: wrap;
        margin-bottom: 22px;
    }

    .payment-title h1 {
        margin: 0;
        font-size: 1.8rem;
        font-weight: 800;
        color: #0f172a;
    }

    .payment-title p {
        margin: 6px 0 0;
        color: #64748b;
        font-size: .95rem;
    }

    .payment-grid {
        display: grid;
        grid-template-columns: minmax(0, 1.45fr) minmax(320px, .95fr);
        gap: 22px;
    }

    .payment-card {
        background: #fff;
        border: 1px solid #e9eef5;
        border-radius: 24px;
        box-shadow: 0 10px 35px rgba(15, 23, 42, .06);
        overflow: hidden;
    }

    .payment-card-header {
        padding: 18px 22px;
        border-bottom: 1px solid #eef2f7;
        background: linear-gradient(135deg, #f8fbff 0%, #f3fff8 100%);
    }

    .payment-card-header h3 {
        margin: 0;
        font-size: 1.05rem;
        font-weight: 800;
        color: #0f172a;
    }

    .payment-card-header span {
        display: block;
        margin-top: 6px;
        font-size: .88rem;
        color: #64748b;
    }

    .payment-card-body {
        padding: 22px;
    }

    .field-label {
        display: block;
        margin-bottom: 8px;
        font-size: .92rem;
        font-weight: 700;
        color: #334155;
    }

    .form-control,
    .form-select {
        min-height: 50px;
        border-radius: 16px !important;
        border: 1px solid #dbe4ef !important;
        box-shadow: none !important;
    }

    textarea.form-control {
        min-height: 120px;
        resize: vertical;
    }

    .helper-text {
        margin-top: 6px;
        color: #64748b;
        font-size: .83rem;
    }

    .summary-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 14px;
    }

    .summary-box {
        padding: 15px 16px;
        border-radius: 18px;
        background: linear-gradient(135deg, #fbfdff 0%, #f8fafc 100%);
        border: 1px solid #edf2f7;
    }

    .summary-box .label {
        display: block;
        margin-bottom: 8px;
        font-size: .8rem;
        font-weight: 700;
        color: #64748b;
        text-transform: uppercase;
        letter-spacing: .04em;
    }

    .summary-box .value {
        font-size: 1.03rem;
        font-weight: 800;
        color: #0f172a;
        line-height: 1.3;
        word-break: break-word;
    }

    .notice-box {
        margin-top: 16px;
        padding: 14px 16px;
        border-radius: 16px;
        border: 1px dashed #cbd5e1;
        background: #f8fafc;
        color: #334155;
        font-size: .92rem;
    }

    .error-box {
        background: #fff1f2;
        border: 1px solid #fecdd3;
        color: #9f1239;
        border-radius: 18px;
        padding: 15px 16px;
        margin-bottom: 18px;
    }

    .error-box ul {
        margin: 10px 0 0;
        padding-left: 18px;
    }

    .header-actions {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
    }

    .btn-pay-primary {
        border: none;
        border-radius: 16px;
        padding: 13px 22px;
        font-weight: 800;
        color: #fff;
        background: linear-gradient(135deg, #0b3a6f 0%, #0f766e 100%);
        box-shadow: 0 10px 24px rgba(11, 58, 111, .18);
    }

    .btn-pay-primary:hover {
        color: #fff;
        opacity: .96;
    }

    .btn-pay-light {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        text-decoration: none;
        border-radius: 16px;
        padding: 13px 20px;
        font-weight: 700;
        color: #334155;
        background: #fff;
        border: 1px solid #dbe4ef;
    }

    .status-pill {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 10px 14px;
        border-radius: 999px;
        background: #eff6ff;
        color: #1d4ed8;
        font-size: .85rem;
        font-weight: 800;
    }

    @media (max-width: 991px) {
        .payment-grid {
            grid-template-columns: 1fr;
        }
    }

    @media (max-width: 640px) {
        .payment-page {
            padding: 14px;
        }

        .payment-card-header,
        .payment-card-body {
            padding: 16px;
        }

        .summary-grid {
            grid-template-columns: 1fr;
        }

        .payment-title h1 {
            font-size: 1.45rem;
        }
    }
</style>

<div class="portal-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <div class="portal-main">
        <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

        <div class="portal-content payment-page">
            <div class="payment-header">
                <div class="payment-title">
                    <h1>Record Payment</h1>
                    <p>Hifadhi malipo ya mteja, chagua branch iliyopokea malipo, update balance moja kwa moja, save interest, na toa receipt haraka.</p>
                </div>

                <div class="header-actions">
                    <span class="status-pill">
                        <i class="fa fa-shield-alt"></i>
                        Secure Entry
                    </span>

                    <a href="<?= e(url('repayments/payment_history.php')) ?>" class="btn-pay-light">
                        <i class="fa fa-clock-rotate-left me-2"></i> Payment History
                    </a>
                </div>
            </div>

            <?= display_flash(); ?>

            <?php if (!empty($errors)): ?>
                <div class="error-box">
                    <strong>Tafadhali rekebisha haya:</strong>
                    <ul>
                        <?php foreach ($errors as $error): ?>
                            <li><?= e($error) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <div class="payment-grid">
                <div class="payment-card">
                    <div class="payment-card-header">
                        <h3>Repayment Form</h3>
                        <span>Chagua loan, branch iliyopokea malipo, jaza taarifa za malipo, kisha save kwa usalama.</span>
                    </div>

                    <div class="payment-card-body">
                        <form method="POST" autocomplete="off">
                            <div class="row g-3">
                                <div class="col-12">
                                    <label class="field-label">Select Loan</label>
                                    <select name="loan_id" id="loan_id" class="form-select" required>
                                        <option value="">Choose active loan</option>
                                        <?php foreach ($loans as $loan): ?>
                                            <?php
                                                $customerName = trim(($loan['first_name'] ?? '') . ' ' . ($loan['last_name'] ?? ''));
                                                $selected = ((string)$form['loan_id'] === (string)$loan['id']) ? 'selected' : '';
                                                $realBalance = (float)($loan['real_balance'] ?? 0);
                                                $interestHint = (float)($loan['interest_hint'] ?? 0);
                                                $principalHint = (float)($loan['principal_hint'] ?? 0);
                                                $loanBranchText = trim((string)($loan['branch_name'] ?? '')) !== ''
                                                    ? trim((string)$loan['branch_name'])
                                                    : trim((string)($loan['branch'] ?? ''));
                                            ?>
                                            <option
                                                value="<?= (int)$loan['id'] ?>"
                                                data-loan-number="<?= e($loan['loan_number']) ?>"
                                                data-customer="<?= e($customerName) ?>"
                                                data-status="<?= e($loan['loan_status']) ?>"
                                                data-total-payable="<?= e((string)$loan['total_payable']) ?>"
                                                data-total-paid="<?= e((string)$loan['total_paid']) ?>"
                                                data-balance="<?= e((string)$realBalance) ?>"
                                                data-interest-hint="<?= e((string)$interestHint) ?>"
                                                data-principal-hint="<?= e((string)$principalHint) ?>"
                                                data-interest-ratio="<?= e((string)($loan['interest_ratio'] ?? 0)) ?>"
                                                data-principal-ratio="<?= e((string)($loan['principal_ratio'] ?? 0)) ?>"
                                                data-branch-id="<?= e((string)($loan['branch_id'] ?? 0)) ?>"
                                                data-branch-name="<?= e($loanBranchText) ?>"
                                                <?= $selected ?>
                                            >
                                                <?= e($loan['loan_number']) ?> - <?= e($customerName) ?> - <?= money($realBalance) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <div class="helper-text">Loans za active, approved, na overdue zenye balance tu ndizo zinaonekana hapa.</div>
                                </div>

                                <div class="col-md-6">
                                    <label class="field-label">Payment Branch</label>
                                    <select name="branch_id" id="branch_id" class="form-select" <?= $hasBranchesTable && $branchNameCol ? 'required' : '' ?>>
                                        <option value="">Select Branch</option>
                                        <?php foreach ($branches as $branch): ?>
                                            <option
                                                value="<?= (int)$branch['id'] ?>"
                                                <?= ((string)$form['branch_id'] === (string)$branch['id']) ? 'selected' : '' ?>
                                            >
                                                <?= e((string)$branch['branch_name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <div class="helper-text">
                                        Chagua branch iliyopokea malipo haya.
                                    </div>
                                </div>

                                <div class="col-md-6">
                                    <label class="field-label">Recorded By</label>
                                    <input
                                        type="text"
                                        class="form-control"
                                        value="<?= e(current_user_name()) ?>"
                                        readonly
                                    >
                                </div>

                                <div class="col-md-4">
                                    <label class="field-label">Amount Paid</label>
                                    <input
                                        type="number"
                                        step="0.01"
                                        min="0.01"
                                        name="amount_paid"
                                        id="amount_paid"
                                        class="form-control"
                                        value="<?= e($form['amount_paid']) ?>"
                                        placeholder="0.00"
                                        required
                                    >
                                </div>

                                <div class="col-md-4">
                                    <label class="field-label">Payment Date</label>
                                    <input
                                        type="date"
                                        name="payment_date"
                                        class="form-control"
                                        value="<?= e($form['payment_date']) ?>"
                                        required
                                    >
                                </div>

                                <div class="col-md-4">
                                    <label class="field-label">Method</label>
                                    <select name="method" class="form-select" required>
                                        <?php
                                        $methods = ['Cash', 'Mobile Money', 'Bank', 'Cheque', 'Transfer'];
                                        foreach ($methods as $methodOption):
                                        ?>
                                            <option value="<?= e($methodOption) ?>" <?= $form['method'] === $methodOption ? 'selected' : '' ?>>
                                                <?= e($methodOption) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="col-md-6">
                                    <label class="field-label">Reference Number</label>
                                    <input
                                        type="text"
                                        name="reference_no"
                                        class="form-control"
                                        value="<?= e($form['reference_no']) ?>"
                                        placeholder="Transaction ID / Receipt No / Bank Ref"
                                    >
                                </div>

                                <div class="col-12">
                                    <label class="field-label">Notes</label>
                                    <textarea
                                        name="notes"
                                        class="form-control"
                                        placeholder="Optional notes kuhusu payment hii..."
                                    ><?= e($form['notes']) ?></textarea>
                                </div>
                            </div>

                            <div class="header-actions" style="margin-top:20px;">
                                <button type="submit" class="btn btn-pay-primary">
                                    <i class="fa fa-save me-2"></i> Save Payment
                                </button>

                                <a href="<?= e(url('repayments/payment_history.php')) ?>" class="btn-pay-light">
                                    Cancel
                                </a>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="payment-card">
                    <div class="payment-card-header">
                        <h3>Payment Preview</h3>
                        <span>Angalia balance ya sasa, interest, principal, branch, na kiasi kitakachobaki baada ya payment.</span>
                    </div>

                    <div class="payment-card-body">
                        <div class="summary-grid">
                            <div class="summary-box">
                                <span class="label">Loan Number</span>
                                <div class="value" id="pvLoanNumber">—</div>
                            </div>

                            <div class="summary-box">
                                <span class="label">Customer</span>
                                <div class="value" id="pvCustomer">—</div>
                            </div>

                            <div class="summary-box">
                                <span class="label">Status</span>
                                <div class="value" id="pvStatus">—</div>
                            </div>

                            <div class="summary-box">
                                <span class="label">Payment Branch</span>
                                <div class="value" id="pvBranch">—</div>
                            </div>

                            <div class="summary-box">
                                <span class="label">Total Payable</span>
                                <div class="value" id="pvTotalPayable">0</div>
                            </div>

                            <div class="summary-box">
                                <span class="label">Total Paid</span>
                                <div class="value" id="pvTotalPaid">0</div>
                            </div>

                            <div class="summary-box">
                                <span class="label">Current Balance</span>
                                <div class="value" id="pvBalance">0</div>
                            </div>

                            <div class="summary-box">
                                <span class="label">Interest Ratio</span>
                                <div class="value" id="pvInterestRatio">0%</div>
                            </div>

                            <div class="summary-box">
                                <span class="label">Principal Ratio</span>
                                <div class="value" id="pvPrincipalRatio">0%</div>
                            </div>

                            <div class="summary-box">
                                <span class="label">Interest Portion</span>
                                <div class="value" id="pvInterest">0</div>
                            </div>

                            <div class="summary-box">
                                <span class="label">Principal Portion</span>
                                <div class="value" id="pvPrincipal">0</div>
                            </div>

                            <div class="summary-box">
                                <span class="label">This Payment</span>
                                <div class="value" id="pvThisPayment">0</div>
                            </div>

                            <div class="summary-box">
                                <span class="label">Remaining Balance</span>
                                <div class="value" id="pvRemaining">0</div>
                            </div>
                        </div>

                        <div class="notice-box" id="pvMessage">
                            Chagua loan, branch na amount ili uone preview ya malipo.
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <?php require_once __DIR__ . '/../includes/footer.php'; ?>
    </div>
</div>

<script>
(function () {
    const loanSelect   = document.getElementById('loan_id');
    const branchSelect = document.getElementById('branch_id');
    const amountInput  = document.getElementById('amount_paid');

    const pvLoanNumber    = document.getElementById('pvLoanNumber');
    const pvCustomer      = document.getElementById('pvCustomer');
    const pvStatus        = document.getElementById('pvStatus');
    const pvBranch        = document.getElementById('pvBranch');
    const pvTotalPayable  = document.getElementById('pvTotalPayable');
    const pvTotalPaid     = document.getElementById('pvTotalPaid');
    const pvBalance       = document.getElementById('pvBalance');
    const pvInterestRatio = document.getElementById('pvInterestRatio');
    const pvPrincipalRatio= document.getElementById('pvPrincipalRatio');
    const pvInterest      = document.getElementById('pvInterest');
    const pvPrincipal     = document.getElementById('pvPrincipal');
    const pvThisPayment   = document.getElementById('pvThisPayment');
    const pvRemaining     = document.getElementById('pvRemaining');
    const pvMessage       = document.getElementById('pvMessage');

    function formatNumber(value) {
        const num = Number(value || 0);
        return num.toLocaleString(undefined, {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function formatPercent(value) {
        const num = Number(value || 0) * 100;
        return num.toLocaleString(undefined, {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        }) + '%';
    }

    function autoPickBranchFromLoan(option) {
        if (!branchSelect || !option) return;
        if (branchSelect.value) return;

        const loanBranchId = option.dataset.branchId || '';
        if (loanBranchId) {
            const existing = Array.from(branchSelect.options).find(opt => opt.value === loanBranchId);
            if (existing) {
                branchSelect.value = loanBranchId;
            }
        }
    }

    function selectedBranchLabel(option) {
        if (branchSelect && branchSelect.value) {
            const chosen = branchSelect.options[branchSelect.selectedIndex];
            if (chosen && chosen.value) {
                return chosen.textContent || '—';
            }
        }

        return (option?.dataset.branchName || '—');
    }

    function updatePreview() {
        const option = loanSelect.options[loanSelect.selectedIndex];
        const payment = Number(amountInput.value || 0);

        if (!option || !option.value) {
            pvLoanNumber.textContent    = '—';
            pvCustomer.textContent      = '—';
            pvStatus.textContent        = '—';
            pvBranch.textContent        = '—';
            pvTotalPayable.textContent  = '0.00';
            pvTotalPaid.textContent     = '0.00';
            pvBalance.textContent       = '0.00';
            pvInterestRatio.textContent = '0.00%';
            pvPrincipalRatio.textContent= '0.00%';
            pvInterest.textContent      = '0.00';
            pvPrincipal.textContent     = '0.00';
            pvThisPayment.textContent   = formatNumber(payment);
            pvRemaining.textContent     = '0.00';
            pvMessage.textContent       = 'Chagua loan, branch na amount ili uone preview ya malipo.';
            return;
        }

        autoPickBranchFromLoan(option);

        const loanNumber     = option.dataset.loanNumber || '—';
        const customer       = option.dataset.customer || '—';
        const status         = option.dataset.status || '—';
        const totalPayable   = Number(option.dataset.totalPayable || 0);
        const totalPaid      = Number(option.dataset.totalPaid || 0);
        const balance        = Number(option.dataset.balance || 0);
        const interestRatio  = Number(option.dataset.interestRatio || 0);
        const principalRatio = Number(option.dataset.principalRatio || 0);

        let paymentUsed = payment;
        if (paymentUsed < 0) paymentUsed = 0;
        if (paymentUsed > balance) paymentUsed = balance;

        let interestPart  = paymentUsed * interestRatio;
        let principalPart = paymentUsed * principalRatio;

        interestPart = Number(interestPart.toFixed(2));
        principalPart = Number((paymentUsed - interestPart).toFixed(2));

        const remaining = Math.max(0, balance - paymentUsed);

        pvLoanNumber.textContent     = loanNumber;
        pvCustomer.textContent       = customer;
        pvStatus.textContent         = status;
        pvBranch.textContent         = selectedBranchLabel(option);
        pvTotalPayable.textContent   = formatNumber(totalPayable);
        pvTotalPaid.textContent      = formatNumber(totalPaid);
        pvBalance.textContent        = formatNumber(balance);
        pvInterestRatio.textContent  = formatPercent(interestRatio);
        pvPrincipalRatio.textContent = formatPercent(principalRatio);
        pvInterest.textContent       = formatNumber(interestPart);
        pvPrincipal.textContent      = formatNumber(principalPart);
        pvThisPayment.textContent    = formatNumber(paymentUsed);
        pvRemaining.textContent      = formatNumber(remaining);

        if (!branchSelect || !branchSelect.value) {
            pvMessage.textContent = 'Chagua branch iliyopokea malipo haya kabla ya ku-save.';
        } else if (paymentUsed <= 0) {
            pvMessage.textContent = 'Andika amount ili uone mgawanyo wa malipo.';
        } else if (remaining <= 0) {
            pvMessage.textContent = 'Malipo haya yatafunga loan hii kikamilifu.';
        } else {
            pvMessage.textContent = 'Kila payment itagawanywa kwa uwiano wa interest na principal.';
        }
    }

    if (loanSelect) {
        loanSelect.addEventListener('change', updatePreview);
    }

    if (amountInput) {
        amountInput.addEventListener('input', updatePreview);
    }

    if (branchSelect) {s
        branchSelect.addEventListener('change', updatePreview);
    }

    updatePreview();
})();
</script>