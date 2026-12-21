<?php
require_once('checkLogin.php');
require('../connection.php');
require_once('_layout.php');
error_reporting(E_ALL);
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
header('Content-Type: text/html; charset=utf-8');




// Define the expected headers for validation
$expectedHeaders = ['Article', 'Size', 'Scheme'];
$response = [];

// Check if the file has been uploaded without errors
if (isset($_FILES['excelFile']) && $_FILES['excelFile']['error'] == 0) {

    // Get the file path
    $fileTmpPath = $_FILES['excelFile']['tmp_name'];
    $fileName = $_FILES['excelFile']['name'];

    // Check if the file is a CSV
    $fileType = pathinfo($fileName, PATHINFO_EXTENSION);

    if ($fileType == 'csv') {
        // Open the file
        if (($handle = fopen($fileTmpPath, "r")) !== FALSE) {

            // Read the first row (headers)
            $headers = fgetcsv($handle, 1000, ",");
            
            // Validate if headers match the expected format
            if (strtolower($headers[0]) == strtolower($expectedHeaders[0]) && strtolower($headers[0]) == strtolower($expectedHeaders[0]) && strtolower($headers[0]) == strtolower($expectedHeaders[0])) {

                $txt = [];
                $successJobs = 0;
                $failedJobs = 0;

                // Loop through the remaining CSV rows
                while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {

                    try {

                        if(empty(trim($data[0])) || empty(trim($data[1])) || empty(trim($data[2]))){
                            
                            $txt[] = "Error: Any of three cells is empty.";

                        }else{

                            $article = mysqli_real_escape_string($mysql, !empty(trim($data[0])) ? $data[0] : null);
                            $size = mysqli_real_escape_string($mysql, !empty(trim($data[1])) ? $data[1] : null);
                            $scheme = mysqli_real_escape_string($mysql, !empty(trim($data[2])) ? $data[2] : null);
    
                            $mysqliQuery = mysqli_query($mysql, "INSERT INTO dumpv2 ( article, size, scheme) VALUES ( '$article', '$size', '$scheme' )");
    
                            $txt[] = "Success : Article : has been inserted successfully!";
                            $successJobs++;
                        }

                    } catch (Exception $th) {

                        $txt[] = $th->getMessage();
                        $failedJobs++;

                    }
                }

                $response[] = array(
                    "suceessJobs" => $successJobs,
                    "failedJobs" => $failedJobs,
                    "Jobs" => $txt
                );

            } else {

                $response[] = array(
                    "status" => false,
                    "message" => "Error: Incorrect file format. Expected headers: ['Article', 'Size', 'Scheme']."
                );
            }

            // Close the file
            fclose($handle);
        } else {

            $response[] = array(
                "status" => false,
                "message" => "Error:unable to open or read the file."
            );
        }
    } else {

        $response[] = array(
            "status" => false,
            "message" => "Error:Invalid CSV file."
        );
    }
} else {

    $response[] = array(
        "status" => false,
        "message" => "Error: No file uploaded or an error occurred during the upload."
    );
}

$result = $response[0];
admin_header($mysql, 'articles', 'Upload result', 'Articles read from your CSV file');
?>
<div class="pg-card pg-pad d-flex flex-column gap-3" style="max-width: 720px">
    <?php if (isset($result['status']) && $result['status'] === false) { ?>
        <div class="pg-alert pg-alert-err"><?= admin_e($result['message']) ?></div>
    <?php } else { ?>
        <div class="pg-alert pg-alert-ok"><?= (int) $result['suceessJobs'] ?> row<?= (int) $result['suceessJobs'] === 1 ? '' : 's' ?> added<?= (int) $result['failedJobs'] ? ', ' . (int) $result['failedJobs'] . ' failed' : '' ?>.</div>
        <?php $problems = array_values(array_filter($result['Jobs'], function ($j) { return strpos($j, 'Success') !== 0; })); ?>
        <?php if ($problems) { ?>
            <div>
                <span class="pg-label">Rows that were skipped</span>
                <ul class="m-0 ps-3" style="max-height: 320px; overflow: auto"><?php foreach ($problems as $p) { ?><li><?= admin_e($p) ?></li><?php } ?></ul>
            </div>
        <?php } ?>
    <?php } ?>
    <div><a class="pg-btn pg-btn-primary" href="articleV2.php">Back to articles</a></div>
</div>
<?php admin_footer(); admin_close(); ?>
