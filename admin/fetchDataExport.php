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
require_once __DIR__ . '/../lib/compat.php';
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
while (ob_get_level()) {
    ob_end_clean();
}
\Shuchkin\SimpleXLSXGen::fromArray($rows, 'Orders')
    ->freezePanes('A2')
    ->downloadAs($name . '.xlsx');
