<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/permissions.php';

check_login();

if (!isAdmin()) {
    set_flash('danger', 'Huna ruhusa ya kufungua ukurasa huu.');
    redirect(url('dashboard.php'));
}

$pageTitle = 'Branches Settings';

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
        $sql  = "SHOW TABLES LIKE '{$safe}'";
        $res  = mysqli_query($conn, $sql);
        return $res instanceof mysqli_result && mysqli_num_rows($res) > 0;
    }
}

if (!function_exists('has_column')) {
    function has_column(mysqli $conn, string $table, string $column): bool
    {
        $tableSafe  = mysqli_real_escape_string($conn, $table);
        $columnSafe = mysqli_real_escape_string($conn, $column);
        $sql = "SHOW COLUMNS FROM `{$tableSafe}` LIKE '{$columnSafe}'";
        $res = mysqli_query($conn, $sql);
        return $res instanceof mysqli_result && mysqli_num_rows($res) > 0;
    }
}

if (!function_exists('first_existing_column')) {
    function first_existing_column(mysqli $conn, string $table, array $columns): ?string
    {
        foreach ($columns as $column) {
            if (has_column($conn, $table, $column)) {
                return $column;
            }
        }
        return null;
    }
}

if (!has_table($conn, 'branches')) {
    set_flash('danger', 'Table ya branches haipo kwenye database.');
    redirect(url('settings/settings.php'));
}

$table = 'branches';

$idCol          = first_existing_column($conn, $table, ['id', 'branch_id']);
$nameCol        = first_existing_column($conn, $table, ['branch_name', 'name']);
$codeCol        = first_existing_column($conn, $table, ['branch_code', 'code']);
$phoneCol       = first_existing_column($conn, $table, ['phone', 'phone_number', 'branch_phone']);
$emailCol       = first_existing_column($conn, $table, ['email', 'branch_email']);
$addressCol     = first_existing_column($conn, $table, ['address', 'branch_address']);
$districtCol    = first_existing_column($conn, $table, ['district', 'district_name']);
$regionCol      = first_existing_column($conn, $table, ['region_name', 'region', 'province']);
$statusCol      = first_existing_column($conn, $table, ['status', 'is_active']);
$createdAtCol   = first_existing_column($conn, $table, ['created_at', 'date_created']);
$updatedAtCol   = first_existing_column($conn, $table, ['updated_at']);

if (!$idCol || !$nameCol) {
    set_flash('danger', 'Table ya branches lazima iwe na ID na branch name.');
    redirect(url('settings/settings.php'));
}

$errors = [];
$editRow = null;
$editingId = (int)($_GET['edit'] ?? 0);

/*
|--------------------------------------------------------------------------
| LOAD BRANCH FOR EDIT
|--------------------------------------------------------------------------
*/
if ($editingId > 0) {
    $sql = "SELECT * FROM `{$table}` WHERE `{$idCol}` = ? LIMIT 1";
    $stmt = mysqli_prepare($conn, $sql);

    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $editingId);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $editRow = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($stmt);
    }
}

/*
|--------------------------------------------------------------------------
| SAVE / UPDATE
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action      = trim((string)($_POST['action'] ?? 'save'));
    $recordId    = (int)($_POST['record_id'] ?? 0);

    $branchName  = trim((string)($_POST['branch_name'] ?? ''));
    $branchCode  = trim((string)($_POST['branch_code'] ?? ''));
    $phone       = trim((string)($_POST['phone'] ?? ''));
    $email       = trim((string)($_POST['email'] ?? ''));
    $address     = trim((string)($_POST['address'] ?? ''));
    $district    = trim((string)($_POST['district'] ?? ''));
    $region      = trim((string)($_POST['region'] ?? ''));
    $status      = trim((string)($_POST['status'] ?? 'active'));

    if ($branchName === '') {
        $errors[] = 'Branch name ni required.';
    }

    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Email sio sahihi.';
    }

    if (empty($errors)) {
        if ($action === 'update' && $recordId > 0) {
            $setParts = [];
            $types = '';
            $params = [];

            $setParts[] = "`{$nameCol}` = ?";
            $types .= 's';
            $params[] = $branchName;

            if ($codeCol) {
                $setParts[] = "`{$codeCol}` = ?";
                $types .= 's';
                $params[] = $branchCode;
            }

            if ($phoneCol) {
                $setParts[] = "`{$phoneCol}` = ?";
                $types .= 's';
                $params[] = $phone;
            }

            if ($emailCol) {
                $setParts[] = "`{$emailCol}` = ?";
                $types .= 's';
                $params[] = $email;
            }

            if ($addressCol) {
                $setParts[] = "`{$addressCol}` = ?";
                $types .= 's';
                $params[] = $address;
            }

            if ($districtCol) {
                $setParts[] = "`{$districtCol}` = ?";
                $types .= 's';
                $params[] = $district;
            }

            if ($regionCol) {
                $setParts[] = "`{$regionCol}` = ?";
                $types .= 's';
                $params[] = $region;
            }

            if ($statusCol) {
                if ($statusCol === 'is_active') {
                    $setParts[] = "`{$statusCol}` = ?";
                    $types .= 'i';
                    $params[] = strtolower($status) === 'active' ? 1 : 0;
                } else {
                    $setParts[] = "`{$statusCol}` = ?";
                    $types .= 's';
                    $params[] = $status;
                }
            }

            if ($updatedAtCol) {
                $setParts[] = "`{$updatedAtCol}` = NOW()";
            }

            $types .= 'i';
            $params[] = $recordId;

            $sql = "UPDATE `{$table}` SET " . implode(', ', $setParts) . " WHERE `{$idCol}` = ? LIMIT 1";
            $stmt = mysqli_prepare($conn, $sql);

            if (!$stmt) {
                $errors[] = 'Imeshindikana kuandaa update query.';
            } else {
                mysqli_stmt_bind_param($stmt, $types, ...$params);

                if (mysqli_stmt_execute($stmt)) {
                    mysqli_stmt_close($stmt);
                    set_flash('success', 'Branch imeboreshwa successfully.');
                    redirect(url('settings/branches.php'));
                }

                $errors[] = 'Imeshindikana ku-update branch.';
                mysqli_stmt_close($stmt);
            }
        } else {
            $fields = ["`{$nameCol}`"];
            $values = ['?'];
            $types  = 's';
            $params = [$branchName];

            if ($codeCol) {
                $fields[] = "`{$codeCol}`";
                $values[] = '?';
                $types   .= 's';
                $params[] = $branchCode;
            }

            if ($phoneCol) {
                $fields[] = "`{$phoneCol}`";
                $values[] = '?';
                $types   .= 's';
                $params[] = $phone;
            }

            if ($emailCol) {
                $fields[] = "`{$emailCol}`";
                $values[] = '?';
                $types   .= 's';
                $params[] = $email;
            }

            if ($addressCol) {
                $fields[] = "`{$addressCol}`";
                $values[] = '?';
                $types   .= 's';
                $params[] = $address;
            }

            if ($districtCol) {
                $fields[] = "`{$districtCol}`";
                $values[] = '?';
                $types   .= 's';
                $params[] = $district;
            }

            if ($regionCol) {
                $fields[] = "`{$regionCol}`";
                $values[] = '?';
                $types   .= 's';
                $params[] = $region;
            }

            if ($statusCol) {
                $fields[] = "`{$statusCol}`";
                $values[] = '?';

                if ($statusCol === 'is_active') {
                    $types   .= 'i';
                    $params[] = strtolower($status) === 'active' ? 1 : 0;
                } else {
                    $types   .= 's';
                    $params[] = $status;
                }
            }

            if ($createdAtCol) {
                $fields[] = "`{$createdAtCol}`";
                $values[] = 'NOW()';
            }

            $sql = "INSERT INTO `{$table}` (" . implode(', ', $fields) . ") VALUES (" . implode(', ', $values) . ")";
            $stmt = mysqli_prepare($conn, $sql);

            if (!$stmt) {
                $errors[] = 'Imeshindikana kuandaa insert query.';
            } else {
                mysqli_stmt_bind_param($stmt, $types, ...$params);

                if (mysqli_stmt_execute($stmt)) {
                    mysqli_stmt_close($stmt);
                    set_flash('success', 'Branch imeongezwa successfully.');
                    redirect(url('settings/branches.php'));
                }

                $errors[] = 'Imeshindikana kuongeza branch.';
                mysqli_stmt_close($stmt);
            }
        }
    }
}

/*
|--------------------------------------------------------------------------
| DELETE
|--------------------------------------------------------------------------
*/
$deleteId = (int)($_GET['delete'] ?? 0);

if ($deleteId > 0) {
    $sql = "DELETE FROM `{$table}` WHERE `{$idCol}` = ? LIMIT 1";
    $stmt = mysqli_prepare($conn, $sql);

    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $deleteId);
        if (mysqli_stmt_execute($stmt)) {
            mysqli_stmt_close($stmt);
            set_flash('success', 'Branch imefutwa successfully.');
            redirect(url('settings/branches.php'));
        }
        mysqli_stmt_close($stmt);
    }

    set_flash('danger', 'Imeshindikana kufuta branch.');
    redirect(url('settings/branches.php'));
}

/*
|--------------------------------------------------------------------------
| FETCH BRANCHES LIST
|--------------------------------------------------------------------------
*/
$rows = [];
$orderCol = $createdAtCol ?: $idCol;
$sql = "SELECT * FROM `{$table}` ORDER BY `{$orderCol}` DESC";
$res = mysqli_query($conn, $sql);

if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $rows[] = $row;
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="portal-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="portal-main">
        <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

        <div class="portal-content">
            <div class="portal-page-header">
                <h2>Branches</h2>
                <p>Manage matawi ya mfumo wako hapa.</p>
            </div>

            <?= display_flash(); ?>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                    <strong>Tafadhali rekebisha haya:</strong>
                    <ul class="mb-0 mt-2">
                        <?php foreach ($errors as $error): ?>
                            <li><?= e($error) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <div class="portal-card mb-4">
                <div class="portal-card-header">
                    <h5 class="mb-0"><?= $editRow ? 'Edit Branch' : 'Add New Branch' ?></h5>
                </div>
                <div class="portal-card-body">
                    <form method="POST">
                        <input type="hidden" name="action" value="<?= $editRow ? 'update' : 'save' ?>">
                        <input type="hidden" name="record_id" value="<?= (int)($editRow[$idCol] ?? 0) ?>">

                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label">Branch Name *</label>
                                <input
                                    type="text"
                                    name="branch_name"
                                    class="form-control"
                                    required
                                    value="<?= e((string)($editRow[$nameCol] ?? '')) ?>"
                                >
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Branch Code</label>
                                <input
                                    type="text"
                                    name="branch_code"
                                    class="form-control"
                                    value="<?= e((string)($codeCol ? ($editRow[$codeCol] ?? '') : '')) ?>"
                                >
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Phone</label>
                                <input
                                    type="text"
                                    name="phone"
                                    class="form-control"
                                    value="<?= e((string)($phoneCol ? ($editRow[$phoneCol] ?? '') : '')) ?>"
                                >
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Email</label>
                                <input
                                    type="email"
                                    name="email"
                                    class="form-control"
                                    value="<?= e((string)($emailCol ? ($editRow[$emailCol] ?? '') : '')) ?>"
                                >
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">District</label>
                                <input
                                    type="text"
                                    name="district"
                                    class="form-control"
                                    value="<?= e((string)($districtCol ? ($editRow[$districtCol] ?? '') : '')) ?>"
                                >
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Region</label>
                                <input
                                    type="text"
                                    name="region"
                                    class="form-control"
                                    value="<?= e((string)($regionCol ? ($editRow[$regionCol] ?? '') : '')) ?>"
                                >
                            </div>

                            <div class="col-md-8">
                                <label class="form-label">Address</label>
                                <input
                                    type="text"
                                    name="address"
                                    class="form-control"
                                    value="<?= e((string)($addressCol ? ($editRow[$addressCol] ?? '') : '')) ?>"
                                >
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Status</label>
                                <select name="status" class="form-select">
                                    <?php
                                    $currentStatus = 'active';
                                    if ($statusCol) {
                                        $rawStatus = $editRow[$statusCol] ?? 'active';
                                        $currentStatus = ($statusCol === 'is_active')
                                            ? ((int)$rawStatus === 1 ? 'active' : 'inactive')
                                            : (string)$rawStatus;
                                    }
                                    ?>
                                    <option value="active" <?= strtolower($currentStatus) === 'active' ? 'selected' : '' ?>>Active</option>
                                    <option value="inactive" <?= strtolower($currentStatus) === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                                </select>
                            </div>
                        </div>

                        <div class="mt-3 d-flex gap-2">
                            <button type="submit" class="btn btn-primary">
                                <?= $editRow ? 'Update Branch' : 'Save Branch' ?>
                            </button>

                            <?php if ($editRow): ?>
                                <a href="<?= e(url('settings/branches.php')) ?>" class="btn btn-light">Cancel</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
            </div>

            <div class="portal-card">
                <div class="portal-card-header">
                    <h5 class="mb-0">Branches List</h5>
                </div>
                <div class="portal-card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th>#</th>
                                    <th>Name</th>
                                    <?php if ($codeCol): ?><th>Code</th><?php endif; ?>
                                    <?php if ($phoneCol): ?><th>Phone</th><?php endif; ?>
                                    <?php if ($regionCol): ?><th>Region</th><?php endif; ?>
                                    <?php if ($districtCol): ?><th>District</th><?php endif; ?>
                                    <?php if ($statusCol): ?><th>Status</th><?php endif; ?>
                                    <th width="160">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($rows)): ?>
                                    <tr>
                                        <td colspan="20" class="text-center text-muted">Hakuna branches bado.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($rows as $i => $row): ?>
                                        <tr>
                                            <td><?= $i + 1 ?></td>
                                            <td><?= e((string)$row[$nameCol]) ?></td>
                                            <?php if ($codeCol): ?><td><?= e((string)($row[$codeCol] ?? '')) ?></td><?php endif; ?>
                                            <?php if ($phoneCol): ?><td><?= e((string)($row[$phoneCol] ?? '')) ?></td><?php endif; ?>
                                            <?php if ($regionCol): ?><td><?= e((string)($row[$regionCol] ?? '')) ?></td><?php endif; ?>
                                            <?php if ($districtCol): ?><td><?= e((string)($row[$districtCol] ?? '')) ?></td><?php endif; ?>
                                            <?php if ($statusCol): ?>
                                                <td>
                                                    <?php
                                                    $statusText = $statusCol === 'is_active'
                                                        ? ((int)($row[$statusCol] ?? 0) === 1 ? 'Active' : 'Inactive')
                                                        : (string)($row[$statusCol] ?? '');
                                                    ?>
                                                    <span class="badge bg-<?= strtolower($statusText) === 'active' ? 'success' : 'secondary' ?>">
                                                        <?= e($statusText) ?>
                                                    </span>
                                                </td>
                                            <?php endif; ?>
                                            <td>
                                                <a href="<?= e(url('settings/branches.php?edit=' . (int)$row[$idCol])) ?>" class="btn btn-sm btn-primary">Edit</a>
                                                <a href="<?= e(url('settings/branches.php?delete=' . (int)$row[$idCol])) ?>"
                                                   class="btn btn-sm btn-danger"
                                                   onclick="return confirm('Una uhakika unataka kufuta branch hii?');">
                                                    Delete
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
</div>s