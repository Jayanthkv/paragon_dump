<?php
require_once '../vendor/autoload.php';
require_once('checkLogin.php');
require('../connection.php');
require_once('../lib/events.php');
header("Content-Type: text/html");

$id = (int) ($_REQUEST['filter_id'] ?? 0);
$data = mysqli_fetch_assoc(mysqli_query($mysql, "SELECT * FROM location where id = '$id' limit 1"));


$accesskey = $data['accesskey'];
$locationName = $data['location'];

$filter = buildReportFilter($_REQUEST, $accesskey);
if ($filter === null) {
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Invalid filter';
    exit;
}
$query_str = "SELECT * FROM csv_data_new WHERE " . $filter[0] . " ORDER BY id DESC";

try {
    $query = events_run($mysql, $query_str, $filter[1], $filter[2]);
} catch (\Throwable $th) {
    header('Content-Type: text/plain; charset=utf-8');
    print_r($th);
    exit;
}

// A real Excel workbook (.xlsx). Text columns start with "\0" so mobile numbers,
// sizes and codes stay as typed instead of turning into numbers.
$rows = array(array(
    '<b>QR CODE</b>', '<b>DEALER / DEPOT</b>', '<b>SHOP NAME</b>', '<b>QUANTITY</b>', '<b>MOBILE NUMBER</b>', '<b>TYPE</b>',
    '<b>TOWN</b>', '<b>MEET TYPE</b>', '<b>SCHEME</b>', '<b>CONSUMER SIZE</b>', '<b>SERVER</b>', '<b>TIME</b>',
));
$text = function ($v) {
    return "\0" . (string) $v;
};
while ($data = mysqli_fetch_assoc($query)) {
    $rows[] = array(
        $text($data['qr']), $text($data['dealer']), $text($data['shop_name']),
        is_numeric($data['quantity']) ? (int) $data['quantity'] : $text($data['quantity']),
        $text($data['mobile_number']), $text($data['type']), $text($data['town']), $text($data['retailType']),
        $text($data['consumer']), $text($data['consumer_size']), $text($data['server']), $text($data['time']),
    );
}

$name = preg_replace('/[^A-Za-z0-9_-]+/', '_', $_REQUEST['filter_time_value'] . '_' . $locationName);
\Shuchkin\SimpleXLSXGen::fromArray($rows, 'Orders')
    ->freezePanes('A2')
    ->downloadAs($name . '.xlsx');
