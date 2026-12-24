<?php
require('../connection.php');
require_once('../lib/events.php');
require_once('../lib/activity.php');
// ini_set('display_errors', 1);
// ini_set('display_startup_errors', 1);
// error_reporting(E_ALL);

//check weather request method is post
if ($_SERVER['REQUEST_METHOD'] != 'POST') {
    http_response_code(403);
    $responce = array(
        'status' => 'false',
        'response_code' => '403',
        'task_status' => 'false',
        'message' => 'Forbidden, request method should be "POST" only.'
    );
    echo json_encode($responce);
    exit;
}
// Check weather access key exists or not
if (empty($_SERVER['HTTP_ACCESSTOKEN'])) {
    http_response_code(403);
    $responce = array(
        'status' => 'false',
        'response_code' => '403',
        'task_status' => 'false',
        'message' => 'Forbidden, access key not found'
    );
    echo json_encode($responce);
    exit;
}
$key = mysqli_real_escape_string($mysql, $_SERVER['HTTP_ACCESSTOKEN']);
$accesskeyquery = mysqli_query($mysql, "SELECT * FROM app_settings WHERE app_access_key = '$key'");
$accesskey = mysqli_fetch_array($accesskeyquery);
// check weather access key is valid or not
if (empty($accesskey['app_access_key'])) {
    http_response_code(403);
    $responce = array(
        'status' => 'false',
        'response_code' => '403',
        'task_status' => 'false',
        'message' => 'Invalid Access Key'
    );
    echo json_encode($responce);
    exit;
}

//check weather reqquired parameters are there or not
if (empty($_POST['name']) || empty($_POST['qr']) || empty($_POST['shop']) || empty($_POST['mobile']) || empty($_POST['type']) || empty($_POST['town']) || empty($_POST['consumer']) || empty($_POST['consumerSizes']) || empty($_POST['serverkey']) || empty($_POST['server']) || empty($_POST['dealer'])) {
    http_response_code(400);
    $responce = array(
        'status' => 'false',
        'response_code' => '400',
        'task_status' => 'false',
        'message' => 'Invalid Parameters'
    );
    echo json_encode($responce);
    exit;
}


// Setting up all the parameters 
$name = mysqli_real_escape_string($mysql, trim($_POST['name']));
$qr = mysqli_real_escape_string($mysql, trim($_POST['qr']));
$dealer = mysqli_real_escape_string($mysql, trim($_POST['dealer']));
$shop = mysqli_real_escape_string($mysql, trim($_POST['shop']));
$mobile = mysqli_real_escape_string($mysql, trim($_POST['mobile']));
$type = mysqli_real_escape_string($mysql, trim($_POST['type']));
$town = mysqli_real_escape_string($mysql, trim($_POST['town']));
$consumer = mysqli_real_escape_string($mysql, trim($_POST['consumer']));
$consumerSizes = $_POST['consumerSizes'];
$consumer_key  = 0;
if (strpos(strtolower($consumer), 'scheme 1') !== false) {
    $consumer_key = 1;
} elseif (strpos(strtolower($consumer), 'scheme 2') !== false) {
    $consumer_key = 2;
} elseif (strpos(strtolower($consumer), 'scheme 3') !== false) {
    $consumer_key = 3;
} elseif (strpos(strtolower($consumer), 'scheme 4') !== false) {
    $consumer_key = 4;
} else {
    $consumer_key = 0;
}
$retailType = mysqli_real_escape_string($mysql, trim($_POST['retailType'] ?? ''));
// Orders can only be placed while an event is running, and always go to the
// event's data center, whatever server key the app sends.
$event = getActiveEvent($mysql);
if (!$event) {
    events_json_reject(403, 'No event is running right now, so orders cannot be placed.');
}
if (empty($event['location_key'])) {
    events_json_reject(503, 'This event has no data center configured. Please contact the admin.');
}
$eventId = (int) $event['id'];
$serverkey = mysqli_real_escape_string($mysql, $event['location_key']);
$server = mysqli_real_escape_string($mysql, $event['location_name']);
// A deleted article can't be ordered (the app may still have it open from before the delete).
$articleRows = mysqli_fetch_row(mysqli_query($mysql, "SELECT COUNT(*), SUM(deleted_at IS NULL) FROM dumpv2 WHERE article = " . events_q($mysql, trim($_POST['qr']))));
if ($articleRows && (int) $articleRows[0] > 0 && (int) $articleRows[1] === 0) {
    events_json_reject(410, 'This article is no longer available, so it can\'t be ordered.');
}
if (orderExistsInEvent($mysql, trim($_POST['qr']), trim($_POST['mobile']), $eventId)) {
    events_json_reject(409, 'You have already ordered this item in this event. Scan it again to edit the order.');
}
$time = date('d-m-Y h:i A', time());
$actual_date = date('Y-m-d', time());

// Check Mobile validation validation
if (strlen($mobile) !== 10) {
    http_response_code(400);
    $responce = array(
        'status' => 'false',
        'response_code' => '400',
        'task_status' => 'false',
        'message' => 'Invalid mobile number'
    );
    echo json_encode($responce);
    exit;
}

$sizeRows = json_decode($consumerSizes, true);
if (!is_array($sizeRows) || count($sizeRows) === 0) {
    events_json_fail(400, 'Invalid Parameters');
}

// Validate every size before inserting any, so a bad row can't leave a half-saved order.
foreach ($sizeRows as $key => $value) {
    if (!preg_match('/^[0-9]+$/', $value['quantity'])) {
        http_response_code(200);
        $responce = array(
            'status' => 'false',
            'response_code' => '400',
            'task_status' => 'false',
            'message' => 'Quantity could be number only.'
        );
        echo json_encode($responce);
        exit;
    } else if ($value['quantity'] <= 0) {
        http_response_code(200);
        $responce = array(
            'status' => 'false',
            'response_code' => '400',
            'task_status' => 'false',
            'message' => 'Minimum quantity should be 1.'
        );
        echo json_encode($responce);
        exit;
    }
}

foreach ($sizeRows as $value) {
    $quantity = (int) $value['quantity'];
    $consumerSize = mysqli_real_escape_string($mysql, (string) $value['size']);
    $createuserquery = "INSERT INTO csv_data_new (qr,name,quantity,dealer,shop_name,mobile_number,type,town,consumer,consumer_size,consumer_key,retailType,server_key,server,time,acutal_date,event_id) VALUES ('$qr','$name','$quantity','$dealer','$shop','$mobile','$type','$town','$consumer','$consumerSize','$consumer_key','$retailType','$serverkey','$server','$time','$actual_date',$eventId)";
    $runcreateusersquery = mysqli_query($mysql, $createuserquery);
}


// check if user created or not.
if ($runcreateusersquery) {
    $after = activity_order_snapshot($mysql, trim($_POST['qr']), trim($_POST['mobile']), $eventId);
    activity_log($mysql, 'order.create', 'order', trim($_POST['qr']) . ' / ' . trim($_POST['mobile']),
        'New order for ' . trim($_POST['qr']) . ' (' . activity_sizes_text($after ? $after['sizes'] : array()) . ') in event ' . $event['name'],
        array('after' => $after), activity_app_user(trim($_POST['mobile']), trim($_POST['name'])));
    http_response_code(200);
    $responce = array(
        'status' => 'true',
        'response_code' => '200',
        'task_status' => 'true',
        'message' => 'Data has been inserted successfully'
    );
    echo json_encode($responce);
    exit;
} else {
    http_response_code(503);
    $responce = array(
        'status' => 'false',
        'response_code' => '503',
        'task_status' => 'false',
        'message' => 'Service unavailable'
    );
    echo json_encode($responce);
    exit;
}
