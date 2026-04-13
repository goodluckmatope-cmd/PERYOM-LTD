<?php
declare(strict_types=1);

if (!isset($pageTitle)) {
    $pageTitle = APP_NAME;
}
?>
<!DOCTYPE html>
<html lang="sw">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> | <?= e(APP_NAME) ?></title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">

    <style>
        :root{
            --sidebar-width: 270px;
            --topbar-height: 74px;

            --portal-primary: #0b3a6f;
            --portal-primary-dark: #082b52;
            --portal-accent: #d8a73c;

            --portal-bg: #f4f7fb;
            --portal-card: #ffffff;
            --portal-border: #dbe4ee;
            --portal-text: #1f2937;
            --portal-muted: #6b7280;

            --shadow-soft: 0 10px 30px rgba(15, 23, 42, 0.06);
        }

        *{
            box-sizing: border-box;
        }

        html, body{
            margin: 0;
            padding: 0;
            min-height: 100%;
            font-family: "Segoe UI", Tahoma, Arial, sans-serif;
            background: var(--portal-bg);
            color: var(--portal-text);
        }

        body.portal-body{
            background: var(--portal-bg);
        }

        .portal-layout{
            min-height: 100vh;
            background: var(--portal-bg);
        }

        .portal-main{
            margin-left: var(--sidebar-width);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        .portal-topbar{
            position: sticky;
            top: 0;
            z-index: 999;
            height: var(--topbar-height);
            background: rgba(255,255,255,0.96);
            backdrop-filter: blur(8px);
            border-bottom: 1px solid var(--portal-border);
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 24px;
        }

        .portal-content{
            flex: 1;
            padding: 24px;
        }

        .portal-page-header{
            margin-bottom: 20px;
        }

        .portal-page-header h2{
            margin: 0 0 6px;
            font-size: 26px;
            font-weight: 700;
            color: var(--portal-primary);
        }

        .portal-page-header p{
            margin: 0;
            color: var(--portal-muted);
            font-size: 14px;
        }

        .portal-card{
            background: var(--portal-card);
            border: 1px solid var(--portal-border);
            border-radius: 18px;
            box-shadow: var(--shadow-soft);
        }

        .portal-card-header{
            padding: 18px 20px;
            border-bottom: 1px solid #edf2f7;
        }

        .portal-card-header h5{
            margin: 0;
            font-size: 18px;
            font-weight: 700;
            color: var(--portal-primary);
        }

        .portal-card-body{
            padding: 20px;
        }

        .portal-stat-card{
            padding: 20px;
            height: 100%;
        }

        .portal-stat-icon{
            width: 52px;
            height: 52px;
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #edf4fb;
            color: var(--portal-primary);
            font-size: 20px;
            margin-bottom: 14px;
        }

        .portal-stat-label{
            font-size: 13px;
            color: var(--portal-muted);
            margin-bottom: 6px;
        }

        .portal-stat-value{
            font-size: 28px;
            font-weight: 700;
            color: var(--portal-primary);
            line-height: 1.1;
        }

        .portal-table-wrap{
            padding: 18px 20px;
        }

        .portal-table-wrap .table{
            margin-bottom: 0;
        }

        .portal-table-wrap .table th{
            font-size: 13px;
            color: var(--portal-primary);
            font-weight: 700;
            border-bottom-width: 1px;
        }

        .portal-table-wrap .table td{
            font-size: 13px;
            color: #374151;
            vertical-align: middle;
        }

        .portal-footer{
            padding: 18px 24px 24px;
            color: var(--portal-muted);
            font-size: 12px;
        }

        .badge-soft-primary{
            background: rgba(11,58,111,0.10);
            color: var(--portal-primary);
            border: 1px solid rgba(11,58,111,0.12);
        }

        .badge-soft-warning{
            background: rgba(216,167,60,0.12);
            color: #8a6512;
            border: 1px solid rgba(216,167,60,0.16);
        }

        .badge-soft-success{
            background: rgba(16,185,129,0.12);
            color: #047857;
            border: 1px solid rgba(16,185,129,0.16);
        }

        @media (max-width: 991px){
            .portal-main{
                margin-left: 0;
            }

            .portal-topbar{
                height: auto;
                padding: 14px 16px;
                flex-direction: column;
                align-items: flex-start;
                gap: 12px;
            }

            .portal-content{
                padding: 18px;
            }

            .portal-page-header h2{
                font-size: 22px;
            }
        }
    </style>
</head>
<body class="portal-body">