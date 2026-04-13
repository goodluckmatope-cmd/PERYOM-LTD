<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
check_login();

if (!isAdmin() && !hasPermission($conn, 'manage_settings')) {
    set_flash('danger', 'Huna ruhusa kufungua ukurasa huu.');
    redirect(url('dashboard.php'));
}

$pageTitle = 'Company Profile';

if (!function_exists('e')) {
    function e($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('setting_value')) {
    function setting_value(mysqli $conn, string $key, string $default = ''): string
    {
        $stmt = mysqli_prepare($conn, "SELECT setting_value FROM settings WHERE setting_key = ? LIMIT 1");
        if (!$stmt) return $default;

        mysqli_stmt_bind_param($stmt, 's', $key);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);

        return (string)($row['setting_value'] ?? $default);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $items = [
        'company_registration_no' => trim((string)($_POST['company_registration_no'] ?? '')),
        'tax_number'              => trim((string)($_POST['tax_number'] ?? '')),
        'company_website'         => trim((string)($_POST['company_website'] ?? '')),
        'company_slogan'          => trim((string)($_POST['company_slogan'] ?? '')),
    ];

    foreach ($items as $key => $value) {
        $existsStmt = mysqli_prepare($conn, "SELECT id FROM settings WHERE setting_key = ? LIMIT 1");
        mysqli_stmt_bind_param($existsStmt, 's', $key);
        mysqli_stmt_execute($existsStmt);
        $existsRes = mysqli_stmt_get_result($existsStmt);
        $exists = mysqli_fetch_assoc($existsRes);
        mysqli_stmt_close($existsStmt);

        if ($exists) {
            $stmt = mysqli_prepare($conn, "UPDATE settings SET setting_value = ?, updated_at = NOW() WHERE setting_key = ?");
            mysqli_stmt_bind_param($stmt, 'ss', $value, $key);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        } else {
            $stmt = mysqli_prepare($conn, "INSERT INTO settings (setting_key, setting_value, created_at) VALUES (?, ?, NOW())");
            mysqli_stmt_bind_param($stmt, 'ss', $key, $value);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
    }

    set_flash('success', 'Company profile saved successfully.');
    redirect(url('settings/company_profile.php'));
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="portal-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="portal-main">
        <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

        <div class="portal-content">
            <div class="portal-page-header">
                <h2>Company Profile</h2>
                <p>Set profile ya taasisi au kampuni.</p>
            </div>

            <?= display_flash(); ?>

            <div class="portal-card">
                <div class="portal-card-body">
                    <form method="POST">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Registration Number</label>
                                <input type="text" name="company_registration_no" class="form-control" value="<?= e(setting_value($conn, 'company_registration_no')) ?>">
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Tax Number</label>
                                <input type="text" name="tax_number" class="form-control" value="<?= e(setting_value($conn, 'tax_number')) ?>">
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Website</label>
                                <input type="text" name="company_website" class="form-control" value="<?= e(setting_value($conn, 'company_website')) ?>">
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Company Slogan</label>
                                <input type="text" name="company_slogan" class="form-control" value="<?= e(setting_value($conn, 'company_slogan')) ?>">
                            </div>
                        </div>

                        <div class="mt-4 d-flex gap-2">
                            <button type="submit" class="btn btn-primary">Save Profile</button>
                            <a href="<?= e(url('settings/settings.php')) ?>" class="btn btn-light">Back</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <?php require_once __DIR__ . '/../includes/footer.php'; ?>
    </div>
</div>