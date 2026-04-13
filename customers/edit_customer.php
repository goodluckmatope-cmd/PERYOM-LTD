<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
check_login();

$pageTitle = 'Edit Customer';

$id = (int)($_GET['id'] ?? 0);
$customer = null;

if ($id <= 0) {
    set_flash('danger', 'Customer ID si sahihi.');
    redirect(url('customers/customer_list.php'));
}

$stmt = mysqli_prepare($conn, "SELECT * FROM customers WHERE id = ? LIMIT 1");
if ($stmt) {
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $customer = mysqli_fetch_assoc($res) ?: null;
    mysqli_stmt_close($stmt);
}

if (!$customer) {
    set_flash('danger', 'Customer hapatikani.');
    redirect(url('customers/customer_list.php'));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $first_name   = trim((string)($_POST['first_name'] ?? ''));
    $middle_name  = trim((string)($_POST['middle_name'] ?? ''));
    $last_name    = trim((string)($_POST['last_name'] ?? ''));
    $phone        = trim((string)($_POST['phone'] ?? ''));
    $alt_phone    = trim((string)($_POST['alt_phone'] ?? ''));
    $email        = trim((string)($_POST['email'] ?? ''));
    $branch       = trim((string)($_POST['branch'] ?? ''));
    $occupation   = trim((string)($_POST['occupation'] ?? ''));
    $national_id  = trim((string)($_POST['national_id'] ?? ''));
    $status       = trim((string)($_POST['status'] ?? 'active'));
    $address      = trim((string)($_POST['address'] ?? ''));

    $full_name = trim($first_name . ' ' . $middle_name . ' ' . $last_name);

    if ($first_name === '' || $last_name === '' || $phone === '') {
        set_flash('danger', 'Jaza First Name, Last Name na Phone.');
        redirect(url('customers/edit_customer.php?id=' . $id));
    }

    $sql = "UPDATE customers
            SET first_name = ?, middle_name = ?, last_name = ?, full_name = ?,
                phone = ?, alt_phone = ?, email = ?, branch = ?, occupation = ?,
                national_id = ?, status = ?, address = ?, updated_at = NOW()
            WHERE id = ?";

    $stmt = mysqli_prepare($conn, $sql);
    if ($stmt) {
        mysqli_stmt_bind_param(
            $stmt,
            'ssssssssssssi',
            $first_name,
            $middle_name,
            $last_name,
            $full_name,
            $phone,
            $alt_phone,
            $email,
            $branch,
            $occupation,
            $national_id,
            $status,
            $address,
            $id
        );

        if (mysqli_stmt_execute($stmt)) {
            set_flash('success', 'Customer updated successfully.');
            mysqli_stmt_close($stmt);
            redirect(url('customers/customer_list.php'));
        }

        mysqli_stmt_close($stmt);
    }

    set_flash('danger', 'Imeshindikana ku-update customer.');
    redirect(url('customers/edit_customer.php?id=' . $id));
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="portal-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="portal-main">
        <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

        <div class="portal-content">
            <div class="portal-page-header">
                <h2>Edit Customer</h2>
                <p>Badilisha taarifa za customer.</p>
            </div>

            <?= display_flash(); ?>

            <div class="portal-card">
                <div class="portal-card-body">
                    <form method="POST">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label">First Name</label>
                                <input type="text" name="first_name" class="form-control" value="<?= e((string)($customer['first_name'] ?? '')) ?>" required>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Middle Name</label>
                                <input type="text" name="middle_name" class="form-control" value="<?= e((string)($customer['middle_name'] ?? '')) ?>">
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Last Name</label>
                                <input type="text" name="last_name" class="form-control" value="<?= e((string)($customer['last_name'] ?? '')) ?>" required>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Phone</label>
                                <input type="text" name="phone" class="form-control" value="<?= e((string)($customer['phone'] ?? '')) ?>" required>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Alternative Phone</label>
                                <input type="text" name="alt_phone" class="form-control" value="<?= e((string)($customer['alt_phone'] ?? '')) ?>">
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Email</label>
                                <input type="email" name="email" class="form-control" value="<?= e((string)($customer['email'] ?? '')) ?>">
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Branch</label>
                                <select name="branch" class="form-select">
                                    <option value="Tunduru" <?= (($customer['branch'] ?? '') === 'Tunduru') ? 'selected' : '' ?>>Tunduru</option>
                                    <option value="Manyara" <?= (($customer['branch'] ?? '') === 'Manyara') ? 'selected' : '' ?>>Manyara</option>
                                </select>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Occupation</label>
                                <input type="text" name="occupation" class="form-control" value="<?= e((string)($customer['occupation'] ?? '')) ?>">
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">NIDA</label>
                                <input type="text" name="national_id" class="form-control" value="<?= e((string)($customer['national_id'] ?? '')) ?>">
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Status</label>
                                <select name="status" class="form-select">
                                    <option value="active" <?= (($customer['status'] ?? '') === 'active') ? 'selected' : '' ?>>Active</option>
                                    <option value="inactive" <?= (($customer['status'] ?? '') === 'inactive') ? 'selected' : '' ?>>Inactive</option>
                                    <option value="blocked" <?= (($customer['status'] ?? '') === 'blocked') ? 'selected' : '' ?>>Blocked</option>
                                    <option value="blacklisted" <?= (($customer['status'] ?? '') === 'blacklisted') ? 'selected' : '' ?>>Blacklisted</option>
                                </select>
                            </div>

                            <div class="col-md-8">
                                <label class="form-label">Address</label>
                                <input type="text" name="address" class="form-control" value="<?= e((string)($customer['address'] ?? '')) ?>">
                            </div>
                        </div>

                        <div class="mt-4 d-flex gap-2">
                            <button type="submit" class="btn btn-primary">Update Customer</button>
                            <a href="<?= e(url('customers/customer_list.php')) ?>" class="btn btn-light">Back</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <?php require_once __DIR__ . '/../includes/footer.php'; ?>
    </div>
</div>