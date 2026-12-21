<?php
require_once('checkLogin.php');
require('../connection.php');
require_once('_layout.php');
header('Content-Type: application/json; charset=utf-8');

// Deletes the orders matching a Reports filter (date range or month, never a whole event).
function fail($message)
{
    echo json_encode(array('ok' => false, 'message' => $message));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    fail('Use POST.');
}
if (!admin_csrf_ok($_POST['csrf'] ?? '')) {
    fail('Your session expired. Reload the page and try again.');
}
if (($_POST['filter_time_type'] ?? '') === 'event') {
    fail('Orders of an event can\'t be bulk deleted.');
}
$id = (int) ($_POST['filter_id'] ?? 0);
$location = events_one($mysql, "SELECT * FROM location WHERE id = $id LIMIT 1");
if (!$location) {
    fail('That server no longer exists.');
}
$filter = buildReportFilter($_POST, $location['accesskey']);
if ($filter === null) {
    fail('Check the filters and try again.');
}
$ok = events_run($mysql, "DELETE FROM csv_data_new WHERE " . $filter[0], $filter[1], $filter[2]);
if (!$ok) {
    fail('Could not delete: ' . mysqli_error($mysql));
}
echo json_encode(array('ok' => true, 'deleted' => mysqli_affected_rows($mysql)));
