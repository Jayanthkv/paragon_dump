<?php
/**
 * Event helpers shared by the app APIs and the admin panel.
 *
 * An event is "running" when start_at <= now < end_at. Times are compared in
 * PHP's timezone (Asia/Calcutta, set in connection.php) so they do not depend
 * on the MySQL server's timezone.
 */

function events_now()
{
    return date('Y-m-d H:i:s');
}

/**
 * Plain mysqli queries with escaped values, so these helpers don't depend on
 * mysqlnd (mysqli_stmt::get_result), which some shared hosts don't have.
 */
function events_q($mysql, $v)
{
    return "'" . mysqli_real_escape_string($mysql, (string) $v) . "'";
}

function events_one($mysql, $sql)
{
    $res = mysqli_query($mysql, $sql);
    if (!$res) {
        return null;
    }
    $row = mysqli_fetch_assoc($res);
    return $row ?: null;
}

/** The running event joined with its data center, or null. */
function getActiveEvent($mysql)
{
    $now = events_q($mysql, events_now());
    return events_one(
        $mysql,
        "SELECT e.*, l.location AS location_name, l.accesskey AS location_key
           FROM events e
           LEFT JOIN location l ON l.id = e.location_id
          WHERE e.is_legacy = 0 AND e.start_at <= $now AND e.end_at > $now
          ORDER BY e.start_at DESC
          LIMIT 1"
    );
}

/** One event by id, joined with its data center, or null. */
function getEventById($mysql, $eventId)
{
    $eventId = (int) $eventId;
    return events_one(
        $mysql,
        "SELECT e.*, l.location AS location_name, l.accesskey AS location_key
           FROM events e
           LEFT JOIN location l ON l.id = e.location_id
          WHERE e.id = $eventId
          LIMIT 1"
    );
}

/** Upcoming, Running or Ended. */
function eventStatus($event)
{
    $now = events_now();
    if ($now < $event['start_at']) {
        return 'Upcoming';
    }
    if ($now < $event['end_at']) {
        return 'Running';
    }
    return 'Ended';
}

/** True if [start, end) overlaps another non-legacy event (optionally ignoring one id). */
function eventOverlaps($mysql, $start, $end, $ignoreId = 0)
{
    $ignoreId = (int) $ignoreId;
    $found = events_one(
        $mysql,
        "SELECT id FROM events
          WHERE is_legacy = 0 AND id <> $ignoreId
            AND start_at < " . events_q($mysql, $end) . " AND end_at > " . events_q($mysql, $start) . "
          LIMIT 1"
    );
    return !empty($found);
}

/** Does this customer already have an order for this QR in this event? */
function orderExistsInEvent($mysql, $qr, $mobile, $eventId)
{
    $eventId = (int) $eventId;
    $found = events_one(
        $mysql,
        "SELECT id FROM csv_data_new
          WHERE qr = " . events_q($mysql, $qr) . " AND mobile_number = " . events_q($mysql, $mobile) . "
            AND event_id = $eventId
          LIMIT 1"
    );
    return !empty($found);
}

/** The most recent past event in which this customer ordered this QR, or null. */
function latestOrderEvent($mysql, $qr, $mobile)
{
    return events_one(
        $mysql,
        "SELECT e.id, e.name, MAX(c.acutal_date) AS order_date
           FROM csv_data_new c
           JOIN events e ON e.id = c.event_id
          WHERE c.qr = " . events_q($mysql, $qr) . " AND c.mobile_number = " . events_q($mysql, $mobile) . "
          GROUP BY e.id, e.name, e.start_at
          ORDER BY e.start_at DESC, e.id DESC
          LIMIT 1"
    );
}

/** Send a JSON error in the API's existing response shape and stop. */
function events_json_fail($httpCode, $message, $extra = array())
{
    http_response_code($httpCode);
    echo json_encode(array_merge(array(
        'status' => 'false',
        'response_code' => (string) $httpCode,
        'task_status' => 'false',
        'message' => $message,
    ), $extra));
    exit;
}

/**
 * Rejects an app request with HTTP 200 and task_status "false". The app's HTTP
 * helper drops any non-200 response, so this is the only way its existing
 * "show the message" path can tell the user why (for example, "event has ended").
 */
function events_json_reject($code, $message)
{
    http_response_code(200);
    echo json_encode(array(
        'status' => 'false',
        'response_code' => (string) $code,
        'task_status' => 'false',
        'message' => $message,
    ));
    exit;
}

/**
 * Builds the WHERE clause for the admin report pages (view, Excel, PDF, delete)
 * from filter_time_type / filter_time_value / filter_mobile, as a prepared
 * statement fragment. Returns [sql, types, params] or null if the filter is invalid.
 * filter_time_type: date (YYYY-MM-DD), month (YYYY-MM) or event (event id).
 */
function buildReportFilter($req, $accesskey)
{
    $type = isset($req['filter_time_type']) ? $req['filter_time_type'] : '';
    $value = isset($req['filter_time_value']) ? trim($req['filter_time_value']) : '';
    $where = array();
    $types = '';
    $params = array();

    if ($type === 'date' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        $where[] = 'acutal_date = ?';
        $types .= 's';
        $params[] = $value;
    } elseif ($type === 'month' && preg_match('/^(\d{4})-(\d{2})$/', $value, $m)) {
        $where[] = 'YEAR(acutal_date) = ? AND MONTH(acutal_date) = ?';
        $types .= 'ii';
        $params[] = (int) $m[1];
        $params[] = (int) $m[2];
    } elseif ($type === 'range' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)
        && isset($req['filter_time_to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($req['filter_time_to']))
        && $value <= trim($req['filter_time_to'])) {
        $where[] = 'acutal_date BETWEEN ? AND ?';
        $types .= 'ss';
        $params[] = $value;
        $params[] = trim($req['filter_time_to']);
    } elseif ($type === 'event' && preg_match('/^\d+$/', $value)) {
        $where[] = 'event_id = ?';
        $types .= 'i';
        $params[] = (int) $value;
    } else {
        return null;
    }

    if (!empty($req['filter_mobile_check']) && !empty($req['filter_mobile'])) {
        $where[] = 'mobile_number = ?';
        $types .= 's';
        $params[] = trim($req['filter_mobile']);
    }

    $where[] = 'server_key = ?';
    $types .= 's';
    $params[] = $accesskey;

    return array(implode(' AND ', $where), $types, $params);
}

/**
 * Runs a query whose values are "?" placeholders (as built by buildReportFilter),
 * filling them with escaped values. Returns a mysqli_result.
 */
function events_run($mysql, $sql, $types, $params)
{
    $parts = explode('?', $sql);
    $out = array_shift($parts);
    foreach ($parts as $k => $part) {
        $type = isset($types[$k]) ? $types[$k] : 's';
        $val = $params[$k];
        $out .= ($type === 'i' ? (string) (int) $val : events_q($mysql, $val)) . $part;
    }
    return mysqli_query($mysql, $out);
}
