<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/config.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password | PERYOM PRO</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body{
            min-height:100vh;
            margin:0;
            background:linear-gradient(135deg,#0f172a,#1e293b,#334155);
            display:flex;
            align-items:center;
            justify-content:center;
            font-family:Arial,sans-serif;
        }
        .card-box{
            width:100%;
            max-width:430px;
            border:none;
            border-radius:20px;
            box-shadow:0 20px 40px rgba(0,0,0,.25);
        }
    </style>
</head>
<body>
    <div class="card card-box p-4">
        <h3 class="text-center mb-3">Forgot Password</h3>
        <p class="text-muted text-center mb-4">Weka email yako ili upate link ya kubadili password.</p>

        <?= display_flash(); ?>

        <form action="<?= url('send_reset_link.php') ?>" method="POST">
            <div class="mb-3">
                <label class="form-label">Email Address</label>
                <input type="email" name="email" class="form-control" required placeholder="admin@peryom.com">
            </div>

            <button type="submit" class="btn btn-primary w-100">Tuma Reset Link</button>

            <div class="text-center mt-3">
                <a href="<?= url('index.php') ?>" class="text-decoration-none">Rudi Login</a>
            </div>
        </form>
    </div>
</body>
</html>