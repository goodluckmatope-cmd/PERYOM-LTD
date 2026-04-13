<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
check_login();

$id = (int)($_GET['id'] ?? 0);

if ($id <= 0) {
    set_flash('danger', 'Customer ID si sahihi.');
    redirect(url('customers/customer_list.php'));
}

$stmt = mysqli_prepare($conn, "SELECT photo FROM customers WHERE id = ? LIMIT 1");
$photo = '';
if ($stmt) {
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $row = mysqli_fetch_assoc($res);
    $photo = (string)($row['photo'] ?? '');
    mysqli_stmt_close($stmt);
}

$stmt = mysqli_prepare($conn, "DELETE FROM customers WHERE id = ? LIMIT 1");
if ($stmt) {
    mysqli_stmt_bind_param($stmt, 'i', $id);

    if (mysqli_stmt_execute($stmt)) {
        mysqli_stmt_close($stmt);

        if ($photo !== '') {
            $filePath = __DIR__ . '/../uploads/customers/' . $photo;
            if (file_exists($filePath)) {
                @unlink($filePath);
            }
        }

        set_flash('success', 'Customer deleted successfully.');
        redirect(url('customers/customer_list.php'));
    }

    mysqli_stmt_close($stmt);
}

set_flash('danger', 'Imeshindikana kufuta customer.');
redirect(url('customers/customer_list.php'));