<?php

require('../connection.php');

$article = mysqli_real_escape_string($mysql, $_REQUEST['key'] ?? null);
$limit = mysqli_real_escape_string($mysql, $_REQUEST['limit'] ?? 10);

// if(empty($article)){
//     http_response_code(403);
//     $responce = array(
//         'status' => 'false',
//         'response_code' => '403',
//         'task_status' => 'false',
//         'message' => 'Size not found'
//     );
//     echo json_encode($responce);
//     exit;
// }

// Assuming $mysql is your MySQLi connection
$keyName = mysqli_real_escape_string($mysql, $_REQUEST['key']);

$query = "SELECT DISTINCT size FROM dumpv2 WHERE article LIKE '$keyName' AND deleted_at IS NULL";

// Execute the query
$result = mysqli_query($mysql, $query);

$respArr = array();

if ($result->num_rows > 0) {
    // Fetch data from the result set
    while ($data = mysqli_fetch_assoc($result)) {
        $respArr[] = $data['size'];  // Use [] to append elements in PHP arrays
    }

    if (count($respArr) == 0) {
        $respArr[] = 'Default';
    }

    http_response_code(200);
    $responce = array(
        'status' => 'true',
        'response_code' => '200',
        'task_status' => 'true',
        'sizes' => $respArr
    );
    echo json_encode($responce);
    exit;
} else {
    http_response_code(403);
    $responce = array(
        'status' => 'false',
        'response_code' => '403',
        'task_status' => 'false',
        'message' => 'Invalid Size.'
    );
    echo json_encode($responce);
    exit;
}
