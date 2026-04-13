<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
check_login();

$pageTitle = 'Customer Groups';

$search = trim((string)($_GET['search'] ?? ''));

/*
|--------------------------------------------------------------------------
| CREATE GROUP
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $group_name        = trim((string)($_POST['group_name'] ?? ''));
    $group_code        = trim((string)($_POST['group_code'] ?? ''));
    $meeting_day       = trim((string)($_POST['meeting_day'] ?? ''));
    $meeting_location  = trim((string)($_POST['meeting_location'] ?? ''));
    $branch            = trim((string)($_POST['branch'] ?? ''));
    $description       = trim((string)($_POST['description'] ?? ''));
    $status            = trim((string)($_POST['status'] ?? 'active'));
    $created_at        = date('Y-m-d H:i:s');

    if ($group_name === '') {
        set_flash('danger', 'Jaza Group Name.');
        redirect(url('customers/customer_groups.php'));
    }

    $checkTable = mysqli_query($conn, "SHOW TABLES LIKE 'customer_groups'");
    if (!$checkTable || mysqli_num_rows($checkTable) === 0) {
        set_flash('danger', 'Table customer_groups haipo bado.');
        redirect(url('customers/customer_groups.php'));
    }

    $sql = "INSERT INTO customer_groups
            (group_name, group_code, meeting_day, meeting_location, branch, description, status, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)";

    $stmt = mysqli_prepare($conn, $sql);

    if ($stmt) {
        mysqli_stmt_bind_param(
            $stmt,
            'ssssssss',
            $group_name,
            $group_code,
            $meeting_day,
            $meeting_location,
            $branch,
            $description,
            $status,
            $created_at
        );

        if (mysqli_stmt_execute($stmt)) {
            set_flash('success', 'Customer group imeongezwa successfully.');
            mysqli_stmt_close($stmt);
            redirect(url('customers/customer_groups.php'));
        } else {
            set_flash('danger', 'Imeshindikana kuhifadhi group.');
        }

        mysqli_stmt_close($stmt);
    } else {
        set_flash('danger', 'Database query error.');
    }
}

/*
|--------------------------------------------------------------------------
| FETCH GROUPS
|--------------------------------------------------------------------------
*/
$rows = [];

$tableExists = mysqli_query($conn, "SHOW TABLES LIKE 'customer_groups'");
if ($tableExists && mysqli_num_rows($tableExists) > 0) {
    $sql = "
        SELECT 
            cg.*,
            (
                SELECT COUNT(*) 
                FROM customers c 
                WHERE c.group_id = cg.id
            ) AS total_members
        FROM customer_groups cg
        WHERE 1=1
    ";

    $params = [];
    $types  = '';

    if ($search !== '') {
        $sql .= " AND (
            cg.group_name LIKE ?
            OR cg.group_code LIKE ?
            OR cg.branch LIKE ?
            OR cg.meeting_location LIKE ?
        )";
        $like = '%' . $search . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $types .= 'ssss';
    }

    $sql .= " ORDER BY cg.id DESC";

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
    .group-stat-box {
        padding: 18px;
        border-radius: 16px;
        border: 1px solid #dbe4ee;
        background: #fff;
        box-shadow: 0 10px 24px rgba(15,23,42,0.04);
        height: 100%;
    }

    .group-stat-box .label {
        font-size: 12px;
        color: #64748b;
        margin-bottom: 8px;
    }

    .group-stat-box .value {
        font-size: 24px;
        font-weight: 800;
        color: var(--portal-primary);
    }

    .group-code {
        display: inline-block;
        padding: 6px 10px;
        border-radius: 999px;
        background: rgba(11,58,111,0.10);
        color: var(--portal-primary);
        font-size: 11px;
        font-weight: 800;
        border: 1px solid rgba(11,58,111,0.15);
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
</style>

<div class="portal-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <div class="portal-main">
        <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

        <div class="portal-content">
            <div class="portal-page-header">
                <h2>Customer Groups</h2>
                <p>Manage customer segmentation, vikundi na taarifa za makundi ya wateja.</p>
            </div>

            <?= display_flash(); ?>

            <?php
            $totalGroups = count($rows);
            $activeGroups = 0;
            $inactiveGroups = 0;
            $totalMembers = 0;

            foreach ($rows as $r) {
                $st = strtolower((string)($r['status'] ?? ''));
                if ($st === 'active') {
                    $activeGroups++;
                } else {
                    $inactiveGroups++;
                }

                $totalMembers += (int)($r['total_members'] ?? 0);
            }
            ?>

            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <div class="group-stat-box">
                        <div class="label">Total Groups</div>
                        <div class="value"><?= number_format($totalGroups) ?></div>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="group-stat-box">
                        <div class="label">Active Groups</div>
                        <div class="value"><?= number_format($activeGroups) ?></div>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="group-stat-box">
                        <div class="label">Total Members</div>
                        <div class="value"><?= number_format($totalMembers) ?></div>
                    </div>
                </div>
            </div>

            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="portal-card">
                        <div class="portal-card-header">
                            <h5>Create New Group</h5>
                        </div>

                        <div class="portal-card-body">
                            <form method="POST">
                                <div class="mb-3">
                                    <label class="form-label">Group Name</label>
                                    <input type="text" name="group_name" class="form-control" required>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Group Code</label>
                                    <input type="text" name="group_code" class="form-control" placeholder="Example: GRP-001">
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Meeting Day</label>
                                    <select name="meeting_day" class="form-select">
                                        <option value="">Select Day</option>
                                        <option value="Monday">Monday</option>
                                        <option value="Tuesday">Tuesday</option>
                                        <option value="Wednesday">Wednesday</option>
                                        <option value="Thursday">Thursday</option>
                                        <option value="Friday">Friday</option>
                                        <option value="Saturday">Saturday</option>
                                        <option value="Sunday">Sunday</option>
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Meeting Location</label>
                                    <input type="text" name="meeting_location" class="form-control">
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Branch</label>
                                    <select name="branch" class="form-select">
                                        <option value="">Select Branch</option>
                                        <option value="Tunduru">Tunduru</option>
                                        <option value="Manyara">Manyara</option>
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Status</label>
                                    <select name="status" class="form-select">
                                        <option value="active">Active</option>
                                        <option value="inactive">Inactive</option>
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Description</label>
                                    <textarea name="description" rows="4" class="form-control"></textarea>
                                </div>

                                <button type="submit" class="btn btn-primary w-100">
                                    Save Group
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-lg-8">
                    <div class="portal-card">
                        <div class="portal-card-header">
                            <h5>Groups List</h5>
                        </div>

                        <div class="portal-card-body">
                            <form method="GET" class="row g-2 mb-3">
                                <div class="col-md-10">
                                    <input
                                        type="text"
                                        name="search"
                                        class="form-control"
                                        placeholder="Search by group name, code, branch or location"
                                        value="<?= e($search) ?>"
                                    >
                                </div>

                                <div class="col-md-2">
                                    <button class="btn btn-primary w-100">Search</button>
                                </div>
                            </form>

                            <div class="table-responsive">
                                <table class="table table-hover align-middle">
                                    <thead>
                                        <tr>
                                            <th>#</th>
                                            <th>Group</th>
                                            <th>Code</th>
                                            <th>Meeting</th>
                                            <th>Branch</th>
                                            <th>Members</th>
                                            <th>Status</th>
                                            <th>Created</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (!$rows): ?>
                                            <tr>
                                                <td colspan="8" class="text-center text-muted py-4">
                                                    No customer groups found.
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($rows as $i => $row): ?>
                                                <?php
                                                    $statusValue = strtolower((string)($row['status'] ?? 'active'));
                                                    $statusClass = $statusValue === 'active' ? 'status-active' : 'status-inactive';
                                                ?>
                                                <tr>
                                                    <td><?= $i + 1 ?></td>
                                                    <td>
                                                        <div style="font-weight:700; color:#0f172a;">
                                                            <?= e((string)($row['group_name'] ?? '')) ?>
                                                        </div>
                                                        <div style="font-size:12px; color:#64748b;">
                                                            <?= e((string)($row['description'] ?? '')) ?>
                                                        </div>
                                                    </td>

                                                    <td>
                                                        <span class="group-code">
                                                            <?= e((string)($row['group_code'] ?? '-')) ?>
                                                        </span>
                                                    </td>

                                                    <td>
                                                        <div><?= e((string)($row['meeting_day'] ?? '')) ?></div>
                                                        <div style="font-size:12px; color:#64748b;">
                                                            <?= e((string)($row['meeting_location'] ?? '')) ?>
                                                        </div>
                                                    </td>

                                                    <td><?= e((string)($row['branch'] ?? '')) ?></td>
                                                    <td><?= number_format((int)($row['total_members'] ?? 0)) ?></td>

                                                    <td>
                                                        <span class="status-pill <?= e($statusClass) ?>">
                                                            <?= e((string)($row['status'] ?? '')) ?>
                                                        </span>
                                                    </td>

                                                    <td><?= e(formatDate((string)($row['created_at'] ?? ''))) ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <?php require_once __DIR__ . '/../includes/footer.php'; ?>
    </div>
</div>