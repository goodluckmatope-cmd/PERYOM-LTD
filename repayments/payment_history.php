<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
check_login();

$pageTitle = "Payment History";

if (!function_exists('e')) {
    function e($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

$search   = trim((string)($_GET['search'] ?? ''));
$fromDate = trim((string)($_GET['from_date'] ?? ''));
$toDate   = trim((string)($_GET['to_date'] ?? ''));

/*
|--------------------------------------------------------------------------
| PAYMENT HISTORY ISIONEKANE MPAKA USER AFANYE SEARCH/FILTER
|--------------------------------------------------------------------------
*/
$hasFilter = (
    $search !== '' ||
    $fromDate !== '' ||
    $toDate !== ''
);

$rows = [];

if ($hasFilter) {
    $sql = "
        SELECT 
            r.*,
            l.loan_number,
            c.first_name,
            c.last_name
        FROM loan_repayments r
        LEFT JOIN loans l ON l.id = r.loan_id
        LEFT JOIN customers c ON c.id = l.customer_id
        WHERE 1=1
    ";

    $params = [];
    $types  = '';

    if ($search !== '') {
        $sql .= " AND (
            l.loan_number LIKE ?
            OR c.first_name LIKE ?
            OR c.last_name LIKE ?
            OR CONCAT(COALESCE(c.first_name,''), ' ', COALESCE(c.last_name,'')) LIKE ?
        )";
        $like = '%' . $search . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $types .= 'ssss';
    }

    if ($fromDate !== '' && $toDate !== '') {
        $sql .= " AND DATE(r.payment_date) BETWEEN ? AND ?";
        $params[] = $fromDate;
        $params[] = $toDate;
        $types .= 'ss';
    } elseif ($fromDate !== '') {
        $sql .= " AND DATE(r.payment_date) >= ?";
        $params[] = $fromDate;
        $types .= 's';
    } elseif ($toDate !== '') {
        $sql .= " AND DATE(r.payment_date) <= ?";
        $params[] = $toDate;
        $types .= 's';
    }

    $sql .= " ORDER BY r.id DESC";

    $stmt = mysqli_prepare($conn, $sql);

    if ($stmt) {
        if (!empty($params)) {
            mysqli_stmt_bind_param($stmt, $types, ...$params);
        }

        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);

        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = $row;
        }

        mysqli_stmt_close($stmt);
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<style>
    .payment-page-header h2 {
        margin: 0 0 6px;
        font-size: 28px;
        font-weight: 800;
        color: #0f172a;
    }

    .payment-page-header p {
        margin: 0;
        color: #64748b;
        font-size: 14px;
    }

    .payment-card {
        background: #fff;
        border: 1px solid #e2e8f0;
        border-radius: 18px;
        box-shadow: 0 10px 30px rgba(15, 23, 42, 0.05);
        overflow: hidden;
    }

    .payment-card-body {
        padding: 22px;
    }

    .mini-stat-box {
        padding: 16px;
        border-radius: 16px;
        background: #fff;
        border: 1px solid #dbe4ee;
        box-shadow: 0 10px 24px rgba(15,23,42,0.04);
        height: 100%;
    }

    .mini-stat-box .label {
        font-size: 12px;
        color: #64748b;
        margin-bottom: 6px;
    }

    .mini-stat-box .value {
        font-size: 24px;
        font-weight: 800;
        color: var(--portal-primary, #0b3a6f);
    }

    .filter-box {
        background: linear-gradient(180deg, #ffffff 0%, #f8fbff 100%);
        border: 1px solid #dbe7f3;
        border-radius: 18px;
        padding: 18px;
    }

    .empty-search-box {
        text-align: center;
        padding: 48px 20px;
        border: 1px dashed #cbd5e1;
        border-radius: 18px;
        background: #f8fafc;
    }

    .empty-search-box .icon {
        font-size: 38px;
        color: #94a3b8;
        margin-bottom: 12px;
    }

    .empty-search-box .title {
        font-size: 18px;
        font-weight: 700;
        color: #0f172a;
        margin-bottom: 6px;
    }

    .empty-search-box .desc {
        color: #64748b;
        font-size: 14px;
    }

    .table-modern thead th {
        background: #f8fafc;
        color: #334155;
        font-size: 13px;
        font-weight: 800;
        border-bottom: 1px solid #e2e8f0;
        padding: 14px 12px;
        white-space: nowrap;
    }

    .table-modern tbody td {
        padding: 14px 12px;
        vertical-align: middle;
        border-bottom: 1px solid #eef2f7;
    }

    .table-modern tbody tr:hover {
        background: #fafcff;
    }

    .loan-pill {
        display: inline-block;
        padding: 6px 10px;
        border-radius: 999px;
        background: rgba(11,58,111,0.08);
        color: #0b3a6f;
        font-size: 12px;
        font-weight: 700;
    }

    .customer-name {
        font-weight: 700;
        color: #0f172a;
    }

    .customer-sub {
        font-size: 12px;
        color: #64748b;
    }

    .amount-paid {
        font-weight: 800;
        color: #047857;
    }

    .date-badge {
        display: inline-block;
        padding: 6px 10px;
        border-radius: 10px;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        color: #334155;
        font-size: 12px;
        font-weight: 600;
    }

    @media print {
        .no-print,
        .main-sidebar,
        .portal-topbar,
        .btn,
        form {
            display: none !important;
        }

        .portal-main,
        .portal-content,
        .payment-card,
        .payment-card-body {
            margin: 0 !important;
            padding: 0 !important;
            box-shadow: none !important;
            border: none !important;
        }

        body {
            background: #fff !important;
        }
    }
</style>

<div class="portal-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <div class="portal-main">
        <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

        <div class="portal-content">
            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                <div class="payment-page-header">
                    <h2>Payment History</h2>
                    <p>Angalia historia ya malipo yote yaliyolipwa na wateja kwa mikopo yao.</p>
                </div>

                <div class="no-print d-flex gap-2">
                    <button type="button" onclick="window.print();" class="btn btn-dark">
                        <i class="fa fa-print me-2"></i>Print
                    </button>
                </div>
            </div>

            <?php
            $totalPayments = count($rows);
            $totalAmount = 0;

            foreach ($rows as $r) {
                $totalAmount += (float)($r['amount_paid'] ?? 0);
            }
            ?>

            <div class="row g-3 mb-4">
                <div class="col-md-6">
                    <div class="mini-stat-box">
                        <div class="label">Total Payments Found</div>
                        <div class="value"><?= number_format($totalPayments) ?></div>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="mini-stat-box">
                        <div class="label">Total Amount Paid</div>
                        <div class="value"><?= number_format($totalAmount, 2) ?></div>
                    </div>
                </div>
            </div>

            <div class="payment-card mb-4 no-print">
                <div class="payment-card-body">
                    <div class="filter-box">
                        <form method="GET" class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label">Search</label>
                                <input
                                    type="text"
                                    name="search"
                                    class="form-control"
                                    placeholder="Search by loan no or customer name"
                                    value="<?= e($search) ?>"
                                >
                            </div>

                            <div class="col-md-3">
                                <label class="form-label">From Date</label>
                                <input
                                    type="date"
                                    name="from_date"
                                    class="form-control"
                                    value="<?= e($fromDate) ?>"
                                >
                            </div>

                            <div class="col-md-3">
                                <label class="form-label">To Date</label>
                                <input
                                    type="date"
                                    name="to_date"
                                    class="form-control"
                                    value="<?= e($toDate) ?>"
                                >
                            </div>

                            <div class="col-md-2">
                                <label class="form-label d-block">&nbsp;</label>
                                <button class="btn btn-primary w-100">
                                    <i class="fa fa-search me-2"></i>Search
                                </button>
                            </div>

                            <div class="col-md-2">
                                <label class="form-label d-block">&nbsp;</label>
                                <a href="<?= e(url('repayments/payment_history.php')) ?>" class="btn btn-light border w-100">
                                    Reset
                                </a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="payment-card">
                <div class="payment-card-body">
                    <?php if (!$hasFilter): ?>
                        <div class="empty-search-box mb-4">
                            <div class="icon"><i class="fa fa-search"></i></div>
                            <div class="title">Hakuna taarifa zinazoonekana kwa sasa</div>
                            <div class="desc">
                                Tafadhali fanya search kwa jina la mteja, loan number au chagua date range ndipo payment history itaonekana.
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="table-responsive">
                        <table class="table table-modern align-middle">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Loan</th>
                                    <th>Customer</th>
                                    <th>Amount Paid</th>
                                    <th>Payment Date</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$hasFilter): ?>
                                    <tr>
                                        <td colspan="5" class="text-center text-muted py-5">
                                            Tafadhali fanya search kwanza ndipo majina na taarifa za malipo zionekane.
                                        </td>
                                    </tr>
                                <?php elseif (!$rows): ?>
                                    <tr>
                                        <td colspan="5" class="text-center text-muted py-4">
                                            No payment history found.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($rows as $index => $r): ?>
                                        <?php
                                            $firstName = trim((string)($r['first_name'] ?? ''));
                                            $lastName  = trim((string)($r['last_name'] ?? ''));
                                            $customerName = trim($firstName . ' ' . $lastName);
                                        ?>
                                        <tr>
                                            <td><?= $index + 1 ?></td>

                                            <td>
                                                <span class="loan-pill">
                                                    <?= e((string)($r['loan_number'] ?? 'N/A')) ?>
                                                </span>
                                            </td>

                                            <td>
                                                <div class="customer-name"><?= e($customerName !== '' ? $customerName : 'Unknown Customer') ?></div>
                                                <div class="customer-sub">Payment Record ID: <?= (int)($r['id'] ?? 0) ?></div>
                                            </td>

                                            <td>
                                                <span class="amount-paid">
                                                    <?= number_format((float)($r['amount_paid'] ?? 0), 2) ?>
                                                </span>
                                            </td>

                                            <td>
                                                <span class="date-badge">
                                                    <?= e((string)($r['payment_date'] ?? '')) ?>
                                                </span>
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