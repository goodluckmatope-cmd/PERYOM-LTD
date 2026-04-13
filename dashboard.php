<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/permissions.php';

check_login();

/*
|--------------------------------------------------------------------------
| SAFE DASHBOARD ROUTER
|--------------------------------------------------------------------------
*/
if (hasPermission($conn, 'view_admin_dashboard') || isAdmin()) {
    redirect(url('dashboard/admin.php'));
}

if (hasPermission($conn, 'view_accountant_dashboard')) {
    redirect(url('dashboard/accountant.php'));
}

if (hasPermission($conn, 'view_loan_officer_dashboard')) {
    redirect(url('dashboard/loan_officer.php'));
}

/*
|--------------------------------------------------------------------------
| FALLBACK
|--------------------------------------------------------------------------
*/
set_flash('danger', 'Huna dashboard access iliyowekwa kwenye account yako.');
require_once __DIR__ . '/includes/header.php';
?>

<div class="portal-layout">
    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>
    <div class="portal-main">
        <?php require_once __DIR__ . '/includes/topbar.php'; ?>

        <div class="portal-content" style="padding:24px;">
            <div class="alert alert-danger">
                Huna ruhusa ya kufungua dashboard yoyote. Wasiliana na admin akupe permission sahihi.
            </div>
        </div>

        <?php require_once __DIR__ . '/includes/footer.php'; ?>
    </div>
</div>