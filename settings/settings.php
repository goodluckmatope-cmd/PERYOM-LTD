<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
check_login();

if (!isAdmin() && !hasPermission($conn, 'manage_settings')) {
    set_flash('danger', 'Huna ruhusa kufungua ukurasa huu.');
    redirect(url('dashboard.php'));
}

$pageTitle = 'General Settings';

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
        if (!$stmt) {
            return $default;
        }

        mysqli_stmt_bind_param($stmt, 's', $key);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);

        return (string)($row['setting_value'] ?? $default);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $company_name   = trim((string)($_POST['company_name'] ?? ''));
    $company_email  = trim((string)($_POST['company_email'] ?? ''));
    $company_phone  = trim((string)($_POST['company_phone'] ?? ''));
    $company_address= trim((string)($_POST['company_address'] ?? ''));
    $currency       = trim((string)($_POST['currency'] ?? 'TZS'));
    $timezone       = trim((string)($_POST['timezone'] ?? 'Africa/Dar_es_Salaam'));
    $system_title   = trim((string)($_POST['system_title'] ?? 'PERYOM Microfinance'));

    $items = [
        'company_name'    => $company_name,
        'company_email'   => $company_email,
        'company_phone'   => $company_phone,
        'company_address' => $company_address,
        'currency'        => $currency,
        'timezone'        => $timezone,
        'system_title'    => $system_title,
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

    set_flash('success', 'Settings zimehifadhiwa successfully.');
    redirect(url('settings/settings.php'));
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="portal-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="portal-main">
        <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

        <div class="portal-content">
            <div class="portal-page-header">
                <h2>General Settings</h2>
                <p>Weka taarifa kuu za kampuni na mfumo.</p>
            </div>

            <?= display_flash(); ?>

            <div class="portal-card">
                <div class="portal-card-body">
                    <form method="POST">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Company Name</label>
                                <input type="text" name="company_name" class="form-control" value="<?= e(setting_value($conn, 'company_name')) ?>">
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">System Title</label>
                                <input type="text" name="system_title" class="form-control" value="<?= e(setting_value($conn, 'system_title', 'PERYOM Microfinance')) ?>">
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Company Email</label>
                                <input type="email" name="company_email" class="form-control" value="<?= e(setting_value($conn, 'company_email')) ?>">
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Company Phone</label>
                                <input type="text" name="company_phone" class="form-control" value="<?= e(setting_value($conn, 'company_phone')) ?>">
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Currency</label>
                                <select name="currency" class="form-select">
                                    <?php $currentCurrency = setting_value($conn, 'currency', 'TZS'); ?>
                                    <option value="TZS" <?= $currentCurrency === 'TZS' ? 'selected' : '' ?>>TZS</option>
                                    <option value="KES" <?= $currentCurrency === 'KES' ? 'selected' : '' ?>>KES</option>
                                    <option value="USD" <?= $currentCurrency === 'USD' ? 'selected' : '' ?>>USD</option>
                                </select>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Timezone</label>
                                <select name="timezone" class="form-select">
                                    <?php $currentTimezone = setting_value($conn, 'timezone', 'Africa/Dar_es_Salaam'); ?>
                                    <option value="Africa/Dar_es_Salaam" <?= $currentTimezone === 'Africa/Dar_es_Salaam' ? 'selected' : '' ?>>Africa/Dar_es_Salaam</option>
                                    <option value="Africa/Nairobi" <?= $currentTimezone === 'Africa/Nairobi' ? 'selected' : '' ?>>Africa/Nairobi</option>
                                    <option value="UTC" <?= $currentTimezone === 'UTC' ? 'selected' : '' ?>>UTC</option>
                                </select>
                            </div>

                            <div class="col-12">
                                <label class="form-label">Company Address</label>
                                <textarea name="company_address" rows="4" class="form-control"><?= e(setting_value($conn, 'company_address')) ?></textarea>
                            </div>
                        </div>

                        <div class="mt-4 d-flex gap-2">
                            <button type="submit" class="btn btn-primary">Save Settings</button>
                            <a href="<?= e(url('dashboard.php')) ?>" class="btn btn-light">Back</a>
                        </div>
                    </form>
                </div>
            </div>

            <div class="portal-card mt-4">
                <div class="portal-card-header">
                    <h5>Useful Extra Settings Pages</h5>
                </div>
                <div class="portal-card-body">
                    <div class="d-flex gap-2 flex-wrap">
                        <a href="<?= e(url('settings/branches.php')) ?>" class="btn btn-outline-primary">Branches</a>
                        <a href="<?= e(url('settings/loan_products.php')) ?>" class="btn btn-outline-primary">Loan Products</a>
                        <a href="<?= e(url('settings/system_preferences.php')) ?>" class="btn btn-outline-primary">System Preferences</a>
                    </div>
                </div>
            </div>
        </div>

        <?php require_once __DIR__ . '/../includes/footer.php'; ?>
    </div>
</div>