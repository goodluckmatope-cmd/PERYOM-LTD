<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
check_login();

$pageTitle = 'Add New Customer';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $first_name            = trim((string)($_POST['first_name'] ?? ''));
    $middle_name           = trim((string)($_POST['middle_name'] ?? ''));
    $last_name             = trim((string)($_POST['last_name'] ?? ''));
    $phone                 = trim((string)($_POST['phone'] ?? ''));
    $alt_phone             = trim((string)($_POST['alt_phone'] ?? ''));
    $email                 = trim((string)($_POST['email'] ?? ''));
    $gender                = trim((string)($_POST['gender'] ?? ''));
    $dob                   = trim((string)($_POST['dob'] ?? ''));
    $branch                = trim((string)($_POST['branch'] ?? ''));
    $region                = trim((string)($_POST['region'] ?? ''));
    $district              = trim((string)($_POST['district'] ?? ''));
    $ward                  = trim((string)($_POST['ward'] ?? ''));
    $village               = trim((string)($_POST['village'] ?? ''));
    $occupation            = trim((string)($_POST['occupation'] ?? ''));
    $business_name         = trim((string)($_POST['business_name'] ?? ''));
    $national_id           = trim((string)($_POST['national_id'] ?? ''));
    $address               = trim((string)($_POST['address'] ?? ''));
    $status                = trim((string)($_POST['status'] ?? 'active'));

    $guarantor_name        = trim((string)($_POST['guarantor_name'] ?? ''));
    $guarantor_phone       = trim((string)($_POST['guarantor_phone'] ?? ''));
    $guarantor_relationship= trim((string)($_POST['guarantor_relationship'] ?? ''));
    $guarantor_nida        = trim((string)($_POST['guarantor_nida'] ?? ''));
    $guarantor_address     = trim((string)($_POST['guarantor_address'] ?? ''));

    $next_of_kin_name      = trim((string)($_POST['next_of_kin_name'] ?? ''));
    $next_of_kin_phone     = trim((string)($_POST['next_of_kin_phone'] ?? ''));
    $notes                 = trim((string)($_POST['notes'] ?? ''));

    $created_at            = date('Y-m-d H:i:s');

    if ($first_name === '' || $last_name === '' || $phone === '') {
        set_flash('danger', 'Jaza First Name, Last Name na Phone Number.');
        redirect(url('customers/add_customer.php'));
    }

    $photoName = null;

    if (isset($_FILES['photo']) && is_array($_FILES['photo']) && ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $allowed = ['jpg', 'jpeg', 'png', 'webp'];
        $original = $_FILES['photo']['name'] ?? '';
        $tmpPath  = $_FILES['photo']['tmp_name'] ?? '';
        $ext      = strtolower(pathinfo($original, PATHINFO_EXTENSION));

        if (!in_array($ext, $allowed, true)) {
            set_flash('danger', 'Customer photo inatakiwa iwe JPG, JPEG, PNG au WEBP.');
            redirect(url('customers/add_customer.php'));
        }

        if (!is_dir(__DIR__ . '/../uploads/customers')) {
            @mkdir(__DIR__ . '/../uploads/customers', 0777, true);
        }

        $photoName = 'cust_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $destPath  = __DIR__ . '/../uploads/customers/' . $photoName;

        if (!move_uploaded_file($tmpPath, $destPath)) {
            set_flash('danger', 'Imeshindikana ku-upload customer photo.');
            redirect(url('customers/add_customer.php'));
        }
    }

    $full_name = trim($first_name . ' ' . $middle_name . ' ' . $last_name);

    $sql = "INSERT INTO customers (
                first_name,
                middle_name,
                last_name,
                full_name,
                phone,
                alt_phone,
                email,
                gender,
                dob,
                branch,
                region_name,
                district_name,
                ward_name,
                village_name,
                occupation,
                business_name,
                national_id,
                address,
                status,
                photo,
                guarantor_name,
                guarantor_phone,
                guarantor_relationship,
                guarantor_nida,
                guarantor_address,
                next_of_kin_name,
                next_of_kin_phone,
                notes,
                created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

    $stmt = mysqli_prepare($conn, $sql);

    if ($stmt) {
        mysqli_stmt_bind_param(
            $stmt,
            'sssssssssssssssssssssssssssss',
            $first_name,
            $middle_name,
            $last_name,
            $full_name,
            $phone,
            $alt_phone,
            $email,
            $gender,
            $dob,
            $branch,
            $region,
            $district,
            $ward,
            $village,
            $occupation,
            $business_name,
            $national_id,
            $address,
            $status,
            $photoName,
            $guarantor_name,
            $guarantor_phone,
            $guarantor_relationship,
            $guarantor_nida,
            $guarantor_address,
            $next_of_kin_name,
            $next_of_kin_phone,
            $notes,
            $created_at
        );

        if (mysqli_stmt_execute($stmt)) {
            set_flash('success', 'Customer ameongezwa successfully.');
            redirect(url('customers/customer_list.php'));
        } else {
            set_flash('danger', 'Imeshindikana kuhifadhi customer. Hakikisha columns za database zipo.');
        }

        mysqli_stmt_close($stmt);
    } else {
        set_flash('danger', 'Database query error. Angalia structure ya table customers.');
    }
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="portal-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="portal-main">
        <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

        <div class="portal-content">
            <div class="portal-page-header">
                <h2>Add New Customer</h2>
                <p>Ongeza taarifa za mteja kwa mfumo wa KYC na guarantor details.</p>
            </div>

            <?= display_flash(); ?>

            <div class="portal-card">
                <div class="portal-card-body">
                    <form method="POST" enctype="multipart/form-data">
                        <div class="row g-4">
                            <div class="col-12">
                                <h5 class="mb-3" style="color: var(--portal-primary); font-weight:700;">Customer KYC Information</h5>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">First Name</label>
                                <input type="text" name="first_name" class="form-control" required>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Middle Name</label>
                                <input type="text" name="middle_name" class="form-control">
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Last Name</label>
                                <input type="text" name="last_name" class="form-control" required>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Phone Number</label>
                                <input type="text" name="phone" class="form-control" required>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Alternative Phone</label>
                                <input type="text" name="alt_phone" class="form-control">
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Email Address</label>
                                <input type="email" name="email" class="form-control">
                            </div>

                            <div class="col-md-3">
                                <label class="form-label">Gender</label>
                                <select name="gender" class="form-select">
                                    <option value="">Select</option>
                                    <option value="Male">Male</option>
                                    <option value="Female">Female</option>
                                </select>
                            </div>

                            <div class="col-md-3">
                                <label class="form-label">Date of Birth</label>
                                <input type="date" name="dob" class="form-control">
                            </div>

                            <div class="col-md-3">
                                <label class="form-label">Branch</label>
                                <select name="branch" class="form-select">
                                    <option value="">Select Branch</option>
                                    <option value="Tunduru">Tunduru</option>
                                    <option value="Manyara">Manyara</option>
                                </select>
                            </div>

                            <div class="col-md-3">
                                <label class="form-label">Customer Photo</label>
                                <input type="file" name="photo" class="form-control" accept=".jpg,.jpeg,.png,.webp">
                            </div>

                            <div class="col-md-3">
                                <label class="form-label">Region</label>
                                <input type="text" name="region" class="form-control" list="region_list" placeholder="Search or select region">
                                <datalist id="region_list">
                                    <option value="Ruvuma">
                                    <option value="Manyara">
                                    <option value="Dar es Salaam">
                                    <option value="Morogoro">
                                    <option value="Mtwara">
                                    <option value="Lindi">
                                </datalist>
                            </div>

                            <div class="col-md-3">
                                <label class="form-label">District</label>
                                <input type="text" name="district" class="form-control" list="district_list" placeholder="Search or select district">
                                <datalist id="district_list">
                                    <option value="Tunduru">
                                    <option value="Babati">
                                    <option value="Kiteto">
                                    <option value="Hanang">
                                </datalist>
                            </div>

                            <div class="col-md-3">
                                <label class="form-label">Ward</label>
                                <input type="text" name="ward" class="form-control" list="ward_list" placeholder="Search or select ward">
                                <datalist id="ward_list">
                                    <option value="Majengo">
                                    <option value="Mlimani">
                                    <option value="Kati">
                                </datalist>
                            </div>

                            <div class="col-md-3">
                                <label class="form-label">Village / Street</label>
                                <input type="text" name="village" class="form-control" placeholder="Village or mtaa">
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Occupation</label>
                                <input type="text" name="occupation" class="form-control" placeholder="Mfano: Farmer, Trader, Teacher">
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Business / Workplace</label>
                                <input type="text" name="business_name" class="form-control" placeholder="Business name or workplace">
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">NIDA Number</label>
                                <input type="text" name="national_id" class="form-control" placeholder="National ID / NIDA">
                            </div>

                            <div class="col-md-8">
                                <label class="form-label">Physical Address</label>
                                <input type="text" name="address" class="form-control" placeholder="Full address">
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Customer Status</label>
                                <select name="status" class="form-select">
                                    <option value="active">Active</option>
                                    <option value="inactive">Inactive</option>
                                    <option value="blocked">Blocked</option>
                                </select>
                            </div>

                            <div class="col-12 mt-2">
                                <h5 class="mb-3" style="color: var(--portal-primary); font-weight:700;">Guarantor Information</h5>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Guarantor Full Name</label>
                                <input type="text" name="guarantor_name" class="form-control">
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Guarantor Phone</label>
                                <input type="text" name="guarantor_phone" class="form-control">
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Relationship</label>
                                <input type="text" name="guarantor_relationship" class="form-control" placeholder="Brother, Friend, Relative">
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Guarantor NIDA</label>
                                <input type="text" name="guarantor_nida" class="form-control">
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Guarantor Address</label>
                                <input type="text" name="guarantor_address" class="form-control">
                            </div>

                            <div class="col-12 mt-2">
                                <h5 class="mb-3" style="color: var(--portal-primary); font-weight:700;">Other Important Information</h5>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Next of Kin Name</label>
                                <input type="text" name="next_of_kin_name" class="form-control">
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Next of Kin Phone</label>
                                <input type="text" name="next_of_kin_phone" class="form-control">
                            </div>

                            <div class="col-12">
                                <label class="form-label">Notes / Remarks</label>
                                <textarea name="notes" rows="4" class="form-control" placeholder="Any extra notes about the customer"></textarea>
                            </div>
                        </div>

                        <div class="mt-4 d-flex gap-2 flex-wrap">
                            <button type="submit" class="btn btn-primary">Save Customer</button>
                            <a href="<?= e(url('customers/customer_list.php')) ?>" class="btn btn-light">Back to List</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <?php require_once __DIR__ . '/../includes/footer.php'; ?>
    </div>
</div>