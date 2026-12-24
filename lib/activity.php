<?php
/**
 * Activity log: who changed what, and when.
 *
 * activity_log() never stops the request it is called from: if the log table is
 * missing or the insert fails, the change itself still goes through.
 *
 * Deleted orders are moved, whole, to csv_data_new_deleted (see
 * activity_archive_orders), so every report keeps reading csv_data_new as before
 * and a deleted order can still be looked up or put back.
 */

require_once __DIR__ . '/events.php';

/** The admin signed in to this session, or null. */
function activity_admin()
{
    if (session_status() === PHP_SESSION_ACTIVE && (!empty($_SESSION['admin_id']) || !empty($_SESSION['loggedin']))) {
        return array('type' => 'admin', 'id' => !empty($_SESSION['admin_id']) ? (int) $_SESSION['admin_id'] : null,
            'name' => !empty($_SESSION['admin_name']) ? (string) $_SESSION['admin_name'] : 'admin', 'mobile' => null);
    }
    return null;
}

/** An app user, identified by the mobile number the app sends. */
function activity_app_user($mobile, $name = null)
{
    return array('type' => 'app', 'id' => null, 'name' => $name !== null ? (string) $name : null, 'mobile' => (string) $mobile);
}

/** "Admin name" or "mobile (name)", for deleted_by columns and messages. */
function activity_actor_label($actor)
{
    if (!$actor) {
        return 'system';
    }
    if ($actor['type'] === 'app') {
        return 'app:' . $actor['mobile'] . ($actor['name'] ? ' (' . $actor['name'] . ')' : '');
    }
    return 'admin:' . $actor['name'];
}

/**
 * Writes one log entry and returns its id (0 if it could not be written).
 *
 * $action  dotted name, e.g. article.delete, order.update, event.create
 * $entity  article | order | event | server | user | settings | login
 * $key     what it is about: article code, "qr / mobile", event id, ...
 * $summary one readable line
 * $details anything extra (before/after values); stored as JSON
 * $actor   from activity_admin() / activity_app_user(); defaults to the signed-in admin
 */
function activity_log($mysql, $action, $entity, $key, $summary, $details = null, $actor = null)
{
    try {
        $actor = $actor ?: activity_admin();
        $json = null;
        if ($details !== null) {
            $flags = (defined('JSON_UNESCAPED_UNICODE') ? JSON_UNESCAPED_UNICODE : 0) | (defined('JSON_PARTIAL_OUTPUT_ON_ERROR') ? JSON_PARTIAL_OUTPUT_ON_ERROR : 0);
            $json = json_encode($details, $flags);
            if ($json !== false && strlen($json) > 60000) {
                $json = json_encode(array('note' => 'Details too long to keep in full.', 'start' => substr($json, 0, 59000)), $flags);
            }
            if ($json === false) {
                $json = null;
            }
        }
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        $agent = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
        $sql = 'INSERT INTO activity_log (created_at, actor_type, actor_id, actor_name, actor_mobile, action, entity, entity_key, summary, details, ip, user_agent) VALUES ('
            . events_q($mysql, events_now()) . ', '
            . events_q($mysql, $actor ? $actor['type'] : 'system') . ', '
            . ($actor && $actor['id'] ? (int) $actor['id'] : 'NULL') . ', '
            . ($actor && $actor['name'] !== null ? events_q($mysql, substr($actor['name'], 0, 150)) : 'NULL') . ', '
            . ($actor && $actor['mobile'] !== null ? events_q($mysql, substr($actor['mobile'], 0, 20)) : 'NULL') . ', '
            . events_q($mysql, substr($action, 0, 50)) . ', '
            . events_q($mysql, substr($entity, 0, 30)) . ', '
            . events_q($mysql, substr((string) $key, 0, 150)) . ', '
            . events_q($mysql, substr((string) $summary, 0, 255)) . ', '
            . ($json !== null ? events_q($mysql, $json) : 'NULL') . ', '
            . events_q($mysql, substr($ip, 0, 45)) . ', '
            . events_q($mysql, $agent) . ')';
        if (mysqli_query($mysql, $sql)) {
            return (int) mysqli_insert_id($mysql);
        }
    } catch (\Throwable $e) {
        // Logging must never break the action being logged.
    }
    return 0;
}

/** Column names of a table, in order. */
function activity_columns($mysql, $table)
{
    $cols = array();
    $res = mysqli_query($mysql, 'SHOW COLUMNS FROM `' . str_replace('`', '', $table) . '`');
    while ($res && ($row = mysqli_fetch_assoc($res))) {
        $cols[] = $row['Field'];
    }
    return $cols;
}

/**
 * Moves the csv_data_new rows matching $where (with "?" placeholders, as for
 * events_run) to csv_data_new_deleted, stamped with who deleted them and the log
 * entry that records it. Returns the number of rows moved, or false on failure
 * (then nothing is deleted).
 */
function activity_archive_orders($mysql, $where, $types, $params, $actor, $logId)
{
    $cols = activity_columns($mysql, 'csv_data_new');
    if (!$cols) {
        return false;
    }
    $list = '`' . implode('`, `', $cols) . '`';
    // Fill the placeholders first, so a "?" inside a name can't be taken for one.
    $parts = explode('?', $where);
    $filled = array_shift($parts);
    foreach ($parts as $k => $part) {
        $type = isset($types[$k]) ? $types[$k] : 's';
        $filled .= ($type === 'i' ? (string) (int) $params[$k] : events_q($mysql, $params[$k])) . $part;
    }
    $where = $filled;
    try {
        mysqli_begin_transaction($mysql);
        $copied = mysqli_query(
            $mysql,
            "INSERT INTO csv_data_new_deleted ($list, deleted_at, deleted_by, delete_log_id) SELECT $list, "
                . events_q($mysql, events_now()) . ', ' . events_q($mysql, substr(activity_actor_label($actor), 0, 150)) . ', '
                . ($logId ? (int) $logId : 'NULL') . " FROM csv_data_new WHERE $where"
        );
        if (!$copied) {
            mysqli_rollback($mysql);
            return false;
        }
        $moved = mysqli_affected_rows($mysql);
        if (!mysqli_query($mysql, "DELETE FROM csv_data_new WHERE $where") || mysqli_affected_rows($mysql) !== $moved) {
            mysqli_rollback($mysql);
            return false;
        }
        mysqli_commit($mysql);
        return $moved;
    } catch (\Throwable $e) {
        try {
            mysqli_rollback($mysql);
        } catch (\Throwable $e2) {
        }
        return false;
    }
}

/**
 * Puts back the orders that one delete moved to csv_data_new_deleted (by its log
 * entry id), with their original ids. Returns the number of rows put back, or
 * false on failure (then nothing changes).
 */
function activity_unarchive_orders($mysql, $logId)
{
    $logId = (int) $logId;
    $cols = activity_columns($mysql, 'csv_data_new');
    if (!$cols || $logId <= 0) {
        return false;
    }
    $list = '`' . implode('`, `', $cols) . '`';
    try {
        mysqli_begin_transaction($mysql);
        if (!mysqli_query($mysql, "INSERT INTO csv_data_new ($list) SELECT $list FROM csv_data_new_deleted WHERE delete_log_id = $logId ORDER BY archive_id")) {
            mysqli_rollback($mysql);
            return false;
        }
        $n = mysqli_affected_rows($mysql);
        if (!mysqli_query($mysql, "DELETE FROM csv_data_new_deleted WHERE delete_log_id = $logId") || mysqli_affected_rows($mysql) !== $n) {
            mysqli_rollback($mysql);
            return false;
        }
        mysqli_commit($mysql);
        return $n;
    } catch (\Throwable $e) {
        try {
            mysqli_rollback($mysql);
        } catch (\Throwable $e2) {
        }
        return false;
    }
}

/** Seconds a delete can still be undone after it was confirmed (the banner shows 10). */
const ACTIVITY_UNDO_SECONDS = 10;
const ACTIVITY_UNDO_GRACE = 5;

/** One customer's order for a QR in an event: shared fields + size => quantity. */
function activity_order_snapshot($mysql, $qr, $mobile, $eventId)
{
    $res = mysqli_query($mysql, 'SELECT * FROM csv_data_new WHERE qr = ' . events_q($mysql, $qr) . ' AND mobile_number = ' . events_q($mysql, $mobile)
        . ' AND event_id = ' . (int) $eventId . ' ORDER BY id ASC');
    $sizes = array();
    $first = null;
    while ($res && ($row = mysqli_fetch_assoc($res))) {
        $first = $first ?: $row;
        $sizes[(string) $row['consumer_size']] = (int) $row['quantity'];
    }
    if (!$first) {
        return null;
    }
    return array(
        'name' => $first['name'], 'dealer' => $first['dealer'], 'shop' => $first['shop_name'], 'town' => $first['town'],
        'type' => $first['type'], 'retailType' => $first['retailType'] ?? null, 'scheme' => $first['consumer'],
        'server' => $first['server'], 'event_id' => (int) $eventId, 'sizes' => $sizes,
    );
}

/** "S x2, M x3" */
function activity_sizes_text($sizes)
{
    $out = array();
    foreach ((array) $sizes as $size => $qty) {
        $out[] = $size . ' x' . $qty;
    }
    return $out ? implode(', ', $out) : 'no sizes';
}

/** Readable names for actions, grouped for the Activity log filter. */
function activity_action_labels()
{
    return array(
        'article.add' => 'Article added', 'article.upload' => 'Articles uploaded', 'article.scheme' => 'Scheme changed',
        'article.delete' => 'Article deleted', 'article.restore' => 'Article restored',
        'order.create' => 'Order placed', 'order.update' => 'Order changed', 'order.delete' => 'Order deleted',
        'order.bulk_delete' => 'Orders bulk deleted', 'order.bulk_delete_failed' => 'Bulk delete failed', 'order.bulk_restore' => 'Bulk delete undone',
        'event.create' => 'Event created', 'event.update' => 'Event changed', 'event.delete' => 'Event deleted',
        'server.create' => 'Server added', 'server.delete' => 'Server deleted',
        'user.create' => 'User added', 'user.update' => 'User changed', 'user.delete' => 'User deleted', 'user.password_reset' => 'Password reset',
        'settings.app_update' => 'App update settings', 'settings.app_name' => 'App name changed', 'settings.password' => 'Admin password changed',
        'login.success' => 'Admin signed in', 'login.failed' => 'Sign-in failed',
    );
}

function activity_groups()
{
    return array('article' => 'Articles', 'order' => 'Orders', 'event' => 'Events', 'server' => 'Servers', 'user' => 'Users', 'settings' => 'App settings', 'login' => 'Sign-ins');
}

/**
 * WHERE clause for the Activity log page and its export, from the query string:
 * from, to (YYYY-MM-DD), group (entity), who (admin|app), q (text).
 */
function activity_where($mysql, $req)
{
    $w = array('1=1');
    $from = trim((string) ($req['from'] ?? ''));
    $to = trim((string) ($req['to'] ?? ''));
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
        $w[] = 'created_at >= ' . events_q($mysql, $from . ' 00:00:00');
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
        $w[] = 'created_at <= ' . events_q($mysql, $to . ' 23:59:59');
    }
    $group = (string) ($req['group'] ?? '');
    if (isset(activity_groups()[$group])) {
        $w[] = 'entity = ' . events_q($mysql, $group);
    }
    $who = (string) ($req['who'] ?? '');
    if ($who === 'admin' || $who === 'app') {
        $w[] = 'actor_type = ' . events_q($mysql, $who);
    }
    $q = trim((string) ($req['q'] ?? ''));
    if ($q !== '') {
        $like = events_q($mysql, '%' . addcslashes($q, '%_\\') . '%');
        $w[] = "(actor_name LIKE $like OR actor_mobile LIKE $like OR entity_key LIKE $like OR summary LIKE $like)";
    }
    return implode(' AND ', $w);
}
