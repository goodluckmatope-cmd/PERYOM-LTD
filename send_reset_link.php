<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(url('forgot_password.php'));
}

$email = trim((string)($_POST['email'] ?? ''));

if ($email === '') {
    set_flash('danger', 'Tafadhali weka email.');
    redirect(url('forgot_password.php'));
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    set_flash('danger', 'Email si sahihi.');
    redirect(url('forgot_password.php'));
}

/*
|--------------------------------------------------------------------------
| LOCAL FALLBACK: has_table
|--------------------------------------------------------------------------
*/
if (!function_exists('has_table')) {
    function has_table(mysqli $conn, string $table): bool
    {
        $sql = "SHOW TABLES LIKE ?";
        $stmt = mysqli_prepare($conn, $sql);

        if (!$stmt) {
            return false;
        }

        mysqli_stmt_bind_param($stmt, 's', $table);
        mysqli_stmt_execute($stmt);

        $result = mysqli_stmt_get_result($stmt);
        $exists = $result && mysqli_num_rows($result) > 0;

        mysqli_stmt_close($stmt);

        return $exists;
    }
}

if (!function_exists('find_user_by_email')) {
    set_flash('danger', 'System error: find_user_by_email() haijapatikana.');
    redirect(url('forgot_password.php'));
}

if (!function_exists('create_password_reset_token')) {
    set_flash('danger', 'System error: create_password_reset_token() haijapatikana.');
    redirect(url('forgot_password.php'));
}

if (!has_table($conn, 'users')) {
    set_flash('danger', 'Table users haipo kwenye database.');
    redirect(url('forgot_password.php'));
}

if (!has_table($conn, 'password_resets')) {
    set_flash('danger', 'Table password_resets haipo. Tafadhali create kwanza.');
    redirect(url('forgot_password.php'));
}

$user = find_user_by_email($conn, $email);

if (!$user) {
    set_flash('danger', 'Hakuna account yenye email hiyo.');
    redirect(url('forgot_password.php'));
}

if (isset($user['is_active']) && (int)$user['is_active'] !== 1) {
    set_flash('danger', 'Account hii haipo active.');
    redirect(url('forgot_password.php'));
}

$token = create_password_reset_token($conn, $email);

if (!$token) {
    set_flash('danger', 'Imeshindikana kutengeneza reset token.');
    redirect(url('forgot_password.php'));
}

$resetLink = url('reset_password.php?token=' . urlencode($token));

set_flash(
    'success',
    'Reset link imetengenezwa:<br><a href="' . e($resetLink) . '">Bonyeza hapa kubadili password</a>'
);

redirect(url('forgot_password.php'));