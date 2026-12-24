<?php
require_once("checkLogin.php");
require('../connection.php');
require_once('_layout.php');
require_once('../lib/activity.php');
header('Content-Type: text/html; charset=utf-8');

$labels = activity_action_labels();
$groups = activity_groups();
$from = trim((string) ($_GET['from'] ?? ''));
$to = trim((string) ($_GET['to'] ?? ''));
$group = isset($groups[$_GET['group'] ?? '']) ? $_GET['group'] : '';
$who = in_array($_GET['who'] ?? '', array('admin', 'app'), true) ? $_GET['who'] : '';
$search = trim((string) ($_GET['q'] ?? ''));

$where = activity_where($mysql, $_GET);
$limit = 50;
try {
    $countRes = mysqli_query($mysql, "SELECT COUNT(*) FROM activity_log WHERE $where");
} catch (\Throwable $e) {
    $countRes = false;
}
$missing = !$countRes;
$total = $countRes ? (int) mysqli_fetch_row($countRes)[0] : 0;
$pages = max(1, (int) ceil($total / $limit));
$page = min(max(1, (int) ($_GET['page'] ?? 1)), $pages);
$offset = ($page - 1) * $limit;
$list = $missing ? false : mysqli_query($mysql, "SELECT * FROM activity_log WHERE $where ORDER BY created_at DESC, id DESC LIMIT $offset, $limit");

function activity_link($over = array())
{
    global $from, $to, $group, $who, $search, $page;
    $q = array_merge(array('from' => $from ?: null, 'to' => $to ?: null, 'group' => $group ?: null, 'who' => $who ?: null, 'q' => $search !== '' ? $search : null, 'page' => $page > 1 ? $page : null), $over);
    $q = array_filter($q, function ($v) { return $v !== null; });
    return http_build_query($q);
}

function activity_chip($action)
{
    if (preg_match('/delete|failed/', $action)) {
        return 'danger';
    }
    if (preg_match('/restore|create|add|upload|success/', $action)) {
        return 'running';
    }
    return 'upcoming';
}

admin_header($mysql, 'activity', 'Activity log', 'Who changed what, and when, in the admin panel and the app');
?>
<?php if ($missing) { ?>
    <div class="pg-alert pg-alert-err">The activity log table doesn't exist yet. Run the 2026-12-24 SQL migration in phpMyAdmin.</div>
<?php } ?>

<form class="pg-card pg-pad d-flex flex-wrap gap-3 align-items-end" method="get" action="activity.php" aria-label="Filters">
    <div style="flex: 1 1 140px"><label class="pg-label" for="from">From</label><input type="date" class="pg-input" id="from" name="from" value="<?= admin_e($from) ?>"></div>
    <div style="flex: 1 1 140px"><label class="pg-label" for="to">To</label><input type="date" class="pg-input" id="to" name="to" value="<?= admin_e($to) ?>"></div>
    <div style="flex: 1 1 160px">
        <label class="pg-label" for="group">Area</label>
        <select class="pg-select form-select" id="group" name="group">
            <option value="">Everything</option>
            <?php foreach ($groups as $k => $g) { ?><option value="<?= $k ?>" <?= $k === $group ? 'selected' : '' ?>><?= $g ?></option><?php } ?>
        </select>
    </div>
    <div style="flex: 1 1 140px">
        <label class="pg-label" for="who">Done in</label>
        <select class="pg-select form-select" id="who" name="who">
            <option value="">Admin and app</option>
            <option value="admin" <?= $who === 'admin' ? 'selected' : '' ?>>Admin panel</option>
            <option value="app" <?= $who === 'app' ? 'selected' : '' ?>>Mobile app</option>
        </select>
    </div>
    <div style="flex: 2 1 220px"><label class="pg-label" for="q">Search</label><input class="pg-input" id="q" name="q" value="<?= admin_e($search) ?>" placeholder="Name, mobile, article…"></div>
    <div class="pg-gap">
        <button type="submit" class="pg-btn pg-btn-primary">Apply</button>
        <a class="pg-btn" href="activity.php">Reset</a>
        <a class="pg-btn" href="activityExport.php?<?= admin_e(activity_link(array('page' => null))) ?>">Export Excel</a>
    </div>
</form>

<div class="pg-card pg-table-wrap">
    <table class="pg-table" style="min-width: 860px">
        <thead>
            <tr>
                <th scope="col" style="width: 15%">When</th>
                <th scope="col" style="width: 18%">Who</th>
                <th scope="col" style="width: 17%">Action</th>
                <th scope="col">What</th>
                <th scope="col" class="end" style="width: 80px"></th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$total) { ?>
                <tr><td colspan="5" class="pg-empty"><?= ($from || $to || $group || $who || $search !== '') ? 'Nothing matches these filters.' : 'No activity recorded yet.' ?></td></tr>
            <?php } ?>
            <?php while ($list && ($row = mysqli_fetch_assoc($list))) {
                $label = $labels[$row['action']] ?? $row['action'];
                $whoName = $row['actor_type'] === 'app'
                    ? ($row['actor_mobile'] . ($row['actor_name'] ? ' · ' . $row['actor_name'] : ''))
                    : ($row['actor_name'] ?: $row['actor_type']); ?>
                <tr>
                    <td class="muted text-nowrap" style="font-size: 13px"><?= admin_e(admin_dt($row['created_at'])) ?></td>
                    <td>
                        <span class="pg-chip <?= $row['actor_type'] === 'app' ? '' : 'admin' ?>"><?= $row['actor_type'] === 'app' ? 'App' : ($row['actor_type'] === 'admin' ? 'Admin' : 'System') ?></span>
                        <span class="d-block mt-1" style="font-size: 13px"><?= admin_e($whoName) ?></span>
                    </td>
                    <td><span class="pg-chip <?= activity_chip($row['action']) ?>"><?= admin_e($label) ?></span></td>
                    <td style="font-size: 14px"><?= admin_e($row['summary']) ?></td>
                    <td class="end">
                        <a href="#" data-entry="<?= admin_e(json_encode(array(
                            'when' => admin_dt($row['created_at']), 'who' => $whoName, 'type' => $row['actor_type'], 'action' => $label, 'summary' => $row['summary'],
                            'key' => $row['entity_key'], 'ip' => $row['ip'], 'agent' => $row['user_agent'], 'details' => $row['details'] !== null ? json_decode($row['details'], true) : null,
                        ))) ?>">Details</a>
                    </td>
                </tr>
            <?php } ?>
        </tbody>
    </table>
</div>

<div class="pg-row">
    <p class="pg-note"><?= $total ? ($offset + 1) . '–' . min($offset + $limit, $total) . ' of ' . number_format($total) . ' entries, newest first' : '' ?></p>
    <?php if ($pages > 1) { ?>
        <nav class="pg-pager" aria-label="Pages">
            <a class="pg-btn pg-btn-sm <?= $page <= 1 ? 'disabled' : '' ?>" href="activity.php?<?= admin_e(activity_link(array('page' => $page - 1 > 1 ? $page - 1 : null))) ?>">Previous</a>
            <span class="pg-note align-self-center">Page <?= $page ?> of <?= $pages ?></span>
            <a class="pg-btn pg-btn-sm <?= $page >= $pages ? 'disabled' : '' ?>" href="activity.php?<?= admin_e(activity_link(array('page' => $page + 1))) ?>">Next</a>
        </nav>
    <?php } ?>
</div>

<!-- Entry details -->
<div class="modal fade" id="entryModal" tabindex="-1" aria-labelledby="entryTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <h2 class="modal-title fs-5" id="entryTitle">Details</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body d-flex flex-column gap-3">
                <p class="m-0 fw-medium" id="entrySummary"></p>
                <dl class="pg-dl m-0" id="entryMeta"></dl>
                <div id="entryDetails"></div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="pg-btn" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
<?php admin_footer(); ?>
<script>
    $(function () {
        var modal = new bootstrap.Modal('#entryModal');
        function text(v) {
            if (v === null || v === undefined || v === '') { return '—'; }
            if (typeof v === 'object') {
                if (!Array.isArray(v) && Object.keys(v).every(function (k) { return typeof v[k] !== 'object' || v[k] === null; })) {
                    return Object.keys(v).map(function (k) { return k + ': ' + (v[k] === null ? '—' : v[k]); }).join(', ');
                }
                return JSON.stringify(v, null, 2);
            }
            return String(v);
        }
        function cell(tag, value, cls) { var el = document.createElement(tag); el.textContent = text(value); if (cls) { el.className = cls; } return el; }
        function table(head, rows) {
            var t = document.createElement('table'), thead = document.createElement('thead'), tr = document.createElement('tr'), tb = document.createElement('tbody');
            t.className = 'pg-table pg-card';
            head.forEach(function (h) { tr.appendChild(cell('th', h)); });
            thead.appendChild(tr); t.appendChild(thead);
            rows.forEach(function (r) {
                var row = document.createElement('tr');
                r.forEach(function (c, i) { row.appendChild(cell('td', c, i === 0 ? 'muted' : '')); });
                // Before/after tables: mark the fields that changed.
                if (head.length === 3 && head[1] === 'Before' && text(r[1]) !== text(r[2])) { row.className = 'pg-changed'; }
                tb.appendChild(row);
            });
            t.appendChild(tb);
            var wrap = document.createElement('div'); wrap.className = 'pg-table-wrap'; wrap.appendChild(t);
            return wrap;
        }
        function render(d) {
            var box = document.getElementById('entryDetails');
            box.textContent = '';
            if (!d) { return; }
            if (d.before !== undefined || d.after !== undefined) {
                var b = d.before || {}, a = d.after || {}, keys = [];
                [b, a].forEach(function (o) { if (o && typeof o === 'object') { Object.keys(o).forEach(function (k) { if (keys.indexOf(k) < 0) { keys.push(k); } }); } });
                if (typeof b !== 'object' || typeof a !== 'object') {
                    box.appendChild(table(['', 'Before', 'After'], [['Value', b, a]]));
                } else {
                    box.appendChild(table(['Field', 'Before', 'After'], keys.map(function (k) { return [k, b[k], a[k]]; })));
                }
                var rest = {};
                Object.keys(d).forEach(function (k) { if (k !== 'before' && k !== 'after') { rest[k] = d[k]; } });
                if (Object.keys(rest).length) { var p = document.createElement('pre'); p.className = 'pg-pre'; p.textContent = JSON.stringify(rest, null, 2); box.appendChild(p); }
                return;
            }
            if (Array.isArray(d.rows) && d.rows.length && typeof d.rows[0] === 'object') {
                var cols = Object.keys(d.rows[0]);
                box.appendChild(table(cols, d.rows.map(function (r) { return cols.map(function (c) { return r[c]; }); })));
                var other = {};
                Object.keys(d).forEach(function (k) { if (k !== 'rows' && d[k] !== null) { other[k] = d[k]; } });
                if (Object.keys(other).length) { var p2 = document.createElement('pre'); p2.className = 'pg-pre'; p2.textContent = JSON.stringify(other, null, 2); box.appendChild(p2); }
                return;
            }
            var pre = document.createElement('pre'); pre.className = 'pg-pre'; pre.textContent = JSON.stringify(d, null, 2); box.appendChild(pre);
        }
        $('[data-entry]').on('click', function (e) {
            e.preventDefault();
            var d = $(this).data('entry');
            $('#entryTitle').text(d.action);
            $('#entrySummary').text(d.summary || '');
            var meta = document.getElementById('entryMeta');
            meta.textContent = '';
            [['When', d.when], ['Who', d.who + (d.type === 'app' ? ' (mobile app)' : d.type === 'admin' ? ' (admin panel)' : '')], ['About', d.key], ['IP address', d.ip], ['Device', d.agent]].forEach(function (m) {
                meta.appendChild(cell('dt', m[0])); meta.appendChild(cell('dd', m[1]));
            });
            render(d.details);
            modal.show();
        });
    });
</script>
<?php admin_close(); ?>
