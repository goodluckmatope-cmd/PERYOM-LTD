<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
check_login();

$pageTitle = 'Blacklist / Blocked Customers';

$search = trim((string)($_GET['search'] ?? ''));
$branch = trim((string)($_GET['branch'] ?? ''));

$rows = [];

$sql = "SELECT *
        FROM customers
        WHERE status IN ('blocked', 'blacklisted')";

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
    $types  = 'sssssss';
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
    .status-badge{
        display:inline-block;
        padding:6px 10px;
        border-radius:999px;
        font-size:11px;
        font-weight:800;
        text-transform:uppercase;
        background:rgba(239,68,68,0.12);
        color:#b91c1c;
        border:1px solid rgba(239,68,68,0.18);
    }
    .mini-text{
        font-size:12px;
        color:#64748b;
    }
    .strong-name{
        font-weight:700;
        color:#0f172a;
    }
</style>

<div class="portal-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="portal-main">
        <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

        <div class="portal-content">
            <div class="portal-page-header">
                <h2>Blacklist / Blocked Customers</h2>
                <p>Orodha ya wateja waliowekwa blocked au blacklist.</p>
            </div>

            <div class="portal-card mb-4">
                <div class="portal-card-body">
                    <form method="GET" class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label">Search</label>
                            <input type="text" name="search" class="form-control" placeholder="Search by name, phone, email or NIDA" value="<?= e($search) ?>">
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
                            <button class="btn btn-primary w-100">Filter</button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="portal-card">
                <div class="portal-card-header">
                    <h5>Blocked Customers</h5>
                </div>

                <div class="portal-card-body">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Customer</th>
                                    <th>Phone</th>
                                    <th>Email</th>
                                    <th>Branch</th>
                                    <th>NIDA</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$rows): ?>
                                    <tr><td colspan="8" class="text-center text-muted py-4">No blocked customers found.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($rows as $i => $row): ?>
                                        <tr>
                                            <td><?= $i + 1 ?></td>
                                            <td>
                                                <div class="strong-name"><?= e((string)($row['full_name'] ?? '')) ?></div>
                                                <div class="mini-text"><?= e((string)($row['address'] ?? '')) ?></div>
                                            </td>
                                            <td><?= e((string)($row['phone'] ?? '')) ?></td>
                                            <td><?= e((string)($row['email'] ?? '')) ?></td>
                                            <td><?= e((string)($row['branch'] ?? '')) ?></td>
                                            <td><?= e((string)($row['national_id'] ?? '')) ?></td>
                                            <td><span class="status-badge"><?= e((string)($row['status'] ?? '')) ?></span></td>
                                            <td>
                                                <a href="<?= e(url('customers/customer_statement.php?customer_id=' . (int)($row['id'] ?? 0))) ?>" class="btn btn-sm btn-outline-primary">
                                                    View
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