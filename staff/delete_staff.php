<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/audit_log.php';
check_login();

if (!isAdmin() && !hasPermission($conn, 'manage_staff')) {
    set_flash('danger', 'Huna ruhusa kufanya action hii.');
    redirect(url('dashboard.php'));
}

$id = (int)($_GET['id'] ?? 0);
$currentUserId = (int)($_SESSION['user_id'] ?? 0);

if ($id <= 0) {
    set_flash('danger', 'Staff ID si sahihi.');
    redirect(url('staff/staff_list.php'));
}

if ($id === $currentUserId) {
    set_flash('danger', 'Huwezi kujifuta mwenyewe.');
    redirect(url('staff/staff_list.php'));
}

$staffName = '';
$nameStmt = mysqli_prepare($conn, "SELECT full_name FROM users WHERE id = ? LIMIT 1");
if ($nameStmt) {
    mysqli_stmt_bind_param($nameStmt, 'i', $id);
    mysqli_stmt_execute($nameStmt);
    $nameRes = mysqli_stmt_get_result($nameStmt);
    $nameRow = mysqli_fetch_assoc($nameRes);
    $staffName = (string)($nameRow['full_name'] ?? '');
    mysqli_stmt_close($nameStmt);
}

$stmt = mysqli_prepare($conn, "DELETE FROM users WHERE id = ? LIMIT 1");
if ($stmt) {
    mysqli_stmt_bind_param($stmt, 'i', $id);

    if (mysqli_stmt_execute($stmt)) {
        mysqli_stmt_close($stmt);

        write_audit_log(
            $conn,
            $currentUserId,
            'delete_staff',
            'users',
            $id,
            'Deleted staff: ' . $staffName
        );

        set_flash('success', 'Staff deleted successfully.');
        redirect(url('staff/staff_list.php'));
    }

    mysqli_stmt_close($stmt);
}

set_flash('danger', 'Imeshindikana kufuta staff.');
redirect(url('staff/staff_list.php'));