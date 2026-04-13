<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
check_login();

if (!isAdmin() && !hasPermission($conn, 'manage_settings')) {
    set_flash('danger', 'Huna ruhusa kufungua ukurasa huu.');
    redirect(url('dashboard.php'));
}

$pageTitle = 'SMS Templates';

if (!function_exists('e')) {
    function e($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

$search = trim((string)($_GET['search'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $template_name = trim((string)($_POST['template_name'] ?? ''));
    $template_key  = trim((string)($_POST['template_key'] ?? ''));
    $sms_body      = trim((string)($_POST['sms_body'] ?? ''));
    $status        = trim((string)($_POST['status'] ?? 'active'));

    if ($template_name === '' || $template_key === '' || $sms_body === '') {
        set_flash('danger', 'Jaza template name, key na sms body.');
        redirect(url('settings/sms_templates.php'));
    }

    $stmt = mysqli_prepare($conn, "
        INSERT INTO sms_templates (
            template_name, template_key, sms_body, status, created_at
        ) VALUES (?, ?, ?, ?, NOW())
    ");

    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'ssss', $template_name, $template_key, $sms_body, $status);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        set_flash('success', 'SMS template imeongezwa successfully.');
        redirect(url('settings/sms_templates.php'));
    }

    set_flash('danger', 'Imeshindikana kuhifadhi SMS template.');
    redirect(url('settings/sms_templates.php'));
}

$rows = [];
$sql = "SELECT * FROM sms_templates WHERE 1=1";
$params = [];
$types = '';

if ($search !== '') {
    $sql .= " AND (
        template_name LIKE ?
        OR template_key LIKE ?
        OR sms_body LIKE ?
    )";
    $like = '%' . $search . '%';
    $params = [$like, $like, $like];
    $types = 'sss';
}

$sql .= " ORDER BY id DESC";

$stmt = mysqli_prepare($conn, $sql);
if ($stmt) {
    if (!empty($params)) {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($res)) {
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
                <h2>SMS Templates</h2>
                <p>Unda templates za SMS kwa repayment alerts, overdue na approvals.</p>
            </div>

            <?= display_flash(); ?>

            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="portal-card">
                        <div class="portal-card-header">
                            <h5>Add Template</h5>
                        </div>
                        <div class="portal-card-body">
                            <form method="POST">
                                <div class="mb-3">
                                    <label class="form-label">Template Name</label>
                                    <input type="text" name="template_name" class="form-control" required>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Template Key</label>
                                    <input type="text" name="template_key" class="form-control" placeholder="repayment_reminder" required>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">SMS Body</label>
                                    <textarea name="sms_body" rows="5" class="form-control" required></textarea>
                                    <small class="text-muted">Mfano: Habari {name}, una deni la {amount} linalotakiwa tarehe {due_date}.</small>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Status</label>
                                    <select name="status" class="form-select">
                                        <option value="active">Active</option>
                                        <option value="inactive">Inactive</option>
                                    </select>
                                </div>

                                <button type="submit" class="btn btn-primary w-100">Save Template</button>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-lg-8">
                    <div class="portal-card">
                        <div class="portal-card-header">
                            <h5>Templates List</h5>
                        </div>
                        <div class="portal-card-body">
                            <form method="GET" class="row g-2 mb-3">
                                <div class="col-md-10">
                                    <input type="text" name="search" class="form-control" placeholder="Search template" value="<?= e($search) ?>">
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
                                            <th>Template</th>
                                            <th>Key</th>
                                            <th>Body</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (!$rows): ?>
                                            <tr><td colspan="5" class="text-center text-muted py-4">No templates found.</td></tr>
                                        <?php else: ?>
                                            <?php foreach ($rows as $i => $row): ?>
                                                <tr>
                                                    <td><?= $i + 1 ?></td>
                                                    <td><strong><?= e((string)$row['template_name']) ?></strong></td>
                                                    <td><?= e((string)$row['template_key']) ?></td>
                                                    <td><?= e((string)$row['sms_body']) ?></td>
                                                    <td><?= e((string)$row['status']) ?></td>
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