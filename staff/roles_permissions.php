<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/audit_log.php';
check_login();

if (!isAdmin() && !hasPermission($conn, 'manage_staff')) {
    set_flash('danger', 'Huna ruhusa kufungua ukurasa huu.');
    redirect(url('dashboard.php'));
}

$pageTitle = 'Roles & Permissions';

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
        $tableSafe  = mysqli_real_escape_string($conn, $table);
        $columnSafe = mysqli_real_escape_string($conn, $column);
        $sql = "SHOW COLUMNS FROM `{$tableSafe}` LIKE '{$columnSafe}'";
        $res = mysqli_query($conn, $sql);
        return $res && mysqli_num_rows($res) > 0;
    }
}

if (!function_exists('writeAuditIfPossible')) {
    function writeAuditIfPossible(mysqli $conn, string $action, int $recordId, string $details): void
    {
        if (function_exists('write_audit_log')) {
            write_audit_log(
                $conn,
                (int)($_SESSION['user_id'] ?? 0),
                $action,
                'users',
                $recordId,
                $details
            );
        }
    }
}

$userId = (int)($_GET['user_id'] ?? 0);
$user = null;
$roles = [];
$permissions = [];
$userPermissionKeys = [];
$rolePermissionCount = 0;
$staffRows = [];
$selectedRoleId = 0;

/*
|--------------------------------------------------------------------------
| BASIC TABLE CHECKS
|--------------------------------------------------------------------------
*/
if (
    !has_table($conn, 'users') ||
    !has_table($conn, 'roles') ||
    !has_table($conn, 'permissions') ||
    !has_table($conn, 'role_permissions')
) {
    require_once __DIR__ . '/../includes/header.php';
    ?>
    <div class="portal-layout">
        <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
        <div class="portal-main">
            <?php require_once __DIR__ . '/../includes/topbar.php'; ?>
            <div class="portal-content">
                <div class="portal-card">
                    <div class="portal-card-body text-center text-danger py-5">
                        Roles/permissions tables hazijakamilika kwenye database.
                    </div>
                </div>
            </div>
            <?php require_once __DIR__ . '/../includes/footer.php'; ?>
        </div>
    </div>
    <?php
    exit;
}

/*
|--------------------------------------------------------------------------
| USER FIELD DETECTION
|--------------------------------------------------------------------------
*/
$userNameCol   = table_has_column($conn, 'users', 'full_name') ? 'full_name' : (table_has_column($conn, 'users', 'name') ? 'name' : null);
$userPhoneCol  = table_has_column($conn, 'users', 'phone') ? 'phone' : null;
$userStatusCol = table_has_column($conn, 'users', 'status') ? 'status' : null;
$hasRoleText   = table_has_column($conn, 'users', 'role');

if (!$userNameCol) {
    require_once __DIR__ . '/../includes/header.php';
    ?>
    <div class="portal-layout">
        <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
        <div class="portal-main">
            <?php require_once __DIR__ . '/../includes/topbar.php'; ?>
            <div class="portal-content">
                <div class="alert alert-danger">Users table haina full_name wala name.</div>
            </div>
            <?php require_once __DIR__ . '/../includes/footer.php'; ?>
        </div>
    </div>
    <?php
    exit;
}

/*
|--------------------------------------------------------------------------
| LOAD ALL STAFF
|--------------------------------------------------------------------------
*/
$sqlStaff = "
    SELECT
        u.id,
        u.`{$userNameCol}` AS full_name,
        u.email,
        " . ($userPhoneCol ? "u.`{$userPhoneCol}`" : "''") . " AS phone,
        " . ($userStatusCol ? "u.`{$userStatusCol}`" : "'active'") . " AS status,
        u.role_id,
        r.role_name,
        r.role_key
    FROM users u
    LEFT JOIN roles r ON r.id = u.role_id
    ORDER BY u.id DESC
";
$staffRes = mysqli_query($conn, $sqlStaff);
if ($staffRes) {
    while ($row = mysqli_fetch_assoc($staffRes)) {
        $staffRows[] = $row;
    }
}

/*
|--------------------------------------------------------------------------
| LOAD USER
|--------------------------------------------------------------------------
*/
if ($userId > 0) {
    $sqlUser = "
        SELECT u.*, r.role_name, r.role_key
        FROM users u
        LEFT JOIN roles r ON r.id = u.role_id
        WHERE u.id = ?
        LIMIT 1
    ";

    $stmt = mysqli_prepare($conn, $sqlUser);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $userId);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $user = mysqli_fetch_assoc($res) ?: null;
        mysqli_stmt_close($stmt);
    }

    if ($user) {
        $selectedRoleId = (int)($user['role_id'] ?? 0);
    }
}

/*
|--------------------------------------------------------------------------
| LOAD ROLES
|--------------------------------------------------------------------------
*/
$rolesRes = mysqli_query($conn, "SELECT id, role_name, role_key, description FROM roles ORDER BY role_name ASC");
if ($rolesRes) {
    while ($r = mysqli_fetch_assoc($rolesRes)) {
        $roles[] = $r;
    }
}

/*
|--------------------------------------------------------------------------
| LOAD PERMISSIONS
|--------------------------------------------------------------------------
*/
$permRes = mysqli_query($conn, "SELECT id, permission_name, permission_key, description FROM permissions ORDER BY permission_name ASC");
if ($permRes) {
    while ($p = mysqli_fetch_assoc($permRes)) {
        $permissions[] = $p;
    }
}

/*
|--------------------------------------------------------------------------
| HANDLE ROLE UPDATE
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['form_action']) && $_POST['form_action'] === 'update_role' && $user) {
    $newRoleId = (int)($_POST['role_id'] ?? 0);

    if ($newRoleId <= 0) {
        set_flash('danger', 'Chagua role sahihi.');
        redirect(url('staff/roles_permissions.php?user_id=' . $userId));
    }

    $roleKey = '';
    $roleName = '';

    $roleStmt = mysqli_prepare($conn, "SELECT role_key, role_name FROM roles WHERE id = ? LIMIT 1");
    if ($roleStmt) {
        mysqli_stmt_bind_param($roleStmt, 'i', $newRoleId);
        mysqli_stmt_execute($roleStmt);
        $roleRes = mysqli_stmt_get_result($roleStmt);
        $roleRow = mysqli_fetch_assoc($roleRes);
        $roleKey = (string)($roleRow['role_key'] ?? '');
        $roleName = (string)($roleRow['role_name'] ?? '');
        mysqli_stmt_close($roleStmt);
    }

    if ($roleKey === '') {
        set_flash('danger', 'Role haijapatikana.');
        redirect(url('staff/roles_permissions.php?user_id=' . $userId));
    }

    if ($hasRoleText) {
        $updateStmt = mysqli_prepare($conn, "UPDATE users SET role_id = ?, role = ? WHERE id = ?");
        if ($updateStmt) {
            mysqli_stmt_bind_param($updateStmt, 'isi', $newRoleId, $roleKey, $userId);
        }
    } else {
        $updateStmt = mysqli_prepare($conn, "UPDATE users SET role_id = ? WHERE id = ?");
        if ($updateStmt) {
            mysqli_stmt_bind_param($updateStmt, 'ii', $newRoleId, $userId);
        }
    }

    if (isset($updateStmt) && $updateStmt) {
        if (mysqli_stmt_execute($updateStmt)) {
            mysqli_stmt_close($updateStmt);

            writeAuditIfPossible(
                $conn,
                'update_staff_role',
                $userId,
                'Updated role for user #' . $userId . ' to ' . $roleKey . ' (' . $roleName . ')'
            );

            set_flash('success', 'Role ya staff imebadilishwa successfully.');
            redirect(url('staff/roles_permissions.php?user_id=' . $userId));
        }

        mysqli_stmt_close($updateStmt);
    }

    set_flash('danger', 'Imeshindikana kubadilisha role ya staff.');
    redirect(url('staff/roles_permissions.php?user_id=' . $userId));
}

/*
|--------------------------------------------------------------------------
| HANDLE PERMISSION UPDATE FOR ROLE
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['form_action']) && $_POST['form_action'] === 'update_permissions' && $user) {
    $targetRoleId = (int)($_POST['target_role_id'] ?? 0);
    $permissionIds = $_POST['permission_ids'] ?? [];

    if ($targetRoleId <= 0) {
        set_flash('danger', 'Role target haijapatikana.');
        redirect(url('staff/roles_permissions.php?user_id=' . $userId));
    }

    if (!is_array($permissionIds)) {
        $permissionIds = [];
    }

    $permissionIds = array_values(array_unique(array_map('intval', $permissionIds)));

    mysqli_begin_transaction($conn);

    try {
        $deleteStmt = mysqli_prepare($conn, "DELETE FROM role_permissions WHERE role_id = ?");
        if (!$deleteStmt) {
            throw new Exception('Imeshindikana kuandaa delete permissions query.');
        }

        mysqli_stmt_bind_param($deleteStmt, 'i', $targetRoleId);
        if (!mysqli_stmt_execute($deleteStmt)) {
            mysqli_stmt_close($deleteStmt);
            throw new Exception('Imeshindikana kufuta permissions za zamani.');
        }
        mysqli_stmt_close($deleteStmt);

        if (!empty($permissionIds)) {
            $insertStmt = mysqli_prepare($conn, "INSERT INTO role_permissions (role_id, permission_id) VALUES (?, ?)");
            if (!$insertStmt) {
                throw new Exception('Imeshindikana kuandaa insert permissions query.');
            }

            foreach ($permissionIds as $permissionId) {
                mysqli_stmt_bind_param($insertStmt, 'ii', $targetRoleId, $permissionId);
                if (!mysqli_stmt_execute($insertStmt)) {
                    mysqli_stmt_close($insertStmt);
                    throw new Exception('Imeshindikana kuhifadhi permission mpya.');
                }
            }

            mysqli_stmt_close($insertStmt);
        }

        mysqli_commit($conn);

        $roleName = '';
        $roleStmt = mysqli_prepare($conn, "SELECT role_name, role_key FROM roles WHERE id = ? LIMIT 1");
        if ($roleStmt) {
            mysqli_stmt_bind_param($roleStmt, 'i', $targetRoleId);
            mysqli_stmt_execute($roleStmt);
            $roleRes = mysqli_stmt_get_result($roleStmt);
            $roleRow = mysqli_fetch_assoc($roleRes);
            $roleName = (string)($roleRow['role_name'] ?? '');
            mysqli_stmt_close($roleStmt);
        }

        writeAuditIfPossible(
            $conn,
            'update_role_permissions',
            $userId,
            'Updated permissions for role #' . $targetRoleId . ' (' . $roleName . ') with ' . count($permissionIds) . ' permissions.'
        );

        set_flash('success', 'Permissions za role zimebadilishwa successfully.');
        redirect(url('staff/roles_permissions.php?user_id=' . $userId));
    } catch (Throwable $e) {
        mysqli_rollback($conn);
        set_flash('danger', 'Imeshindikana kusave permissions za role.');
        redirect(url('staff/roles_permissions.php?user_id=' . $userId));
    }
}

/*
|--------------------------------------------------------------------------
| CURRENT ROLE PERMISSIONS
|--------------------------------------------------------------------------
*/
if ($user && !empty($user['role_id'])) {
    $sqlCurrentPerms = "
        SELECT p.permission_key
        FROM role_permissions rp
        INNER JOIN permissions p ON p.id = rp.permission_id
        WHERE rp.role_id = ?
    ";

    $stmt = mysqli_prepare($conn, $sqlCurrentPerms);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $user['role_id']);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);

        while ($row = mysqli_fetch_assoc($res)) {
            $userPermissionKeys[] = (string)$row['permission_key'];
        }

        mysqli_stmt_close($stmt);
    }

    $rolePermissionCount = count($userPermissionKeys);
}

require_once __DIR__ . '/../includes/header.php';
?>
<style>
    .role-pill {
        display: inline-block;
        padding: 7px 12px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 800;
        text-transform: uppercase;
        background: rgba(11,58,111,0.10);
        color: #0b3a6f;
        border: 1px solid rgba(11,58,111,0.14);
    }

    .stat-box {
        padding: 18px;
        border-radius: 16px;
        border: 1px solid #dbe4ee;
        background: #fff;
        box-shadow: 0 10px 24px rgba(15,23,42,0.04);
        height: 100%;
    }

    .stat-box .label {
        font-size: 12px;
        color: #64748b;
        margin-bottom: 8px;
    }

    .stat-box .value {
        font-size: 24px;
        font-weight: 800;
        color: var(--portal-primary);
    }

    .perm-box {
        background: #f8fafc;
        border: 1px solid #e7edf5;
        border-radius: 14px;
        padding: 14px;
        height: 100%;
    }

    .perm-key {
        font-size: 12px;
        color: #64748b;
        margin-top: 4px;
    }

    .perm-desc {
        font-size: 12px;
        color: #475569;
        margin-top: 6px;
    }

    .role-card {
        border: 1px solid #e7edf5;
        border-radius: 14px;
        padding: 14px;
        background: #fff;
        height: 100%;
    }

    .role-card-title {
        font-weight: 700;
        color: #0f172a;
        margin-bottom: 4px;
    }

    .role-card-sub {
        color: #64748b;
        font-size: 12px;
    }

    .checkbox-indicator {
        width: 18px;
        height: 18px;
    }

    .perm-check {
        width: 20px;
        height: 20px;
        margin-top: 4px;
        flex-shrink: 0;
    }

    .staff-table th, .staff-table td {
        vertical-align: middle;
        white-space: nowrap;
    }

    .permission-toolbar {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
        margin-bottom: 14px;
    }

    .permission-toolbar button {
        border-radius: 10px;
    }
</style>

<div class="portal-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="portal-main">
        <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

        <div class="portal-content">
            <div class="portal-page-header">
                <h2>Roles & Permissions</h2>
                <p>Ona staff wote, role zao, badilisha role, na chagua permissions za role moja kwa moja.</p>
            </div>

            <?= display_flash(); ?>

            <div class="portal-card mb-4">
                <div class="portal-card-header">
                    <h5>Registered Staff</h5>
                </div>
                <div class="portal-card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover staff-table">
                            <thead class="table-light">
                                <tr>
                                    <th>#</th>
                                    <th>Full Name</th>
                                    <th>Email</th>
                                    <th>Phone</th>
                                    <th>Role</th>
                                    <th>Status</th>
                                    <th width="140">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($staffRows)): ?>
                                    <tr>
                                        <td colspan="7" class="text-center text-muted">Hakuna staff waliosajiliwa bado.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($staffRows as $index => $staff): ?>
                                        <tr>
                                            <td><?= $index + 1 ?></td>
                                            <td><?= e((string)($staff['full_name'] ?? '')) ?></td>
                                            <td><?= e((string)($staff['email'] ?? '')) ?></td>
                                            <td><?= e((string)($staff['phone'] ?? '')) ?></td>
                                            <td><span class="role-pill"><?= e((string)($staff['role_name'] ?? 'No Role')) ?></span></td>
                                            <td>
                                                <span class="badge bg-<?= strtolower((string)($staff['status'] ?? 'inactive')) === 'active' ? 'success' : 'secondary' ?>">
                                                    <?= e((string)($staff['status'] ?? 'inactive')) ?>
                                                </span>
                                            </td>
                                            <td>
                                                <a href="<?= e(url('staff/roles_permissions.php?user_id=' . (int)$staff['id'])) ?>" class="btn btn-sm btn-primary">
                                                    Manage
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

            <?php if (!$user): ?>
                <div class="portal-card">
                    <div class="portal-card-body text-center text-muted py-5">
                        Chagua staff mmoja kwenye list hapo juu ili uone role na permissions zake.
                    </div>
                </div>
            <?php else: ?>
                <div class="portal-card mb-4">
                    <div class="portal-card-body">
                        <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
                            <div>
                                <h4 style="color: var(--portal-primary); font-weight:700; margin-bottom:6px;">
                                    <?= e((string)($user[$userNameCol] ?? '')) ?>
                                </h4>
                                <div class="text-muted">
                                    <?= e((string)($user['email'] ?? '')) ?>
                                    <?php if ($userPhoneCol && !empty($user[$userPhoneCol])): ?>
                                        | <?= e((string)$user[$userPhoneCol]) ?>
                                    <?php endif; ?>
                                </div>
                                <div class="mt-2">
                                    <span class="role-pill"><?= e((string)($user['role_name'] ?? 'No Role')) ?></span>
                                </div>
                            </div>

                            <div>
                                <a href="<?= e(url('staff/staff_list.php')) ?>" class="btn btn-light">Back to Staff</a>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-md-4">
                        <div class="stat-box">
                            <div class="label">Current Role</div>
                            <div class="value" style="font-size: 18px;">
                                <?= e((string)($user['role_name'] ?? 'No Role')) ?>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="stat-box">
                            <div class="label">Total Permissions</div>
                            <div class="value"><?= number_format($rolePermissionCount) ?></div>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="stat-box">
                            <div class="label">Staff ID</div>
                            <div class="value"><?= number_format((int)$user['id']) ?></div>
                        </div>
                    </div>
                </div>

                <div class="portal-card mb-4">
                    <div class="portal-card-header">
                        <h5>Update Role</h5>
                    </div>

                    <div class="portal-card-body">
                        <form method="POST">
                            <input type="hidden" name="form_action" value="update_role">

                            <div class="row g-3">
                                <div class="col-md-8">
                                    <label class="form-label">Select Role</label>
                                    <select name="role_id" class="form-select" required>
                                        <option value="">Select Role</option>
                                        <?php foreach ($roles as $role): ?>
                                            <option value="<?= (int)$role['id'] ?>" <?= ((int)$user['role_id'] === (int)$role['id']) ? 'selected' : '' ?>>
                                                <?= e((string)$role['role_name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="col-md-4 d-flex align-items-end">
                                    <button type="submit" class="btn btn-primary w-100">
                                        Update Role
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="portal-card mb-4">
                    <div class="portal-card-header">
                        <h5>Available Roles</h5>
                    </div>

                    <div class="portal-card-body">
                        <div class="row g-3">
                            <?php foreach ($roles as $role): ?>
                                <div class="col-md-4">
                                    <div class="role-card">
                                        <div class="role-card-title"><?= e((string)$role['role_name']) ?></div>
                                        <div class="role-card-sub"><?= e((string)$role['role_key']) ?></div>
                                        <div class="role-card-sub" style="margin-top:6px;">
                                            <?= e((string)($role['description'] ?? '')) ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <div class="portal-card">
                    <div class="portal-card-header">
                        <h5>Current Permissions From Role</h5>
                    </div>

                    <div class="portal-card-body">
                        <form method="POST" id="permissionsForm">
                            <input type="hidden" name="form_action" value="update_permissions">
                            <input type="hidden" name="target_role_id" value="<?= (int)$selectedRoleId ?>">

                            <div class="permission-toolbar">
                                <button type="button" class="btn btn-sm btn-outline-primary" onclick="togglePermissions(true)">Select All</button>
                                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="togglePermissions(false)">Unselect All</button>
                                <button type="submit" class="btn btn-sm btn-primary">Save Permissions</button>
                            </div>

                            <div class="row g-3">
                                <?php foreach ($permissions as $perm): ?>
                                    <?php
                                    $hasIt = in_array((string)$perm['permission_key'], $userPermissionKeys, true);
                                    ?>
                                    <div class="col-md-4">
                                        <label class="perm-box d-flex justify-content-between align-items-start gap-2" style="cursor:pointer;">
                                            <div>
                                                <strong><?= e((string)$perm['permission_name']) ?></strong>
                                                <div class="perm-key"><?= e((string)$perm['permission_key']) ?></div>
                                                <div class="perm-desc"><?= e((string)($perm['description'] ?? '')) ?></div>
                                            </div>

                                            <input
                                                class="perm-check permission-checkbox"
                                                type="checkbox"
                                                name="permission_ids[]"
                                                value="<?= (int)$perm['id'] ?>"
                                                <?= $hasIt ? 'checked' : '' ?>
                                            >
                                        </label>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                            <div class="mt-4">
                                <small class="text-muted">
                                    Uki-save hapa, permissions za role ya <strong><?= e((string)($user['role_name'] ?? '')) ?></strong> zitabadilika kwa staff wote wenye role hiyo.
                                </small>
                            </div>
                        </form>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <?php require_once __DIR__ . '/../includes/footer.php'; ?>
    </div>
</div>

<script>
function togglePermissions(checked) {
    document.querySelectorAll('.permission-checkbox').forEach(function (checkbox) {
        checkbox.checked = checked;
    });
}
</script>