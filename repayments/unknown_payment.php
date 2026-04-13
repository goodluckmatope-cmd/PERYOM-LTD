<?php
require_once __DIR__.'/../includes/config.php';
check_login();

if($_POST){
    $phone=$_POST['phone'];
    $amount=$_POST['amount'];

    mysqli_query($conn,"
    INSERT INTO unknown_payments(phone,amount)
    VALUES('$phone',$amount)
    ");
}

$res=mysqli_query($conn,"SELECT * FROM unknown_payments");

require_once __DIR__.'/../includes/header.php';
?>

<div class="portal-layout">
<?php require_once __DIR__.'/../includes/sidebar.php'; ?>
<div class="portal-main">
<?php require_once __DIR__.'/../includes/topbar.php'; ?>

<h2>Unknown Payments</h2>

<form method="POST">
<input name="phone" placeholder="Phone" class="form-control">
<input name="amount" placeholder="Amount" class="form-control mt-2">
<button class="btn btn-primary mt-2">Save</button>
</form>

<table class="table mt-3">
<?php while($r=mysqli_fetch_assoc($res)): ?>
<tr>
<td><?= $r['phone'] ?></td>
<td><?= $r['amount'] ?></td>
</tr>
<?php endwhile; ?>
</table>

</div></div>