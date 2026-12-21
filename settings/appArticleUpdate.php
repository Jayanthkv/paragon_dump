<?php

require('../connection.php');
require_once('../lib/events.php');

// Loads a customer's order for one QR so the app can show it on the edit screen.
// With event_id: that event's order (used by the read-only view).
// Without: the running event's order, or the latest past order if none is running.

$article = isset($_REQUEST['key']) ? trim($_REQUEST['key']) : '';
$mobile = isset($_REQUEST['mobile']) ? trim($_REQUEST['mobile']) : '';
$eventId = isset($_REQUEST['event_id']) && ctype_digit((string) $_REQUEST['event_id']) ? (int) $_REQUEST['event_id'] : 0;

$active = getActiveEvent($mysql);
if ($eventId === 0) {
    if ($active) {
        $eventId = (int) $active['id'];
    } else {
        $past = latestOrderEvent($mysql, $article, $mobile);
        $eventId = $past ? (int) $past['id'] : 0;
    }
}
$readOnly = !($active && (int) $active['id'] === $eventId);

$stmt = $mysql->prepare(
    "SELECT * FROM csv_data_new WHERE qr = ? AND mobile_number = ? AND event_id = ? ORDER BY id ASC"
);
$stmt->bind_param('ssi', $article, $mobile, $eventId);
$stmt->execute();
$result = $stmt->get_result();

$stmt2 = $mysql->prepare("SELECT DISTINCT size FROM dumpv2 WHERE article = ?");
$stmt2->bind_param('s', $article);
$stmt2->execute();
$result2 = $stmt2->get_result();

if ($result->num_rows === 0) {
    events_json_fail(403, 'Invalid Size.');
}

$respArr = array();
$seenSizes = array();
$respArr2 = array();
$articleData = '';
$typeData = '';
$orderDate = '';

while ($data = $result->fetch_assoc()) {
    $articleData = $data['qr'];
    $typeData = $data['type'];
    $orderDate = $data['acutal_date'];
    if (!in_array($data['consumer_size'], $seenSizes, true)) {
        $seenSizes[] = $data['consumer_size'];
        $respArr[] = array('size' => $data['consumer_size'], 'quantity' => $data['quantity']);
    }
}
while ($data2 = $result2->fetch_assoc()) {
    $respArr2[] = $data2['size'];
}

if (count($respArr) == 0) {
    $respArr[] = 'Default';
}

$event = getEventById($mysql, $eventId);

http_response_code(200);
echo json_encode(array(
    'status' => 'true',
    'response_code' => '200',
    'task_status' => 'true',
    'data' => array(
        'article' => $articleData,
        'type' => $typeData,
        'sizes' => $respArr,
    ),
    'size' => $respArr2,
    'event_id' => (string) $eventId,
    'event_name' => $event ? $event['name'] : null,
    'order_date' => $orderDate,
    'read_only' => $readOnly ? 'true' : 'false',
));
exit;
