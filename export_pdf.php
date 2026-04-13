<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../vendor/autoload.php';

use Dompdf\Dompdf;

$html = "<h2>Loan Report</h2><table border='1' width='100%' cellpadding='5'>
<tr>
<th>Loan No</th>
<th>Customer</th>
<th>Amount</th>
<th>Status</th>
<th>Date</th>
</tr>";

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

while ($r = mysqli_fetch_assoc($res)) {
    $html .= "<tr>
        <td>{$r['loan_number']}</td>
        <td>{$r['full_name']}</td>
        <td>{$r['principal_amount']}</td>
        <td>{$r['loan_status']}</td>
        <td>{$r['application_date']}</td>
    </tr>";
}

$html .= "</table>";

$dompdf = new Dompdf();
$dompdf->loadHtml($html);
$dompdf->render();
$dompdf->stream("loan_report.pdf");