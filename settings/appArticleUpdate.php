<?php

require('../connection.php');
require_once('../lib/events.php');

// Loads a customer's order for one QR so the app can show it on the edit screen.
// With event_id: that event's order (used by the read-only view).
// Without: the running event's order, or the latest past order if none is running.

$article = isset($_REQUEST['key']) ? trim($_REQUEST['key']) : '';
$mobile = isset($_REQUEST['mobile']) ? trim($_REQUEST['mobile']) : '';
$eventId = isset($_REQUEST['event_id']) && preg_match('/^\d+$/', (string) $_REQUEST['event_id']) ? (int) $_REQUEST['event_id'] : 0;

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

$result = mysqli_query(
    $mysql,
    "SELECT * FROM csv_data_new
      WHERE qr = " . events_q($mysql, $article) . " AND mobile_number = " . events_q($mysql, $mobile) . " AND event_id = $eventId
      ORDER BY id ASC"
);
$result2 = mysqli_query($mysql, "SELECT size, deleted_at FROM dumpv2 WHERE article = " . events_q($mysql, $article) . " ORDER BY id ASC");

if (!$result || mysqli_num_rows($result) === 0) {
    events_json_fail(403, 'Invalid Size.');
}

$respArr = array();
$seenSizes = array();
$respArr2 = array();
$articleData = '';
$typeData = '';
$orderDate = '';

while ($data = mysqli_fetch_assoc($result)) {
    $articleData = $data['qr'];
    $typeData = $data['type'];
    $orderDate = $data['acutal_date'];
    if (!in_array($data['consumer_size'], $seenSizes, true)) {
        $seenSizes[] = $data['consumer_size'];
        $respArr[] = array('size' => $data['consumer_size'], 'quantity' => $data['quantity']);
    }
}
// Sizes the customer can pick: the article's current sizes, plus any deleted size
// that is already in this order (so the order still shows correctly).
while ($result2 && ($data2 = mysqli_fetch_assoc($result2))) {
    if (in_array($data2['size'], $respArr2, true)) {
        continue;
    }
    if ($data2['deleted_at'] === null || in_array($data2['size'], $seenSizes, true)) {
        $respArr2[] = $data2['size'];
    }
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
