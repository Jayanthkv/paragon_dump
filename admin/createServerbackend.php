<?php
require_once('checkLogin.php');
require('../connection.php');
require_once('../lib/activity.php');
header('Content-Type: application/json; charset=utf-8');

// Adds a server (data center) and makes its access key. Answers JSON for the Overview page.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(array('ok' => false, 'message' => 'Use POST.'));
    exit;
}
$name = trim((string) ($_POST['myCountry'] ?? ''));
if ($name === '' || strlen($name) > 100) {
    echo json_encode(array('ok' => false, 'message' => 'Enter a server name (up to 100 characters).'));
    exit;
}
$safe = mysqli_real_escape_string($mysql, $name);
$exists = mysqli_fetch_assoc(mysqli_query($mysql, "SELECT id FROM location WHERE location = '$safe' LIMIT 1"));
if ($exists) {
    echo json_encode(array('ok' => false, 'message' => 'A server with this name already exists.'));
    exit;
}
$last = mysqli_fetch_assoc(mysqli_query($mysql, 'SELECT id FROM location ORDER BY id DESC LIMIT 1'));
$accesskey = 'scan_' . rand(10000, 99999) . ($last ? (int) $last['id'] : 0);
$ok = mysqli_query($mysql, "INSERT INTO location (location, accesskey) VALUES ('$safe', '$accesskey')");
if ($ok) {
    activity_log($mysql, 'server.create', 'server', $name, 'Added server ' . $name . ' (' . $accesskey . ')',
        array('after' => array('id' => (int) mysqli_insert_id($mysql), 'location' => $name, 'accesskey' => $accesskey)));
}
echo json_encode($ok
    ? array('ok' => true, 'accesskey' => $accesskey)
    : array('ok' => false, 'message' => 'Something went wrong while saving.'));
