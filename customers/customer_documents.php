<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
check_login();

$pageTitle = 'Customer Documents';

$search = trim((string)($_GET['search'] ?? ''));
$rows = [];

$tableExists = mysqli_query($conn, "SHOW TABLES LIKE 'customer_documents'");
if ($tableExists && mysqli_num_rows($tableExists) > 0) {
    $sql = "
        SELECT cd.*, c.full_name, c.phone
        FROM customer_documents cd
        LEFT JOIN customers c ON c.id = cd.customer_id
        WHERE 1=1
    ";

    $params = [];
    $types  = '';

    if ($search !== '') {
        $sql .= " AND (
            cd.document_type LIKE ?
            OR cd.file_name LIKE ?
            OR c.full_name LIKE ?
            OR c.phone LIKE ?
        )";

        $like = '%' . $search . '%';
        $params = [$like, $like, $like, $like];
        $types  = 'ssss';
    }

    $sql .= " ORDER BY cd.id DESC";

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
    .doc-badge{
        display:inline-block;
        padding:6px 10px;
        border-radius:999px;
        font-size:11px;
        font-weight:800;
        background:rgba(11,58,111,0.10);
        color:var(--portal-primary);
        border:1px solid rgba(11,58,111,0.16);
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
                <h2>Customer Documents</h2>
                <p>Documents zote zilizoambatanishwa kwa customers.</p>
            </div>

            <div class="portal-card mb-4">
                <div class="portal-card-body">
                    <form method="GET" class="row g-2">
                        <div class="col-md-10">
                            <input type="text" name="search" class="form-control" placeholder="Search by customer, phone, document type or file name" value="<?= e($search) ?>">
                        </div>
                        <div class="col-md-2">
                            <button class="btn btn-primary w-100">Search</button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="portal-card">
                <div class="portal-card-header">
                    <h5>Documents List</h5>
                </div>

                <div class="portal-card-body">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Customer</th>
                                    <th>Document Type</th>
                                    <th>File Name</th>
                                    <th>Uploaded</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$rows): ?>
                                    <tr><td colspan="5" class="text-center text-muted py-4">No customer documents found.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($rows as $i => $row): ?>
                                        <tr>
                                            <td><?= $i + 1 ?></td>
                                            <td>
                                                <div style="font-weight:700; color:#0f172a;"><?= e((string)($row['full_name'] ?? '')) ?></div>
                                                <div class="mini-text"><?= e((string)($row['phone'] ?? '')) ?></div>
                                            </td>
                                            <td><span class="doc-badge"><?= e((string)($row['document_type'] ?? '')) ?></span></td>
                                            <td><?= e((string)($row['file_name'] ?? '')) ?></td>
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

        <?php require_once __DIR__ . '/../includes/footer.php'; ?>
    </div>
</div>