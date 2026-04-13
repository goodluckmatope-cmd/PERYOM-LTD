<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
check_login();

if (!isAdmin() && !hasPermission($conn, 'manage_staff')) {
    set_flash('danger', 'Huna ruhusa kufungua ukurasa huu.');
    redirect(url('dashboard.php'));
}

$pageTitle = 'Edit Staff';

if (!function_exists('e')) {
    function e($value): string {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

$id = (int)($_GET['id'] ?? 0);

if ($id <= 0) {
    set_flash('danger', 'Staff ID si sahihi.');
    redirect(url('staff/staff_list.php'));
}

/*
|--------------------------------------------------------------------------
| LOAD USER
|--------------------------------------------------------------------------
*/
$sql = "
    SELECT u.*, r.role_name, r.role_key
    FROM users u
    LEFT JOIN roles r ON r.id = u.role_id
    WHERE u.id = ?
    LIMIT 1
";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, 'i', $id);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$user = mysqli_fetch_assoc($res);
mysqli_stmt_close($stmt);

if (!$user) {
    set_flash('danger', 'Staff hapatikani.');
    redirect(url('staff/staff_list.php'));
}

/*
|--------------------------------------------------------------------------
| LOAD ROLES
|--------------------------------------------------------------------------
*/
$roles = [];
$rq = mysqli_query($conn, "SELECT id, role_name FROM roles ORDER BY role_name ASC");
while ($r = mysqli_fetch_assoc($rq)) {
    $roles[] = $r;
}

/*
|--------------------------------------------------------------------------
| UPDATE
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $full_name = trim($_POST['full_name'] ?? '');
    $email     = trim($_POST['email'] ?? '');
    $phone     = trim($_POST['phone'] ?? '');
    $role_id   = (int)($_POST['role_id'] ?? 0);
    $status    = trim($_POST['status'] ?? 'active');
    $password  = trim($_POST['password'] ?? '');

    if ($full_name === '' || $email === '' || $role_id <= 0) {
        set_flash('danger', 'Jaza Full Name, Email na Role.');
        redirect(url('staff/edit_staff.php?id='.$id));
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        set_flash('danger', 'Email si sahihi.');
        redirect(url('staff/edit_staff.php?id='.$id));
    }

    // Check duplicate email
    $check = mysqli_prepare($conn, "SELECT id FROM users WHERE email = ? AND id != ?");
    mysqli_stmt_bind_param($check, 'si', $email, $id);
    mysqli_stmt_execute($check);
    $checkRes = mysqli_stmt_get_result($check);
    if (mysqli_fetch_assoc($checkRes)) {
        set_flash('danger', 'Email tayari ipo.');
        redirect(url('staff/edit_staff.php?id='.$id));
    }
    mysqli_stmt_close($check);

    // pata role_key
    $roleKey = '';
    $rs = mysqli_prepare($conn, "SELECT role_key FROM roles WHERE id=?");
    mysqli_stmt_bind_param($rs, 'i', $role_id);
    mysqli_stmt_execute($rs);
    $rr = mysqli_stmt_get_result($rs);
    $roleRow = mysqli_fetch_assoc($rr);
    $roleKey = $roleRow['role_key'] ?? '';
    mysqli_stmt_close($rs);

    // Password optional
    if ($password !== '') {
        $hashed = password_hash($password, PASSWORD_DEFAULT);

        $sqlUpdate = "
            UPDATE users 
            SET full_name=?, email=?, phone=?, role_id=?, role=?, status=?, password=?
            WHERE id=?
        ";

        $stmt = mysqli_prepare($conn, $sqlUpdate);
        mysqli_stmt_bind_param(
            $stmt,
            'sssisssi',
            $full_name,
            $email,
            $phone,
            $role_id,
            $roleKey,
            $status,
            $hashed,
            $id
        );

    } else {
        $sqlUpdate = "
            UPDATE users 
            SET full_name=?, email=?, phone=?, role_id=?, role=?, status=?
            WHERE id=?
        ";

        $stmt = mysqli_prepare($conn, $sqlUpdate);
        mysqli_stmt_bind_param(
            $stmt,
            'sssissi',
            $full_name,
            $email,
            $phone,
            $role_id,
            $roleKey,
            $status,
            $id
        );
    }

    if (mysqli_stmt_execute($stmt)) {
        mysqli_stmt_close($stmt);
        set_flash('success', 'Staff updated successfully.');
        redirect(url('staff/staff_list.php'));
    }

    mysqli_stmt_close($stmt);
    set_flash('danger', 'Imeshindikana kufanya update.');
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="portal-layout">
<?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
<div class="portal-main">
<?php require_once __DIR__ . '/../includes/topbar.php'; ?>

<div class="portal-content">

<div class="portal-page-header">
    <h2>Edit Staff</h2>
    <p>Hariri taarifa za mtumiaji</p>
</div>

<?= display_flash(); ?>

<div class="portal-card">
<div class="portal-card-body">

<form method="POST">

<div class="row g-3">

<div class="col-md-6">
<label class="form-label">Full Name *</label>
<input type="text" name="full_name" class="form-control" value="<?= e($user['full_name']) ?>" required>
</div>

<div class="col-md-6">
<label class="form-label">Email *</label>
<input type="email" name="email" class="form-control" value="<?= e($user['email']) ?>" required>
</div>

<div class="col-md-6">
<label class="form-label">Phone</label>
<input type="text" name="phone" class="form-control" value="<?= e($user['phone']) ?>">
</div>

<div class="col-md-6">
<label class="form-label">Role *</label>
<select name="role_id" class="form-select" required>
<option value="">Select Role</option>
<?php foreach($roles as $r): ?>
<option value="<?= $r['id'] ?>" <?= $user['role_id']==$r['id']?'selected':'' ?>>
<?= e($r['role_name']) ?>
</option>
<?php endforeach; ?>
</select>
</div>

<div class="col-md-6">
<label class="form-label">Status</label>
<select name="status" class="form-select">
<option value="active" <?= $user['status']=='active'?'selected':'' ?>>Active</option>
<option value="inactive" <?= $user['status']=='inactive'?'selected':'' ?>>Inactive</option>
</select>
</div>

<div class="col-md-6">
<label class="form-label">New Password</label>
<input type="password" name="password" class="form-control">
<small class="text-muted">Acha wazi kama hutaki kubadilisha</small>
</div>

</div>

<div class="mt-4 d-flex gap-2">
<button type="submit" class="btn btn-primary">Update Staff</button>
<a href="<?= url('staff/staff_list.php') ?>" class="btn btn-light">Back</a>
</div>

</form>

</div>
</div>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
</div>
</div>