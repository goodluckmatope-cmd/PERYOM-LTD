<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/permissions.php';

check_login();

if (
    !hasPermission($conn, 'manage_repayments') &&
    !hasPermission($conn, 'record_repayments') &&
    !hasPermission($conn, 'manage_loans') &&
    !isAdmin()
) {
    set_flash('danger', 'Huna ruhusa ya kuona receipt.');
    redirect(url('dashboard.php'));
}

$pageTitle = 'Payment Receipt';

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

if (!function_exists('safe_date')) {
    function safe_date(?string $date, string $format = 'd M Y'): string
    {
        $date = trim((string)$date);
        if ($date === '') {
            return '—';
        }

        $time = strtotime($date);
        if ($time === false) {
            return $date;
        }

        return date($format, $time);
    }
}

if (!function_exists('money_value')) {
    function money_value($amount): string
    {
        if (function_exists('money')) {
            return money((float)$amount);
        }

        return number_format((float)$amount, 2);
    }
}

if (!function_exists('has_table')) {
    function has_table(mysqli $conn, string $table): bool
    {
        $safe = mysqli_real_escape_string($conn, $table);
        $res = mysqli_query($conn, "SHOW TABLES LIKE '{$safe}'");
        return $res instanceof mysqli_result && mysqli_num_rows($res) > 0;
    }
}

if (!function_exists('table_has_column')) {
    function table_has_column(mysqli $conn, string $table, string $column): bool
    {
        $table  = mysqli_real_escape_string($conn, $table);
        $column = mysqli_real_escape_string($conn, $column);
        $sql = "SHOW COLUMNS FROM `{$table}` LIKE '{$column}'";
        $res = mysqli_query($conn, $sql);
        return $res instanceof mysqli_result && mysqli_num_rows($res) > 0;
    }
}

if (!function_exists('find_first_existing_column')) {
    function find_first_existing_column(mysqli $conn, string $table, array $columns): ?string
    {
        foreach ($columns as $column) {
            if (table_has_column($conn, $table, $column)) {
                return $column;
            }
        }
        return null;
    }
}

$repaymentTable = 'loan_repayments';
$loanTable      = 'loans';
$customerTable  = 'customers';

if (!has_table($conn, $repaymentTable) || !has_table($conn, $loanTable) || !has_table($conn, $customerTable)) {
    set_flash('danger', 'Baadhi ya tables muhimu hazipo kwenye database.');
    redirect(url('dashboard.php'));
}

$paymentId = (int)($_GET['id'] ?? 0);
if ($paymentId <= 0) {
    set_flash('danger', 'Receipt ID sio sahihi.');
    redirect(url('repayments/payment_history.php'));
}

$refCol          = table_has_column($conn, $repaymentTable, 'reference_no') ? 'reference_no' : null;
$notesCol        = table_has_column($conn, $repaymentTable, 'notes') ? 'notes' : null;
$createdAtCol    = find_first_existing_column($conn, $repaymentTable, ['created_at', 'created_on']);
$methodCol       = find_first_existing_column($conn, $repaymentTable, ['payment_method', 'method']);
$amountCol       = find_first_existing_column($conn, $repaymentTable, ['amount_paid', 'amount', 'payment_amount']);
$dateCol         = find_first_existing_column($conn, $repaymentTable, ['payment_date', 'created_at']);
$createdByCol    = table_has_column($conn, $repaymentTable, 'created_by') ? 'created_by' : null;

$loanNumberCol   = find_first_existing_column($conn, $loanTable, ['loan_number']);
$loanStatusCol   = find_first_existing_column($conn, $loanTable, ['loan_status', 'status']);
$totalPayableCol = find_first_existing_column($conn, $loanTable, ['total_payable', 'loan_amount', 'amount']);
$totalPaidCol    = find_first_existing_column($conn, $loanTable, ['total_paid']);
$balanceCol      = find_first_existing_column($conn, $loanTable, ['balance', 'loan_balance', 'remaining_balance']);
$customerIdCol   = find_first_existing_column($conn, $loanTable, ['customer_id']);

if (!$amountCol || !$dateCol || !$methodCol || !$loanNumberCol || !$customerIdCol) {
    set_flash('danger', 'Baadhi ya columns muhimu hazipo kwenye database.');
    redirect(url('repayments/payment_history.php'));
}

$selectFields = [
    "r.id AS payment_id",
    "r.loan_id",
    "r.`{$amountCol}` AS amount_paid",
    "r.`{$dateCol}` AS payment_date",
    "r.`{$methodCol}` AS payment_method",
    $refCol ? "r.`{$refCol}` AS reference_no" : "'' AS reference_no",
    $notesCol ? "r.`{$notesCol}` AS notes" : "'' AS notes",
    $createdAtCol ? "r.`{$createdAtCol}` AS created_at" : "NULL AS created_at",
    $createdByCol ? "r.`{$createdByCol}` AS created_by" : "NULL AS created_by",
    "l.`{$loanNumberCol}` AS loan_number",
    $loanStatusCol ? "l.`{$loanStatusCol}` AS loan_status" : "'—' AS loan_status",
    $totalPayableCol ? "COALESCE(l.`{$totalPayableCol}`, 0) AS total_payable" : "0 AS total_payable",
    $totalPaidCol ? "COALESCE(l.`{$totalPaidCol}`, 0) AS total_paid" : "0 AS total_paid",
    $balanceCol ? "COALESCE(l.`{$balanceCol}`, 0) AS balance" : "0 AS balance",
    "COALESCE(c.first_name, '') AS first_name",
    "COALESCE(c.middle_name, '') AS middle_name",
    "COALESCE(c.last_name, '') AS last_name",
    "COALESCE(c.phone, '') AS phone",
    "COALESCE(c.email, '') AS email",
    "COALESCE(c.address, '') AS address"
];

$joinSql = "
    SELECT " . implode(",\n", $selectFields) . "
    FROM `{$repaymentTable}` r
    LEFT JOIN `{$loanTable}` l ON l.id = r.loan_id
    LEFT JOIN `{$customerTable}` c ON c.id = l.`{$customerIdCol}`
    WHERE r.id = ?
    LIMIT 1
";

$stmt = mysqli_prepare($conn, $joinSql);
$receipt = null;

if ($stmt) {
    mysqli_stmt_bind_param($stmt, 'i', $paymentId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $receipt = $result ? mysqli_fetch_assoc($result) : null;
    mysqli_stmt_close($stmt);
}

if (!$receipt) {
    set_flash('danger', 'Receipt haijapatikana.');
    redirect(url('repayments/payment_history.php'));
}

$customerName = trim(
    (string)($receipt['first_name'] ?? '') . ' ' .
    (string)($receipt['middle_name'] ?? '') . ' ' .
    (string)($receipt['last_name'] ?? '')
);

if ($customerName === '') {
    $customerName = 'Unknown Customer';
}

$amountPaid   = safe_money($receipt['amount_paid'] ?? 0);
$totalPayable = safe_money($receipt['total_payable'] ?? 0);
$totalPaid    = safe_money($receipt['total_paid'] ?? 0);
$balance      = safe_money($receipt['balance'] ?? 0);

$previousPaid    = safe_money($totalPaid - $amountPaid);
if ($previousPaid < 0) {
    $previousPaid = 0.00;
}
$previousBalance = safe_money($balance + $amountPaid);

$receiptNumber = 'RCT-' . str_pad((string)$paymentId, 6, '0', STR_PAD_LEFT);
$printedAt = date('d M Y H:i');

require_once __DIR__ . '/../includes/header.php';
?>

<style>
    .receipt-page {
        padding: 24px;
    }

    .receipt-actions {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        flex-wrap: wrap;
        margin-bottom: 20px;
    }

    .receipt-actions-left,
    .receipt-actions-right {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
    }

    .btn-receipt {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        padding: 12px 18px;
        border-radius: 14px;
        text-decoration: none;
        font-weight: 700;
        border: 1px solid #dbe4ef;
        background: #fff;
        color: #334155;
    }

    .btn-receipt-primary {
        color: #fff;
        border: none;
        background: linear-gradient(135deg, #0b3a6f 0%, #0f766e 100%);
        box-shadow: 0 10px 24px rgba(11, 58, 111, .16);
    }

    .receipt-shell {
        max-width: 980px;
        margin: 0 auto;
        background: #fff;
        border: 1px solid #e5edf5;
        border-radius: 28px;
        overflow: hidden;
        box-shadow: 0 18px 40px rgba(15, 23, 42, .08);
    }

    .receipt-top {
        padding: 28px 30px;
        background: linear-gradient(135deg, #0b3a6f 0%, #082b52 100%);
        color: #fff;
        display: grid;
        grid-template-columns: 1.2fr .8fr;
        gap: 20px;
    }

    .brand-badge {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 58px;
        height: 58px;
        border-radius: 18px;
        background: rgba(255,255,255,.14);
        font-weight: 900;
        font-size: 24px;
        margin-bottom: 14px;
        border: 1px solid rgba(255,255,255,.18);
    }

    .receipt-top h1 {
        margin: 0 0 8px;
        font-size: 1.9rem;
        font-weight: 900;
    }

    .receipt-top p {
        margin: 0;
        color: rgba(255,255,255,.8);
        line-height: 1.6;
        font-size: .95rem;
    }

    .top-mini {
        background: rgba(255,255,255,.08);
        border: 1px solid rgba(255,255,255,.14);
        border-radius: 20px;
        padding: 18px;
    }

    .top-mini .mini-row {
        display: flex;
        justify-content: space-between;
        gap: 10px;
        padding: 8px 0;
        border-bottom: 1px dashed rgba(255,255,255,.12);
    }

    .top-mini .mini-row:last-child {
        border-bottom: none;
    }

    .top-mini .label {
        color: rgba(255,255,255,.7);
        font-size: .85rem;
    }

    .top-mini .value {
        font-weight: 800;
        text-align: right;
    }

    .receipt-body {
        padding: 28px 30px 30px;
    }

    .receipt-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 18px;
        margin-bottom: 22px;
    }

    .info-card {
        border: 1px solid #e8eef5;
        background: #fcfdff;
        border-radius: 22px;
        padding: 20px;
    }

    .info-card h3 {
        margin: 0 0 16px;
        color: #0f172a;
        font-size: 1rem;
        font-weight: 800;
    }

    .info-list {
        display: grid;
        gap: 12px;
    }

    .info-item {
        display: flex;
        justify-content: space-between;
        gap: 10px;
        border-bottom: 1px dashed #e2e8f0;
        padding-bottom: 10px;
    }

    .info-item:last-child {
        border-bottom: none;
        padding-bottom: 0;
    }

    .info-item .label {
        color: #64748b;
        font-size: .9rem;
    }

    .info-item .value {
        text-align: right;
        font-weight: 700;
        color: #0f172a;
        word-break: break-word;
    }

    .amount-highlight {
        margin-bottom: 22px;
        border-radius: 24px;
        padding: 22px;
        background: linear-gradient(135deg, #eff6ff 0%, #f0fdf4 100%);
        border: 1px solid #dbeafe;
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 14px;
    }

    .amount-box {
        background: rgba(255,255,255,.8);
        border: 1px solid #e2e8f0;
        border-radius: 18px;
        padding: 16px;
    }

    .amount-box .label {
        display: block;
        margin-bottom: 8px;
        color: #64748b;
        font-size: .82rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .03em;
    }

    .amount-box .value {
        font-size: 1.12rem;
        font-weight: 900;
        color: #0f172a;
    }

    .receipt-note {
        border-radius: 20px;
        padding: 18px 20px;
        background: #fff7ed;
        border: 1px solid #fed7aa;
        color: #9a3412;
        line-height: 1.7;
        font-size: .93rem;
    }

    .receipt-footer {
        margin-top: 24px;
        padding-top: 18px;
        border-top: 1px dashed #dbe4ef;
        display: flex;
        justify-content: space-between;
        gap: 14px;
        flex-wrap: wrap;
        color: #64748b;
        font-size: .88rem;
    }

    .status-chip {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        border-radius: 999px;
        padding: 8px 12px;
        background: #eef2ff;
        color: #3730a3;
        font-weight: 800;
        font-size: .82rem;
        text-transform: capitalize;
    }

    @media (max-width: 991px) {
        .receipt-top,
        .receipt-grid,
        .amount-highlight {
            grid-template-columns: 1fr;
        }
    }

    @media (max-width: 640px) {
        .receipt-page {
            padding: 14px;
        }

        .receipt-top,
        .receipt-body {
            padding: 18px;
        }

        .info-item {
            flex-direction: column;
        }

        .info-item .value {
            text-align: left;
        }
    }

    @media print {
        body {
            background: #fff !important;
        }

        .receipt-actions,
        .sidebar,
        .portal-main > .topbar,
        .portal-main > .portal-content > *:not(.receipt-shell),
        .portal-layout > .sidebar,
        .portal-main > :not(.portal-content),
        .btn-receipt {
            display: none !important;
        }

        .portal-layout,
        .portal-main,
        .portal-content,
        .receipt-page {
            padding: 0 !important;
            margin: 0 !important;
            width: 100% !important;
        }

        .receipt-shell {
            max-width: 100% !important;
            box-shadow: none !important;
            border: none !important;
            border-radius: 0 !important;
        }
    }
</style>

<div class="portal-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <div class="portal-main">
        <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

        <div class="portal-content receipt-page">
            <div class="receipt-actions">
                <div class="receipt-actions-left">
                    <a href="<?= e(url('repayments/payment_history.php')) ?>" class="btn-receipt">
                        <i class="fa fa-arrow-left"></i>
                        Back to History
                    </a>

                    <a href="<?= e(url('repayments/record_payment.php')) ?>" class="btn-receipt">
                        <i class="fa fa-plus-circle"></i>
                        New Payment
                    </a>
                </div>

                <div class="receipt-actions-right">
                    <button type="button" class="btn-receipt btn-receipt-primary" onclick="window.print()">
                        <i class="fa fa-print"></i>
                        Print Receipt
                    </button>
                </div>
            </div>

            <div class="receipt-shell">
                <div class="receipt-top">
                    <div>
                        <div class="brand-badge">P</div>
                        <h1>Payment Receipt</h1>
                        <p>
                            PERYOM MICROFINANCE<br>
                            Receipt ya malipo ya mkopo iliyohifadhiwa rasmi kwenye mfumo.
                        </p>
                    </div>

                    <div class="top-mini">
                        <div class="mini-row">
                            <div class="label">Receipt No</div>
                            <div class="value"><?= e($receiptNumber) ?></div>
                        </div>
                        <div class="mini-row">
                            <div class="label">Payment ID</div>
                            <div class="value"><?= e((string)$paymentId) ?></div>
                        </div>
                        <div class="mini-row">
                            <div class="label">Printed At</div>
                            <div class="value"><?= e($printedAt) ?></div>
                        </div>
                        <div class="mini-row">
                            <div class="label">Loan Status</div>
                            <div class="value">
                                <span class="status-chip">
                                    <i class="fa fa-circle-check"></i>
                                    <?= e((string)($receipt['loan_status'] ?? '—')) ?>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="receipt-body">
                    <div class="receipt-grid">
                        <div class="info-card">
                            <h3>Customer Information</h3>
                            <div class="info-list">
                                <div class="info-item">
                                    <div class="label">Customer Name</div>
                                    <div class="value"><?= e($customerName) ?></div>
                                </div>
                                <div class="info-item">
                                    <div class="label">Phone</div>
                                    <div class="value"><?= e((string)($receipt['phone'] ?? '—')) ?></div>
                                </div>
                                <div class="info-item">
                                    <div class="label">Email</div>
                                    <div class="value"><?= e((string)($receipt['email'] ?? '—')) ?></div>
                                </div>
                                <div class="info-item">
                                    <div class="label">Address</div>
                                    <div class="value"><?= e((string)($receipt['address'] ?? '—')) ?></div>
                                </div>
                            </div>
                        </div>

                        <div class="info-card">
                            <h3>Loan & Payment Information</h3>
                            <div class="info-list">
                                <div class="info-item">
                                    <div class="label">Loan Number</div>
                                    <div class="value"><?= e((string)($receipt['loan_number'] ?? '—')) ?></div>
                                </div>
                                <div class="info-item">
                                    <div class="label">Payment Date</div>
                                    <div class="value"><?= e(safe_date((string)($receipt['payment_date'] ?? ''))) ?></div>
                                </div>
                                <div class="info-item">
                                    <div class="label">Payment Method</div>
                                    <div class="value"><?= e((string)($receipt['payment_method'] ?? '—')) ?></div>
                                </div>
                                <div class="info-item">
                                    <div class="label">Reference No</div>
                                    <div class="value"><?= e((string)($receipt['reference_no'] ?? '—')) ?></div>
                                </div>
                                <div class="info-item">
                                    <div class="label">Recorded At</div>
                                    <div class="value"><?= e(safe_date((string)($receipt['created_at'] ?? ''), 'd M Y H:i')) ?></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="amount-highlight">
                        <div class="amount-box">
                            <span class="label">Previous Paid</span>
                            <div class="value"><?= e(money_value($previousPaid)) ?></div>
                        </div>
                        <div class="amount-box">
                            <span class="label">This Payment</span>
                            <div class="value"><?= e(money_value($amountPaid)) ?></div>
                        </div>
                        <div class="amount-box">
                            <span class="label">Total Paid Now</span>
                            <div class="value"><?= e(money_value($totalPaid)) ?></div>
                        </div>
                        <div class="amount-box">
                            <span class="label">Remaining Balance</span>
                            <div class="value"><?= e(money_value($balance)) ?></div>
                        </div>
                    </div>

                    <div class="receipt-grid">
                        <div class="info-card">
                            <h3>Financial Summary</h3>
                            <div class="info-list">
                                <div class="info-item">
                                    <div class="label">Total Payable</div>
                                    <div class="value"><?= e(money_value($totalPayable)) ?></div>
                                </div>
                                <div class="info-item">
                                    <div class="label">Balance Before This Payment</div>
                                    <div class="value"><?= e(money_value($previousBalance)) ?></div>
                                </div>
                                <div class="info-item">
                                    <div class="label">Amount Paid</div>
                                    <div class="value"><?= e(money_value($amountPaid)) ?></div>
                                </div>
                                <div class="info-item">
                                    <div class="label">Current Balance</div>
                                    <div class="value"><?= e(money_value($balance)) ?></div>
                                </div>
                            </div>
                        </div>

                        <div class="info-card">
                            <h3>Notes</h3>
                            <div style="line-height:1.8; color:#334155; min-height:140px;">
                                <?= nl2br(e((string)($receipt['notes'] ?? 'No additional notes.'))) ?>
                            </div>
                        </div>
                    </div>

                    <div class="receipt-note">
                        <strong>Notice:</strong>
                        Receipt hii ni uthibitisho wa malipo yaliyopokelewa kwenye mfumo. 
                        Tafadhali hakikisha taarifa za kiasi, tarehe, na reference number ni sahihi. 
                        Hifadhi receipt hii kwa kumbukumbu za baadaye.
                    </div>

                    <div class="receipt-footer">
                        <div>
                            Generated by <strong><?= e(current_user_name()) ?></strong>
                        </div>
                        <div>
                            Mfumo wa PERYOM Microfinance
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <?php require_once __DIR__ . '/../includes/footer.php'; ?>
    </div>
</div>