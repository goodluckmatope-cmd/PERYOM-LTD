<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/config.php';

if (is_logged_in()) {
    redirect(BASE_URL . 'dashboard.php');
}

$flash = get_flash();
$flashType = $flash['type'] ?? '';
$flashMessage = $flash['message'] ?? '';
?>
<!DOCTYPE html>
<html lang="sw">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | <?= e(APP_NAME) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">

    <style>
        :root{
            --primary:#0b3a6f;
            --primary-dark:#082b52;
            --accent:#d8a73c;
            --bg:#eef3f8;
            --text:#1f2937;
            --muted:#6b7280;
            --border:#d8e0ea;
            --white:#ffffff;
        }

        *{
            box-sizing:border-box;
        }

        body{
            margin:0;
            min-height:100vh;
            font-family: "Segoe UI", Tahoma, Arial, sans-serif;
            background:
                linear-gradient(180deg, #f6f9fc 0%, #edf3f8 100%);
            color:var(--text);
            display:flex;
            align-items:center;
            justify-content:center;
            padding:24px;
        }

        .portal-shell{
            width:100%;
            max-width:980px;
            background:var(--white);
            border:1px solid var(--border);
            border-radius:18px;
            overflow:hidden;
            box-shadow:0 18px 45px rgba(15, 23, 42, 0.08);
            display:grid;
            grid-template-columns: 1.1fr 0.9fr;
        }

        .portal-left{
            background:linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color:#fff;
            padding:42px 34px;
            position:relative;
        }

        .portal-badge{
            display:inline-flex;
            align-items:center;
            gap:10px;
            background:rgba(255,255,255,0.12);
            border:1px solid rgba(255,255,255,0.18);
            padding:10px 14px;
            border-radius:999px;
            font-size:13px;
            font-weight:600;
            margin-bottom:22px;
        }

        .portal-title{
            font-size:34px;
            font-weight:700;
            line-height:1.15;
            margin:0 0 12px;
        }

        .portal-subtitle{
            color:rgba(255,255,255,0.82);
            font-size:15px;
            line-height:1.7;
            margin-bottom:28px;
        }

        .portal-list{
            margin:0;
            padding:0;
            list-style:none;
        }

        .portal-list li{
            display:flex;
            align-items:flex-start;
            gap:12px;
            margin-bottom:16px;
            color:#e8eef7;
            font-size:14px;
        }

        .portal-list i{
            color:var(--accent);
            margin-top:3px;
        }

        .portal-footer{
            margin-top:28px;
            font-size:12px;
            color:rgba(255,255,255,0.7);
        }

        .portal-right{
            padding:38px 34px;
            background:#fff;
            display:flex;
            align-items:center;
            justify-content:center;
        }

        .login-panel{
            width:100%;
            max-width:360px;
        }

        .login-top{
            margin-bottom:22px;
        }

        .login-top h2{
            margin:0 0 8px;
            color:var(--primary);
            font-size:28px;
            font-weight:700;
        }

        .login-top p{
            margin:0;
            color:var(--muted);
            font-size:14px;
        }

        .info-box{
            background:#f5f8fc;
            border:1px solid #e4ebf3;
            border-left:4px solid var(--primary);
            padding:12px 14px;
            border-radius:10px;
            font-size:13px;
            color:#425466;
            margin-bottom:18px;
        }

        .form-label{
            font-size:13px;
            font-weight:700;
            color:#334155;
            margin-bottom:7px;
        }

        .input-group-text{
            background:#f8fafc;
            border-color:#d7dee8;
            color:#64748b;
        }

        .form-control{
            height:46px;
            border-color:#d7dee8;
            font-size:14px;
        }

        .form-control:focus{
            border-color:var(--primary);
            box-shadow:0 0 0 3px rgba(11,58,111,0.10);
        }

        .btn-login{
            width:100%;
            height:47px;
            border:none;
            border-radius:10px;
            background:var(--primary);
            color:#fff;
            font-weight:700;
            font-size:14px;
            transition:0.2s ease;
        }

        .btn-login:hover{
            background:var(--primary-dark);
            color:#fff;
        }

        .form-bottom{
            display:flex;
            justify-content:space-between;
            align-items:center;
            gap:10px;
            margin:8px 0 18px;
            flex-wrap:wrap;
        }

        .form-check-label{
            font-size:13px;
            color:#475569;
        }

        .mini-link{
            font-size:13px;
            font-weight:600;
            color:var(--primary);
            text-decoration:none;
        }

        .mini-link:hover{
            color:var(--primary-dark);
            text-decoration:underline;
        }

        .extra-links{
            margin-top:18px;
            padding-top:16px;
            border-top:1px solid #eef2f7;
            display:grid;
            grid-template-columns:1fr 1fr;
            gap:10px;
        }

        .extra-links a{
            display:flex;
            align-items:center;
            justify-content:center;
            gap:8px;
            text-decoration:none;
            border:1px solid #e4ebf3;
            background:#f8fafc;
            border-radius:10px;
            padding:11px 10px;
            font-size:12px;
            font-weight:700;
            color:#475569;
        }

        .extra-links a:hover{
            color:var(--primary);
            background:#f2f6fb;
        }

        .alert{
            font-size:13px;
            border-radius:10px;
        }

        @media (max-width: 900px){
            .portal-shell{
                grid-template-columns:1fr;
            }

            .portal-left{
                display:none;
            }

            .portal-right{
                padding:28px 18px;
            }
        }

        @media (max-width: 420px){
            .extra-links{
                grid-template-columns:1fr;
            }

            .login-top h2{
                font-size:24px;
            }
        }
    </style>
</head>
<body>

<div class="portal-shell">
    <div class="portal-left">
        <div class="portal-badge">
            <i class="fas fa-shield-alt"></i>
            <span>Secure Access Portal</span>
        </div>

        <h1 class="portal-title">Peryom Management Portal</h1>
        <p class="portal-subtitle">
            Ingia kwenye mfumo wa kusimamia wateja, mikopo, malipo, wafanyakazi
            na taarifa za biashara kwa usalama na urahisi.
        </p>

        <ul class="portal-list">
            <li><i class="fas fa-check-circle"></i><span>Usimamizi wa mikopo na repayments</span></li>
            <li><i class="fas fa-check-circle"></i><span>Ripoti za accountant na admin</span></li>
            <li><i class="fas fa-check-circle"></i><span>Ufuatiliaji wa staff na customers</span></li>
            <li><i class="fas fa-check-circle"></i><span>Portal salama kwa role tofauti</span></li>
        </ul>

        <div class="portal-footer">
            © 2026 <?= e(APP_NAME) ?>. All rights reserved.
        </div>
    </div>

    <div class="portal-right">
        <div class="login-panel">
            <div class="login-top">
                <h2>Sign In</h2>
                <p>Tumia email na password kuingia kwenye portal.</p>
            </div>

            <div class="info-box">
                Hakikisha unatumia taarifa sahihi za akaunti yako. Ukisahau password,
                tumia forgot au reset password.
            </div>

            <?php if ($flashMessage !== ''): ?>
                <div class="alert alert-<?= e($flashType === 'success' ? 'success' : 'danger') ?> mb-3">
                    <?= e($flashMessage) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="<?= e(BASE_URL . 'process_login.php') ?>">
                <div class="mb-3">
                    <label class="form-label" for="email">Email Address</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-envelope"></i></span>
                        <input
                            type="email"
                            name="email"
                            id="email"
                            class="form-control"
                            placeholder="Enter your email"
                            required
                            autocomplete="email"
                        >
                    </div>
                </div>

                <div class="mb-2">
                    <label class="form-label" for="password">Password</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-lock"></i></span>
                        <input
                            type="password"
                            name="password"
                            id="password"
                            class="form-control"
                            placeholder="Enter your password"
                            required
                            autocomplete="current-password"
                        >
                    </div>
                </div>

                <div class="form-bottom">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="remember" id="remember">
                        <label class="form-check-label" for="remember">Remember me</label>
                    </div>

                    <a href="<?= e(BASE_URL . 'forgot_password.php') ?>" class="mini-link">
                        Forgot Password?
                    </a>
                </div>

                <button type="submit" class="btn-login">
                    <i class="fas fa-sign-in-alt me-2"></i>Login
                </button>
            </form>

            <div class="extra-links">
                <a href="<?= e(BASE_URL . 'reset_password.php') ?>">
                    <i class="fas fa-key"></i>
                    <span>Reset Password</span>
                </a>

                <a href="<?= e(BASE_URL . 'forgot_password.php') ?>">
                    <i class="fas fa-unlock-alt"></i>
                    <span>Forgot Password</span>
                </a>
            </div>
        </div>
    </div>
</div>

</body>
</html>