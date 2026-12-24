<?php
require_once('checkLogin.php');
require('../connection.php');
require_once('_layout.php');
require_once('../lib/activity.php');
header('Content-Type: application/json; charset=utf-8');

// Article delete / restore for the Articles page. Answers JSON.
//   op=info     id          -> what a delete of this row would affect
//   op=delete   id, scope (size|article), confirm (= the article code)
//   op=bulk     ids[], confirm (= DELETE)
//   op=restore  ids[]
// Deleting only hides rows (deleted_at); restoring clears it.

function out($data)
{
    echo json_encode($data);
    exit;
}
function fail($message)
{
    out(array('ok' => false, 'message' => $message));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    fail('Use POST.');
}
if (!admin_csrf_ok($_POST['csrf'] ?? '')) {
    fail('Your session expired. Reload the page and try again.');
}

$op = (string) ($_POST['op'] ?? '');
$ids = array();
foreach ((array) ($_POST['ids'] ?? array()) as $v) {
    if ((int) $v > 0) {
        $ids[] = (int) $v;
    }
}
$ids = array_values(array_unique($ids));
$who = activity_actor_label(activity_admin());

/** Orders (customer + event) that use an article, and how many are in the running event. */
function article_orders($mysql, $article)
{
    $a = events_q($mysql, $article);
    $total = (int) mysqli_fetch_row(mysqli_query($mysql, "SELECT COUNT(*) FROM (SELECT 1 FROM csv_data_new WHERE qr = $a GROUP BY mobile_number, event_id) t"))[0];
    $running = 0;
    $event = getActiveEvent($mysql);
    if ($event) {
        $running = (int) mysqli_fetch_row(mysqli_query($mysql, "SELECT COUNT(DISTINCT mobile_number) FROM csv_data_new WHERE qr = $a AND event_id = " . (int) $event['id']))[0];
    }
    return array($total, $running, $event ? $event['name'] : null);
}

function active_rows($mysql, $article)
{
    $rows = array();
    $res = mysqli_query($mysql, 'SELECT id, article, size, scheme FROM dumpv2 WHERE article = ' . events_q($mysql, $article) . ' AND deleted_at IS NULL ORDER BY id ASC');
    while ($res && ($r = mysqli_fetch_assoc($res))) {
        $rows[] = $r;
    }
    return $rows;
}

if ($op === 'info') {
    $id = (int) ($_POST['id'] ?? 0);
    $row = events_one($mysql, "SELECT * FROM dumpv2 WHERE id = $id AND deleted_at IS NULL LIMIT 1");
    if (!$row) {
        fail('This article no longer exists. Reload the page.');
    }
    list($orders, $running, $eventName) = article_orders($mysql, $row['article']);
    $sizes = array_map(function ($r) { return $r['size']; }, active_rows($mysql, $row['article']));
    out(array('ok' => true, 'article' => $row['article'], 'size' => $row['size'], 'sizes' => $sizes,
        'orders' => $orders, 'running_orders' => $running, 'running_event' => $eventName));
}

if ($op === 'delete') {
    $id = (int) ($_POST['id'] ?? 0);
    $scope = ($_POST['scope'] ?? '') === 'article' ? 'article' : 'size';
    $row = events_one($mysql, "SELECT * FROM dumpv2 WHERE id = $id AND deleted_at IS NULL LIMIT 1");
    if (!$row) {
        fail('This article no longer exists. Reload the page.');
    }
    if (trim((string) ($_POST['confirm'] ?? '')) !== $row['article']) {
        fail('Type the article code exactly to confirm.');
    }
    $rows = $scope === 'article' ? active_rows($mysql, $row['article']) : array($row);
    $rowIds = array_map(function ($r) { return (int) $r['id']; }, $rows);
    $ok = mysqli_query($mysql, 'UPDATE dumpv2 SET deleted_at = ' . events_q($mysql, events_now()) . ', deleted_by = ' . events_q($mysql, substr($who, 0, 150))
        . ' WHERE id IN (' . implode(',', $rowIds) . ') AND deleted_at IS NULL');
    if (!$ok) {
        fail('Could not delete the article.');
    }
    $n = mysqli_affected_rows($mysql);
    list($orders, $running) = article_orders($mysql, $row['article']);
    $sizes = array_map(function ($r) { return $r['size']; }, $rows);
    activity_log($mysql, 'article.delete', 'article', $row['article'],
        $scope === 'article'
            ? 'Deleted article ' . $row['article'] . ' (all sizes: ' . implode(', ', $sizes) . ')'
            : 'Deleted size ' . $row['size'] . ' of article ' . $row['article'],
        array('scope' => $scope, 'rows' => $rows, 'orders_using_it' => $orders, 'running_event_orders' => $running));
    $_SESSION['articles_undo'] = array('ids' => $rowIds, 'at' => time(), 'token' => bin2hex(function_exists('random_bytes') ? random_bytes(8) : openssl_random_pseudo_bytes(8)),
        'message' => $scope === 'article' ? 'Deleted ' . $row['article'] . ' (all sizes).' : 'Deleted size ' . $row['size'] . ' of ' . $row['article'] . '.');
    out(array('ok' => true, 'deleted' => $n));
}

if ($op === 'bulk') {
    if (!$ids) {
        fail('Select at least one row.');
    }
    if (trim((string) ($_POST['confirm'] ?? '')) !== 'DELETE') {
        fail('Type DELETE to confirm.');
    }
    if (count($ids) > 500) {
        fail('Select at most 500 rows at a time.');
    }
    $rows = array();
    $res = mysqli_query($mysql, 'SELECT id, article, size, scheme FROM dumpv2 WHERE id IN (' . implode(',', $ids) . ') AND deleted_at IS NULL ORDER BY article, id');
    while ($res && ($r = mysqli_fetch_assoc($res))) {
        $rows[] = $r;
    }
    if (!$rows) {
        fail('Those rows are already deleted. Reload the page.');
    }
    $rowIds = array_map(function ($r) { return (int) $r['id']; }, $rows);
    $ok = mysqli_query($mysql, 'UPDATE dumpv2 SET deleted_at = ' . events_q($mysql, events_now()) . ', deleted_by = ' . events_q($mysql, substr($who, 0, 150))
        . ' WHERE id IN (' . implode(',', $rowIds) . ') AND deleted_at IS NULL');
    if (!$ok) {
        fail('Could not delete the rows.');
    }
    $n = mysqli_affected_rows($mysql);
    $articles = array_values(array_unique(array_map(function ($r) { return $r['article']; }, $rows)));
    activity_log($mysql, 'article.delete', 'article', count($articles) === 1 ? $articles[0] : count($articles) . ' articles',
        'Deleted ' . $n . ' row' . ($n === 1 ? '' : 's') . ' (' . implode(', ', array_slice($articles, 0, 5)) . (count($articles) > 5 ? ', ...' : '') . ')',
        array('scope' => 'bulk', 'rows' => $rows));
    $_SESSION['articles_undo'] = array('ids' => $rowIds, 'at' => time(), 'token' => bin2hex(function_exists('random_bytes') ? random_bytes(8) : openssl_random_pseudo_bytes(8)),
        'message' => 'Deleted ' . $n . ' row' . ($n === 1 ? '' : 's') . '.');
    out(array('ok' => true, 'deleted' => $n));
}

if ($op === 'restore') {
    if (!$ids) {
        fail('Select at least one row.');
    }
    $rows = array();
    $res = mysqli_query($mysql, 'SELECT id, article, size, scheme, deleted_at, deleted_by FROM dumpv2 WHERE id IN (' . implode(',', $ids) . ') AND deleted_at IS NOT NULL ORDER BY article, id');
    while ($res && ($r = mysqli_fetch_assoc($res))) {
        $rows[] = $r;
    }
    if (!$rows) {
        fail('Those rows are not deleted. Reload the page.');
    }
    $restored = array();
    $skipped = array();
    foreach ($rows as $r) {
        // Don't bring back a size that was added again since.
        $dup = events_one($mysql, 'SELECT id FROM dumpv2 WHERE article = ' . events_q($mysql, $r['article']) . ' AND size = ' . events_q($mysql, $r['size']) . ' AND deleted_at IS NULL LIMIT 1');
        if ($dup) {
            $skipped[] = $r;
            continue;
        }
        if (mysqli_query($mysql, 'UPDATE dumpv2 SET deleted_at = NULL, deleted_by = NULL WHERE id = ' . (int) $r['id'])) {
            $restored[] = $r;
        }
    }
    if ($restored) {
        $articles = array_values(array_unique(array_map(function ($r) { return $r['article']; }, $restored)));
        $n = count($restored);
        activity_log($mysql, 'article.restore', 'article', count($articles) === 1 ? $articles[0] : count($articles) . ' articles',
            'Restored ' . $n . ' row' . ($n === 1 ? '' : 's') . ' (' . implode(', ', array_slice($articles, 0, 5)) . (count($articles) > 5 ? ', ...' : '') . ')',
            array('rows' => $restored, 'skipped_already_active' => $skipped));
    }
    if (!$restored) {
        fail(count($skipped) === 1
            ? 'Not restored: ' . $skipped[0]['article'] . ' in size ' . $skipped[0]['size'] . ' is already in the active list.'
            : 'Not restored: these articles and sizes are already in the active list.');
    }
    $_SESSION['articles_notice'] = 'Restored ' . count($restored) . ' row' . (count($restored) === 1 ? '' : 's') . '.'
        . ($skipped ? ' ' . count($skipped) . ' skipped because the same article and size is already active.' : '');
    out(array('ok' => true, 'restored' => count($restored), 'skipped' => count($skipped)));
}

if ($op === 'undo') {
    // Puts back exactly the rows of the last delete, within the undo window.
    $u = $_SESSION['articles_undo'] ?? null;
    if (!$u || !hash_equals((string) $u['token'], (string) ($_POST['token'] ?? ''))) {
        fail('There is nothing to undo.');
    }
    if (time() - (int) $u['at'] > ACTIVITY_UNDO_SECONDS + ACTIVITY_UNDO_GRACE) {
        unset($_SESSION['articles_undo']);
        fail('Too late to undo. You can still restore the rows from Deleted.');
    }
    unset($_SESSION['articles_undo']);
    $rows = array();
    $res = mysqli_query($mysql, 'SELECT id, article, size, scheme FROM dumpv2 WHERE id IN (' . implode(',', array_map('intval', $u['ids'])) . ') AND deleted_at IS NOT NULL');
    while ($res && ($r = mysqli_fetch_assoc($res))) {
        $rows[] = $r;
    }
    if ($rows) {
        mysqli_query($mysql, 'UPDATE dumpv2 SET deleted_at = NULL, deleted_by = NULL WHERE id IN (' . implode(',', array_map(function ($r) { return (int) $r['id']; }, $rows)) . ')');
        $articles = array_values(array_unique(array_map(function ($r) { return $r['article']; }, $rows)));
        activity_log($mysql, 'article.restore', 'article', count($articles) === 1 ? $articles[0] : count($articles) . ' articles',
            'Undid delete: ' . count($rows) . ' row' . (count($rows) === 1 ? '' : 's') . ' back (' . implode(', ', array_slice($articles, 0, 5)) . (count($articles) > 5 ? ', ...' : '') . ')',
            array('undo' => true, 'rows' => $rows));
    }
    $_SESSION['articles_notice'] = 'Undone. ' . count($rows) . ' row' . (count($rows) === 1 ? ' is' : 's are') . ' back.';
    out(array('ok' => true, 'restored' => count($rows)));
}

fail('Unknown action.');
