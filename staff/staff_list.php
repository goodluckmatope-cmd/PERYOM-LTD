<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/audit_log.php';
check_login();

if (!isAdmin() && !hasPermission($conn, 'manage_staff')) {
    set_flash('danger', 'Huna ruhusa kufungua ukurasa huu.');
    redirect(url('dashboard.php'));
}

$pageTitle = 'Staff List';

if (!function_exists('e')) {
    function e($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

$search = trim((string)($_GET['search'] ?? ''));
$rows = [];

$sql = "
    SELECT 
        u.*,
        r.role_name,
        r.role_key
    FROM users u
    LEFT JOIN roles r ON r.id = u.role_id
    WHERE 1=1
";

$params = [];
$types  = '';

if ($search !== '') {
    $sql .= " AND (
        u.full_name LIKE ?
        OR u.email LIKE ?
        OR u.phone LIKE ?
        OR r.role_name LIKE ?
    )";
    $like = '%' . $search . '%';
    $params = [$like, $like, $like, $like];
    $types = 'ssss';
}

$sql .= " ORDER BY u.id DESC";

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
    .role-badge {
        display: inline-block;
        padding: 6px 10px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 800;
        text-transform: uppercase;
        background: rgba(11,58,111,0.10);
        color: #0b3a6f;
        border: 1px solid rgba(11,58,111,0.14);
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

    .action-wrap {
        display: flex;
        gap: 6px;
        flex-wrap: wrap;
    }
</style>

<div class="portal-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="portal-main">
        <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

        <div class="portal-content">
            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                <div class="portal-page-header mb-0">
                    <h2>Staff List</h2>
                    <p>Orodha ya watumiaji wote wa mfumo pamoja na actions.</p>
                </div>

                <a href="<?= e(url('staff/add_staff.php')) ?>" class="btn btn-primary">
                    <i class="fa fa-user-plus me-2"></i>Add Staff
                </a>
            </div>

            <?= display_flash(); ?>

            <div class="portal-card mb-4">
                <div class="portal-card-body">
                    <form method="GET" class="row g-2">
                        <div class="col-md-10">
                            <input type="text" name="search" class="form-control" placeholder="Search name, email, phone or role" value="<?= e($search) ?>">
                        </div>
                        <div class="col-md-2">
                            <button class="btn btn-primary w-100">Search</button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="portal-card">
                <div class="portal-card-header">
                    <h5>System Staff</h5>
                </div>

                <div class="portal-card-body">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Full Name</th>
                                    <th>Email</th>
                                    <th>Phone</th>
                                    <th>Role</th>
                                    <th>Status</th>
                                    <th>Created</th>
                                    <th style="width: 360px;">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$rows): ?>
                                    <tr>
                                        <td colspan="8" class="text-center text-muted py-4">No staff found.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($rows as $i => $row): ?>
                                        <?php
                                            $status = strtolower((string)($row['status'] ?? 'active'));
                                            $statusClass = $status === 'active' ? 'status-active' : 'status-inactive';
                                            $staffId = (int)$row['id'];
                                            $isSelf = $staffId === (int)($_SESSION['user_id'] ?? 0);
                                        ?>
                                        <tr>
                                            <td><?= $i + 1 ?></td>
                                            <td><?= e((string)($row['full_name'] ?? '')) ?></td>
                                            <td><?= e((string)($row['email'] ?? '')) ?></td>
                                            <td><?= e((string)($row['phone'] ?? '')) ?></td>
                                            <td>
                                                <span class="role-badge"><?= e((string)($row['role_name'] ?? 'No Role')) ?></span>
                                            </td>
                                            <td>
                                                <span class="status-badge <?= e($statusClass) ?>">
                                                    <?= e((string)($row['status'] ?? 'active')) ?>
                                                </span>
                                            </td>
                                            <td><?= e(formatDate((string)($row['created_at'] ?? ''))) ?></td>
                                            <td>
                                                <div class="action-wrap">
                                                    <a href="<?= e(url('staff/edit_staff.php?id=' . $staffId)) ?>" class="btn btn-sm btn-outline-success">
                                                        Edit
                                                    </a>

                                                    <a href="<?= e(url('staff/roles_permissions.php?user_id=' . $staffId)) ?>" class="btn btn-sm btn-outline-primary">
                                                        Permissions
                                                    </a>

                                                    <a href="<?= e(url('staff/audit_log.php?user_id=' . $staffId)) ?>" class="btn btn-sm btn-outline-secondary">
                                                        Audit Log
                                                    </a>

                                                    <?php if (!$isSelf): ?>
                                                        <a href="<?= e(url('staff/delete_staff.php?id=' . $staffId)) ?>"
                                                           class="btn btn-sm btn-outline-danger"
                                                           onclick="return confirm('Una uhakika unataka kufuta staff huyu?');">
                                                            Delete
                                                        </a>
                                                    <?php else: ?>
                                                        <span class="btn btn-sm btn-light disabled">Current User</span>
                                                    <?php endif; ?>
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