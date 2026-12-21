<?php
require_once("checkLogin.php");
require('../connection.php');
require_once('../lib/events.php');
header("Content-Type: text/html; charset=utf-8");

// connection.php hides all errors, so a failure would be a blank 500 page.
// Show the reason instead (admins only: checkLogin.php runs first).
set_exception_handler(function ($e) {
    http_response_code(500);
    echo '<div style="font-family:sans-serif;padding:20px"><h3>Events page error</h3><pre>'
        . htmlspecialchars(get_class($e) . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')')
        . '</pre><a href="events.php">Back to Events</a></div>';
});
register_shutdown_function(function () {
    $err = error_get_last();
    if ($err && in_array($err['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR), true)) {
        echo '<pre style="padding:20px">' . htmlspecialchars($err['message'] . ' (' . basename($err['file']) . ':' . $err['line'] . ')') . '</pre>';
    }
});

// Admin: list, create, edit and delete events.
// An event logs its orders to one data center (location). Events can't overlap,
// and can only be edited or deleted before they start.

if (empty($_SESSION['events_csrf'])) {
    $_SESSION['events_csrf'] = bin2hex(function_exists('random_bytes') ? random_bytes(16) : openssl_random_pseudo_bytes(16));
}
$csrf = $_SESSION['events_csrf'];

function e($v)
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

/** datetime-local value (2026-12-21T10:00) to MySQL DATETIME, or null. */
function parseLocalDateTime($v)
{
    $d = DateTime::createFromFormat('Y-m-d\TH:i', trim((string) $v));
    return $d ? $d->format('Y-m-d H:i:00') : null;
}

$errors = array();
$notice = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string) ($_POST['csrf'] ?? ''))) {
        $errors[] = 'Your session expired. Please reload the page and try again.';
    } else {
        $action = $_POST['action'] ?? '';
        $id = (int) ($_POST['id'] ?? 0);

        if ($action === 'save') {
            $name = trim((string) ($_POST['name'] ?? ''));
            $start = parseLocalDateTime($_POST['start_at'] ?? '');
            $end = parseLocalDateTime($_POST['end_at'] ?? '');
            $locationId = (int) ($_POST['location_id'] ?? 0);

            if ($name === '' || strlen($name) > 600) {
                $errors[] = 'Enter an event name (up to 150 characters).';
            }
            if (!$start || !$end) {
                $errors[] = 'Enter a valid start and end date and time.';
            } elseif ($end <= $start) {
                $errors[] = 'The end must be after the start.';
            }
            $loc = mysqli_fetch_assoc(mysqli_query($mysql, "SELECT id FROM location WHERE id = $locationId LIMIT 1"));
            if (!$loc) {
                $errors[] = 'Choose a data center.';
            }
            if ($id > 0) {
                $existing = getEventById($mysql, $id);
                if (!$existing || $existing['is_legacy']) {
                    $errors[] = 'That event no longer exists.';
                } elseif (eventStatus($existing) !== 'Upcoming') {
                    $errors[] = 'This event has already started, so it can no longer be edited.';
                }
            } elseif ($start && $start < date('Y-m-d H:i:00', strtotime('-5 minutes'))) {
                $errors[] = 'The start can\'t be in the past.';
            }
            if (!$errors && eventOverlaps($mysql, $start, $end, $id)) {
                $errors[] = 'These dates overlap another event. Events can\'t run at the same time.';
            }

            if (!$errors) {
                if ($id > 0) {
                    $ok = mysqli_query($mysql, "UPDATE events SET name = " . events_q($mysql, $name) . ", start_at = " . events_q($mysql, $start)
                        . ", end_at = " . events_q($mysql, $end) . ", location_id = $locationId WHERE id = $id AND is_legacy = 0");
                    if (!$ok) { throw new Exception(mysqli_error($mysql)); }
                    $_SESSION['events_notice'] = 'Event updated.';
                } else {
                    $ok = mysqli_query($mysql, "INSERT INTO events (name, start_at, end_at, location_id, is_legacy) VALUES ("
                        . events_q($mysql, $name) . ", " . events_q($mysql, $start) . ", " . events_q($mysql, $end) . ", $locationId, 0)");
                    if (!$ok) { throw new Exception(mysqli_error($mysql)); }
                    $_SESSION['events_notice'] = 'Event created.';
                }
                header('Location: events.php');
                exit;
            }
        } elseif ($action === 'delete') {
            $existing = getEventById($mysql, $id);
            if (!$existing || $existing['is_legacy']) {
                $errors[] = 'That event no longer exists.';
            } elseif (eventStatus($existing) !== 'Upcoming') {
                $errors[] = 'This event has already started, so it can no longer be deleted.';
            } else {
                $ok = mysqli_query($mysql, "DELETE FROM events WHERE id = $id AND is_legacy = 0");
                if (!$ok) { throw new Exception(mysqli_error($mysql)); }
                $_SESSION['events_notice'] = 'Event deleted.';
                header('Location: events.php');
                exit;
            }
        }
    }
}

if (!empty($_SESSION['events_notice'])) {
    $notice = $_SESSION['events_notice'];
    unset($_SESSION['events_notice']);
}

// Form values: a failed POST keeps what was typed; ?edit=ID loads an upcoming event.
$form = array('id' => 0, 'name' => '', 'start_at' => '', 'end_at' => '', 'location_id' => 0);
$showForm = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save') {
    $form = array(
        'id' => (int) ($_POST['id'] ?? 0),
        'name' => $_POST['name'] ?? '',
        'start_at' => $_POST['start_at'] ?? '',
        'end_at' => $_POST['end_at'] ?? '',
        'location_id' => (int) ($_POST['location_id'] ?? 0),
    );
    $showForm = true;
} elseif (isset($_GET['edit'])) {
    $ev = getEventById($mysql, (int) $_GET['edit']);
    if ($ev && !$ev['is_legacy'] && eventStatus($ev) === 'Upcoming') {
        $form = array(
            'id' => (int) $ev['id'],
            'name' => $ev['name'],
            'start_at' => date('Y-m-d\TH:i', strtotime($ev['start_at'])),
            'end_at' => date('Y-m-d\TH:i', strtotime($ev['end_at'])),
            'location_id' => (int) $ev['location_id'],
        );
        $showForm = true;
    }
} elseif (isset($_GET['new'])) {
    $showForm = true;
}

$locations = array();
$res = mysqli_query($mysql, "SELECT id, location FROM location ORDER BY location ASC");
while ($row = mysqli_fetch_assoc($res)) {
    $locations[] = $row;
}

// List: newest first, 20 per page, legacy months only when asked for.
$perPage = 20;
$page = max(1, (int) ($_GET['page'] ?? 1));
$showLegacy = !empty($_GET['legacy']);
$legacyWhere = $showLegacy ? '' : 'WHERE e.is_legacy = 0';
$total = (int) mysqli_fetch_row(mysqli_query($mysql, "SELECT COUNT(*) FROM events e $legacyWhere"))[0];
$pages = max(1, (int) ceil($total / $perPage));
$page = min($page, $pages);
$offset = ($page - 1) * $perPage;
$list = mysqli_query(
    $mysql,
    "SELECT e.*, l.location AS location_name,
            (SELECT COUNT(DISTINCT CONCAT(c.qr, '|', c.mobile_number)) FROM csv_data_new c WHERE c.event_id = e.id) AS order_count
       FROM events e
       LEFT JOIN location l ON l.id = e.location_id
       $legacyWhere
      ORDER BY e.start_at DESC, e.id DESC
      LIMIT $offset, $perPage"
);
$badge = array('Upcoming' => 'text-bg-primary', 'Running' => 'text-bg-success', 'Ended' => 'text-bg-secondary');
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Events | Paragon</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>

<body class="bg-light">
    <div class="container py-4">
        <a class="btn btn-dark" href="index.php">&lt; Back</a>
        <br><br>
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2 class="m-0">Events</h2>
            <a class="btn btn-primary" href="events.php?new=1">+ Create Event</a>
        </div>

        <?php if ($notice) { ?>
            <div class="alert alert-success"><?= e($notice) ?></div>
        <?php } ?>
        <?php foreach ($errors as $err) { ?>
            <div class="alert alert-danger"><?= e($err) ?></div>
        <?php } ?>

        <?php if ($showForm) { ?>
            <div class="card mb-4">
                <div class="card-body">
                    <h5 class="card-title"><?= $form['id'] ? 'Edit event' : 'New event' ?></h5>
                    <form method="post" action="events.php">
                        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                        <input type="hidden" name="action" value="save">
                        <input type="hidden" name="id" value="<?= (int) $form['id'] ?>">
                        <div class="mb-2">
                            <label class="form-label" for="name">Name</label>
                            <input class="form-control" id="name" name="name" maxlength="150" required value="<?= e($form['name']) ?>">
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-2">
                                <label class="form-label" for="start_at">Starts (IST)</label>
                                <input class="form-control" type="datetime-local" id="start_at" name="start_at" required value="<?= e($form['start_at']) ?>">
                            </div>
                            <div class="col-md-6 mb-2">
                                <label class="form-label" for="end_at">Ends (IST)</label>
                                <input class="form-control" type="datetime-local" id="end_at" name="end_at" required value="<?= e($form['end_at']) ?>">
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="location_id">Data center (orders are logged here)</label>
                            <select class="form-select" id="location_id" name="location_id" required>
                                <option value="">Choose a data center</option>
                                <?php foreach ($locations as $loc) { ?>
                                    <option value="<?= (int) $loc['id'] ?>" <?= (int) $loc['id'] === (int) $form['location_id'] ? 'selected' : '' ?>><?= e($loc['location']) ?></option>
                                <?php } ?>
                            </select>
                        </div>
                        <button class="btn btn-success" type="submit">Save</button>
                        <a class="btn btn-outline-secondary" href="events.php">Cancel</a>
                    </form>
                </div>
            </div>
        <?php } ?>

        <div class="form-check mb-2">
            <input class="form-check-input" type="checkbox" id="legacy" <?= $showLegacy ? 'checked' : '' ?> onchange="location.href='events.php' + (this.checked ? '?legacy=1' : '')">
            <label class="form-check-label" for="legacy">Show legacy months (orders placed before events existed)</label>
        </div>

        <div class="table-responsive">
            <table class="table table-striped table-bordered bg-white align-middle">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Data center</th>
                        <th>Starts</th>
                        <th>Ends</th>
                        <th>Status</th>
                        <th>Orders</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($total === 0) { ?>
                        <tr>
                            <td colspan="7" class="text-center text-secondary">No events yet.</td>
                        </tr>
                    <?php } ?>
                    <?php while ($ev = mysqli_fetch_assoc($list)) {
                        $status = $ev['is_legacy'] ? 'Ended' : eventStatus($ev); ?>
                        <tr>
                            <td><?= e($ev['name']) ?><?= $ev['is_legacy'] ? ' <span class="badge text-bg-light">Legacy</span>' : '' ?></td>
                            <td><?= $ev['location_name'] !== null ? e($ev['location_name']) : '<span class="text-secondary">All</span>' ?></td>
                            <td><?= e(date('d M Y, h:i A', strtotime($ev['start_at']))) ?></td>
                            <td><?= e(date('d M Y, h:i A', strtotime($ev['end_at']))) ?></td>
                            <td><span class="badge <?= $badge[$status] ?>"><?= $status ?></span></td>
                            <td><?= (int) $ev['order_count'] ?></td>
                            <td class="text-nowrap">
                                <?php if ($ev['location_id']) { ?>
                                    <a class="btn btn-sm btn-outline-dark" href="locationManager.php?id=<?= (int) $ev['location_id'] ?>">Orders</a>
                                <?php } ?>
                                <?php if (!$ev['is_legacy'] && $status === 'Upcoming') { ?>
                                    <a class="btn btn-sm btn-outline-primary" href="events.php?edit=<?= (int) $ev['id'] ?>">Edit</a>
                                    <form method="post" action="events.php" class="d-inline" onsubmit="return confirm('Delete this event?');">
                                        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int) $ev['id'] ?>">
                                        <button class="btn btn-sm btn-outline-danger" type="submit">Delete</button>
                                    </form>
                                <?php } ?>
                            </td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>

        <?php if ($pages > 1) { ?>
            <nav>
                <ul class="pagination">
                    <?php for ($p = 1; $p <= $pages; $p++) { ?>
                        <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                            <a class="page-link" href="events.php?page=<?= $p ?><?= $showLegacy ? '&legacy=1' : '' ?>"><?= $p ?></a>
                        </li>
                    <?php } ?>
                </ul>
            </nav>
        <?php } ?>
    </div>
</body>

</html>
