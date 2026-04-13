<?php
declare(strict_types=1);

$userName = current_user_name();
$userRole = current_user_role();
$userInitial = strtoupper(substr($userName, 0, 1));

$roleLabel = match ($userRole) {
    'admin' => 'Administrator',
    'accountant' => 'Accountant',
    'loan_officer', 'loan officer' => 'Loan Officer',
    default => ucfirst(str_replace('_', ' ', $userRole)),
};
?>

<div class="portal-topbar">
    <div class="d-flex flex-column">
        <strong style="font-size:20px; color: var(--portal-primary); font-weight:700;">
            <?= e($pageTitle ?? 'Dashboard') ?>
        </strong>
        <span style="font-size:13px; color: var(--portal-muted);">
            Welcome back to <?= e(APP_NAME) ?>
        </span>
    </div>

    <div class="d-flex align-items-center gap-3 flex-wrap">
        <span class="badge rounded-pill badge-soft-primary px-3 py-2" style="font-size:12px; font-weight:700;">
            <i class="fa fa-shield-halved me-1"></i> <?= e($roleLabel) ?>
        </span>

        <div class="d-flex align-items-center gap-2 px-2 py-1 rounded-pill" style="background:#fff; border:1px solid var(--portal-border);">
            <div style="
                width:38px;
                height:38px;
                border-radius:50%;
                background: var(--portal-primary);
                color:#fff;
                display:flex;
                align-items:center;
                justify-content:center;
                font-size:14px;
                font-weight:700;
            ">
                <?= e($userInitial) ?>
            </div>

            <div style="line-height:1.1; padding-right:8px;">
                <div style="font-size:13px; font-weight:700; color:var(--portal-text);">
                    <?= e($userName) ?>
                </div>
                <div style="font-size:11px; color:var(--portal-muted);">
                    Authenticated User
                </div>
            </div>

            <a href="<?= e(BASE_URL . 'logout.php') ?>"
               class="btn btn-sm"
               style="
                    border:1px solid var(--portal-border);
                    background:#f8fafc;
                    color:var(--portal-primary);
                    border-radius:999px;
                    font-size:12px;
                    font-weight:700;
                    padding:6px 12px;
               ">
                <i class="fa fa-right-from-bracket me-1"></i> Logout
            </a>
        </div>
    </div>
</div>