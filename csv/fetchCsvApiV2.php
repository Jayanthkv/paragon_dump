<?php
require('../connection.php');
require_once('../lib/events.php');

header('Content-Type: application/json; charset=utf-8');

// Set present date
$present_date = date('Y-m-d');

// Define default values for pagination
$page = 1; // Default to page 1
$limit = 10; // Default limit

// Prepare response structure
$response = [
    'status' => 400,
    'message' => 'Invalid request',
    'data' => [],
    'total_quantity' => 0,
    'total_set_quantity_solea' => 0,
    'total_pair_quantity_solea' => 0,
    'total_carton_quantity_solea' => 0,
    'total_set_quantity_vertex' => 0,
    'total_pair_quantity_vertex' => 0,
    'total_carton_quantity_vertex' => 0,
    'total_set_quantity_ptoes' => 0,
    'total_pair_quantity_ptoes' => 0,
    'total_carton_quantity_ptoes' => 0,
    'total_set_quantity_slikers' => 0,
    'total_pair_quantity_slikers' => 0,
    'total_carton_quantity_slikers' => 0,
];

// Check if required GET parameters are set
if (isset($_REQUEST['serverkey']) && isset($_REQUEST['page']) && isset($_REQUEST['limit']) && isset($_REQUEST['mobile'])) {
    $serverkey = mysqli_real_escape_string($mysql, trim($_REQUEST['serverkey']));
    $page = (int) mysqli_real_escape_string($mysql, trim($_REQUEST['page'])); // Get current page
    $limit = (int) mysqli_real_escape_string($mysql, trim($_REQUEST['limit'])); // Get limit
    $mobile = mysqli_real_escape_string($mysql, trim($_REQUEST['mobile']));

    // Calculate offset
    $page = max(1, $page);
    $limit = max(1, $limit);
    $offset = ($page - 1) * $limit;

    // While an event is running, list this customer's orders in that event (they may
    // be logged to a different data center than the app's server key). Otherwise
    // keep the old behaviour: today's orders on the app's server.
    $activeEvent = getActiveEvent($mysql);
    if ($activeEvent) {
        $scopeSql = "event_id = " . (int) $activeEvent['id'] . " AND mobile_number = '$mobile'";
    } else {
        $scopeSql = "server_key = '$serverkey' AND mobile_number = '$mobile' AND acutal_date = '$present_date'";
    }

    // First query to calculate total quantities without pagination
    $totalQuantityQuery = "SELECT 
                            SUM(quantity) AS total_quantity,
                            SUM(CASE WHEN type = 'Set' AND consumer_key = 1 THEN quantity ELSE 0 END) AS total_set_quantity_solea,
                            SUM(CASE WHEN type = 'Pair' AND consumer_key = 1 THEN quantity ELSE 0 END) AS total_pair_quantity_solea,
                            SUM(CASE WHEN type = 'Carton' AND consumer_key = 1 THEN quantity ELSE 0 END) AS total_carton_quantity_solea,
                            SUM(CASE WHEN type = 'Set' AND consumer_key = 2 THEN quantity ELSE 0 END) AS total_set_quantity_vertex,
                            SUM(CASE WHEN type = 'Pair' AND consumer_key = 2 THEN quantity ELSE 0 END) AS total_pair_quantity_vertex,
                            SUM(CASE WHEN type = 'Carton' AND consumer_key = 2 THEN quantity ELSE 0 END) AS total_carton_quantity_vertex,
                            SUM(CASE WHEN type = 'Set' AND consumer_key = 3 THEN quantity ELSE 0 END) AS total_set_quantity_ptoes,
                            SUM(CASE WHEN type = 'Pair' AND consumer_key = 3 THEN quantity ELSE 0 END) AS total_pair_quantity_ptoes,
                            SUM(CASE WHEN type = 'Carton' AND consumer_key = 3 THEN quantity ELSE 0 END) AS total_carton_quantity_ptoes,
                            SUM(CASE WHEN type = 'Set' AND consumer_key = 4 THEN quantity ELSE 0 END) AS total_set_quantity_slikers,
                            SUM(CASE WHEN type = 'Pair' AND consumer_key = 4 THEN quantity ELSE 0 END) AS total_pair_quantity_slikers,
                            SUM(CASE WHEN type = 'Carton' AND consumer_key = 4 THEN quantity ELSE 0 END) AS total_carton_quantity_slikers
                        FROM csv_data_new
                        WHERE $scopeSql";
    
    $totalQuantityResult = mysqli_query($mysql, $totalQuantityQuery);
    
    if ($totalQuantityResult) {
        $totals = mysqli_fetch_assoc($totalQuantityResult);
        $response['total_quantity'] = $totals['total_quantity'] ?? 0;
        $response['total_set_quantity_solea'] = $totals['total_set_quantity_solea'] ?? "0";
        $response['total_pair_quantity_solea'] = $totals['total_pair_quantity_solea'] ?? "0";
        $response['total_carton_quantity_solea'] = $totals['total_carton_quantity_solea'] ?? "0";
        $response['total_set_quantity_slikers'] = $totals['total_set_quantity_slikers'] ?? "0";
        $response['total_pair_quantity_slikers'] = $totals['total_pair_quantity_slikers'] ?? "0";
        $response['total_carton_quantity_slikers'] = $totals['total_carton_quantity_slikers'] ?? "0";
        $response['total_set_quantity_ptoes'] = $totals['total_set_quantity_ptoes'] ?? "0";
        $response['total_pair_quantity_ptoes'] = $totals['total_pair_quantity_ptoes'] ?? "0";
        $response['total_carton_quantity_ptoes'] = $totals['total_carton_quantity_ptoes'] ?? "0";
        $response['total_set_quantity_vertex'] = $totals['total_set_quantity_vertex'] ?? "0";
        $response['total_pair_quantity_vertex'] = $totals['total_pair_quantity_vertex'] ?? "0";
        $response['total_carton_quantity_vertex'] = $totals['total_carton_quantity_vertex'] ?? "0";
    }

    // Second query to get paginated data
    $paginatedQuery = "SELECT * FROM csv_data_new
                       WHERE $scopeSql
                       ORDER BY id DESC 
                       LIMIT $offset, $limit";
    
    $paginatedResult = mysqli_query($mysql, $paginatedQuery);

    // Check if query execution was successful
    if ($paginatedResult) {
        $datajson = [];

        while ($data = mysqli_fetch_assoc($paginatedResult)) {
            // Add data to response array
            $datajson[] = $data;
        }

        // Update response with success and data
        if($response['total_quantity'] > 0){
            http_response_code(200);
            $response['status'] = 200;
            $response['message'] = 'Data fetched successfully';
            $response['data'] = $datajson;
            $response['current_page'] = $page;
            $response['total_pages'] = ceil($response['total_quantity'] / $limit); // Total pages based on limit
        }else{
            http_response_code(200);
            $response['status'] = 200;
            $response['message'] = 'NoData';
            $response['data'] = $datajson;
            // Include pagination info
            $response['current_page'] = $page;
            $response['total_pages'] = ceil($response['total_quantity'] / $limit); // Total pages based on limit
        }
    } else {
        http_response_code(500);
        $response['status'] = 500;
        $response['message'] = 'Failed to execute query';
    }
} else {
    http_response_code(400);
    $response['status'] = 400;
    $response['message'] = 'Required parameters are missing';
}

// Output the JSON response
echo json_encode($response);
?>