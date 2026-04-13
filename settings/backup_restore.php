<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
check_login();

if (!isAdmin()) {
    set_flash('danger', 'Ni admin tu anaweza kufungua ukurasa huu.');
    redirect(url('dashboard.php'));
}

$pageTitle = 'Backup & Restore';

require_once __DIR__ . '/../includes/header.php';
?>
<div class="portal-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="portal-main">
        <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

        <div class="portal-content">
            <div class="portal-page-header">
                <h2>Backup & Restore</h2>
                <p>Manage database backups za mfumo wako.</p>
            </div>

            <div class="portal-card mb-4">
                <div class="portal-card-header">
                    <h5>Manual Backup</h5>
                </div>
                <div class="portal-card-body">
                    <p class="text-muted">
                        Hapa unaweza baadaye kuweka button ya kutengeneza SQL backup ya database yote.
                    </p>
                    <button class="btn btn-primary" disabled>Create Backup</button>
                </div>
            </div>

            <div class="portal-card">
                <div class="portal-card-header">
                    <h5>Restore Backup</h5>
                </div>
                <div class="portal-card-body">
                    <p class="text-muted">
                        Hii page ni placeholder ya future restore system. Tunaweza baadaye kuongeza upload ya `.sql` file kwa admin pekee.
                    </p>
                    <button class="btn btn-danger" disabled>Restore Backup</button>
                </div>
            </div>
        </div>

        <?php require_once __DIR__ . '/../includes/footer.php'; ?>
    </div>
</div>