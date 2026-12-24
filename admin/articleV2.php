<?php
require_once("checkLogin.php");
require('../connection.php');
require_once('_layout.php');
require_once('../lib/activity.php');
header('Content-Type: text/html; charset=utf-8');

$schemes = array('Scheme 1', 'Scheme 2', 'Scheme 3', 'Scheme 4');
$notice = '';
$error = '';

// Add one article row (article + size + scheme).
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add') {
    $article = trim((string) ($_POST['article'] ?? ''));
    $size = trim((string) ($_POST['size'] ?? ''));
    $scheme = (string) ($_POST['scheme'] ?? '');
    if (!admin_csrf_ok($_POST['csrf'] ?? '')) {
        $error = 'Your session expired. Reload the page and try again.';
    } elseif ($article === '' || $size === '' || !in_array($scheme, $schemes, true)) {
        $error = 'Enter the article, its size and a scheme.';
    } elseif ($dup = events_one($mysql, "SELECT scheme FROM dumpv2 WHERE TRIM(article) = " . events_q($mysql, $article) . " AND TRIM(size) = " . events_q($mysql, $size) . " AND deleted_at IS NULL LIMIT 1")) {
        $error = $article . ' in size ' . $size . ' is already in the list (' . $dup['scheme'] . '). Use Edit scheme to change it.';
    } else {
        // Always a new row: a deleted row is kept untouched as an internal version.
        $ok = mysqli_query($mysql, "INSERT INTO dumpv2 (article, size, scheme) VALUES ("
            . events_q($mysql, $article) . ", " . events_q($mysql, $size) . ", " . events_q($mysql, $scheme) . ")");
        if ($ok) {
            activity_log($mysql, 'article.add', 'article', $article, 'Added ' . $article . ' (' . $size . '), scheme ' . $scheme,
                array('id' => (int) mysqli_insert_id($mysql), 'article' => $article, 'size' => $size, 'scheme' => $scheme));
            $_SESSION['articles_notice'] = 'Article added.';
            header('Location: articleV2.php?q=' . urlencode($article));
            exit;
        }
        $error = 'Could not add the article.';
    }
}
if (!empty($_SESSION['articles_notice'])) {
    $notice = $_SESSION['articles_notice'];
    unset($_SESSION['articles_notice']);
}
// Undo banner for the delete just made (shown once, for what is left of the 10 seconds).
$undo = null;
if (!empty($_SESSION['articles_undo'])) {
    $left = ACTIVITY_UNDO_SECONDS - (time() - (int) $_SESSION['articles_undo']['at']);
    if ($left > 0 && empty($_SESSION['articles_undo']['shown'])) {
        $undo = array('message' => $_SESSION['articles_undo']['message'], 'token' => $_SESSION['articles_undo']['token'], 'seconds' => $left);
        $_SESSION['articles_undo']['shown'] = true;
    }
}

$limitArr = array(10, 50, 100, 200, 500);
$limit = in_array((int) ($_GET['limit'] ?? 50), $limitArr, true) ? (int) ($_GET['limit'] ?? 50) : 50;
$order = (isset($_GET['order']) && $_GET['order'] === 'DESC') ? 'DESC' : 'ASC';
$search = trim((string) ($_GET['q'] ?? ''));
$view = ($_GET['view'] ?? '') === 'deleted' ? 'deleted' : 'active';
$like = $search !== '' ? " AND article LIKE '%" . mysqli_real_escape_string($mysql, addcslashes($search, '%_')) . "%'" : '';
$where = 'WHERE deleted_at IS ' . ($view === 'deleted' ? 'NOT NULL' : 'NULL') . $like;
$total = (int) mysqli_fetch_row(mysqli_query($mysql, "SELECT COUNT(*) FROM dumpv2 $where"))[0];
$otherCount = (int) mysqli_fetch_row(mysqli_query($mysql, 'SELECT COUNT(*) FROM dumpv2 WHERE deleted_at IS ' . ($view === 'deleted' ? 'NULL' : 'NOT NULL') . $like))[0];
$activeCount = $view === 'active' ? $total : $otherCount;
$deletedCount = $view === 'deleted' ? $total : $otherCount;
$pages = max(1, (int) ceil($total / $limit));
$page = min(max(1, (int) ($_GET['page'] ?? 1)), $pages);
$offset = ($page - 1) * $limit;
$sort = $view === 'deleted' ? "deleted_at DESC, article $order, id $order" : "article $order, id $order";
$result = mysqli_query($mysql, "SELECT * FROM dumpv2 $where ORDER BY $sort LIMIT $offset, $limit");
$csrf = admin_csrf();

function articles_link($over = array())
{
    global $search, $limit, $order, $page, $view;
    $q = array_merge(array('q' => $search !== '' ? $search : null, 'view' => $view === 'deleted' ? 'deleted' : null, 'limit' => $limit !== 50 ? $limit : null, 'order' => $order === 'DESC' ? 'DESC' : null, 'page' => $page > 1 ? $page : null), $over);
    $q = array_filter($q, function ($v) { return $v !== null; });
    return 'articleV2.php' . ($q ? '?' . http_build_query($q) : '');
}

admin_header($mysql, 'articles', 'Articles', 'Products, sizes and schemes the app can scan');
?>
<?php if ($notice) { ?><div class="pg-alert pg-alert-ok"><?= admin_e($notice) ?></div><?php } ?>
<?php if ($error) { ?><div class="pg-alert pg-alert-err"><?= admin_e($error) ?></div><?php } ?>

<div class="pg-row">
    <form class="pg-gap" method="get" action="articleV2.php" role="search">
        <label class="visually-hidden" for="q">Search articles</label>
        <input class="pg-input pg-search" id="q" name="q" value="<?= admin_e($search) ?>" placeholder="Search article or QR code">
        <?php if ($view === 'deleted') { ?><input type="hidden" name="view" value="deleted"><?php } ?>
        <label class="visually-hidden" for="limit">Rows per page</label>
        <select class="pg-select form-select" id="limit" name="limit" style="width: auto; height: 40px" onchange="this.form.submit()">
            <?php foreach ($limitArr as $l) { ?><option value="<?= $l ?>" <?= $l === $limit ? 'selected' : '' ?>><?= $l ?> per page</option><?php } ?>
        </select>
        <label class="visually-hidden" for="order">Order</label>
        <select class="pg-select form-select" id="order" name="order" style="width: auto; height: 40px" onchange="this.form.submit()">
            <option value="ASC" <?= $order === 'ASC' ? 'selected' : '' ?>>A to Z</option>
            <option value="DESC" <?= $order === 'DESC' ? 'selected' : '' ?>>Z to A</option>
        </select>
    </form>
    <div class="pg-gap">
        <div class="pg-seg" role="group" aria-label="Show">
            <a href="<?= admin_e(articles_link(array('view' => null, 'page' => null))) ?>" aria-pressed="<?= $view === 'active' ? 'true' : 'false' ?>">Active <?= number_format($activeCount) ?></a>
            <a href="<?= admin_e(articles_link(array('view' => 'deleted', 'page' => null))) ?>" aria-pressed="<?= $view === 'deleted' ? 'true' : 'false' ?>">Deleted <?= number_format($deletedCount) ?></a>
        </div>
        <a class="pg-btn" href="export_csv.php">Export CSV</a>
        <button type="button" class="pg-btn" data-bs-toggle="modal" data-bs-target="#uploadModal">Upload CSV</button>
        <button type="button" class="pg-btn pg-btn-primary" data-bs-toggle="modal" data-bs-target="#addModal">+ Add article</button>
    </div>
</div>

<div class="pg-card pg-table-wrap">
    <div class="pg-table-head" id="bulkBar" style="display:none">
        <span class="fw-medium" id="bulkCount">0 selected</span>
        <span class="pg-gap">
            <button type="button" class="pg-btn pg-btn-sm" id="bulkClear">Clear</button>
            <?php if ($view === 'deleted') { ?>
                <button type="button" class="pg-btn pg-btn-sm pg-btn-primary" id="bulkRestore">Restore selected</button>
            <?php } else { ?>
                <button type="button" class="pg-btn pg-btn-sm pg-btn-danger" id="bulkDelete">Delete selected</button>
            <?php } ?>
        </span>
    </div>
    <table class="pg-table" style="min-width: <?= $view === 'deleted' ? 760 : 680 ?>px">
        <thead>
            <tr>
                <th scope="col" style="width: 44px"><input type="checkbox" class="form-check-input m-0" id="selectAll" aria-label="Select all rows on this page" <?= $total ? '' : 'disabled' ?>></th>
                <th scope="col" style="width: 28%">Article</th>
                <th scope="col" style="width: 14%">QR code</th>
                <th scope="col" style="width: 14%">Size</th>
                <th scope="col" style="width: 18%">Scheme</th>
                <?php if ($view === 'deleted') { ?><th scope="col" style="width: 18%">Deleted</th><?php } ?>
                <th scope="col" class="end" style="width: 16%">Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$total) { ?>
                <tr><td colspan="<?= $view === 'deleted' ? 7 : 6 ?>" class="pg-empty"><?php
                    if ($view === 'deleted') { echo $search !== '' ? 'No deleted articles match your search.' : 'No deleted articles.'; }
                    else { echo $search !== '' ? 'No articles match your search.' : 'No articles yet. Upload a CSV or add one.'; } ?></td></tr>
            <?php } ?>
            <?php while ($result && ($row = mysqli_fetch_assoc($result))) { ?>
                <tr>
                    <td><input type="checkbox" class="form-check-input m-0 row-check" value="<?= (int) $row['id'] ?>" data-article="<?= admin_e($row['article']) ?>" aria-label="Select <?= admin_e($row['article'] . ' ' . $row['size']) ?>"></td>
                    <td class="fw-medium pg-mono" style="font-size: 14px"><?= admin_e($row['article']) ?></td>
                    <td><img src="https://api.qrserver.com/v1/create-qr-code/?size=44x44&amp;data=<?= admin_e(urlencode($row['article'])) ?>" width="44" height="44" alt="QR for <?= admin_e($row['article']) ?>" loading="lazy"></td>
                    <td class="muted"><?= admin_e($row['size']) ?></td>
                    <td id="scheme-<?= (int) $row['id'] ?>"><?= admin_e($row['scheme']) ?></td>
                    <?php if ($view === 'deleted') { ?>
                        <td class="muted" style="font-size: 13px"><span class="text-nowrap"><?= admin_e(admin_dt($row['deleted_at'])) ?></span><br><?= admin_e(preg_replace('/^(admin|app):/', '', (string) $row['deleted_by'])) ?></td>
                        <td class="end"><a href="#" data-restore="<?= (int) $row['id'] ?>">Restore</a></td>
                    <?php } else { ?>
                        <td class="end">
                            <span class="d-inline-flex align-items-center gap-3">
                                <a href="#" data-scheme-id="<?= (int) $row['id'] ?>" data-article="<?= admin_e($row['article']) ?>" data-scheme="<?= admin_e($row['scheme']) ?>">Edit scheme</a>
                                <a href="#" class="text-danger" data-delete="<?= (int) $row['id'] ?>">Delete</a>
                            </span>
                        </td>
                    <?php } ?>
                </tr>
            <?php } ?>
        </tbody>
    </table>
</div>

<?php if ($view === 'deleted') { ?><p class="pg-note m-0">Deleted rows are hidden from the app and kept for your records. Adding or uploading the same article again creates a new row.</p><?php } ?>
<div class="pg-row">
    <p class="pg-note"><?= $total ? ($offset + 1) . '–' . min($offset + $limit, $total) . ' of ' . number_format($total) . ' rows' : '' ?></p>
    <?php if ($pages > 1) { ?>
        <nav class="pg-pager" aria-label="Pages">
            <a class="pg-btn pg-btn-sm <?= $page <= 1 ? 'disabled' : '' ?>" href="<?= admin_e(articles_link(array('page' => $page - 1))) ?>">Previous</a>
            <span class="pg-note align-self-center">Page <?= $page ?> of <?= $pages ?></span>
            <a class="pg-btn pg-btn-sm <?= $page >= $pages ? 'disabled' : '' ?>" href="<?= admin_e(articles_link(array('page' => $page + 1))) ?>">Next</a>
        </nav>
    <?php } ?>
</div>

<!-- Edit scheme -->
<div class="modal fade" id="schemeModal" tabindex="-1" aria-labelledby="schemeTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="schemeForm">
            <div class="modal-header border-0 pb-0">
                <h2 class="modal-title fs-5" id="schemeTitle">Edit scheme</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body d-flex flex-column gap-3">
                <input type="hidden" name="id" id="schemeId">
                <div><label class="pg-label" for="schemeArticle">Article</label><input class="pg-input" id="schemeArticle" readonly></div>
                <div>
                    <label class="pg-label" for="schemeSelect">Scheme</label>
                    <select class="pg-select form-select" name="scheme" id="schemeSelect" required>
                        <option value="">Select scheme</option>
                        <?php foreach ($schemes as $s) { ?><option value="<?= $s ?>"><?= $s ?></option><?php } ?>
                    </select>
                </div>
                <div class="pg-alert pg-alert-err" id="schemeError" style="display:none"></div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="pg-btn" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="pg-btn pg-btn-primary">Save</button>
            </div>
        </form>
    </div>
</div>

<!-- Add article -->
<div class="modal fade" id="addModal" tabindex="-1" aria-labelledby="addTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post" action="articleV2.php">
            <input type="hidden" name="action" value="add">
            <input type="hidden" name="csrf" value="<?= admin_e(admin_csrf()) ?>">
            <div class="modal-header border-0 pb-0">
                <h2 class="modal-title fs-5" id="addTitle">Add article</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body d-flex flex-column gap-3">
                <div><label class="pg-label" for="addArticle">Article (QR code text)</label><input class="pg-input" id="addArticle" name="article" required maxlength="100"></div>
                <div><label class="pg-label" for="addSize">Size</label><input class="pg-input" id="addSize" name="size" required maxlength="50"></div>
                <div>
                    <label class="pg-label" for="addScheme">Scheme</label>
                    <select class="pg-select form-select" id="addScheme" name="scheme" required>
                        <?php foreach ($schemes as $s) { ?><option value="<?= $s ?>"><?= $s ?></option><?php } ?>
                    </select>
                </div>
                <div class="pg-hint">Add one row per size of the article.</div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="pg-btn" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="pg-btn pg-btn-primary">Add article</button>
            </div>
        </form>
    </div>
</div>

<!-- Upload CSV -->
<div class="modal fade" id="uploadModal" tabindex="-1" aria-labelledby="uploadTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post" action="uploadsV2.php" enctype="multipart/form-data">
            <div class="modal-header border-0 pb-0">
                <h2 class="modal-title fs-5" id="uploadTitle">Upload articles</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body d-flex flex-column gap-3">
                <div>
                    <label class="pg-label" for="excelFile">CSV file</label>
                    <input class="form-control" type="file" id="excelFile" name="excelFile" accept=".csv" required>
                    <div class="pg-hint">Columns in this order, with a header row: Article, Size, Scheme. New rows are added; an article and size already in the list is skipped, and you get the list of skipped rows with the reason.</div>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="pg-btn" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="pg-btn pg-btn-primary">Upload</button>
            </div>
        </form>
    </div>
</div>
<!-- Delete one article / size -->
<div class="modal fade" id="deleteModal" tabindex="-1" aria-labelledby="deleteTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="deleteForm">
            <div class="modal-header border-0 pb-0">
                <h2 class="modal-title fs-5" id="deleteTitle">Delete article</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body d-flex flex-column gap-3">
                <p class="m-0 muted" id="deleteLoading">Checking where this article is used…</p>
                <div class="d-flex flex-column gap-3" id="deleteBody" style="display:none !important">
                    <div class="d-flex flex-column gap-2" role="radiogroup" aria-label="What to delete">
                        <label class="pg-check"><input type="radio" name="scope" value="size" checked> <span>Only size <strong id="deleteSize"></strong></span></label>
                        <label class="pg-check" id="deleteAllWrap"><input type="radio" name="scope" value="article"> <span>All <span id="deleteSizeCount"></span> sizes of this article (<span id="deleteSizeList"></span>)</span></label>
                    </div>
                    <p class="m-0" id="deleteImpact"></p>
                    <p class="m-0">The app will stop accepting new orders for it. Past orders keep their details. You can undo for 10 seconds, or restore it later from <em>Deleted</em>. Type <strong class="pg-mono" id="deleteCode"></strong> to confirm.</p>
                    <input class="pg-input" id="deleteConfirm" autocomplete="off" aria-label="Type the article code to confirm">
                </div>
                <input type="hidden" id="deleteId">
                <div class="pg-alert pg-alert-err" id="deleteError" style="display:none"></div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="pg-btn" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="pg-btn pg-btn-solid-danger" id="deleteGo" disabled>Delete</button>
            </div>
        </form>
    </div>
</div>

<!-- Delete selected rows -->
<div class="modal fade" id="bulkModal" tabindex="-1" aria-labelledby="bulkTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="bulkForm">
            <div class="modal-header border-0 pb-0">
                <h2 class="modal-title fs-5" id="bulkTitle">Delete selected rows</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body d-flex flex-column gap-3">
                <p class="m-0">This deletes <strong id="bulkWhat"></strong>. The app will stop accepting new orders for them. Past orders keep their details. You can undo for 10 seconds, or restore them later from <em>Deleted</em>. Type <strong>DELETE</strong> to confirm.</p>
                <input class="pg-input" id="bulkConfirm" autocomplete="off" aria-label="Type DELETE to confirm">
                <div class="pg-alert pg-alert-err" id="bulkError" style="display:none"></div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="pg-btn" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="pg-btn pg-btn-solid-danger" id="bulkGo" disabled>Delete</button>
            </div>
        </form>
    </div>
</div>
<div class="pg-alert pg-alert-err position-fixed bottom-0 end-0 m-3" id="pageError" style="display:none; z-index: 1080; max-width: 360px"></div>
<?php admin_footer(); ?>
<script>
    $(function () {
        var modal = new bootstrap.Modal('#schemeModal');
        $('[data-scheme-id]').on('click', function (e) {
            e.preventDefault();
            $('#schemeId').val($(this).data('scheme-id'));
            $('#schemeArticle').val($(this).data('article'));
            $('#schemeSelect').val($(this).data('scheme'));
            $('#schemeError').hide();
            modal.show();
        });
        $('#schemeForm').on('submit', function (e) {
            e.preventDefault();
            var id = $('#schemeId').val(), scheme = $('#schemeSelect').val();
            $.post('update_scheme.php', { id: id, scheme: scheme }, function (res) {
                if (res.status === 'success') {
                    $('#scheme-' + id).text(scheme);
                    $('[data-scheme-id="' + id + '"]').data('scheme', scheme);
                    modal.hide();
                } else {
                    $('#schemeError').text(res.message || 'Could not save.').show();
                }
            }, 'json').fail(function () { $('#schemeError').text('Could not save. Please try again.').show(); });
        });
        <?php if ($error) { ?>new bootstrap.Modal('#addModal').show();<?php } ?>

        var csrf = <?= json_encode($csrf) ?>;
        function selected() { return $('.row-check:checked').map(function () { return this.value; }).get(); }
        function syncBulk() {
            var n = selected().length, all = $('.row-check').length;
            $('#bulkCount').text(n + (n === 1 ? ' row' : ' rows') + ' selected');
            $('#bulkBar').toggle(n > 0);
            $('#selectAll').prop('checked', all > 0 && n === all).prop('indeterminate', n > 0 && n < all);
        }
        $('#selectAll').on('change', function () { $('.row-check').prop('checked', this.checked); syncBulk(); });
        $(document).on('change', '.row-check', syncBulk);
        $('#bulkClear').on('click', function () { $('.row-check').prop('checked', false); syncBulk(); });
        function showPageError(msg) { $('#pageError').text(msg).show(); setTimeout(function () { $('#pageError').fadeOut(); }, 6000); }

        // Delete one row or the whole article
        var deleteModal = new bootstrap.Modal('#deleteModal'), deleteCode = '';
        $('[data-delete]').on('click', function (e) {
            e.preventDefault();
            var id = $(this).data('delete');
            $('#deleteId').val(id);
            $('#deleteLoading').show();
            $('#deleteBody').attr('style', 'display:none !important');
            $('#deleteError').hide();
            $('#deleteConfirm').val('');
            $('#deleteGo').prop('disabled', true);
            $('input[name="scope"][value="size"]').prop('checked', true);
            deleteModal.show();
            $.post('articleAction.php', { op: 'info', id: id, csrf: csrf }, function (res) {
                if (!res || !res.ok) { $('#deleteLoading').hide(); $('#deleteError').text((res && res.message) || 'Could not load the article.').show(); return; }
                deleteCode = res.article;
                $('#deleteTitle').text('Delete ' + res.article);
                $('#deleteSize').text(res.size);
                $('#deleteSizeCount').text(res.sizes.length);
                $('#deleteSizeList').text(res.sizes.join(', '));
                $('#deleteAllWrap').toggle(res.sizes.length > 1);
                $('#deleteCode').text(res.article);
                var impact = res.orders ? (res.orders + (res.orders === 1 ? ' order uses' : ' orders use') + ' this article.') : 'No orders use this article yet.';
                if (res.running_orders) { impact += ' ' + res.running_orders + (res.running_orders === 1 ? ' customer has' : ' customers have') + ' it in the running event “' + res.running_event + '”; they can still open and change those orders.'; }
                $('#deleteImpact').text(impact);
                $('#deleteLoading').hide();
                $('#deleteBody').attr('style', '');
                $('#deleteConfirm').trigger('focus');
            }, 'json').fail(function () { $('#deleteLoading').hide(); $('#deleteError').text('Could not load the article. Please try again.').show(); });
        });
        $('#deleteConfirm').on('input', function () { $('#deleteGo').prop('disabled', !deleteCode || $(this).val().trim() !== deleteCode); });
        $('#deleteForm').on('submit', function (e) {
            e.preventDefault();
            if ($('#deleteGo').prop('disabled')) { return; }
            $('#deleteGo').prop('disabled', true);
            $.post('articleAction.php', { op: 'delete', id: $('#deleteId').val(), scope: $('input[name="scope"]:checked').val(), confirm: $('#deleteConfirm').val().trim(), csrf: csrf }, function (res) {
                if (res && res.ok) { location.reload(); }
                else { $('#deleteError').text((res && res.message) || 'Could not delete.').show(); $('#deleteGo').prop('disabled', false); }
            }, 'json').fail(function () { $('#deleteError').text('Could not delete. Please try again.').show(); $('#deleteGo').prop('disabled', false); });
        });

        // Delete selected rows
        var bulkModal = new bootstrap.Modal('#bulkModal');
        $('#bulkDelete').on('click', function () {
            var ids = selected(), arts = [];
            $('.row-check:checked').each(function () { var a = $(this).data('article') + ''; if (arts.indexOf(a) < 0) { arts.push(a); } });
            $('#bulkWhat').text(ids.length + (ids.length === 1 ? ' row' : ' rows') + ' (' + arts.slice(0, 5).join(', ') + (arts.length > 5 ? ', …' : '') + ')');
            $('#bulkConfirm').val('');
            $('#bulkGo').prop('disabled', true);
            $('#bulkError').hide();
            bulkModal.show();
        });
        $('#bulkConfirm').on('input', function () { $('#bulkGo').prop('disabled', $(this).val().trim() !== 'DELETE'); });
        $('#bulkForm').on('submit', function (e) {
            e.preventDefault();
            if ($('#bulkGo').prop('disabled')) { return; }
            $('#bulkGo').prop('disabled', true);
            $.post('articleAction.php', { op: 'bulk', ids: selected(), confirm: $('#bulkConfirm').val().trim(), csrf: csrf }, function (res) {
                if (res && res.ok) { location.reload(); }
                else { $('#bulkError').text((res && res.message) || 'Could not delete.').show(); $('#bulkGo').prop('disabled', false); }
            }, 'json').fail(function () { $('#bulkError').text('Could not delete. Please try again.').show(); $('#bulkGo').prop('disabled', false); });
        });

        // Restore (Deleted view)
        function restore(ids, btn) {
            $(btn).prop('disabled', true);
            $.post('articleAction.php', { op: 'restore', ids: ids, csrf: csrf }, function (res) {
                if (res && res.ok) { location.reload(); }
                else { showPageError((res && res.message) || 'Could not restore.'); $(btn).prop('disabled', false); }
            }, 'json').fail(function () { showPageError('Could not restore. Please try again.'); $(btn).prop('disabled', false); });
        }
        $('[data-restore]').on('click', function (e) { e.preventDefault(); restore([$(this).data('restore')], this); });
        $('#bulkRestore').on('click', function () { restore(selected(), this); });

        <?php if ($undo) { ?>
        pg.undo(<?= json_encode($undo['message']) ?>, <?= (int) $undo['seconds'] ?>, function (done) {
            $.post('articleAction.php', { op: 'undo', token: <?= json_encode($undo['token']) ?>, csrf: csrf }, function (res) {
                if (res && res.ok) { location.reload(); } else { done(false); showPageError((res && res.message) || 'Could not undo.'); }
            }, 'json').fail(function () { done(false); showPageError('Could not undo. Restore the rows from Deleted.'); });
        });
        <?php } ?>
    });
</script>
<?php admin_close(); ?>
