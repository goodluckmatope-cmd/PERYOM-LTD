<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/config.php';

$token = trim((string)($_GET['token'] ?? ''));

if ($token === '') {
    set_flash('danger', 'Token haipo au si sahihi.');
    redirect(url('forgot_password.php'));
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
?>
<!DOCTYPE html>
<html lang="sw">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password | PERYOM</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body{
            background: linear-gradient(135deg,#0f172a,#1e293b,#334155);
            min-height:100vh;
            display:flex;
            align-items:center;
            justify-content:center;
        }
        .card-box{
            width:100%;
            max-width:450px;
            border:none;
            border-radius:18px;
            box-shadow:0 20px 45px rgba(0,0,0,.25);
        }
    </style>
</head>
<body>
    <div class="card card-box p-4">
        <h3 class="mb-3 text-center">Reset Password</h3>

        <?php if (function_exists('display_flash')): ?>
            <?= display_flash(); ?>
        <?php endif; ?>

        <form method="POST" action="<?= url('update_password.php') ?>">
            <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">

            <div class="mb-3">
                <label class="form-label">Password Mpya</label>
                <input type="password" name="password" class="form-control" required minlength="6">
            </div>

            <div class="mb-3">
                <label class="form-label">Rudia Password</label>
                <input type="password" name="confirm_password" class="form-control" required minlength="6">
            </div>

            <button type="submit" class="btn btn-success w-100">Badili Password</button>
        </form>
    </div>
</body>
</html>