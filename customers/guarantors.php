<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
check_login();

$pageTitle = 'Guarantors';

$search = trim((string)($_GET['search'] ?? ''));
$branch = trim((string)($_GET['branch'] ?? ''));

$rows = [];

$sql = "SELECT *
        FROM customers
        WHERE guarantor_name IS NOT NULL
          AND guarantor_name <> ''";

$params = [];
$types  = '';

if ($search !== '') {
    $sql .= " AND (
        guarantor_name LIKE ?
        OR guarantor_phone LIKE ?
        OR guarantor_nida LIKE ?
        OR guarantor_relationship LIKE ?
        OR full_name LIKE ?
        OR phone LIKE ?
    )";

    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types .= 'ssssss';
}

if ($branch !== '') {
    $sql .= " AND branch = ?";
    $params[] = $branch;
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

require_once __DIR__ . '/../includes/header.php';
?>
<style>
    .g-stat-box {
        padding: 18px;
        border-radius: 16px;
        border: 1px solid #dbe4ee;
        background: #fff;
        box-shadow: 0 10px 24px rgba(15,23,42,0.04);
        height: 100%;
    }

    .g-stat-box .label {
        font-size: 12px;
        color: #64748b;
        margin-bottom: 8px;
    }

    .g-stat-box .value {
        font-size: 24px;
        font-weight: 800;
        color: var(--portal-primary);
    }

    .mini-text {
        font-size: 12px;
        color: #64748b;
    }

    .name-strong {
        font-weight: 700;
        color: #0f172a;
    }

    .status-pill {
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
</style>

<div class="portal-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <div class="portal-main">
        <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

        <div class="portal-content">
            <div class="portal-page-header">
                <h2>Guarantors</h2>
                <p>Orodha ya guarantors wote waliounganishwa na customers.</p>
            </div>

            <?php
            $totalGuarantors = count($rows);
            $activeLinked = 0;
            $blockedLinked = 0;

            foreach ($rows as $r) {
                $st = strtolower((string)($r['status'] ?? ''));
                if ($st === 'active') {
                    $activeLinked++;
                }
                if ($st === 'blocked' || $st === 'blacklisted') {
                    $blockedLinked++;
                }
            }
            ?>

            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <div class="g-stat-box">
                        <div class="label">Total Guarantors</div>
                        <div class="value"><?= number_format($totalGuarantors) ?></div>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="g-stat-box">
                        <div class="label">Linked to Active Customers</div>
                        <div class="value"><?= number_format($activeLinked) ?></div>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="g-stat-box">
                        <div class="label">Linked to Blocked Customers</div>
                        <div class="value"><?= number_format($blockedLinked) ?></div>
                    </div>
                </div>
            </div>

            <div class="portal-card mb-4">
                <div class="portal-card-body">
                    <form method="GET" class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label">Search</label>
                            <input
                                type="text"
                                name="search"
                                class="form-control"
                                placeholder="Search guarantor name, phone, NIDA, relationship or customer"
                                value="<?= e($search) ?>"
                            >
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
                            <label class="form-label d-block">&nbsp;</label>
                            <div class="d-grid">
                                <button class="btn btn-primary">Filter</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <div class="portal-card">
                <div class="portal-card-header">
                    <h5>Guarantors List</h5>
                </div>

                <div class="portal-card-body">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Guarantor</th>
                                    <th>Phone / NIDA</th>
                                    <th>Relationship</th>
                                    <th>Customer</th>
                                    <th>Branch</th>
                                    <th>Customer Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$rows): ?>
                                    <tr>
                                        <td colspan="8" class="text-center text-muted py-4">
                                            No guarantors found.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($rows as $i => $row): ?>
                                        <?php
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
                                                <div class="name-strong"><?= e((string)($row['guarantor_name'] ?? '')) ?></div>
                                                <div class="mini-text"><?= e((string)($row['guarantor_address'] ?? '')) ?></div>
                                            </td>

                                            <td>
                                                <div><?= e((string)($row['guarantor_phone'] ?? '')) ?></div>
                                                <div class="mini-text"><?= e((string)($row['guarantor_nida'] ?? '')) ?></div>
                                            </td>

                                            <td><?= e((string)($row['guarantor_relationship'] ?? '')) ?></td>

                                            <td>
                                                <div class="name-strong"><?= e((string)($row['full_name'] ?? '')) ?></div>
                                                <div class="mini-text"><?= e((string)($row['phone'] ?? '')) ?></div>
                                            </td>

                                            <td><?= e((string)($row['branch'] ?? '')) ?></td>

                                            <td>
                                                <span class="status-pill <?= e($statusClass) ?>">
                                                    <?= e((string)($row['status'] ?? '')) ?>
                                                </span>
                                            </td>

                                            <td>
                                                <a href="<?= e(url('customers/customer_statement.php?customer_id=' . (int)($row['id'] ?? 0))) ?>"
                                                   class="btn btn-sm btn-outline-primary">
                                                    View Customer
                                                </a>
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