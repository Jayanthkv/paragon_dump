<?php
// Anything printed before the file (a PHP notice, stray whitespace) would corrupt it, so buffer and drop it.
ob_start();
// connection.php hides errors, so a failure here would be a blank 500. Show the reason instead.
register_shutdown_function(function () {
    $err = error_get_last();
    if ($err && in_array($err['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR), true)) {
        if (!headers_sent()) {
            header('Content-Type: text/plain; charset=utf-8');
        }
        echo "Export failed: " . $err['message'] . ' (' . basename($err['file']) . ':' . $err['line'] . ")\nPHP " . PHP_VERSION;
    }
});
set_exception_handler(function ($e) {
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
    }
    echo 'Export failed: ' . get_class($e) . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ")\nPHP " . PHP_VERSION;
});
require_once '../vendor/autoload.php';
require_once('checkLogin.php');
require('../connection.php');
require_once('../lib/events.php');

// mPDF 8 runs on PHP 7 and 8. Its temp files go to the system temp folder when allowed.
$tempDir = rtrim(sys_get_temp_dir(), '/\\') . '/mpdf';
if (!@is_dir($tempDir)) {
    @mkdir($tempDir, 0775, true);
}
if (!@is_writable($tempDir)) {
    // Some shared hosts don't allow the system temp folder; use mPDF's own tmp folder.
    $tempDir = __DIR__ . '/../vendor/mpdf/mpdf/tmp';
}
$mpdf = new \Mpdf\Mpdf(array('tempDir' => $tempDir));

$id = (int) ($_REQUEST['filter_id'] ?? 0);
$location_data = events_one($mysql, "SELECT * FROM location WHERE id = " . (int) $id . " LIMIT 1");

$accesskey = $location_data['accesskey'];
$locationName = $location_data['location'];

$filter = buildReportFilter($_REQUEST, $accesskey);
if ($filter === null) {
    echo 'Invalid filter';
    exit;
}
$query_str = "SELECT * FROM csv_data_new WHERE " . $filter[0] . " ORDER BY id DESC";

try {
    $query = events_run($mysql, $query_str, $filter[1], $filter[2]);
} catch (\Throwable $th) {
    print_r($th);
    exit;
}

$data = [
    'company_name' => 'Paragon',
    'company_address' => 'Made with <span class="heart">❤️</span> in India<br><small style="font-size: 10px; color: #666;">Generated on ' . date('d-m-Y h:i A') . '</small>'
];

$html = '
<!DOCTYPE html>
<html>
<head>
    <style>
        body { font-family: Arial, sans-serif; margin: 0; padding: 20px; color: #333; }
        .header { border-bottom: 3px solid #2c5aa0; padding-bottom: 20px; margin-bottom: 30px; }
        .logo { float: left; width: 150px; height: 80px; }
        .company-info { float: right; text-align: right; }
        .company-name { font-size: 24px; font-weight: bold; color: #2c5aa0; margin-bottom: 5px; }

        .invoice-details { width: 100%; margin-bottom: 30px; }
        .invoice-details td { padding: 8px 0; }
        .bill-to { background: #f8f9fa; padding: 15px; border-left: 4px solid #2c5aa0; margin-bottom: 30px; }
        .items-table { width: 100%; border-collapse: collapse; margin-bottom: 30px; }
        .items-table th { background: #2c5aa0; color: white; padding: 12px; text-align: left; }
        .items-table td { padding: 10px 12px; border-bottom: 1px solid #ddd; }
        .items-table tr:nth-child(even) { background: #f8f9fa; }
        .totals { float: right; width: 300px; }
        .totals table { width: 100%; }
        .totals td { padding: 8px 12px; border-bottom: 1px solid #ddd; }
        .total-row { background: #2c5aa0; color: white; font-weight: bold; }
        .footer { margin-top: 50px; text-align: center; color: #666; font-size: 12px; border-top: 1px solid #ddd; padding-top: 20px; }
        .clearfix::after { content: ""; display: table; clear: both; }
        .heart { color: red; }
    </style>
</head>
<body>
    <div class="header clearfix">
        <div class="logo"><img src="seeklogo.png" style="max-width: 150px; max-height: 80px;"></div>
        <div class="company-info">
            <div class="company-name">' . $data['company_name'] . '</div>
            <div>' . $data['company_address'] . '</div>
        </div>
    </div>
    
    
    <table class="items-table">
        <thead>
            <tr>
                <th>QR CODE</th>
                <th>DEALER / DEPOT</th>
                <th>SHOP NAME</th>
                <th>QUANTITY</th>
                <th>MOBILE NUMBER</th>
                <th>TYPE</th>
                <th>TOWN</th>
                <th>MEET TYPE</th>
                <th>SCHEME</th>
                <th>CONSUMER SIZE</th>
                <th>SERVER</th>
                <th>TIME</th>
            </tr>
        </thead>
        <tbody>';

while ($row = $query->fetch_assoc()) {
    $html .= '
            <tr>
                <td>' . $row['qr'] . '</td>
                <td>' . $row['dealer'] . '</td>
                <td>' . $row['shop_name'] . '</td>
                <td>' . $row['quantity'] . '</td>
                <td>' . $row['mobile_number'] . '</td>
                <td>' . $row['type'] . '</td>
                <td>' . $row['town'] . '</td>
                <td>' . $row['retailType'] . '</td>
                <td>' . $row['consumer'] . '</td>
                <td>' . $row['consumer_size'] . '</td>
                <td>' . $row['server'] . '</td>
                <td>' . $row['time'] . '</td>
            </tr>';
}

$html .= '
        </tbody>
    </table>
</body>
</html>
';

$mpdf->WriteHTML($html);
while (ob_get_level()) {
    ob_end_clean();
}
$mpdf->Output($_REQUEST['filter_time_value'].'_'.$locationName.'.pdf', \Mpdf\Output\Destination::INLINE); // DOWNLOAD to force a download
