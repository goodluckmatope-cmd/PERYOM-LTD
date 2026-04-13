<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
check_login();

if (!isAdmin() && !hasPermission($conn, 'manage_settings')) {
    set_flash('danger', 'Huna ruhusa kufungua ukurasa huu.');
    redirect(url('dashboard.php'));
}

$pageTitle = 'System Preferences';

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
        'date_format'          => trim((string)($_POST['date_format'] ?? 'd M, Y')),
        'allow_loan_topup'     => trim((string)($_POST['allow_loan_topup'] ?? 'yes')),
        'enable_sms_alerts'    => trim((string)($_POST['enable_sms_alerts'] ?? 'no')),
        'enable_email_alerts'  => trim((string)($_POST['enable_email_alerts'] ?? 'no')),
        'default_branch_name'  => trim((string)($_POST['default_branch_name'] ?? '')),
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

    set_flash('success', 'System preferences saved successfully.');
    redirect(url('settings/system_preferences.php'));
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="portal-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="portal-main">
        <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

        <div class="portal-content">
            <div class="portal-page-header">
                <h2>System Preferences</h2>
                <p>Set preferences za tabia za mfumo.</p>
            </div>

            <?= display_flash(); ?>

            <div class="portal-card">
                <div class="portal-card-body">
                    <form method="POST">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Date Format</label>
                                <input type="text" name="date_format" class="form-control" value="<?= e(setting_value($conn, 'date_format', 'd M, Y')) ?>">
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Default Branch Name</label>
                                <input type="text" name="default_branch_name" class="form-control" value="<?= e(setting_value($conn, 'default_branch_name')) ?>">
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Allow Loan Topup</label>
                                <?php $allowTopup = setting_value($conn, 'allow_loan_topup', 'yes'); ?>
                                <select name="allow_loan_topup" class="form-select">
                                    <option value="yes" <?= $allowTopup === 'yes' ? 'selected' : '' ?>>Yes</option>
                                    <option value="no" <?= $allowTopup === 'no' ? 'selected' : '' ?>>No</option>
                                </select>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Enable SMS Alerts</label>
                                <?php $smsAlerts = setting_value($conn, 'enable_sms_alerts', 'no'); ?>
                                <select name="enable_sms_alerts" class="form-select">
                                    <option value="yes" <?= $smsAlerts === 'yes' ? 'selected' : '' ?>>Yes</option>
                                    <option value="no" <?= $smsAlerts === 'no' ? 'selected' : '' ?>>No</option>
                                </select>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Enable Email Alerts</label>
                                <?php $emailAlerts = setting_value($conn, 'enable_email_alerts', 'no'); ?>
                                <select name="enable_email_alerts" class="form-select">
                                    <option value="yes" <?= $emailAlerts === 'yes' ? 'selected' : '' ?>>Yes</option>
                                    <option value="no" <?= $emailAlerts === 'no' ? 'selected' : '' ?>>No</option>
                                </select>
                            </div>
                        </div>

                        <div class="mt-4 d-flex gap-2">
                            <button type="submit" class="btn btn-primary">Save Preferences</button>
                            <a href="<?= e(url('settings/settings.php')) ?>" class="btn btn-light">Back</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <?php require_once __DIR__ . '/../includes/footer.php'; ?>
    </div>
</div>