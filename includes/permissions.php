<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

if (!function_exists('hasPermission')) {
    function hasPermission(mysqli $conn, string $permissionKey): bool
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $userId = (int)($_SESSION['user_id'] ?? 0);
        if ($userId <= 0) {
            return false;
        }

        if (!function_exists('current_user_role')) {
            return false;
        }

        // admin bypass
        if (current_user_role() === 'admin') {
            return true;
        }

        $sql = "
            SELECT COUNT(*) AS total
            FROM users u
            INNER JOIN roles r ON r.id = u.role_id
            INNER JOIN role_permissions rp ON rp.role_id = r.id
            INNER JOIN permissions p ON p.id = rp.permission_id
            WHERE u.id = ?
              AND p.permission_key = ?
            LIMIT 1
        ";

        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) {
            return false;
        }

        mysqli_stmt_bind_param($stmt, 'is', $userId, $permissionKey);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $row = mysqli_fetch_assoc($result);
        mysqli_stmt_close($stmt);

        return (int)($row['total'] ?? 0) > 0;
    }
}