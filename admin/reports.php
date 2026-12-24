<?php
require_once("checkLogin.php");
require('../connection.php');
require_once('_layout.php');
header("Content-Type: text/html; charset=utf-8");

// Servers and events for the two searchable dropdowns. Legacy months (no data center)
// can hold orders from any server, so they are offered under every server.
$servers = array();
$res = mysqli_query($mysql, "SELECT l.id, l.location, l.accesskey,
        (SELECT COUNT(*) FROM events e WHERE e.location_id = l.id AND e.is_legacy = 0) AS event_count
    FROM location l ORDER BY l.location ASC");
while ($res && ($row = mysqli_fetch_assoc($res))) {
    $servers[] = array('id' => (int) $row['id'], 'name' => $row['location'], 'key' => $row['accesskey'], 'events' => (int) $row['event_count']);
}
$events = array();
$res = mysqli_query($mysql, "SELECT id, name, start_at, end_at, location_id, is_legacy FROM events ORDER BY start_at DESC, id DESC");
while ($res && ($row = mysqli_fetch_assoc($res))) {
    $status = $row['is_legacy'] ? 'Legacy' : eventStatus($row);
    $events[] = array(
        'id' => (int) $row['id'],
        'name' => $row['name'],
        'server' => $row['location_id'] === null ? null : (int) $row['location_id'],
        'status' => $status,
        'dates' => $row['is_legacy'] ? date('M Y', strtotime($row['start_at'])) : admin_dt($row['start_at']) . ' – ' . admin_dt($row['end_at']),
    );
}

// What to show first: the server/event in the link, else the running event.
$initServer = isset($_GET['server']) ? (int) $_GET['server'] : 0;
$initEvent = isset($_GET['event']) ? (int) $_GET['event'] : 0;
if (!$initServer && !$initEvent) {
    $running = getActiveEvent($mysql);
    if ($running && $running['location_id'] !== null) {
        $initServer = (int) $running['location_id'];
        $initEvent = (int) $running['id'];
    }
}

admin_header($mysql, 'reports', 'Reports', 'Pick a server, then one of its events, then view or export');
?>
<section class="pg-card pg-pad d-flex flex-column gap-3" aria-label="Filters">
    <form id="filters" class="d-flex flex-wrap gap-3 align-items-end" autocomplete="off" onsubmit="return false">
        <div class="pg-combo" id="serverCombo" style="flex: 1 1 240px">
            <label class="pg-label" for="serverInput">1. Server</label>
            <input class="pg-input" id="serverInput" placeholder="Search servers…">
        </div>

        <div style="flex: 0 1 auto">
            <span class="pg-label" id="periodLabel">2. Period by</span>
            <div class="pg-seg" role="group" aria-labelledby="periodLabel">
                <button type="button" data-mode="event" aria-pressed="true">Event</button>
                <button type="button" data-mode="range" aria-pressed="false">Date range</button>
                <button type="button" data-mode="month" aria-pressed="false">Month</button>
            </div>
        </div>

        <div class="pg-combo" id="eventCombo" data-period="event" data-show="block" style="flex: 1 1 280px">
            <label class="pg-label" for="eventInput">3. Event on this server</label>
            <input class="pg-input" id="eventInput" data-placeholder-on="Search events…" data-placeholder-off="Pick a server first" placeholder="Pick a server first" disabled>
        </div>
        <div class="d-flex gap-2" data-period="range" data-show="flex" style="flex: 1 1 280px; display: none !important">
            <div class="flex-fill"><label class="pg-label" for="fromDate">From</label><input type="date" class="pg-input" id="fromDate" value="<?= date('Y-m-01') ?>"></div>
            <div class="flex-fill"><label class="pg-label" for="toDate">To</label><input type="date" class="pg-input" id="toDate" value="<?= date('Y-m-d') ?>"></div>
        </div>
        <div data-period="month" data-show="block" style="flex: 1 1 200px; display: none !important">
            <label class="pg-label" for="monthInput">Month</label>
            <input type="month" class="pg-input" id="monthInput" value="<?= date('Y-m') ?>">
        </div>

        <div style="flex: 1 1 180px">
            <label class="pg-label" for="mobileInput">Mobile (optional)</label>
            <input class="pg-input" id="mobileInput" inputmode="numeric" maxlength="15" placeholder="Any customer">
        </div>
    </form>
    <div class="pg-row" style="border-top: 1px solid var(--pg-line-soft); padding-top: 16px">
        <span class="pg-note" id="filterHint" aria-live="polite">Choose a server first.</span>
        <div class="pg-gap">
            <button type="button" class="pg-btn pg-btn-primary" id="viewBtn">View orders</button>
            <button type="button" class="pg-btn" id="excelBtn">Export Excel</button>
            <?php if (extension_loaded('mbstring')) { /* mPDF needs mbstring; hidden until the host enables it */ ?>
                <button type="button" class="pg-btn" id="pdfBtn">Export PDF</button>
            <?php } ?>
            <button type="button" class="pg-btn pg-btn-danger" id="deleteBtn" title="Orders of an event can't be bulk deleted" disabled>Delete…</button>
        </div>
    </div>
</section>

<div id="results" aria-live="polite"></div>

<!-- Delete orders -->
<div class="modal fade" id="deleteOrders" tabindex="-1" aria-labelledby="deleteOrdersTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="deleteOrdersForm">
            <div class="modal-header border-0 pb-0">
                <h2 class="modal-title fs-5" id="deleteOrdersTitle">Delete orders</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body d-flex flex-column gap-3">
                <p class="m-0">This deletes every order matching: <strong id="deleteWhat"></strong>. They disappear from reports right away; you get 10 seconds to undo, and a copy is kept for the records. Type <strong>DELETE</strong> to confirm.</p>
                <input class="pg-input" id="deleteConfirm" aria-label="Type DELETE to confirm">
                <div class="pg-alert pg-alert-err" id="deleteError" style="display:none"></div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="pg-btn" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="pg-btn pg-btn-solid-danger" id="deleteGo" disabled>Delete orders</button>
            </div>
        </form>
    </div>
</div>
<?php admin_footer(); ?>
<script>
    $(function () {
        var SERVERS = <?= json_encode($servers, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        var EVENTS = <?= json_encode($events, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        var CSRF = <?= json_encode(admin_csrf()) ?>;
        var CHIP = { Running: 'running', Upcoming: 'upcoming', Legacy: 'legacy' };
        var mode = 'event';
        var server = null, event = null;

        var eventCombo;
        var serverCombo = pg.combo('#serverCombo', {
            empty: 'No servers match',
            items: function () {
                return SERVERS.map(function (s) {
                    return { value: s.id, label: s.name, after: s.key, meta: s.events + (s.events === 1 ? ' event' : ' events'), data: s };
                });
            },
            onPick: function (it) {
                server = it ? it.data : null;
                event = null;
                eventCombo.set(null);
                eventCombo.enable(!!server);
                $('#eventInput').attr('placeholder', server ? 'Search ' + server.name + ' events…' : 'Pick a server first');
                $('#results').empty();
                update();
            }
        });
        eventCombo = pg.combo('#eventCombo', {
            empty: 'No events for this server match',
            items: function () {
                if (!server) return [];
                return EVENTS.filter(function (e) { return e.server === server.id || e.server === null; }).map(function (e) {
                    return { value: e.id, label: e.name, sub: e.dates, chip: e.status, chipClass: CHIP[e.status] || '', data: e };
                });
            },
            onPick: function (it) { event = it ? it.data : null; $('#results').empty(); update(); }
        });

        $('.pg-seg button').on('click', function () {
            mode = $(this).data('mode');
            $('.pg-seg button').attr('aria-pressed', 'false');
            $(this).attr('aria-pressed', 'true');
            $('[data-period]').each(function () { this.style.setProperty('display', $(this).data('period') === mode ? $(this).data('show') : 'none', 'important'); });
            $('#results').empty();
            update();
        });

        function fmtDate(v) {
            if (!v) return '';
            var d = new Date(v + 'T00:00:00');
            return d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
        }
        function period() {
            if (mode === 'event') return event ? event.name : '';
            if (mode === 'range') { var f = $('#fromDate').val(), t = $('#toDate').val(); return f && t ? fmtDate(f) + ' – ' + fmtDate(t) : ''; }
            var m = $('#monthInput').val();
            return m ? new Date(m + '-01T00:00:00').toLocaleDateString('en-GB', { month: 'long', year: 'numeric' }) : '';
        }
        function problem() {
            if (!server) return 'Choose a server first.';
            if (mode === 'event' && !event) return 'Now choose one of ' + server.name + '’s events.';
            if (mode === 'range') {
                var f = $('#fromDate').val(), t = $('#toDate').val();
                if (!f || !t) return 'Choose both dates.';
                if (f > t) return 'The From date must be on or before the To date.';
            }
            if (mode === 'month' && !$('#monthInput').val()) return 'Choose a month.';
            var mob = $('#mobileInput').val().trim();
            if (mob && !/^[0-9]{10}$/.test(mob)) return 'Enter a 10-digit mobile number, or leave it empty.';
            return '';
        }
        function update() {
            var p = problem();
            var who = $('#mobileInput').val().trim();
            var hint = p || ((mode === 'event' ? 'Orders from ' + event.name + ' on ' + server.name : 'All orders on ' + server.name + ', ' + period()) + (who ? ', for ' + who : '') + '.');
            $('#filterHint').text(hint);
            $('#viewBtn, #excelBtn, #pdfBtn').prop('disabled', !!p);
            $('#deleteBtn').prop('disabled', !!p || mode === 'event');
        }
        $('#fromDate, #toDate, #monthInput, #mobileInput').on('input change', function () { $('#results').empty(); update(); });

        function query(extra) {
            var q = { filter_id: server.id, filter_time_type: mode };
            if (mode === 'event') q.filter_time_value = event.id;
            if (mode === 'range') { q.filter_time_value = $('#fromDate').val(); q.filter_time_to = $('#toDate').val(); }
            if (mode === 'month') q.filter_time_value = $('#monthInput').val();
            var mob = $('#mobileInput').val().trim();
            if (mob) { q.filter_mobile_check = 'on'; q.filter_mobile = mob; }
            return $.param($.extend(q, extra || {}));
        }

        function load(page) {
            $('#results').html('<div class="pg-card pg-empty"><span class="pg-spin" aria-hidden="true"></span> Loading orders…</div>');
            $.get('fetchDataView.php?' + query({ page: page || 1 }), function (html) { $('#results').html(html); })
                .fail(function () { $('#results').html('<div class="pg-card pg-empty">Could not load orders. Please try again.</div>'); });
        }
        $('#viewBtn').on('click', function () { if (!problem()) load(1); });
        $('#results').on('click', '[data-page]', function () { load($(this).data('page')); });
        $('#excelBtn').on('click', function () { if (!problem()) location.href = 'fetchDataExport.php?' + query(); });
        $('#pdfBtn').on('click', function () { if (!problem()) location.href = 'exportAsPDF.php?' + query(); });

        $('#deleteBtn').on('click', function () {
            if (problem() || mode === 'event') return;
            var who = $('#mobileInput').val().trim();
            $('#deleteWhat').text(server.name + ', ' + period() + (who ? ', mobile ' + who : ''));
            $('#deleteConfirm').val('');
            $('#deleteGo').prop('disabled', true);
            $('#deleteError').hide();
            new bootstrap.Modal('#deleteOrders').show();
        });
        $('#deleteConfirm').on('input', function () { $('#deleteGo').prop('disabled', $(this).val().trim() !== 'DELETE'); });
        $('#deleteOrdersForm').on('submit', function (e) {
            e.preventDefault();
            $.post('fetchDataDelete.php', query({ csrf: CSRF }), function (res) {
                if (res && res.ok) {
                    bootstrap.Modal.getInstance(document.getElementById('deleteOrders')).hide();
                    var msg = 'Deleted ' + res.deleted + ' order row' + (res.deleted === 1 ? '' : 's') + '.';
                    $('#results').html('<div class="pg-alert pg-alert-ok"></div>').find('.pg-alert').text(msg);
                    if (res.undo && res.deleted > 0) {
                        pg.undo(msg, res.undo.seconds, function (done) {
                            $.post('fetchDataDelete.php', { op: 'undo', log_id: res.undo.log_id, csrf: CSRF }, function (r) {
                                if (r && r.ok) {
                                    done(true);
                                    $('.pg-undo').remove();
                                    $('#results').html('<div class="pg-alert pg-alert-ok"></div>').find('.pg-alert').text('Undone. ' + r.restored + ' order row' + (r.restored === 1 ? ' is' : 's are') + ' back.');
                                } else {
                                    done(false);
                                    $('#results').html('<div class="pg-alert pg-alert-err"></div>').find('.pg-alert').text((r && r.message) || 'Could not undo.');
                                }
                            }, 'json').fail(function () { done(false); $('#results').html('<div class="pg-alert pg-alert-err">Could not undo. Please try again.</div>'); });
                        });
                    }
                } else {
                    $('#deleteError').text((res && res.message) || 'Could not delete.').show();
                }
            }, 'json').fail(function () { $('#deleteError').text('Could not delete. Please try again.').show(); });
        });

        // First view: the server/event from the link, or the running event.
        var s0 = serverCombo.set(<?= (int) $initServer ?>);
        if (s0) {
            server = s0.data;
            eventCombo.enable(true);
            $('#eventInput').attr('placeholder', 'Search ' + server.name + ' events…');
            var e0 = eventCombo.set(<?= (int) $initEvent ?>);
            event = e0 ? e0.data : null;
        }
        update();
        if (server && event) load(1);
    });
</script>
<?php admin_close(); ?>
