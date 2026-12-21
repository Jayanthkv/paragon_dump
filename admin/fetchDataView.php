<?php
require_once('checkLogin.php');
require('../connection.php');
require_once('_layout.php');
header("Content-Type: text/html; charset=utf-8");

// Orders table for the Reports page: one page of rows matching the filters.
$id = (int) ($_REQUEST['filter_id'] ?? 0);
$location = events_one($mysql, "SELECT * FROM location WHERE id = $id LIMIT 1");
if (!$location) {
    echo '<div class="pg-card pg-empty">That server no longer exists.</div>';
    exit;
}
$filter = buildReportFilter($_REQUEST, $location['accesskey']);
if ($filter === null) {
    echo '<div class="pg-card pg-empty">Check the filters and try again.</div>';
    exit;
}

// Title for the result: the event's name or the period.
$type = $_REQUEST['filter_time_type'] ?? '';
$value = trim((string) ($_REQUEST['filter_time_value'] ?? ''));
if ($type === 'event') {
    $ev = getEventById($mysql, (int) $value);
    $period = $ev ? $ev['name'] : 'Event';
} elseif ($type === 'month') {
    $period = date('F Y', strtotime($value . '-01'));
} else {
    $period = date('d M Y', strtotime($value)) . ' – ' . date('d M Y', strtotime((string) $_REQUEST['filter_time_to']));
}
if (!empty($_REQUEST['filter_mobile_check']) && !empty($_REQUEST['filter_mobile'])) {
    $period .= ' · ' . trim($_REQUEST['filter_mobile']);
}

$perPage = 50;
$count = mysqli_fetch_row(events_run($mysql, "SELECT COUNT(*) FROM csv_data_new WHERE " . $filter[0], $filter[1], $filter[2]));
$total = $count ? (int) $count[0] : 0;
$pages = max(1, (int) ceil($total / $perPage));
$page = min(max(1, (int) ($_REQUEST['page'] ?? 1)), $pages);
$offset = ($page - 1) * $perPage;
$rows = events_run($mysql, "SELECT * FROM csv_data_new WHERE " . $filter[0] . " ORDER BY mobile_number ASC, id DESC LIMIT $offset, $perPage", $filter[1], $filter[2]);
?>
<section class="pg-card" style="overflow: hidden" aria-label="Results">
    <div class="pg-table-head">
        <span class="fw-semibold" style="font-size: 15px"><?= admin_e($period) ?> · <?= admin_e($location['location']) ?></span>
        <span class="pg-note">Sorted by customer · <?= $total ? ($offset + 1) . '–' . min($offset + $perPage, $total) . ' of ' . number_format($total) : '0 rows' ?></span>
    </div>
    <?php if (!$total) { ?>
        <div class="pg-empty">No orders match these filters.</div>
    <?php } else { ?>
        <div class="pg-table-wrap">
            <table class="pg-table" style="min-width: 900px">
                <thead>
                    <tr>
                        <th scope="col">Mobile</th>
                        <th scope="col">Dealer / shop</th>
                        <th scope="col">Article</th>
                        <th scope="col">Size</th>
                        <th scope="col" class="num">Qty</th>
                        <th scope="col">Scheme</th>
                        <th scope="col">Town</th>
                        <th scope="col">Ordered</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($r = mysqli_fetch_assoc($rows)) { ?>
                        <tr>
                            <td class="pg-mono"><?= admin_e($r['mobile_number']) ?></td>
                            <td><?= admin_e($r['dealer']) ?><div class="muted" style="font-size: 12px"><?= admin_e($r['shop_name']) ?><?= $r['retailType'] !== '' && $r['retailType'] !== null ? ' · ' . admin_e($r['retailType']) : '' ?></div></td>
                            <td class="fw-medium"><?= admin_e($r['qr']) ?><div class="muted" style="font-size: 12px"><?= admin_e($r['type']) ?></div></td>
                            <td class="muted"><?= admin_e($r['consumer_size']) ?></td>
                            <td class="num"><?= admin_e($r['quantity']) ?></td>
                            <td><?= admin_e($r['consumer']) ?></td>
                            <td class="muted"><?= admin_e($r['town']) ?></td>
                            <td class="muted text-nowrap"><?= admin_e($r['time']) ?></td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
        <?php if ($pages > 1) { ?>
            <div class="pg-table-foot">
                <span class="pg-note">Page <?= $page ?> of <?= $pages ?></span>
                <div class="pg-pager">
                    <button type="button" class="pg-btn pg-btn-sm" data-page="<?= $page - 1 ?>" <?= $page <= 1 ? 'disabled' : '' ?>>Previous</button>
                    <button type="button" class="pg-btn pg-btn-sm" data-page="<?= $page + 1 ?>" <?= $page >= $pages ? 'disabled' : '' ?>>Next</button>
                </div>
            </div>
        <?php } ?>
    <?php } ?>
</section>
