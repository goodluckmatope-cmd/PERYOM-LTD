<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
check_login();

if (!isAdmin() && !hasPermission($conn, 'manage_staff')) {
    set_flash('danger', 'Huna ruhusa kufungua ukurasa huu.');
    redirect(url('dashboard.php'));
}

$pageTitle = 'Staff Audit Log';

if (!function_exists('e')) {
    function e($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

$userId = (int)($_GET['user_id'] ?? 0);
$rows = [];
$user = null;

if ($userId > 0) {
    $stmt = mysqli_prepare($conn, "SELECT id, full_name, email FROM users WHERE id = ? LIMIT 1");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $userId);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $user = mysqli_fetch_assoc($res) ?: null;
        mysqli_stmt_close($stmt);
    }
}

$sql = "
    SELECT al.*,
           u.full_name AS actor_name
    FROM audit_logs al
    LEFT JOIN users u ON u.id = al.user_id
    WHERE 1=1
";

$params = [];
$types = '';

if ($userId > 0) {
    $sql .= " AND (al.user_id = ? OR (al.target_table = 'users' AND al.target_id = ?))";
    $params[] = $userId;
    $params[] = $userId;
    $types .= 'ii';
}

$sql .= " ORDER BY al.id DESC";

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
<div class="portal-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="portal-main">
        <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

        <div class="portal-content">
            <div class="portal-page-header">
                <h2>Staff Audit Log</h2>
                <p>
                    <?= $user ? 'History ya actions zinazomhusu ' . e((string)$user['full_name']) : 'History ya actions za staff' ?>
                </p>
            </div>

            <div class="portal-card">
                <div class="portal-card-header">
                    <h5>Audit Trail</h5>
                </div>

                <div class="portal-card-body">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Actor</th>
                                    <th>Action</th>
                                    <th>Target</th>
                                    <th>Details</th>
                                    <th>IP</th>
                                    <th>Date</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$rows): ?>
                                    <tr>
                                        <td colspan="7" class="text-center text-muted py-4">No audit logs found.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($rows as $i => $row): ?>
                                        <tr>
                                            <td><?= $i + 1 ?></td>
                                            <td><?= e((string)($row['actor_name'] ?? 'System')) ?></td>
                                            <td><?= e((string)($row['action_type'] ?? '')) ?></td>
                                            <td>
                                                <?= e((string)($row['target_table'] ?? '')) ?>
                                                <?= !empty($row['target_id']) ? ' #' . e((string)$row['target_id']) : '' ?>
                                            </td>
                                            <td><?= e((string)($row['action_details'] ?? '')) ?></td>
                                            <td><?= e((string)($row['ip_address'] ?? '')) ?></td>
                                            <td><?= e(formatDate((string)($row['created_at'] ?? ''))) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="mt-3">
                        <a href="<?= e(url('staff/staff_list.php')) ?>" class="btn btn-light">Back to Staff List</a>
                    </div>
                </div>
            </div>
        </div>

        <?php require_once __DIR__ . '/../includes/footer.php'; ?>
    </div>
</div>