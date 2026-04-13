<?php
require_once __DIR__ . '/../includes/config.php';

header("Content-Type: application/vnd.ms-excel");
header("Content-Disposition: attachment; filename=loan_report.xls");

echo "Loan No\tCustomer\tAmount\tStatus\tDate\n";

$sql = "SELECT l.loan_number, c.full_name, l.principal_amount, l.loan_status, l.application_date
        FROM loans l
        LEFT JOIN customers c ON c.id = l.customer_id
        WHERE 1=1";

if (!empty($_GET['from_date']) && !empty($_GET['to_date'])) {
    $from = $_GET['from_date'];
    $to   = $_GET['to_date'];
    $sql .= " AND DATE(l.application_date) BETWEEN '$from' AND '$to'";
}

$res = mysqli_query($conn, $sql);

while ($row = mysqli_fetch_assoc($res)) {
    echo "{$row['loan_number']}\t{$row['full_name']}\t{$row['principal_amount']}\t{$row['loan_status']}\t{$row['application_date']}\n";
}