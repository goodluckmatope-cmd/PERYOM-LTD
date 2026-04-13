<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| SAFE OUTPUT
|--------------------------------------------------------------------------
*/
if (!function_exists('e')) {
    function e($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

/*
|--------------------------------------------------------------------------
| MONEY / NUMBER
|--------------------------------------------------------------------------
*/
if (!function_exists('money')) {
    function money($amount): string
    {
        return 'Tsh ' . number_format((float)$amount, 0);
    }
}

if (!function_exists('numv')) {
    function numv($value): string
    {
        return number_format((float)$value, 0);
    }
}

/*
|--------------------------------------------------------------------------
| DATE
|--------------------------------------------------------------------------
*/
if (!function_exists('formatDate')) {
    function formatDate($date): string
    {
        if (empty($date)) {
            return '-';
        }

        $ts = strtotime((string)$date);
        return $ts ? date('d M, Y', $ts) : '-';
    }
}

if (!function_exists('formatDateTime')) {
    function formatDateTime($date): string
    {
        if (empty($date)) {
            return '-';
        }

        $ts = strtotime((string)$date);
        return $ts ? date('d M, Y H:i', $ts) : '-';
    }
}

/*
|--------------------------------------------------------------------------
| FLASH MESSAGES
|--------------------------------------------------------------------------
*/
if (!function_exists('set_flash')) {
    function set_flash(string $type, string $message): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $_SESSION['flash'] = [
            'type' => $type,
            'message' => $message,
        ];
    }
}

if (!function_exists('get_flash')) {
    function get_flash(): array
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $flash = $_SESSION['flash'] ?? [];
        unset($_SESSION['flash']);

        return is_array($flash) ? $flash : [];
    }
}

if (!function_exists('display_flash')) {
    function display_flash(): string
    {
        $flash = get_flash();

        if (empty($flash['message'])) {
            return '';
        }

        $allowedTypes = ['success', 'danger', 'warning', 'info', 'primary', 'secondary'];
        $type = (string)($flash['type'] ?? 'info');

        if (!in_array($type, $allowedTypes, true)) {
            $type = 'info';
        }

        $message = (string)($flash['message'] ?? '');

        return '<div class="alert alert-' . e($type) . ' alert-dismissible fade show" role="alert">'
            . $message .
            '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>';
    }
}

/*
|--------------------------------------------------------------------------
| URL / REDIRECT
|--------------------------------------------------------------------------
*/
if (!function_exists('url')) {
    function url(string $path = ''): string
    {
        return rtrim(BASE_URL, '/') . '/' . ltrim($path, '/');
    }
}

if (!function_exists('redirect')) {
    function redirect(string $path): void
    {
        header('Location: ' . $path);
        exit;
    }
}

/*
|--------------------------------------------------------------------------
| REQUEST / NAV
|--------------------------------------------------------------------------
*/
if (!function_exists('currentRequestPath')) {
    function currentRequestPath(): string
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        return is_string($path) && $path !== '' ? $path : '/';
    }
}

if (!function_exists('activeClass')) {
    function activeClass(string $currentPath, string $targetPath, bool $strict = true): string
    {
        if ($strict) {
            return $currentPath === $targetPath ? 'active' : '';
        }

        return strpos($currentPath, $targetPath) !== false ? 'active' : '';
    }
}

/*
|--------------------------------------------------------------------------
| DATABASE HELPERS
|--------------------------------------------------------------------------
*/
if (!function_exists('has_table')) {
    function has_table(mysqli $conn, string $table): bool
    {
        $sql = "SELECT COUNT(*) AS total
                FROM information_schema.tables
                WHERE table_schema = DATABASE()
                  AND table_name = ?";

        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) {
            return false;
        }

        mysqli_stmt_bind_param($stmt, 's', $table);
        mysqli_stmt_execute($stmt);

        $result = mysqli_stmt_get_result($stmt);
        $row = $result ? mysqli_fetch_assoc($result) : null;

        mysqli_stmt_close($stmt);

        return ((int)($row['total'] ?? 0)) > 0;
    }
}

if (!function_exists('table_has_column')) {
    function table_has_column(mysqli $conn, string $table, string $column): bool
    {
        $sql = "SELECT COUNT(*) AS total
                FROM information_schema.columns
                WHERE table_schema = DATABASE()
                  AND table_name = ?
                  AND column_name = ?";

        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) {
            return false;
        }

        mysqli_stmt_bind_param($stmt, 'ss', $table, $column);
        mysqli_stmt_execute($stmt);

        $result = mysqli_stmt_get_result($stmt);
        $row = $result ? mysqli_fetch_assoc($result) : null;

        mysqli_stmt_close($stmt);

        return ((int)($row['total'] ?? 0)) > 0;
    }
}

/*
|--------------------------------------------------------------------------
| AUTH HELPERS
|--------------------------------------------------------------------------
*/
if (!function_exists('is_logged_in')) {
    function is_logged_in(): bool
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        return !empty($_SESSION['user_id']);
    }
}

if (!function_exists('check_login')) {
    function check_login(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if (empty($_SESSION['user_id'])) {
            set_flash('danger', 'Tafadhali ingia kwanza.');
            redirect(url('index.php'));
        }
    }
}

if (!function_exists('redirect_if_not_logged_in')) {
    function redirect_if_not_logged_in(): void
    {
        check_login();
    }
}

if (!function_exists('current_user_id')) {
    function current_user_id(): int
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        return (int)($_SESSION['user_id'] ?? 0);
    }
}

if (!function_exists('current_user_name')) {
    function current_user_name(): string
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        return (string)($_SESSION['full_name'] ?? 'User');
    }
}

if (!function_exists('current_user_email')) {
    function current_user_email(): string
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        return (string)($_SESSION['email'] ?? '');
    }
}

if (!function_exists('current_user_role')) {
    function current_user_role(): string
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        return strtolower(trim((string)($_SESSION['role'] ?? 'staff')));
    }
}

if (!function_exists('isAdmin')) {
    function isAdmin(): bool
    {
        return current_user_role() === 'admin';
    }
}

if (!function_exists('isAccountant')) {
    function isAccountant(): bool
    {
        return current_user_role() === 'accountant';
    }
}

if (!function_exists('isLoanOfficer')) {
    function isLoanOfficer(): bool
    {
        $role = current_user_role();
        return $role === 'loan_officer' || $role === 'loan officer';
    }
}

if (!function_exists('require_admin')) {
    function require_admin(): void
    {
        check_login();

        if (!isAdmin()) {
            set_flash('danger', 'Huna ruhusa ya kufungua ukurasa huu.');
            redirect(url('dashboard.php'));
        }
    }
}

if (!function_exists('require_accountant_or_admin')) {
    function require_accountant_or_admin(): void
    {
        check_login();

        if (!(isAdmin() || isAccountant())) {
            set_flash('danger', 'Huna ruhusa ya kufungua ukurasa huu.');
            redirect(url('dashboard.php'));
        }
    }
}

/*
|--------------------------------------------------------------------------
| USER HELPERS
|--------------------------------------------------------------------------
*/
if (!function_exists('find_user_by_email')) {
    function find_user_by_email(mysqli $conn, string $email): ?array
    {
        if (!has_table($conn, 'users')) {
            return null;
        }

        $select = 'id, full_name, email, password, role';
        if (table_has_column($conn, 'users', 'is_active')) {
            $select .= ', is_active';
        }

        $sql = "SELECT {$select}
                FROM users
                WHERE email = ?
                LIMIT 1";

        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) {
            return null;
        }

        mysqli_stmt_bind_param($stmt, 's', $email);
        mysqli_stmt_execute($stmt);

        $result = mysqli_stmt_get_result($stmt);
        $user = $result ? mysqli_fetch_assoc($result) : null;

        mysqli_stmt_close($stmt);

        return $user ?: null;
    }
}

if (!function_exists('find_user_by_id')) {
    function find_user_by_id(mysqli $conn, int $id): ?array
    {
        if (!has_table($conn, 'users')) {
            return null;
        }

        $select = 'id, full_name, email, role';
        if (table_has_column($conn, 'users', 'is_active')) {
            $select .= ', is_active';
        }

        $sql = "SELECT {$select}
                FROM users
                WHERE id = ?
                LIMIT 1";

        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) {
            return null;
        }

        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);

        $result = mysqli_stmt_get_result($stmt);
        $user = $result ? mysqli_fetch_assoc($result) : null;

        mysqli_stmt_close($stmt);

        return $user ?: null;
    }
}

if (!function_exists('update_user_password_by_email')) {
    function update_user_password_by_email(mysqli $conn, string $email, string $newPassword): bool
    {
        if (!has_table($conn, 'users')) {
            return false;
        }

        $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);

        $sql = "UPDATE users
                SET password = ?
                WHERE email = ?
                LIMIT 1";

        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) {
            return false;
        }

        mysqli_stmt_bind_param($stmt, 'ss', $hashedPassword, $email);
        $ok = mysqli_stmt_execute($stmt);

        mysqli_stmt_close($stmt);

        return $ok;
    }
}

/*
|--------------------------------------------------------------------------
| PASSWORD RESET HELPERS
|--------------------------------------------------------------------------
*/
if (!function_exists('find_password_reset_by_token')) {
    function find_password_reset_by_token(mysqli $conn, string $token): ?array
    {
        if (!has_table($conn, 'password_resets')) {
            return null;
        }

        $sql = "SELECT id, email, token, expires_at, used_at, created_at
                FROM password_resets
                WHERE token = ?
                LIMIT 1";

        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) {
            return null;
        }

        mysqli_stmt_bind_param($stmt, 's', $token);
        mysqli_stmt_execute($stmt);

        $result = mysqli_stmt_get_result($stmt);
        $row = $result ? mysqli_fetch_assoc($result) : null;

        mysqli_stmt_close($stmt);

        return $row ?: null;
    }
}

if (!function_exists('create_password_reset_token')) {
    function create_password_reset_token(mysqli $conn, string $email): ?string
    {
        if (!has_table($conn, 'password_resets')) {
            return null;
        }

        $deleteSql = "DELETE FROM password_resets WHERE email = ?";
        $deleteStmt = mysqli_prepare($conn, $deleteSql);

        if ($deleteStmt) {
            mysqli_stmt_bind_param($deleteStmt, 's', $email);
            mysqli_stmt_execute($deleteStmt);
            mysqli_stmt_close($deleteStmt);
        }

        try {
            $token = bin2hex(random_bytes(32));
        } catch (Throwable $e) {
            return null;
        }

        $expiresAt = date('Y-m-d H:i:s', strtotime('+1 hour'));

        $insertSql = "INSERT INTO password_resets (email, token, expires_at) VALUES (?, ?, ?)";
        $insertStmt = mysqli_prepare($conn, $insertSql);

        if (!$insertStmt) {
            return null;
        }

        mysqli_stmt_bind_param($insertStmt, 'sss', $email, $token, $expiresAt);
        $ok = mysqli_stmt_execute($insertStmt);

        mysqli_stmt_close($insertStmt);

        return $ok ? $token : null;
    }
}

if (!function_exists('mark_password_reset_used')) {
    function mark_password_reset_used(mysqli $conn, string $token): bool
    {
        if (!has_table($conn, 'password_resets')) {
            return false;
        }

        $usedAt = date('Y-m-d H:i:s');

        $sql = "UPDATE password_resets
                SET used_at = ?
                WHERE token = ?
                  AND used_at IS NULL
                LIMIT 1";

        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) {
            return false;
        }

        mysqli_stmt_bind_param($stmt, 'ss', $usedAt, $token);
        $ok = mysqli_stmt_execute($stmt);

        mysqli_stmt_close($stmt);

        return $ok;
    }
}

if (!function_exists('is_password_reset_token_valid')) {
    function is_password_reset_token_valid(array $resetRow): bool
    {
        if (empty($resetRow)) {
            return false;
        }

        if (!empty($resetRow['used_at'])) {
            return false;
        }

        $expiresAt = strtotime((string)($resetRow['expires_at'] ?? ''));
        if ($expiresAt === false) {
            return false;
        }

        return $expiresAt >= time();
    }
}

/*
|--------------------------------------------------------------------------
| LOAN CALCULATIONS
|--------------------------------------------------------------------------
*/
if (!function_exists('calculateTotalRepayment')) {
    function calculateTotalRepayment($principal, $interest_rate): float
    {
        $principal = (float)$principal;
        $interest_rate = (float)$interest_rate;

        $interest = ($interest_rate / 100) * $principal;
        return $principal + $interest;
    }
}

if (!function_exists('calculateLoanInterest')) {
    function calculateLoanInterest($principal, $interest_rate): float
    {
        $principal = (float)$principal;
        $interest_rate = (float)$interest_rate;

        return ($interest_rate / 100) * $principal;
    }
}

if (!function_exists('calculateInstallmentAmount')) {
    function calculateInstallmentAmount($principal, $interest_rate, int $installments): float
    {
        $installments = max(1, $installments);
        $total = calculateTotalRepayment($principal, $interest_rate);

        return $total / $installments;
    }
}