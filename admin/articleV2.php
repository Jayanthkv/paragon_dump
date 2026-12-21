<?php
require_once("checkLogin.php");
require('../connection.php');
require_once('_layout.php');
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
    } else {
        $ok = mysqli_query($mysql, "INSERT INTO dumpv2 (article, size, scheme) VALUES ("
            . events_q($mysql, $article) . ", " . events_q($mysql, $size) . ", " . events_q($mysql, $scheme) . ")");
        if ($ok) {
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

$limitArr = array(10, 50, 100, 200, 500);
$limit = in_array((int) ($_GET['limit'] ?? 50), $limitArr, true) ? (int) ($_GET['limit'] ?? 50) : 50;
$order = (isset($_GET['order']) && $_GET['order'] === 'DESC') ? 'DESC' : 'ASC';
$search = trim((string) ($_GET['q'] ?? ''));
$where = $search !== '' ? "WHERE article LIKE '%" . mysqli_real_escape_string($mysql, addcslashes($search, '%_')) . "%'" : '';
$total = (int) mysqli_fetch_row(mysqli_query($mysql, "SELECT COUNT(*) FROM dumpv2 $where"))[0];
$pages = max(1, (int) ceil($total / $limit));
$page = min(max(1, (int) ($_GET['page'] ?? 1)), $pages);
$offset = ($page - 1) * $limit;
$result = mysqli_query($mysql, "SELECT * FROM dumpv2 $where ORDER BY article $order, id $order LIMIT $offset, $limit");

function articles_link($over = array())
{
    global $search, $limit, $order, $page;
    $q = array_merge(array('q' => $search !== '' ? $search : null, 'limit' => $limit !== 50 ? $limit : null, 'order' => $order === 'DESC' ? 'DESC' : null, 'page' => $page > 1 ? $page : null), $over);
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
        <a class="pg-btn" href="export_csv.php">Export CSV</a>
        <button type="button" class="pg-btn" data-bs-toggle="modal" data-bs-target="#uploadModal">Upload CSV</button>
        <button type="button" class="pg-btn pg-btn-primary" data-bs-toggle="modal" data-bs-target="#addModal">+ Add article</button>
    </div>
</div>

<div class="pg-card pg-table-wrap">
    <table class="pg-table" style="min-width: 640px">
        <thead>
            <tr>
                <th scope="col" style="width: 30%">Article</th>
                <th scope="col" style="width: 16%">QR code</th>
                <th scope="col" style="width: 16%">Size</th>
                <th scope="col" style="width: 22%">Scheme</th>
                <th scope="col" class="end" style="width: 16%">Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$total) { ?>
                <tr><td colspan="5" class="pg-empty"><?= $search !== '' ? 'No articles match your search.' : 'No articles yet. Upload a CSV or add one.' ?></td></tr>
            <?php } ?>
            <?php while ($result && ($row = mysqli_fetch_assoc($result))) { ?>
                <tr>
                    <td class="fw-medium pg-mono" style="font-size: 14px"><?= admin_e($row['article']) ?></td>
                    <td><img src="https://api.qrserver.com/v1/create-qr-code/?size=44x44&amp;data=<?= admin_e(urlencode($row['article'])) ?>" width="44" height="44" alt="QR for <?= admin_e($row['article']) ?>" loading="lazy"></td>
                    <td class="muted"><?= admin_e($row['size']) ?></td>
                    <td id="scheme-<?= (int) $row['id'] ?>"><?= admin_e($row['scheme']) ?></td>
                    <td class="end"><a href="#" data-scheme-id="<?= (int) $row['id'] ?>" data-article="<?= admin_e($row['article']) ?>" data-scheme="<?= admin_e($row['scheme']) ?>">Edit scheme</a></td>
                </tr>
            <?php } ?>
        </tbody>
    </table>
</div>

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
                    <div class="pg-hint">Columns in this order, with a header row: Article, Size, Scheme. Rows are added to the list.</div>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="pg-btn" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="pg-btn pg-btn-primary">Upload</button>
            </div>
        </form>
    </div>
</div>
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
    });
</script>
<?php admin_close(); ?>
