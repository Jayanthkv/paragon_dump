<?php
    require_once('checkLogin.php');
    require('../connection.php');
    require_once('../lib/events.php');
    header("Content-Type: text/html");
    
    $id = (int) ($_REQUEST['filter_id'] ?? 0);
    $data = mysqli_fetch_assoc(mysqli_query($mysql,"SELECT * FROM location where id = '$id' limit 1"));
    
    
    $accesskey = $data['accesskey'];
    $locationName = $data['location'];
    
    // header("Content-type: application/vnd.ms-excel");
    // header("Content-Disposition: attachment; filename=".$_REQUEST['month'].'_'.$locationName.".xls");

    $filter = buildReportFilter($_REQUEST, $accesskey);
    if ($filter === null) {
        echo 'Invalid filter';
        exit;
    }
    $query_str = "SELECT * FROM csv_data_new WHERE " . $filter[0] . " ORDER BY id DESC";

    try {
        $query = events_run($mysql, $query_str, $filter[1], $filter[2])->get_result();
    } catch (\Throwable $th) {
        print_r($th);
        exit;
    }
    
    ?>
    <table class="table table-responsive table-striped table-bordered">
    <thead>
        <tr>
            <th>QR CODE</th>
            <th>DEALER / DEPOT</th>
            <th>SHOP NAME</th>
            <th>QUANTITY</th>
            <th>MOBILE NUMBER</th>
            <th>TYPE</th>
            <th>TOWN</th>
            <th>MEET TYPE</th>
            <th>SCHEME</th>
            <th>CONSUMER SIZE</th>
            <th>SERVER</th>
            <th>TIME</th>
        </tr>
    </thead>
    <tbody>
    <?php

    while($data = mysqli_fetch_assoc($query)){
?>
        <tr>
            <td><?=$data['qr']?></td>
            <td><?=$data['dealer']?></td>
            <td><?=$data['shop_name']?></td>
            <td><?=$data['quantity']?></td>
            <td><?=$data['mobile_number']?></td>
            <td><?=$data['type']?></td>
            <td><?=$data['town']?></td>
            <td><?=$data['retailType']?></td>
            <td><?=$data['consumer']?></td>
            <td><?=$data['consumer_size']?></td>
            <td><?=$data['server']?></td>
            <td><nobr><?=$data['time']?></nobr></td>
        </tr>
<?php
}
?>
    </tbody>
</table>