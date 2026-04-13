<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(url('forgot_password.php'));
}

$token           = trim((string)($_POST['token'] ?? ''));
$password        = (string)($_POST['password'] ?? '');
$confirmPassword = (string)($_POST['confirm_password'] ?? '');

if ($token === '') {
    set_flash('danger', 'Token haipo.');
    redirect(url('forgot_password.php'));
}

if ($password === '' || $confirmPassword === '') {
    set_flash('danger', 'Jaza fields zote.');
    redirect(url('reset_password.php?token=' . urlencode($token)));
}

if ($password !== $confirmPassword) {
    set_flash('danger', 'Password hazifanani.');
    redirect(url('reset_password.php?token=' . urlencode($token)));
}

if (strlen($password) < 6) {
    set_flash('danger', 'Password lazima iwe angalau herufi 6.');
    redirect(url('reset_password.php?token=' . urlencode($token)));
}

$sql = "SELECT * FROM password_resets WHERE token = ? AND used_at IS NULL LIMIT 1";
$stmt = mysqli_prepare($conn, $sql);

if (!$stmt) {
    set_flash('danger', 'Tatizo limetokea.');
    redirect(url('forgot_password.php'));
}

mysqli_stmt_bind_param($stmt, 's', $token);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$resetRow = $result ? mysqli_fetch_assoc($result) : null;
mysqli_stmt_close($stmt);

if (!$resetRow) {
    set_flash('danger', 'Token si sahihi au tayari imetumika.');
    redirect(url('forgot_password.php'));
}

if (strtotime((string)$resetRow['expires_at']) < time()) {
    set_flash('danger', 'Token imeexpire.');
    redirect(url('forgot_password.php'));
}

$email = (string)$resetRow['email'];
$newHash = password_hash($password, PASSWORD_DEFAULT);

// update password kwenye users
$sqlUser = "UPDATE users SET password = ? WHERE email = ? LIMIT 1";
$stmtUser = mysqli_prepare($conn, $sqlUser);

if (!$stmtUser) {
    set_flash('danger', 'Imeshindikana kubadili password.');
    redirect(url('forgot_password.php'));
}

mysqli_stmt_bind_param($stmtUser, 'ss', $newHash, $email);
$okUser = mysqli_stmt_execute($stmtUser);
mysqli_stmt_close($stmtUser);

if (!$okUser) {
    set_flash('danger', 'Imeshindikana kusave password mpya.');
    redirect(url('forgot_password.php'));
}

// mark token as used
$usedAt = date('Y-m-d H:i:s');
$sqlUsed = "UPDATE password_resets SET used_at = ? WHERE token = ? LIMIT 1";
$stmtUsed = mysqli_prepare($conn, $sqlUsed);
if ($stmtUsed) {
    mysqli_stmt_bind_param($stmtUsed, 'ss', $usedAt, $token);
    mysqli_stmt_execute($stmtUsed);
    mysqli_stmt_close($stmtUsed);
}

set_flash('success', 'Password imebadilishwa successfully. Sasa login.');
redirect(url('index.php'));