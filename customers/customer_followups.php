<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
check_login();

$pageTitle = 'Follow Up / Notes';

$search = trim((string)($_GET['search'] ?? ''));
$rows = [];

$tableExists = mysqli_query($conn, "SHOW TABLES LIKE 'customer_followups'");
if ($tableExists && mysqli_num_rows($tableExists) > 0) {
    $sql = "
        SELECT cf.*, c.full_name, c.phone, c.branch
        FROM customer_followups cf
        LEFT JOIN customers c ON c.id = cf.customer_id
        WHERE 1=1
    ";

    $params = [];
    $types  = '';

    if ($search !== '') {
        $sql .= " AND (
            cf.note LIKE ?
            OR c.full_name LIKE ?
            OR c.phone LIKE ?
            OR c.branch LIKE ?
        )";

        $like = '%' . $search . '%';
        $params = [$like, $like, $like, $like];
        $types  = 'ssss';
    }

    $sql .= " ORDER BY cf.id DESC";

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
    .note-box{
        max-width:320px;
        white-space:normal;
        color:#334155;
    }
    .mini-text{
        font-size:12px;
        color:#64748b;
    }
</style>

<div class="portal-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="portal-main">
        <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

        <div class="portal-content">
            <div class="portal-page-header">
                <h2>Follow Up / Notes</h2>
                <p>History ya follow up na notes za customers.</p>
            </div>

            <div class="portal-card mb-4">
                <div class="portal-card-body">
                    <form method="GET" class="row g-2">
                        <div class="col-md-10">
                            <input type="text" name="search" class="form-control" placeholder="Search by customer, phone, branch or note" value="<?= e($search) ?>">
                        </div>
                        <div class="col-md-2">
                            <button class="btn btn-primary w-100">Search</button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="portal-card">
                <div class="portal-card-header">
                    <h5>Follow Up Notes</h5>
                </div>

                <div class="portal-card-body">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Customer</th>
                                    <th>Branch</th>
                                    <th>Note</th>
                                    <th>Next Follow Up</th>
                                    <th>Created</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$rows): ?>
                                    <tr><td colspan="7" class="text-center text-muted py-4">No follow up notes found.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($rows as $i => $row): ?>
                                        <tr>
                                            <td><?= $i + 1 ?></td>
                                            <td>
                                                <div style="font-weight:700; color:#0f172a;"><?= e((string)($row['full_name'] ?? '')) ?></div>
                                                <div class="mini-text"><?= e((string)($row['phone'] ?? '')) ?></div>
                                            </td>
                                            <td><?= e((string)($row['branch'] ?? '')) ?></td>
                                            <td><div class="note-box"><?= e((string)($row['note'] ?? '')) ?></div></td>
                                            <td><?= e(formatDate((string)($row['next_followup_date'] ?? ''))) ?></td>
                                            <td><?= e(formatDate((string)($row['created_at'] ?? ''))) ?></td>
                                            <td>
                                                <a href="<?= e(url('customers/customer_statement.php?customer_id=' . (int)($row['customer_id'] ?? 0))) ?>" class="btn btn-sm btn-outline-primary">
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