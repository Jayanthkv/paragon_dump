<?php

require('../connection.php');
require_once('../lib/events.php');

// Called by the app right after a QR scan.
//   Event running: editable "true" if this customer already ordered this QR in the
//   running event (app opens the edit screen), otherwise "false" (app opens submit).
//   No event running: apps that send client=2 get mode "readonly" (latest past order
//   for this QR) or "no_history". Older apps get task_status "false", so they show
//   their existing popup and cannot place an order.

$article = isset($_REQUEST['article']) ? trim($_REQUEST['article']) : '';
$mobileNum = isset($_REQUEST['mobile']) ? trim($_REQUEST['mobile']) : '';
$client = isset($_REQUEST['client']) ? (int) $_REQUEST['client'] : 1;

if ($article === '') {
    events_json_fail(403, 'Article not found');
}

// Deleted article rows are kept (deleted_at set) so past orders still open, but a
// deleted article can't be ordered: it answers "Invalid Article." unless this
// customer already has an order for it to look at or change.
$result = mysqli_query($mysql, "SELECT scheme, deleted_at FROM dumpv2 WHERE article = " . events_q($mysql, $article) . " ORDER BY id ASC");

if (!$result || mysqli_num_rows($result) === 0) {
    events_json_fail(403, 'Invalid Article.');
}

$scheme = null;
$activeScheme = null;
while ($data = mysqli_fetch_assoc($result)) {
    $scheme = $data['scheme'];
    if ($data['deleted_at'] === null) {
        $activeScheme = $data['scheme'];
    }
}
$isDeleted = $activeScheme === null;
if (!$isDeleted) {
    $scheme = $activeScheme;
}

$event = getActiveEvent($mysql);

if ($event) {
    $editable = orderExistsInEvent($mysql, $article, $mobileNum, $event['id']);
    if ($isDeleted && !$editable) {
        events_json_fail(403, 'Invalid Article.');
    }
    http_response_code(200);
    echo json_encode(array(
        'status' => 'true',
        'response_code' => '200',
        'task_status' => 'true',
        'article' => $article,
        'scheme' => $scheme,
        'editable' => $editable ? "true" : "false",
        'mode' => $editable ? 'edit' : 'new',
        'event_id' => (string) $event['id'],
        'event_name' => $event['name'],
    ));
    exit;
}

// No event is running: no new orders.
if ($client < 2) {
    events_json_reject(403, 'No event is running right now, so orders cannot be placed.');
}

$past = latestOrderEvent($mysql, $article, $mobileNum);
if ($isDeleted && !$past) {
    events_json_fail(403, 'Invalid Article.');
}
http_response_code(200);
echo json_encode(array(
    'status' => 'true',
    'response_code' => '200',
    'task_status' => 'true',
    'article' => $article,
    'scheme' => $scheme,
    'editable' => 'false',
    'mode' => $past ? 'readonly' : 'no_history',
    'event_id' => $past ? (string) $past['id'] : null,
    'event_name' => $past ? $past['name'] : null,
    'order_date' => $past ? $past['order_date'] : null,
    'message' => $past ? 'No active event. Showing your last order.' : 'No order history for this item.',
));
exit;
