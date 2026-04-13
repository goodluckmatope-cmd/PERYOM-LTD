<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
check_login();

$pageTitle = 'Customer List';

if (!function_exists('e')) {
    function e($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

$search   = trim((string)($_GET['search'] ?? ''));
$status   = trim((string)($_GET['status'] ?? ''));
$branch   = trim((string)($_GET['branch'] ?? ''));
$fromDate = trim((string)($_GET['from_date'] ?? ''));
$toDate   = trim((string)($_GET['to_date'] ?? ''));

/*
|--------------------------------------------------------------------------
| HAKUNA DATA KUONEKANA MPAKA USER AFANYE SEARCH/FILTER
|--------------------------------------------------------------------------
*/
$hasFilter = (
    $search !== '' ||
    $status !== '' ||
    $branch !== '' ||
    $fromDate !== '' ||
    $toDate !== ''
);

$rows = [];

if ($hasFilter) {
    $sql = "SELECT *
            FROM customers
            WHERE 1=1";

    $params = [];
    $types  = '';

    if ($search !== '') {
        $sql .= " AND (
            full_name LIKE ?
            OR first_name LIKE ?
            OR middle_name LIKE ?
            OR last_name LIKE ?
            OR phone LIKE ?
            OR email LIKE ?
            OR national_id LIKE ?
        )";
        $like = '%' . $search . '%';
        $params = [$like, $like, $like, $like, $like, $like, $like];
        $types .= 'sssssss';
    }

    if ($status !== '') {
        $sql .= " AND status = ?";
        $params[] = $status;
        $types .= 's';
    }

    if ($branch !== '') {
        $sql .= " AND branch = ?";
        $params[] = $branch;
        $types .= 's';
    }

    if ($fromDate !== '' && $toDate !== '') {
        $sql .= " AND DATE(created_at) BETWEEN ? AND ?";
        $params[] = $fromDate;
        $params[] = $toDate;
        $types .= 'ss';
    } elseif ($fromDate !== '') {
        $sql .= " AND DATE(created_at) >= ?";
        $params[] = $fromDate;
        $types .= 's';
    } elseif ($toDate !== '') {
        $sql .= " AND DATE(created_at) <= ?";
        $params[] = $toDate;
        $types .= 's';
    }

    $sql .= " ORDER BY id DESC";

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
    .customer-avatar {
        width: 42px;
        height: 42px;
        border-radius: 50%;
        object-fit: cover;
        border: 2px solid #e5edf5;
        background: #f8fafc;
    }

    .customer-avatar-fallback {
        width: 42px;
        height: 42px;
        border-radius: 50%;
        background: #0b3a6f;
        color: #fff;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: 700;
        font-size: 14px;
    }

    .status-badge {
        display: inline-block;
        padding: 6px 10px;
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

    .customer-name {
        font-weight: 700;
        color: #0f172a;
        margin-bottom: 2px;
    }

    .customer-sub {
        font-size: 12px;
        color: #64748b;
    }

    .action-wrap {
        display: flex;
        gap: 6px;
        flex-wrap: wrap;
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
        color: var(--portal-primary);
    }

    .empty-search-box {
        text-align: center;
        padding: 48px 20px;
        border: 1px dashed #cbd5e1;
        border-radius: 18px;
        background: #f8fafc;
    }

    .empty-search-box .icon {
        font-size: 40px;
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
</style>

<div class="portal-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <div class="portal-main">
        <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

        <div class="portal-content">
            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                <div class="portal-page-header mb-0">
                    <h2>Customer List</h2>
                    <p>Orodha kamili ya wateja wote wenye taarifa za KYC.</p>
                </div>

                <a href="<?= e(url('customers/add_customer.php')) ?>" class="btn btn-primary">
                    <i class="fa fa-user-plus me-2"></i>Add New Customer
                </a>
            </div>

            <?= display_flash(); ?>

            <?php
            $totalCustomers = count($rows);
            $activeCount = 0;
            $inactiveCount = 0;
            $blockedCount = 0;

            foreach ($rows as $r) {
                $st = strtolower((string)($r['status'] ?? ''));
                if ($st === 'active') {
                    $activeCount++;
                } elseif ($st === 'inactive') {
                    $inactiveCount++;
                } elseif ($st === 'blocked' || $st === 'blacklisted') {
                    $blockedCount++;
                }
            }
            ?>

            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <div class="mini-stat-box">
                        <div class="label">Total Customers</div>
                        <div class="value"><?= number_format($totalCustomers) ?></div>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="mini-stat-box">
                        <div class="label">Active Customers</div>
                        <div class="value"><?= number_format($activeCount) ?></div>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="mini-stat-box">
                        <div class="label">Blocked / Blacklisted</div>
                        <div class="value"><?= number_format($blockedCount) ?></div>
                    </div>
                </div>
            </div>

            <div class="portal-card mb-4">
                <div class="portal-card-body">
                    <form method="GET" class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Search</label>
                            <input
                                type="text"
                                name="search"
                                class="form-control"
                                placeholder="Search by name, phone, email or NIDA"
                                value="<?= e($search) ?>"
                            >
                        </div>

                        <div class="col-md-2">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                <option value="">All Status</option>
                                <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active</option>
                                <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                                <option value="blocked" <?= $status === 'blocked' ? 'selected' : '' ?>>Blocked</option>
                                <option value="blacklisted" <?= $status === 'blacklisted' ? 'selected' : '' ?>>Blacklisted</option>
                            </select>
                        </div>

                        <div class="col-md-2">
                            <label class="form-label">Branch</label>
                            <select name="branch" class="form-select">
                                <option value="">All Branches</option>
                                <option value="Tunduru" <?= $branch === 'Tunduru' ? 'selected' : '' ?>>Tunduru</option>
                                <option value="Manyara" <?= $branch === 'Manyara' ? 'selected' : '' ?>>Manyara</option>
                            </select>
                        </div>

                        <div class="col-md-2">
                            <label class="form-label">From Date</label>
                            <input
                                type="date"
                                name="from_date"
                                class="form-control"
                                value="<?= e($fromDate) ?>"
                            >
                        </div>

                        <div class="col-md-2">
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
                                <i class="fa fa-search me-2"></i>Filter
                            </button>
                        </div>

                        <div class="col-md-2">
                            <label class="form-label d-block">&nbsp;</label>
                            <a href="<?= e(url('customers/customer_list.php')) ?>" class="btn btn-light border w-100">
                                Reset
                            </a>
                        </div>
                    </form>
                </div>
            </div>

            <div class="portal-card">
                <div class="portal-card-body">

                    <?php if (!$hasFilter): ?>
                        <div class="empty-search-box mb-4">
                            <div class="icon"><i class="fa fa-search"></i></div>
                            <div class="title">Hakuna wateja wanaoonekana kwa sasa</div>
                            <div class="desc">
                                Tafadhali andika search, chagua branch, status au date range ndipo taarifa za wateja zionekane.
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Photo</th>
                                    <th>Customer</th>
                                    <th>Phone</th>
                                    <th>Location</th>
                                    <th>Occupation</th>
                                    <th>NIDA</th>
                                    <th>Status</th>
                                    <th>Created</th>
                                    <th style="width: 260px;">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$hasFilter): ?>
                                    <tr>
                                        <td colspan="10" class="text-center text-muted py-5">
                                            Tafadhali fanya search au chagua filter kwanza kuona customer list.
                                        </td>
                                    </tr>
                                <?php elseif (!$rows): ?>
                                    <tr>
                                        <td colspan="10" class="text-center text-muted py-4">No customers found.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($rows as $i => $row): ?>
                                        <?php
                                            $photo = trim((string)($row['photo'] ?? ''));
                                            $fullName = trim((string)($row['full_name'] ?? ''));
                                            $initial = strtoupper(substr($fullName !== '' ? $fullName : 'C', 0, 1));
                                            $statusValue = strtolower((string)($row['status'] ?? 'active'));

                                            $statusClass = match ($statusValue) {
                                                'active' => 'status-active',
                                                'inactive' => 'status-inactive',
                                                'blocked', 'blacklisted' => 'status-blocked',
                                                default => 'status-inactive',
                                            };
                                        ?>
                                        <tr>
                                            <td><?= $i + 1 ?></td>

                                            <td>
                                                <?php if ($photo !== '' && file_exists(__DIR__ . '/../uploads/customers/' . $photo)): ?>
                                                    <img src="<?= e(url('uploads/customers/' . $photo)) ?>" alt="Customer Photo" class="customer-avatar">
                                                <?php else: ?>
                                                    <div class="customer-avatar-fallback"><?= e($initial) ?></div>
                                                <?php endif; ?>
                                            </td>

                                            <td>
                                                <div class="customer-name"><?= e($fullName) ?></div>
                                                <div class="customer-sub"><?= e((string)($row['email'] ?? '')) ?></div>
                                            </td>

                                            <td>
                                                <div><?= e((string)($row['phone'] ?? '')) ?></div>
                                                <div class="customer-sub"><?= e((string)($row['alt_phone'] ?? '')) ?></div>
                                            </td>

                                            <td>
                                                <div><?= e((string)($row['branch'] ?? '')) ?></div>
                                                <div class="customer-sub">
                                                    <?= e((string)($row['region_name'] ?? '')) ?>
                                                    <?= !empty($row['district_name']) ? ' / ' . e((string)$row['district_name']) : '' ?>
                                                </div>
                                            </td>

                                            <td><?= e((string)($row['occupation'] ?? '')) ?></td>
                                            <td><?= e((string)($row['national_id'] ?? '')) ?></td>

                                            <td>
                                                <span class="status-badge <?= e($statusClass) ?>">
                                                    <?= e((string)($row['status'] ?? '')) ?>
                                                </span>
                                            </td>

                                            <td><?= e(formatDate((string)($row['created_at'] ?? ''))) ?></td>

                                            <td>
                                                <div class="action-wrap">
                                                    <a href="<?= e(url('customers/customer_statement.php?customer_id=' . (int)($row['id'] ?? 0))) ?>" class="btn btn-sm btn-outline-primary">
                                                        View
                                                    </a>

                                                    <a href="<?= e(url('customers/customer_history.php?customer_id=' . (int)($row['id'] ?? 0))) ?>" class="btn btn-sm btn-outline-secondary">
                                                        History
                                                    </a>

                                                    <a href="<?= e(url('customers/edit_customer.php?id=' . (int)($row['id'] ?? 0))) ?>" class="btn btn-sm btn-outline-success">
                                                        Edit
                                                    </a>

                                                    <a href="<?= e(url('customers/delete_customer.php?id=' . (int)($row['id'] ?? 0))) ?>"
                                                       class="btn btn-sm btn-outline-danger"
                                                       onclick="return confirm('Una uhakika unataka kufuta customer huyu?');">
                                                        Delete
                                                    </a>
                                                </div>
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