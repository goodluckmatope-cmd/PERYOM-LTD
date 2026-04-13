<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
check_login();

if (!isAdmin() && !hasPermission($conn, 'manage_staff')) {
    set_flash('danger', 'Huna ruhusa kufungua ukurasa huu.');
    redirect(url('dashboard.php'));
}

$pageTitle = 'Add Staff';

if (!function_exists('e')) {
    function e($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('has_table')) {
    function has_table(mysqli $conn, string $table): bool
    {
        $safe = mysqli_real_escape_string($conn, $table);
        $sql  = "SHOW TABLES LIKE '{$safe}'";
        $res  = mysqli_query($conn, $sql);
        return $res instanceof mysqli_result && mysqli_num_rows($res) > 0;
    }
}

if (!function_exists('table_has_column')) {
    function table_has_column(mysqli $conn, string $table, string $column): bool
    {
        $tableSafe  = mysqli_real_escape_string($conn, $table);
        $columnSafe = mysqli_real_escape_string($conn, $column);
        $sql = "SHOW COLUMNS FROM `{$tableSafe}` LIKE '{$columnSafe}'";
        $res = mysqli_query($conn, $sql);
        return $res instanceof mysqli_result && mysqli_num_rows($res) > 0;
    }
}

if (!function_exists('random_temp_password')) {
    function random_temp_password(int $length = 8): string
    {
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789@#';
        $max = strlen($chars) - 1;
        $out = '';
        for ($i = 0; $i < $length; $i++) {
            $out .= $chars[random_int(0, $max)];
        }
        return $out;
    }
}

if (!function_exists('send_staff_welcome_email')) {
    function send_staff_welcome_email(string $toEmail, string $fullName, string $tempPassword, string $roleName): bool
    {
        $subject = 'PERYOM Account Credentials';
        $message = "
Hello {$fullName},

You have been added as a staff member in the PERYOM system.

Role: {$roleName}
Email: {$toEmail}
Temporary Password: {$tempPassword}

Please log in and change your password immediately.

Regards,
PERYOM System
";
        $headers = "MIME-Version: 1.0\r\n";
        $headers .= "Content-type:text/plain;charset=UTF-8\r\n";
        $headers .= "From: no-reply@peryom.local\r\n";

        return @mail($toEmail, $subject, $message, $headers);
    }
}

if (!has_table($conn, 'users') || !has_table($conn, 'roles')) {
    set_flash('danger', 'Table ya users au roles haipo.');
    redirect(url('dashboard.php'));
}

$hasFullName  = table_has_column($conn, 'users', 'full_name');
$hasName      = table_has_column($conn, 'users', 'name');
$hasEmail     = table_has_column($conn, 'users', 'email');
$hasPhone     = table_has_column($conn, 'users', 'phone');
$hasPassword  = table_has_column($conn, 'users', 'password');
$hasRoleId    = table_has_column($conn, 'users', 'role_id');
$hasRoleText  = table_has_column($conn, 'users', 'role');
$hasStatus    = table_has_column($conn, 'users', 'status');
$hasCreatedAt = table_has_column($conn, 'users', 'created_at');
$hasUsername  = table_has_column($conn, 'users', 'username');
$hasMustChangePassword = table_has_column($conn, 'users', 'must_change_password');
$hasTempPasswordFlag   = table_has_column($conn, 'users', 'is_temporary_password');

if ((!$hasFullName && !$hasName) || !$hasEmail || !$hasPassword) {
    set_flash('danger', 'Users table haina columns muhimu kama full_name/name, email, password.');
    redirect(url('staff/staff_list.php'));
}

$roles = [];
$rolesRes = mysqli_query($conn, "SELECT id, role_name, role_key FROM roles ORDER BY role_name ASC");
if ($rolesRes) {
    while ($r = mysqli_fetch_assoc($rolesRes)) {
        $roles[] = $r;
    }
}

$errors = [];
$old = [
    'full_name' => '',
    'email' => '',
    'phone' => '',
    'role_id' => '',
    'status' => 'active',
    'send_email' => '1',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name  = trim((string)($_POST['full_name'] ?? ''));
    $email      = trim((string)($_POST['email'] ?? ''));
    $phone      = trim((string)($_POST['phone'] ?? ''));
    $password   = (string)($_POST['password'] ?? '');
    $role_id    = (int)($_POST['role_id'] ?? 0);
    $status     = trim((string)($_POST['status'] ?? 'active'));
    $send_email = isset($_POST['send_email']) ? 1 : 0;
    $created_at = date('Y-m-d H:i:s');

    $old = [
        'full_name' => $full_name,
        'email' => $email,
        'phone' => $phone,
        'role_id' => (string)$role_id,
        'status' => $status,
        'send_email' => $send_email ? '1' : '0',
    ];

    if ($full_name === '' || $email === '' || $role_id <= 0) {
        $errors[] = 'Jaza Full Name, Email na Role.';
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Email si sahihi.';
    }

    if ($password === '') {
        $password = random_temp_password(8);
    }

    $checkStmt = mysqli_prepare($conn, "SELECT id FROM users WHERE email = ? LIMIT 1");
    if ($checkStmt) {
        mysqli_stmt_bind_param($checkStmt, 's', $email);
        mysqli_stmt_execute($checkStmt);
        $checkRes = mysqli_stmt_get_result($checkStmt);
        $exists = mysqli_fetch_assoc($checkRes);
        mysqli_stmt_close($checkStmt);

        if ($exists) {
            $errors[] = 'Email tayari imeshasajiliwa.';
        }
    }

    $roleKey = '';
    $roleName = '';
    $roleStmt = mysqli_prepare($conn, "SELECT role_key, role_name FROM roles WHERE id = ? LIMIT 1");
    if ($roleStmt) {
        mysqli_stmt_bind_param($roleStmt, 'i', $role_id);
        mysqli_stmt_execute($roleStmt);
        $roleRes = mysqli_stmt_get_result($roleStmt);
        $roleRow = mysqli_fetch_assoc($roleRes);
        $roleKey  = (string)($roleRow['role_key'] ?? '');
        $roleName = (string)($roleRow['role_name'] ?? '');
        mysqli_stmt_close($roleStmt);
    }

    if ($roleName === '') {
        $errors[] = 'Role haijapatikana.';
    }

    if (empty($errors)) {
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

        $fields = [];
        $values = [];
        $types  = '';

        if ($hasFullName) {
            $fields[] = 'full_name';
            $values[] = $full_name;
            $types .= 's';
        } elseif ($hasName) {
            $fields[] = 'name';
            $values[] = $full_name;
            $types .= 's';
        }

        if ($hasUsername) {
            $usernameBase = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '.', $full_name), '.'));
            if ($usernameBase === '') {
                $usernameBase = 'staff';
            }
            $username = $usernameBase . '.' . random_int(100, 999);
            $fields[] = 'username';
            $values[] = $username;
            $types .= 's';
        }

        if ($hasEmail) {
            $fields[] = 'email';
            $values[] = $email;
            $types .= 's';
        }

        if ($hasPhone) {
            $fields[] = 'phone';
            $values[] = $phone;
            $types .= 's';
        }

        if ($hasPassword) {
            $fields[] = 'password';
            $values[] = $hashedPassword;
            $types .= 's';
        }

        if ($hasRoleId) {
            $fields[] = 'role_id';
            $values[] = $role_id;
            $types .= 'i';
        }

        if ($hasRoleText) {
            $fields[] = 'role';
            $values[] = $roleKey;
            $types .= 's';
        }

        if ($hasStatus) {
            $fields[] = 'status';
            $values[] = $status;
            $types .= 's';
        }

        if ($hasMustChangePassword) {
            $fields[] = 'must_change_password';
            $values[] = 1;
            $types .= 'i';
        }

        if ($hasTempPasswordFlag) {
            $fields[] = 'is_temporary_password';
            $values[] = 1;
            $types .= 'i';
        }

        if ($hasCreatedAt) {
            $fields[] = 'created_at';
            $values[] = $created_at;
            $types .= 's';
        }

        $placeholders = implode(', ', array_fill(0, count($fields), '?'));
        $fieldSql = implode(', ', $fields);

        $sql = "INSERT INTO users ({$fieldSql}) VALUES ({$placeholders})";
        $stmt = mysqli_prepare($conn, $sql);

        if ($stmt) {
            mysqli_stmt_bind_param($stmt, $types, ...$values);

            if (mysqli_stmt_execute($stmt)) {
                mysqli_stmt_close($stmt);

                $emailSent = false;
                if ($send_email === 1) {
                    $emailSent = send_staff_welcome_email($email, $full_name, $password, $roleName);
                }

                if ($send_email === 1 && $emailSent) {
                    set_flash('success', 'Staff ameongezwa successfully na email ya temporary password imetumwa.');
                } elseif ($send_email === 1) {
                    set_flash('success', 'Staff ameongezwa successfully, lakini email haikutumwa. Angalia mail server ya PHP.');
                } else {
                    set_flash('success', 'Staff ameongezwa successfully.');
                }

                redirect(url('staff/staff_list.php'));
            }

            $errors[] = 'Imeshindikana kuongeza staff.';
            mysqli_stmt_close($stmt);
        } else {
            $errors[] = 'Insert query haikuandaliwa. Angalia schema ya users table.';
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>
<style>
.staff-wrap{padding:24px}
.staff-header{display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;margin-bottom:22px}
.staff-title h1{margin:0;font-size:1.8rem;font-weight:800;color:#0f172a}
.staff-title p{margin:6px 0 0;color:#64748b}
.staff-card{background:#fff;border:1px solid #e8eef5;border-radius:24px;box-shadow:0 10px 35px rgba(15,23,42,.06);overflow:hidden}
.staff-card-header{padding:18px 22px;border-bottom:1px solid #edf2f7;background:linear-gradient(135deg,#f8fbff,#f3fff8)}
.staff-card-body{padding:22px}
.field-label{display:block;margin-bottom:8px;font-size:.92rem;font-weight:700;color:#334155}
.form-control,.form-select{min-height:48px;border-radius:14px!important;border:1px solid #dbe4ef!important;box-shadow:none!important}
.btn-primary-modern{border:none;border-radius:14px;padding:12px 20px;font-weight:800;color:#fff;background:linear-gradient(135deg,#0b3a6f,#0f766e)}
.helper-box{background:#f8fafc;border:1px dashed #cbd5e1;border-radius:16px;padding:14px 16px;color:#475569;font-size:.9rem}
@media(max-width:640px){.staff-wrap{padding:14px}.staff-card-body,.staff-card-header{padding:16px}}
</style>

<div class="portal-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="portal-main">
        <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

        <div class="portal-content staff-wrap">
            <div class="staff-header">
                <div class="staff-title">
                    <h1>Add Staff</h1>
                    <p>Ongeza mtumiaji mpya wa mfumo na mtumie temporary password kwa email.</p>
                </div>
            </div>

            <?= display_flash(); ?>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                    <strong>Tafadhali rekebisha haya:</strong>
                    <ul class="mb-0 mt-2">
                        <?php foreach ($errors as $error): ?>
                            <li><?= e($error) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <div class="staff-card">
                <div class="staff-card-header">
                    <strong>Staff Registration Form</strong>
                </div>
                <div class="staff-card-body">
                    <form method="POST">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="field-label">Full Name *</label>
                                <input type="text" name="full_name" class="form-control" required value="<?= e($old['full_name']) ?>">
                            </div>

                            <div class="col-md-6">
                                <label class="field-label">Email *</label>
                                <input type="email" name="email" class="form-control" required value="<?= e($old['email']) ?>">
                            </div>

                            <div class="col-md-6">
                                <label class="field-label">Phone</label>
                                <input type="text" name="phone" class="form-control" value="<?= e($old['phone']) ?>">
                            </div>

                            <div class="col-md-6">
                                <label class="field-label">Temporary Password</label>
                                <input type="text" name="password" class="form-control" placeholder="Ukiacha wazi system itatengeneza yenyewe">
                            </div>

                            <div class="col-md-6">
                                <label class="field-label">Role *</label>
                                <select name="role_id" class="form-select" required>
                                    <option value="">Select Role</option>
                                    <?php foreach ($roles as $role): ?>
                                        <option value="<?= (int)$role['id'] ?>" <?= $old['role_id'] === (string)$role['id'] ? 'selected' : '' ?>>
                                            <?= e((string)$role['role_name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-6">
                                <label class="field-label">Status</label>
                                <select name="status" class="form-select">
                                    <option value="active" <?= $old['status'] === 'active' ? 'selected' : '' ?>>Active</option>
                                    <option value="inactive" <?= $old['status'] === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                                </select>
                            </div>

                            <div class="col-12">
                                <div class="helper-box">
                                    <label style="display:flex;align-items:center;gap:10px;margin:0;">
                                        <input type="checkbox" name="send_email" value="1" <?= $old['send_email'] === '1' ? 'checked' : '' ?>>
                                        <span>Tuma temporary password kwenye email ya mfanyakazi baada ya ku-save</span>
                                    </label>
                                </div>
                            </div>
                        </div>

                        <div class="mt-4 d-flex gap-2 flex-wrap">
                            <button type="submit" class="btn btn-primary-modern">Save Staff</button>
                            <a href="<?= e(url('staff/staff_list.php')) ?>" class="btn btn-light">Back</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <?php require_once __DIR__ . '/../includes/footer.php'; ?>
    </div>
</div>