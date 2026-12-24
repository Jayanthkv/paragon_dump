<?php
require_once("checkLogin.php");
require('../connection.php');
require_once('../lib/events.php');
require_once('_layout.php');
require_once('../lib/activity.php');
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
                    $beforeEvent = getEventById($mysql, $id);
                    $ok = mysqli_query($mysql, "UPDATE events SET name = " . events_q($mysql, $name) . ", start_at = " . events_q($mysql, $start)
                        . ", end_at = " . events_q($mysql, $end) . ", location_id = $locationId WHERE id = $id AND is_legacy = 0");
                    if (!$ok) { throw new Exception(mysqli_error($mysql)); }
                    activity_log($mysql, 'event.update', 'event', (string) $id, 'Changed event ' . $name,
                        array('before' => $beforeEvent ? array('name' => $beforeEvent['name'], 'start_at' => $beforeEvent['start_at'], 'end_at' => $beforeEvent['end_at'], 'location_id' => $beforeEvent['location_id']) : null,
                            'after' => array('name' => $name, 'start_at' => $start, 'end_at' => $end, 'location_id' => $locationId)));
                    $_SESSION['events_notice'] = 'Event updated.';
                } else {
                    $ok = mysqli_query($mysql, "INSERT INTO events (name, start_at, end_at, location_id, is_legacy) VALUES ("
                        . events_q($mysql, $name) . ", " . events_q($mysql, $start) . ", " . events_q($mysql, $end) . ", $locationId, 0)");
                    if (!$ok) { throw new Exception(mysqli_error($mysql)); }
                    $newId = (int) mysqli_insert_id($mysql);
                    activity_log($mysql, 'event.create', 'event', (string) $newId, 'Created event ' . $name . ' (' . $start . ' to ' . $end . ')',
                        array('after' => array('id' => $newId, 'name' => $name, 'start_at' => $start, 'end_at' => $end, 'location_id' => $locationId)));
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
                activity_log($mysql, 'event.delete', 'event', (string) $id, 'Deleted upcoming event ' . $existing['name'],
                    array('before' => array('id' => $id, 'name' => $existing['name'], 'start_at' => $existing['start_at'], 'end_at' => $existing['end_at'], 'location_id' => $existing['location_id'])));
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

// List: newest first, 20 per page, legacy months only when asked for, optional name search.
$perPage = 20;
$page = max(1, (int) ($_GET['page'] ?? 1));
$showLegacy = !empty($_GET['legacy']);
$search = trim((string) ($_GET['q'] ?? ''));
$conds = array();
if (!$showLegacy) {
    $conds[] = 'e.is_legacy = 0';
}
if ($search !== '') {
    $conds[] = "e.name LIKE '%" . mysqli_real_escape_string($mysql, addcslashes($search, '%_')) . "%'";
}
$where = $conds ? 'WHERE ' . implode(' AND ', $conds) : '';
$total = (int) mysqli_fetch_row(mysqli_query($mysql, "SELECT COUNT(*) FROM events e $where"))[0];
$pages = max(1, (int) ceil($total / $perPage));
$page = min($page, $pages);
$offset = ($page - 1) * $perPage;
$list = mysqli_query(
    $mysql,
    "SELECT e.*, l.location AS location_name,
            (SELECT COUNT(DISTINCT CONCAT(c.qr, '|', c.mobile_number)) FROM csv_data_new c WHERE c.event_id = e.id) AS order_count
       FROM events e
       LEFT JOIN location l ON l.id = e.location_id
       $where
      ORDER BY e.start_at DESC, e.id DESC
      LIMIT $offset, $perPage"
);
function events_link($over = array())
{
    global $showLegacy, $search, $page;
    $q = array_merge(array('legacy' => $showLegacy ? 1 : null, 'q' => $search !== '' ? $search : null, 'page' => $page > 1 ? $page : null), $over);
    $q = array_filter($q, function ($v) { return $v !== null; });
    return 'events.php' . ($q ? '?' . http_build_query($q) : '');
}

admin_header($mysql, 'events', 'Events', 'Every order belongs to an event and is logged to its data center');
?>
<?php if ($notice) { ?>
    <div class="pg-alert pg-alert-ok"><?= e($notice) ?></div>
<?php } ?>
<?php if ($errors && !$showForm) { foreach ($errors as $err) { ?>
    <div class="pg-alert pg-alert-err"><?= e($err) ?></div>
<?php } } ?>

<div class="pg-row">
    <form class="pg-gap" method="get" action="events.php" role="search">
        <label class="visually-hidden" for="q">Search events</label>
        <input class="pg-input pg-search" id="q" name="q" value="<?= e($search) ?>" placeholder="Search events">
        <?php if ($showLegacy) { ?><input type="hidden" name="legacy" value="1"><?php } ?>
        <label class="pg-check"><input type="checkbox" id="legacy" <?= $showLegacy ? 'checked' : '' ?>> Show legacy events</label>
    </form>
    <a class="pg-btn pg-btn-primary" href="events.php?new=1" id="newEvent">+ New event</a>
</div>

<div class="pg-card pg-table-wrap">
    <table class="pg-table" style="min-width: 820px">
        <thead>
            <tr>
                <th scope="col" style="width: 26%">Event</th>
                <th scope="col" style="width: 15%">Data center</th>
                <th scope="col" style="width: 16%">Starts</th>
                <th scope="col" style="width: 16%">Ends</th>
                <th scope="col" class="num" style="width: 7%">Orders</th>
                <th scope="col" style="width: 8%">Status</th>
                <th scope="col" class="end" style="width: 12%">Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($total === 0) { ?>
                <tr><td colspan="7" class="pg-empty"><?= $search !== '' ? 'No events match your search.' : 'No events yet.' ?></td></tr>
            <?php } ?>
            <?php while ($ev = mysqli_fetch_assoc($list)) {
                $status = $ev['is_legacy'] ? 'Legacy' : eventStatus($ev); ?>
                <tr>
                    <td class="fw-medium"><?= e($ev['name']) ?></td>
                    <td><?= $ev['location_name'] !== null ? e($ev['location_name']) : '<span class="muted">All servers</span>' ?></td>
                    <td class="muted text-nowrap"><?= $ev['is_legacy'] ? e(date('d M Y', strtotime($ev['start_at']))) : e(admin_dt($ev['start_at'])) ?></td>
                    <td class="muted text-nowrap"><?= $ev['is_legacy'] ? e(date('d M Y', strtotime($ev['end_at']))) : e(admin_dt($ev['end_at'])) ?></td>
                    <td class="num"><?= (int) $ev['order_count'] ?></td>
                    <td><span class="pg-chip <?= admin_chip_class($status) ?>"><?= $status ?></span></td>
                    <td class="end">
                        <span class="d-inline-flex align-items-center gap-3">
                            <?php if ($ev['location_id'] && $status !== 'Upcoming') { ?>
                                <a href="reports.php?server=<?= (int) $ev['location_id'] ?>&amp;event=<?= (int) $ev['id'] ?>">Orders</a>
                            <?php } ?>
                            <?php if (!$ev['is_legacy'] && $status === 'Upcoming') { ?>
                                <a href="<?= e(events_link(array('edit' => (int) $ev['id']))) ?>">Edit</a>
                                <form method="post" action="events.php" class="d-inline" onsubmit="return confirm('Delete this event?');">
                                    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int) $ev['id'] ?>">
                                    <button class="btn btn-link p-0 text-danger text-decoration-none" style="font-size: 14px" type="submit">Delete</button>
                                </form>
                            <?php } else { ?>
                                <span class="muted" style="font-size: 13px">Locked</span>
                            <?php } ?>
                        </span>
                    </td>
                </tr>
            <?php } ?>
        </tbody>
    </table>
</div>

<div class="pg-row">
    <p class="pg-note">Newest first. Only upcoming events can be edited or deleted. Events can't overlap.</p>
    <?php if ($pages > 1) { ?>
        <nav class="pg-pager" aria-label="Pages">
            <a class="pg-btn pg-btn-sm <?= $page <= 1 ? 'disabled' : '' ?>" href="<?= e(events_link(array('page' => $page - 1))) ?>">Previous</a>
            <span class="pg-note align-self-center">Page <?= $page ?> of <?= $pages ?></span>
            <a class="pg-btn pg-btn-sm <?= $page >= $pages ? 'disabled' : '' ?>" href="<?= e(events_link(array('page' => $page + 1))) ?>">Next</a>
        </nav>
    <?php } ?>
</div>

<!-- New / edit event -->
<div class="offcanvas offcanvas-end pg-drawer" tabindex="-1" id="eventDrawer" aria-labelledby="eventDrawerTitle">
    <form class="offcanvas-body" method="post" action="events.php">
        <div class="d-flex justify-content-between align-items-center">
            <h2 class="m-0 fs-5 fw-semibold" id="eventDrawerTitle"><?= $form['id'] ? 'Edit event' : 'New event' ?></h2>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
        </div>
        <?php if ($showForm) { foreach ($errors as $err) { ?>
            <div class="pg-alert pg-alert-err"><?= e($err) ?></div>
        <?php } } ?>
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int) $form['id'] ?>">
        <div>
            <label class="pg-label" for="name">Event name</label>
            <input class="pg-input" id="name" name="name" maxlength="150" required value="<?= e($form['name']) ?>" placeholder="e.g. Dealer meet Jan 2027">
        </div>
        <div>
            <label class="pg-label" for="location_id">Data center (server)</label>
            <select class="pg-select form-select" id="location_id" name="location_id" required>
                <option value="">Choose a data center</option>
                <?php foreach ($locations as $loc) { ?>
                    <option value="<?= (int) $loc['id'] ?>" <?= (int) $loc['id'] === (int) $form['location_id'] ? 'selected' : '' ?>><?= e($loc['location']) ?></option>
                <?php } ?>
            </select>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <div class="flex-fill">
                <label class="pg-label" for="start_at">Starts (IST)</label>
                <input class="pg-input" type="datetime-local" id="start_at" name="start_at" required value="<?= e($form['start_at']) ?>">
            </div>
            <div class="flex-fill">
                <label class="pg-label" for="end_at">Ends (IST)</label>
                <input class="pg-input" type="datetime-local" id="end_at" name="end_at" required value="<?= e($form['end_at']) ?>">
            </div>
        </div>
        <div class="pg-alert pg-alert-info">All orders scanned while this event runs go to the chosen data center. Once it starts it can't be edited or deleted.</div>
        <div class="mt-auto d-flex gap-2 justify-content-end">
            <button type="button" class="pg-btn" data-bs-dismiss="offcanvas">Cancel</button>
            <button type="submit" class="pg-btn pg-btn-primary"><?= $form['id'] ? 'Save changes' : 'Create event' ?></button>
        </div>
    </form>
</div>
<?php admin_footer(); ?>
<script>
    $(function () {
        var drawerEl = document.getElementById('eventDrawer');
        var drawer = new bootstrap.Offcanvas(drawerEl);
        <?php if ($showForm) { ?>drawer.show();<?php } ?>
        $('#newEvent').on('click', function (e) {
            e.preventDefault();
            var f = drawerEl.querySelector('form');
            if (f.querySelector('[name=id]').value !== '0') { location.href = 'events.php?new=1'; return; }
            drawer.show();
        });
        drawerEl.addEventListener('shown.bs.offcanvas', function () { $('#name').trigger('focus'); });
        $('#legacy').on('change', function () {
            var p = new URLSearchParams(location.search);
            p.delete('page'); p.delete('edit'); p.delete('new');
            if (this.checked) p.set('legacy', '1'); else p.delete('legacy');
            location.href = 'events.php' + (p.toString() ? '?' + p : '');
        });
    });
</script>
<?php admin_close(); ?>
