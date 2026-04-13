<?php
declare(strict_types=1);

if (!function_exists('write_audit_log')) {
    function write_audit_log(
        mysqli $conn,
        ?int $userId,
        string $actionType,
        ?string $targetTable = null,
        ?int $targetId = null,
        ?string $actionDetails = null
    ): void {
        $ipAddress = $_SERVER['REMOTE_ADDR'] ?? '';

        $tableCheck = mysqli_query($conn, "SHOW TABLES LIKE 'audit_logs'");
        if (!$tableCheck || mysqli_num_rows($tableCheck) === 0) {
            return;
        }

        $sql = "INSERT INTO audit_logs (
                    user_id,
                    action_type,
                    target_table,
                    target_id,
                    action_details,
                    ip_address,
                    created_at
                ) VALUES (?, ?, ?, ?, ?, ?, NOW())";

        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) {
            return;
        }

        mysqli_stmt_bind_param(
            $stmt,
            'ississ',
            $userId,
            $actionType,
            $targetTable,
            $targetId,
            $actionDetails,
            $ipAddress
        );

        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
}