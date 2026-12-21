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

$stmt = $mysql->prepare("SELECT scheme FROM dumpv2 WHERE article = ? ORDER BY id ASC");
$stmt->bind_param('s', $article);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    events_json_fail(403, 'Invalid Article.');
}

$scheme = null;
while ($data = $result->fetch_assoc()) {
    $scheme = $data['scheme'];
}
$stmt->close();

$event = getActiveEvent($mysql);

if ($event) {
    $editable = orderExistsInEvent($mysql, $article, $mobileNum, $event['id']);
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
