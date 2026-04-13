<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
check_login();

$pageTitle = 'Loan List';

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

$search   = trim((string)($_GET['search'] ?? ''));
$status   = trim((string)($_GET['status'] ?? ''));
$fromDate = trim((string)($_GET['from_date'] ?? ''));
$toDate   = trim((string)($_GET['to_date'] ?? ''));

$hasFilter = (
    $search !== '' ||
    $status !== '' ||
    $fromDate !== '' ||
    $toDate !== ''
);

$rows = [];

if ($hasFilter && has_table($conn, 'loans') && has_table($conn, 'customers')) {
    $hasUsers        = has_table($conn, 'users');
    $hasApprovedBy   = table_has_column($conn, 'loans', 'approved_by');
    $hasRejectReason = table_has_column($conn, 'loans', 'reject_reason');
    $hasBankDoc      = table_has_column($conn, 'loans', 'bank_statement_doc');
    $hasContractDoc  = table_has_column($conn, 'loans', 'contract_doc');
    $hasOtherDoc     = table_has_column($conn, 'loans', 'other_doc');
    $hasTotalPayable = table_has_column($conn, 'loans', 'total_payable');
    $hasAppDate      = table_has_column($conn, 'loans', 'application_date');
    $hasCreatedAt    = table_has_column($conn, 'loans', 'created_at');
    $hasBranch       = table_has_column($conn, 'customers', 'branch');

    $dateColumn = $hasAppDate ? 'l.application_date' : ($hasCreatedAt ? 'l.created_at' : 'l.id');

    $selectApprovedBy = ($hasUsers && $hasApprovedBy)
        ? ", u.full_name AS approved_by_name"
        : ", '' AS approved_by_name";

    $selectRejectReason = $hasRejectReason
        ? ", l.reject_reason"
        : ", '' AS reject_reason";

    $selectDocs = '';
    $selectDocs .= $hasBankDoc ? ", l.bank_statement_doc" : ", '' AS bank_statement_doc";
    $selectDocs .= $hasContractDoc ? ", l.contract_doc" : ", '' AS contract_doc";
    $selectDocs .= $hasOtherDoc ? ", l.other_doc" : ", '' AS other_doc";

    $selectTotalPayable = $hasTotalPayable
        ? ", l.total_payable"
        : ", l.principal_amount AS total_payable";

    $selectDate = $hasAppDate
        ? ", l.application_date"
        : ($hasCreatedAt ? ", l.created_at AS application_date" : ", '' AS application_date");

    $selectBranch = $hasBranch
        ? ", c.branch"
        : ", '' AS branch";

    $joinUsers = ($hasUsers && $hasApprovedBy)
        ? " LEFT JOIN users u ON u.id = l.approved_by "
        : "";

    $sql = "SELECT
                l.*,
                c.full_name,
                c.first_name,
                c.middle_name,
                c.last_name,
                c.phone
                {$selectBranch}
                {$selectApprovedBy}
                {$selectRejectReason}
                {$selectDocs}
                {$selectTotalPayable}
                {$selectDate}
            FROM loans l
            LEFT JOIN customers c ON c.id = l.customer_id
            {$joinUsers}
            WHERE 1=1";

    $params = [];
    $types  = '';

    if ($search !== '') {
        $sql .= " AND (
            l.loan_number LIKE ?
            OR c.full_name LIKE ?
            OR c.first_name LIKE ?
            OR c.middle_name LIKE ?
            OR c.last_name LIKE ?
            OR c.phone LIKE ?
        )";
        $like = '%' . $search . '%';
        array_push($params, $like, $like, $like, $like, $like, $like);
        $types .= 'ssssss';
    }

    if ($status !== '') {
        $sql .= " AND l.loan_status = ?";
        $params[] = $status;
        $types .= 's';
    }

    if ($fromDate !== '' && $toDate !== '') {
        $sql .= " AND DATE({$dateColumn}) BETWEEN ? AND ?";
        $params[] = $fromDate;
        $params[] = $toDate;
        $types .= 'ss';
    } elseif ($fromDate !== '') {
        $sql .= " AND DATE({$dateColumn}) >= ?";
        $params[] = $fromDate;
        $types .= 's';
    } elseif ($toDate !== '') {
        $sql .= " AND DATE({$dateColumn}) <= ?";
        $params[] = $toDate;
        $types .= 's';
    }

    $sql .= " ORDER BY {$dateColumn} DESC, l.id DESC";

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

$isAjax = isset($_GET['ajax']) && $_GET['ajax'] === '1';

function renderLoanTableRows(array $rows, bool $hasFilter): string
{
    ob_start();
    ?>
    <?php if (!$hasFilter): ?>
        <tr>
            <td colspan="10" class="text-center py-5">
                <div class="empty-state-wrap">
                    <div class="empty-state-icon">🔍</div>
                    <div class="empty-state-title">Hakuna taarifa zinazoonekana bado</div>
                    <div class="empty-state-text">Tafadhali andika search au tumia filters kuona orodha ya mikopo.</div>
                </div>
            </td>
        </tr>
    <?php elseif (!$rows): ?>
        <tr>
            <td colspan="10" class="text-center py-5">
                <div class="empty-state-wrap">
                    <div class="empty-state-icon">📭</div>
                    <div class="empty-state-title">Hakuna data iliyopatikana</div>
                    <div class="empty-state-text">Jaribu kubadili jina, status au date range.</div>
                </div>
            </td>
        </tr>
    <?php else: ?>
        <?php foreach ($rows as $i => $row): ?>
            <?php
                $loanStatus = strtolower((string)($row['loan_status'] ?? 'pending'));
                $statusClass = match ($loanStatus) {
                    'pending' => 'status-pending',
                    'approved', 'active' => 'status-approved',
                    'rejected' => 'status-rejected',
                    'overdue' => 'status-overdue',
                    'closed' => 'status-closed',
                    default => 'status-pending',
                };

                $customerName = trim((string)($row['full_name'] ?? ''));
                if ($customerName === '') {
                    $customerName = trim(
                        (string)($row['first_name'] ?? '') . ' ' .
                        (string)($row['middle_name'] ?? '') . ' ' .
                        (string)($row['last_name'] ?? '')
                    );
                }

                $hasDocs = !empty($row['bank_statement_doc']) || !empty($row['contract_doc']) || !empty($row['other_doc']);
            ?>
            <tr>
                <td><?= $i + 1 ?></td>

                <td>
                    <div><strong><?= e((string)($row['loan_number'] ?? '')) ?></strong></div>
                    <?php if (!empty($row['branch'])): ?>
                        <div class="mini-note"><?= e((string)$row['branch']) ?></div>
                    <?php endif; ?>
                </td>

                <td>
                    <div><strong><?= e($customerName) ?></strong></div>
                    <div class="mini-note"><?= e((string)($row['phone'] ?? '')) ?></div>
                </td>

                <td><?= number_format((float)($row['principal_amount'] ?? 0), 2) ?></td>
                <td><?= number_format((float)($row['total_payable'] ?? 0), 2) ?></td>

                <td>
                    <span class="loan-status <?= e($statusClass) ?>">
                        <?= e(ucfirst((string)($row['loan_status'] ?? ''))) ?>
                    </span>

                    <?php if (!empty($row['reject_reason'])): ?>
                        <div class="mini-note mt-1">
                            <strong>Reason:</strong> <?= e((string)$row['reject_reason']) ?>
                        </div>
                    <?php endif; ?>
                </td>

                <td>
                    <?php if ($hasDocs): ?>
                        <?php if (!empty($row['bank_statement_doc'])): ?>
                            <span class="doc-badge">Bank Statement</span>
                        <?php endif; ?>
                        <?php if (!empty($row['contract_doc'])): ?>
                            <span class="doc-badge">Contract</span>
                        <?php endif; ?>
                        <?php if (!empty($row['other_doc'])): ?>
                            <span class="doc-badge">Other Doc</span>
                        <?php endif; ?>
                    <?php else: ?>
                        <span class="mini-note">No docs</span>
                    <?php endif; ?>
                </td>

                <td>
                    <?php if (!empty($row['approved_by_name'])): ?>
                        <strong><?= e((string)$row['approved_by_name']) ?></strong>
                        <div class="mini-note">Admin</div>
                    <?php else: ?>
                        <span class="mini-note">Not yet</span>
                    <?php endif; ?>
                </td>

                <td><?= e((string)($row['application_date'] ?? '')) ?></td>

                <td style="white-space: nowrap;">
                    <a href="<?= e(url('loans/view_loan.php?id=' . (int)($row['id'] ?? 0))) ?>" class="btn btn-sm btn-primary">View</a>
                    <a href="<?= e(url('loans/loan_topup.php?loan_id=' . (int)($row['id'] ?? 0))) ?>" class="btn btn-sm btn-success">Topup</a>
                </td>
            </tr>
        <?php endforeach; ?>
    <?php endif; ?>
    <?php
    return (string)ob_get_clean();
}

if ($isAjax) {
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'tbody' => renderLoanTableRows($rows, $hasFilter),
        'count' => count($rows),
        'hasFilter' => $hasFilter,
    ]);
    exit;
}

require_once __DIR__ . '/../includes/header.php';
?>
<style>
    .loan-status {
        display: inline-block;
        padding: 6px 10px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: .3px;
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

    .mini-note {
        font-size: 12px;
        color: #64748b;
    }

    .doc-badge {
        display: inline-block;
        padding: 5px 8px;
        border-radius: 999px;
        font-size: 10px;
        font-weight: 700;
        background: rgba(11,58,111,0.10);
        color: #0b3a6f;
        border: 1px solid rgba(11,58,111,0.14);
        margin: 2px;
    }

    .loan-toolbar {
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 16px;
    }

    .loan-toolbar-left {
        display: flex;
        gap: 10px;
        align-items: center;
        flex-wrap: wrap;
    }

    .result-count-badge {
        background: #eef6ff;
        color: #0b3a6f;
        border: 1px solid #cfe3ff;
        padding: 8px 12px;
        border-radius: 999px;
        font-size: 12px;
        font-weight: 700;
    }

    .empty-state-wrap {
        padding: 16px;
    }

    .empty-state-icon {
        font-size: 34px;
        margin-bottom: 10px;
    }

    .empty-state-title {
        font-size: 17px;
        font-weight: 700;
        color: #334155;
        margin-bottom: 6px;
    }

    .empty-state-text {
        font-size: 13px;
        color: #64748b;
    }

    .loading-overlay-text {
        font-size: 13px;
        color: #0f172a;
        font-weight: 600;
    }

    .table-loader-row td {
        background: #fcfdff;
    }

    @media print {
        .no-print,
        .main-header,
        .main-sidebar,
        .portal-page-header p,
        .content-header,
        .btn,
        form,
        .loan-toolbar {
            display: none !important;
        }

        .portal-card,
        .portal-card-body {
            box-shadow: none !important;
            border: none !important;
        }

        .portal-main,
        .portal-content {
            margin: 0 !important;
            padding: 0 !important;
        }
    }
</style>

<div class="portal-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <div class="portal-main">
        <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

        <div class="portal-content">
            <div class="portal-page-header">
                <h2>Loan List</h2>
                <p>Search, filter, print na export orodha ya mikopo kwa urahisi zaidi.</p>
            </div>

            <?= display_flash(); ?>

            <div class="portal-card">
                <div class="portal-card-body">
                    <form id="loanFilterForm" method="GET" class="row g-3 mb-4 no-print">
                        <div class="col-md-4">
                            <label class="form-label">Search</label>
                            <input
                                type="text"
                                name="search"
                                id="searchInput"
                                class="form-control"
                                placeholder="Loan number, customer name or phone"
                                value="<?= e($search) ?>"
                                autocomplete="off"
                            >
                        </div>

                        <div class="col-md-2">
                            <label class="form-label">Status</label>
                            <select name="status" id="statusInput" class="form-select">
                                <option value="">All Status</option>
                                <option value="pending" <?= $status === 'pending' ? 'selected' : '' ?>>Pending</option>
                                <option value="approved" <?= $status === 'approved' ? 'selected' : '' ?>>Approved</option>
                                <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active</option>
                                <option value="overdue" <?= $status === 'overdue' ? 'selected' : '' ?>>Overdue</option>
                                <option value="closed" <?= $status === 'closed' ? 'selected' : '' ?>>Closed</option>
                                <option value="rejected" <?= $status === 'rejected' ? 'selected' : '' ?>>Rejected</option>
                            </select>
                        </div>

                        <div class="col-md-2">
                            <label class="form-label">From Date</label>
                            <input type="date" name="from_date" id="fromDateInput" class="form-control" value="<?= e($fromDate) ?>">
                        </div>

                        <div class="col-md-2">
                            <label class="form-label">To Date</label>
                            <input type="date" name="to_date" id="toDateInput" class="form-control" value="<?= e($toDate) ?>">
                        </div>

                        <div class="col-md-2 d-flex align-items-end gap-2">
                            <button type="submit" class="btn btn-primary w-100">Search / Filter</button>
                        </div>
                    </form>

                    <div class="loan-toolbar no-print">
                        <div class="loan-toolbar-left">
                            <div id="resultCountBadge" class="result-count-badge">
                                Results: <?= count($rows) ?>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap gap-2">
                            <a id="exportExcelBtn" href="<?= e(url('loans/export_loans_excel.php?' . http_build_query([
                                'search' => $search,
                                'status' => $status,
                                'from_date' => $fromDate,
                                'to_date' => $toDate,
                            ]))) ?>" class="btn btn-success btn-sm">
                                Export Excel
                            </a>

                            <a id="exportPdfBtn" href="<?= e(url('loans/export_loans_pdf.php?' . http_build_query([
                                'search' => $search,
                                'status' => $status,
                                'from_date' => $fromDate,
                                'to_date' => $toDate,
                            ]))) ?>" class="btn btn-danger btn-sm" target="_blank">
                                Export PDF
                            </a>

                            <button type="button" onclick="window.print()" class="btn btn-dark btn-sm">
                                Print
                            </button>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover align-middle" id="loanTable">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Loan No</th>
                                    <th>Customer</th>
                                    <th>Principal</th>
                                    <th>Total Payable</th>
                                    <th>Status</th>
                                    <th>Documents</th>
                                    <th>Approved By</th>
                                    <th>Application Date</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody id="loanTableBody">
                                <?= renderLoanTableRows($rows, $hasFilter) ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <?php require_once __DIR__ . '/../includes/footer.php'; ?>
    </div>
</div>

<script>
(function () {
    const form = document.getElementById('loanFilterForm');
    const tableBody = document.getElementById('loanTableBody');
    const resultCountBadge = document.getElementById('resultCountBadge');
    const searchInput = document.getElementById('searchInput');
    const statusInput = document.getElementById('statusInput');
    const fromDateInput = document.getElementById('fromDateInput');
    const toDateInput = document.getElementById('toDateInput');
    const exportExcelBtn = document.getElementById('exportExcelBtn');
    const exportPdfBtn = document.getElementById('exportPdfBtn');

    let debounceTimer = null;
    let activeController = null;

    function buildQuery() {
        const params = new URLSearchParams();

        if (searchInput.value.trim() !== '') {
            params.set('search', searchInput.value.trim());
        }

        if (statusInput.value !== '') {
            params.set('status', statusInput.value);
        }

        if (fromDateInput.value !== '') {
            params.set('from_date', fromDateInput.value);
        }

        if (toDateInput.value !== '') {
            params.set('to_date', toDateInput.value);
        }

        return params;
    }

    function updateExportLinks(params) {
        const queryString = params.toString();
        exportExcelBtn.href = "<?= e(url('loans/export_loans_excel.php')) ?>" + (queryString ? '?' + queryString : '');
        exportPdfBtn.href   = "<?= e(url('loans/export_loans_pdf.php')) ?>" + (queryString ? '?' + queryString : '');
    }

    function updateBrowserUrl(params) {
        const url = new URL(window.location.href);
        url.search = params.toString();
        window.history.replaceState({}, '', url.toString());
    }

    function showLoading() {
        tableBody.innerHTML = `
            <tr class="table-loader-row">
                <td colspan="10" class="text-center py-5">
                    <div class="loading-overlay-text">Loading results...</div>
                </td>
            </tr>
        `;
    }

    async function fetchLoans() {
        const params = buildQuery();
        params.set('ajax', '1');

        updateBrowserUrl(buildQuery());
        updateExportLinks(buildQuery());

        if (activeController) {
            activeController.abort();
        }

        activeController = new AbortController();

        showLoading();

        try {
            const response = await fetch(window.location.pathname + '?' + params.toString(), {
                method: 'GET',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                signal: activeController.signal
            });

            const data = await response.json();

            tableBody.innerHTML = data.tbody || '';
            resultCountBadge.textContent = 'Results: ' + (data.count || 0);
        } catch (error) {
            if (error.name === 'AbortError') {
                return;
            }

            tableBody.innerHTML = `
                <tr>
                    <td colspan="10" class="text-center text-danger py-5">
                        Failed to load data. Please try again.
                    </td>
                </tr>
            `;
        }
    }

    function triggerDebouncedFetch() {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(fetchLoans, 400);
    }

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        fetchLoans();
    });

    searchInput.addEventListener('input', triggerDebouncedFetch);
    statusInput.addEventListener('change', fetchLoans);
    fromDateInput.addEventListener('change', fetchLoans);
    toDateInput.addEventListener('change', fetchLoans);

    updateExportLinks(buildQuery());
})();
</script>