<?php
require_once("checkLogin.php");
require('../connection.php');
require_once('_layout.php');
header("Content-Type: text/html; charset=utf-8");

$now = events_q($mysql, events_now());
$running = getActiveEvent($mysql);
$runningOrders = 0;
if ($running) {
    $row = events_one($mysql, "SELECT COUNT(DISTINCT CONCAT(qr, '|', mobile_number)) AS n FROM csv_data_new WHERE event_id = " . (int) $running['id']);
    $runningOrders = $row ? (int) $row['n'] : 0;
}
$next = events_one($mysql, "SELECT e.*, l.location AS location_name FROM events e LEFT JOIN location l ON l.id = e.location_id
    WHERE e.is_legacy = 0 AND e.start_at > $now ORDER BY e.start_at ASC LIMIT 1");
$settings = events_one($mysql, "SELECT * FROM app_settings LIMIT 1");

// Servers with their event counts, latest event and whether one is running or coming up.
$servers = array();
$res = mysqli_query($mysql, "SELECT l.*,
        (SELECT COUNT(*) FROM events e WHERE e.location_id = l.id AND e.is_legacy = 0) AS event_count,
        (SELECT e.name FROM events e WHERE e.location_id = l.id AND e.is_legacy = 0 ORDER BY e.start_at DESC LIMIT 1) AS last_event,
        (SELECT COUNT(*) FROM events e WHERE e.location_id = l.id AND e.is_legacy = 0 AND e.start_at > $now) AS upcoming
    FROM location l ORDER BY l.id DESC");
while ($res && ($row = mysqli_fetch_assoc($res))) {
    if ($running && (int) $running['location_id'] === (int) $row['id']) {
        $row['status'] = 'Running';
    } elseif ((int) $row['upcoming'] > 0) {
        $row['status'] = 'Upcoming';
    } else {
        $row['status'] = 'Idle';
    }
    $servers[] = $row;
}

admin_header($mysql, 'overview', 'Overview', 'What is running and where orders are going');
?>
<div class="pg-stats">
    <div class="pg-card pg-stat">
        <span class="pg-stat-label">Running event</span>
        <?php if ($running) { ?>
            <span class="pg-stat-value"><?= admin_e($running['name']) ?></span>
            <span class="pg-stat-label">Ends <?= admin_e(admin_dt($running['end_at'])) ?></span>
        <?php } else { ?>
            <span class="pg-stat-value">None</span>
            <span class="pg-stat-label">The app shows past orders only</span>
        <?php } ?>
    </div>
    <div class="pg-card pg-stat">
        <span class="pg-stat-label">Orders in this event</span>
        <span class="pg-stat-big"><?= $running ? number_format($runningOrders) : '-' ?></span>
        <span class="pg-stat-label"><?= $running ? 'One per article and customer' : 'No event running' ?></span>
    </div>
    <div class="pg-card pg-stat">
        <span class="pg-stat-label">Next event</span>
        <?php if ($next) { ?>
            <span class="pg-stat-value"><?= admin_e($next['name']) ?></span>
            <span class="pg-stat-label">Starts <?= admin_e(admin_dt($next['start_at'])) ?><?= $next['location_name'] !== null ? ' · ' . admin_e($next['location_name']) : '' ?></span>
        <?php } else { ?>
            <span class="pg-stat-value">None planned</span>
            <span class="pg-stat-label"><a href="events.php?new=1">Create an event</a></span>
        <?php } ?>
    </div>
    <div class="pg-card pg-stat">
        <span class="pg-stat-label">App version live</span>
        <span class="pg-stat-value"><?= admin_e($settings['app_version'] ?? '-') ?><?= (($settings['app_update_need'] ?? '') === 'yes' && ($settings['app_update'] ?? '') === 'yes') ? ' · force update on' : '' ?></span>
        <span class="pg-stat-label"><a href="settings.php">Change in App settings</a></span>
    </div>
</div>

<div class="pg-row">
    <h2 class="pg-h2">Servers (data centers)</h2>
    <div class="pg-gap">
        <label class="visually-hidden" for="serverSearch">Search servers</label>
        <input id="serverSearch" class="pg-input pg-search" placeholder="Search name or access key">
        <button type="button" class="pg-btn pg-btn-primary" data-bs-toggle="modal" data-bs-target="#addServer">+ Add server</button>
    </div>
</div>

<div class="pg-servers" id="serverList">
    <?php foreach ($servers as $s) { ?>
        <div class="pg-card pg-server" data-search="<?= admin_e(strtolower($s['location'] . ' ' . $s['accesskey'])) ?>">
            <div class="d-flex justify-content-between align-items-start gap-2">
                <div class="d-flex flex-column gap-1" style="min-width: 0">
                    <span class="pg-server-name"><?= admin_e($s['location']) ?></span>
                    <span class="pg-mono text-break" style="color: var(--pg-muted)"><?= admin_e($s['accesskey']) ?></span>
                </div>
                <div class="d-flex align-items-center gap-1">
                    <span class="pg-chip <?= admin_chip_class($s['status']) ?>"><?= $s['status'] ?></span>
                    <?php if ($s['accesskey'] !== 'scan_000000') { ?>
                        <div class="dropdown">
                            <button type="button" class="pg-btn pg-btn-sm pg-btn-icon border-0" data-bs-toggle="dropdown" aria-expanded="false" aria-label="More for <?= admin_e($s['location']) ?>">&#8942;</button>
                            <ul class="dropdown-menu dropdown-menu-end">
                                <li><button type="button" class="dropdown-item text-danger" data-delete-server="<?= (int) $s['id'] ?>" data-name="<?= admin_e($s['location']) ?>">Delete server…</button></li>
                            </ul>
                        </div>
                    <?php } ?>
                </div>
            </div>
            <div class="pg-note"><?= (int) $s['event_count'] ?> event<?= (int) $s['event_count'] === 1 ? '' : 's' ?> · last: <?= $s['last_event'] !== null ? admin_e($s['last_event']) : 'none' ?></div>
            <div class="d-flex gap-2">
                <a class="pg-btn pg-btn-soft flex-fill" href="reports.php?server=<?= (int) $s['id'] ?>">Reports</a>
                <button type="button" class="pg-btn flex-fill" data-copy="<?= admin_e($s['accesskey']) ?>">Copy key</button>
            </div>
        </div>
    <?php } ?>
</div>
<div class="pg-card pg-empty" id="serverEmpty" style="<?= $servers ? 'display:none' : '' ?>"><?= $servers ? 'No servers match your search.' : 'No servers yet. Add one to start taking orders.' ?></div>

<!-- Add server -->
<div class="modal fade" id="addServer" tabindex="-1" aria-labelledby="addServerTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="addServerForm" autocomplete="off">
            <div class="modal-header border-0 pb-0">
                <h2 class="modal-title fs-5" id="addServerTitle">Add server</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body d-flex flex-column gap-3">
                <div>
                    <label class="pg-label" for="serverName">Server name</label>
                    <input class="pg-input" id="serverName" name="myCountry" list="placeList" required maxlength="100" placeholder="e.g. Hyderabad">
                    <datalist id="placeList"></datalist>
                    <div class="pg-hint">An access key is made for it automatically.</div>
                </div>
                <div class="pg-alert pg-alert-err" id="addServerError" style="display:none"></div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="pg-btn" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="pg-btn pg-btn-primary">Add server</button>
            </div>
        </form>
    </div>
</div>

<!-- Delete server -->
<div class="modal fade" id="deleteServer" tabindex="-1" aria-labelledby="deleteServerTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="deleteServerForm">
            <div class="modal-header border-0 pb-0">
                <h2 class="modal-title fs-5" id="deleteServerTitle">Delete server</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body d-flex flex-column gap-3">
                <p class="m-0">This removes <strong id="deleteServerName"></strong> from the list. Apps using its access key will stop working. Type <strong>DELETE</strong> to confirm.</p>
                <input class="pg-input" id="deleteServerConfirm" aria-label="Type DELETE to confirm">
                <input type="hidden" id="deleteServerId">
                <div class="pg-alert pg-alert-err" id="deleteServerError" style="display:none"></div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="pg-btn" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="pg-btn pg-btn-solid-danger" id="deleteServerBtn" disabled>Delete server</button>
            </div>
        </form>
    </div>
</div>
<?php admin_footer(); ?>
<script src="assets/places.js?v=1"></script>
<script>
    $(function () {
        $('#placeList').html((window.PG_PLACES || []).map(function (p) { return '<option value="' + pg.esc(p) + '">'; }).join(''));

        $('#serverSearch').on('input', function () {
            var q = $(this).val().trim().toLowerCase();
            var any = false;
            $('#serverList > .pg-server').each(function () {
                var hit = !q || $(this).data('search').indexOf(q) !== -1;
                $(this).toggle(hit);
                any = any || hit;
            });
            $('#serverEmpty').toggle(!any);
        });

        $('[data-copy]').on('click', function () { pg.copy($(this).data('copy'), this); });

        $('#addServer').on('shown.bs.modal', function () { $('#serverName').trigger('focus'); });
        $('#addServerForm').on('submit', function (e) {
            e.preventDefault();
            $('#addServerError').hide();
            $.post('createServerbackend.php', $(this).serialize(), function (res) {
                if (res && res.ok) { location.reload(); }
                else { $('#addServerError').text((res && res.message) || 'Could not add the server.').show(); }
            }, 'json').fail(function () { $('#addServerError').text('Could not add the server. Please try again.').show(); });
        });
        if (/[?&]add=1/.test(location.search)) { new bootstrap.Modal('#addServer').show(); }

        $('[data-delete-server]').on('click', function () {
            $('#deleteServerId').val($(this).data('delete-server'));
            $('#deleteServerName').text($(this).data('name'));
            $('#deleteServerConfirm').val('');
            $('#deleteServerBtn').prop('disabled', true);
            $('#deleteServerError').hide();
            new bootstrap.Modal('#deleteServer').show();
        });
        $('#deleteServerConfirm').on('input', function () { $('#deleteServerBtn').prop('disabled', $(this).val().trim() !== 'DELETE'); });
        $('#deleteServerForm').on('submit', function (e) {
            e.preventDefault();
            $.post('deleteServer.php', { id: $('#deleteServerId').val() }, function (res) {
                if ($.trim(res) === 'true') { location.reload(); }
                else { $('#deleteServerError').text(res || 'Could not delete the server.').show(); }
            }, 'text');
        });
    });
</script>
<?php admin_close(); ?>
