<?php
require_once('checkLogin.php');
require('../connection.php');
require_once('../lib/activity.php');
header("Content-Type: text/html");
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['id'])) {
    echo 'Invalid Parameters';
    exit;
}
$id = (int) $_POST['id'];
$data = mysqli_fetch_assoc(mysqli_query($mysql, "SELECT * FROM location where id = $id limit 1"));
if (!$data) {
    echo 'That server no longer exists.';
    exit;
}
if ($data['accesskey'] === 'scan_000000') {
    echo 'The default server can\'t be deleted.';
    exit;
}
$accesskey = mysqli_real_escape_string($mysql, $data['accesskey']);

$runquery = mysqli_query($mysql, "DELETE FROM location where id = $id");
if ($runquery) {
    activity_log($mysql, 'server.delete', 'server', $data['location'], 'Deleted server ' . $data['location'] . ' (' . $data['accesskey'] . ')',
        array('before' => $data));
    // Old-table rows for this server (as before). The server is already gone, so report success either way.
    try {
        mysqli_query($mysql, "DELETE FROM csv_data where server_key = '$accesskey'");
    } catch (\Throwable $th) {
    }
    echo 'true';
} else {
    echo 'false';
}
