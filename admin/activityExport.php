<?php
// Anything printed before the file (a PHP notice, stray whitespace) would corrupt it, so buffer and drop it.
ob_start();
// connection.php hides errors, so a failure here would be a blank 500. Show the reason instead.
register_shutdown_function(function () {
    $err = error_get_last();
    if ($err && in_array($err['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR), true)) {
        if (!headers_sent()) {
            header('Content-Type: text/plain; charset=utf-8');
        }
        echo "Export failed: " . $err['message'] . ' (' . basename($err['file']) . ':' . $err['line'] . ")\nPHP " . PHP_VERSION;
    }
});
set_exception_handler(function ($e) {
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
    }
    echo 'Export failed: ' . get_class($e) . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ")\nPHP " . PHP_VERSION;
});
require_once __DIR__ . '/../lib/compat.php';
require_once '../vendor/autoload.php';
require_once('checkLogin.php');
require('../connection.php');
require_once('../lib/activity.php');

// The Activity log page's current filters, as an Excel workbook (up to 20,000 entries).
$labels = activity_action_labels();
$where = activity_where($mysql, $_GET);
$res = mysqli_query($mysql, "SELECT * FROM activity_log WHERE $where ORDER BY created_at DESC, id DESC LIMIT 20000");

$text = function ($v) {
    // A leading "\0" makes the writer keep the text exactly as typed (no number or tag parsing).
    return "\0" . (string) $v;
};
$rows = array(array('<b>WHEN</b>', '<b>DONE IN</b>', '<b>WHO</b>', '<b>MOBILE</b>', '<b>ACTION</b>', '<b>ABOUT</b>', '<b>WHAT</b>', '<b>DETAILS</b>', '<b>IP ADDRESS</b>'));
while ($res && ($r = mysqli_fetch_assoc($res))) {
    $details = (string) $r['details'];
    if (strlen($details) > 32000) {
        $details = substr($details, 0, 32000) . '…';
    }
    $rows[] = array(
        $text($r['created_at']), $text($r['actor_type'] === 'app' ? 'Mobile app' : ($r['actor_type'] === 'admin' ? 'Admin panel' : 'System')),
        $text($r['actor_name']), $text($r['actor_mobile']), $text($labels[$r['action']] ?? $r['action']),
        $text($r['entity_key']), $text($r['summary']), $text($details), $text($r['ip']),
    );
}
while (ob_get_level()) {
    ob_end_clean();
}
\Shuchkin\SimpleXLSXGen::fromArray($rows, 'Activity')
    ->freezePanes('A2')
    ->downloadAs('activity_log_' . date('Y-m-d') . '.xlsx');
