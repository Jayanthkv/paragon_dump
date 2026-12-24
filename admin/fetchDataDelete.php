<?php
require_once('checkLogin.php');
require('../connection.php');
require_once('_layout.php');
require_once('../lib/activity.php');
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
// Undo of the bulk delete just made: put the kept rows back.
if (($_POST['op'] ?? '') === 'undo') {
    $u = $_SESSION['orders_undo'] ?? null;
    if (!$u || (int) $u['log_id'] !== (int) ($_POST['log_id'] ?? 0)) {
        fail('There is nothing to undo.');
    }
    unset($_SESSION['orders_undo']);
    if (time() - (int) $u['at'] > ACTIVITY_UNDO_SECONDS + ACTIVITY_UNDO_GRACE) {
        fail('Too late to undo. The deleted rows are kept in csv_data_new_deleted (delete ' . (int) $u['log_id'] . ').');
    }
    $back = activity_unarchive_orders($mysql, (int) $u['log_id']);
    if ($back === false) {
        fail('Could not undo: ' . mysqli_error($mysql));
    }
    activity_log($mysql, 'order.bulk_restore', 'order', $u['server'], 'Undid bulk delete: ' . $back . ' order row' . ($back === 1 ? '' : 's') . ' back on ' . $u['server'],
        array('undo_of_log_id' => (int) $u['log_id'], 'rows' => $back));
    echo json_encode(array('ok' => true, 'restored' => $back));
    exit;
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
// The matching rows are moved to csv_data_new_deleted (kept, not erased) and logged.
$count = (int) mysqli_fetch_row(events_run($mysql, "SELECT COUNT(*) FROM csv_data_new WHERE " . $filter[0], $filter[1], $filter[2]))[0];
if ($count === 0) {
    echo json_encode(array('ok' => true, 'deleted' => 0));
    exit;
}
$type = $_POST['filter_time_type'] ?? '';
$what = ($type === 'range' ? 'from ' . ($_POST['filter_time_value'] ?? '') . ' to ' . ($_POST['filter_time_to'] ?? '') : ($type . ' ' . ($_POST['filter_time_value'] ?? '')))
    . (!empty($_POST['filter_mobile_check']) && !empty($_POST['filter_mobile']) ? ', mobile ' . $_POST['filter_mobile'] : '');
$logId = activity_log($mysql, 'order.bulk_delete', 'order', $location['location'],
    'Deleted ' . $count . ' order row' . ($count === 1 ? '' : 's') . ' on ' . $location['location'] . ' (' . $what . ')',
    array('server' => $location['location'], 'filter' => array_intersect_key($_POST, array_flip(array('filter_time_type', 'filter_time_value', 'filter_time_to', 'filter_mobile_check', 'filter_mobile'))), 'rows' => $count,
        'kept_in' => 'csv_data_new_deleted'));
$moved = activity_archive_orders($mysql, $filter[0], $filter[1], $filter[2], activity_admin(), $logId);
if ($moved === false) {
    activity_log($mysql, 'order.bulk_delete_failed', 'order', $location['location'], 'Bulk delete failed; nothing was deleted', array('log_id' => $logId));
    fail('Could not delete: ' . mysqli_error($mysql));
}
$_SESSION['orders_undo'] = array('log_id' => $logId, 'at' => time(), 'server' => $location['location']);
echo json_encode(array('ok' => true, 'deleted' => $moved, 'undo' => $logId ? array('log_id' => $logId, 'seconds' => ACTIVITY_UNDO_SECONDS) : null));
