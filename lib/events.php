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

/** The running event joined with its data center, or null. */
function getActiveEvent($mysql)
{
    $now = events_now();
    $stmt = $mysql->prepare(
        "SELECT e.*, l.location AS location_name, l.accesskey AS location_key
           FROM events e
           LEFT JOIN location l ON l.id = e.location_id
          WHERE e.is_legacy = 0 AND e.start_at <= ? AND e.end_at > ?
          ORDER BY e.start_at DESC
          LIMIT 1"
    );
    $stmt->bind_param('ss', $now, $now);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

/** One event by id, joined with its data center, or null. */
function getEventById($mysql, $eventId)
{
    $eventId = (int) $eventId;
    $stmt = $mysql->prepare(
        "SELECT e.*, l.location AS location_name, l.accesskey AS location_key
           FROM events e
           LEFT JOIN location l ON l.id = e.location_id
          WHERE e.id = ?
          LIMIT 1"
    );
    $stmt->bind_param('i', $eventId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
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
    $stmt = $mysql->prepare(
        "SELECT id FROM events
          WHERE is_legacy = 0 AND id <> ? AND start_at < ? AND end_at > ?
          LIMIT 1"
    );
    $stmt->bind_param('iss', $ignoreId, $end, $start);
    $stmt->execute();
    $found = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return !empty($found);
}

/** Does this customer already have an order for this QR in this event? */
function orderExistsInEvent($mysql, $qr, $mobile, $eventId)
{
    $eventId = (int) $eventId;
    $stmt = $mysql->prepare(
        "SELECT id FROM csv_data_new WHERE qr = ? AND mobile_number = ? AND event_id = ? LIMIT 1"
    );
    $stmt->bind_param('ssi', $qr, $mobile, $eventId);
    $stmt->execute();
    $found = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return !empty($found);
}

/** The most recent past event in which this customer ordered this QR, or null. */
function latestOrderEvent($mysql, $qr, $mobile)
{
    $stmt = $mysql->prepare(
        "SELECT e.id, e.name, MAX(c.acutal_date) AS order_date
           FROM csv_data_new c
           JOIN events e ON e.id = c.event_id
          WHERE c.qr = ? AND c.mobile_number = ?
          GROUP BY e.id, e.name, e.start_at
          ORDER BY e.start_at DESC, e.id DESC
          LIMIT 1"
    );
    $stmt->bind_param('ss', $qr, $mobile);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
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
    } elseif ($type === 'event' && ctype_digit($value)) {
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

/** Runs a prepared statement with a dynamic parameter list and returns the statement. */
function events_run($mysql, $sql, $types, $params)
{
    $stmt = $mysql->prepare($sql);
    if ($types !== '') {
        $refs = array($types);
        foreach ($params as $k => $v) {
            $refs[] = &$params[$k];
        }
        call_user_func_array(array($stmt, 'bind_param'), $refs);
    }
    $stmt->execute();
    return $stmt;
}
