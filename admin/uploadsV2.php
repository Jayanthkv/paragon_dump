<?php
require_once('checkLogin.php');
require('../connection.php');
require_once('_layout.php');
require_once('../lib/activity.php');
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
                $addedRows = [];
                $successJobs = 0;
                $failedJobs = 0;
                $skippedJobs = 0;
                $seenInFile = [];
                $line = 1;

                // Loop through the remaining CSV rows. A row whose article and size
                // already exist (active), or that repeats an earlier row of this file,
                // is skipped and listed with the reason.
                while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
                    $line++;

                    try {
                        $rawArticle = trim((string) ($data[0] ?? ''));
                        $rawSize = trim((string) ($data[1] ?? ''));
                        $rawScheme = trim((string) ($data[2] ?? ''));
                        $label = "Row $line" . ($rawArticle !== '' ? " ($rawArticle" . ($rawSize !== '' ? ", $rawSize" : '') . ")" : '');

                        if ($rawArticle === '' && $rawSize === '' && $rawScheme === '') {
                            continue; // blank line
                        }
                        if ($rawArticle === '' || $rawSize === '' || $rawScheme === '') {
                            $txt[] = "$label: skipped, a cell is empty (Article, Size and Scheme are all needed).";
                            $skippedJobs++;
                            continue;
                        }
                        $fileKey = strtolower($rawArticle) . "\n" . strtolower($rawSize);
                        if (isset($seenInFile[$fileKey])) {
                            $txt[] = "$label: skipped, same article and size as row " . $seenInFile[$fileKey] . " of this file.";
                            $skippedJobs++;
                            continue;
                        }
                        $seenInFile[$fileKey] = $line;

                        $existing = mysqli_fetch_assoc(mysqli_query($mysql, "SELECT id, scheme FROM dumpv2 WHERE TRIM(article) = " . events_q($mysql, $rawArticle)
                            . " AND TRIM(size) = " . events_q($mysql, $rawSize) . " AND deleted_at IS NULL LIMIT 1"));
                        if ($existing) {
                            $txt[] = "$label: skipped, already in the article list"
                                . (strcasecmp(trim((string) $existing['scheme']), $rawScheme) === 0 ? '.' : ' with ' . $existing['scheme'] . ' (the file says ' . $rawScheme . '). Use Edit scheme to change it.');
                            $skippedJobs++;
                            continue;
                        }

                        mysqli_query($mysql, "INSERT INTO dumpv2 (article, size, scheme) VALUES (" . events_q($mysql, $rawArticle) . ", " . events_q($mysql, $rawSize) . ", " . events_q($mysql, $rawScheme) . ")");
                        if (count($addedRows) < 300) {
                            $addedRows[] = array('id' => (int) mysqli_insert_id($mysql), 'article' => $rawArticle, 'size' => $rawSize, 'scheme' => $rawScheme);
                        }
                        $txt[] = "Success : Article : has been inserted successfully!";
                        $successJobs++;

                    } catch (Exception $th) {

                        $txt[] = "Row $line: failed, " . $th->getMessage();
                        $failedJobs++;

                    }
                }

                if ($successJobs > 0 || $skippedJobs > 0) {
                    $articles = array_values(array_unique(array_map(function ($r) { return $r['article']; }, $addedRows)));
                    activity_log($mysql, 'article.upload', 'article', count($articles) === 1 ? $articles[0] : count($articles) . ' articles',
                        'Uploaded ' . $fileName . ': ' . $successJobs . ' row' . ($successJobs === 1 ? '' : 's') . ' added' . ($skippedJobs ? ', ' . $skippedJobs . ' skipped' : '') . ($failedJobs ? ', ' . $failedJobs . ' failed' : ''),
                        array('file' => $fileName, 'added' => $successJobs, 'skipped' => $skippedJobs, 'failed' => $failedJobs,
                            'skipped_rows' => array_slice(array_values(array_filter($txt, function ($t) { return strpos($t, 'Success') !== 0; })), 0, 200), 'rows' => $addedRows, 'rows_note' => $successJobs > count($addedRows) ? 'First ' . count($addedRows) . ' rows only.' : null));
                }

                $response[] = array(
                    "suceessJobs" => $successJobs,
                    "skippedJobs" => $skippedJobs,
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
        <div class="pg-alert <?= (int) $result['suceessJobs'] ? 'pg-alert-ok' : 'pg-alert-err' ?>"><?= (int) $result['suceessJobs'] ?> row<?= (int) $result['suceessJobs'] === 1 ? '' : 's' ?> added<?= (int) $result['skippedJobs'] ? ', ' . (int) $result['skippedJobs'] . ' skipped' : '' ?><?= (int) $result['failedJobs'] ? ', ' . (int) $result['failedJobs'] . ' failed' : '' ?>.</div>
        <?php $problems = array_values(array_filter($result['Jobs'], function ($j) { return strpos($j, 'Success') !== 0; })); ?>
        <?php if ($problems) { ?>
            <div>
                <span class="pg-label">Rows not added, and why</span>
                <ul class="m-0 ps-3" style="max-height: 320px; overflow: auto"><?php foreach ($problems as $p) { ?><li><?= admin_e($p) ?></li><?php } ?></ul>
            </div>
        <?php } ?>
    <?php } ?>
    <div><a class="pg-btn pg-btn-primary" href="articleV2.php">Back to articles</a></div>
</div>
<?php admin_footer(); admin_close(); ?>
