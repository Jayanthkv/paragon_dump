<?php
require_once("checkLogin.php");
require('../connection.php'); // $mysql = mysqli_connect(...)
require_once('_layout.php');
require_once('../lib/activity.php');
header('Content-Type: text/html; charset=utf-8');


// Handle AJAX
if (isset($_GET['action'])) {
    $action = $_GET['action'];

    // 🔍 Fetch users with pagination + search
    if ($action == 'getUsers') {
        $page   = isset($_GET['page']) ? (int)$_GET['page'] : 1;
        $limit  = 10;
        $offset = ($page - 1) * $limit;
        $search = $_GET['search'] ?? '';

        $where = '';
        if ($search != '') {
            $search = mysqli_real_escape_string($mysql, $search);
            $where = "WHERE name LIKE '%$search%' OR email LIKE '%$search%' OR mobile LIKE '%$search%'";
        }
        $query = "SELECT id, name, email, mobile, dealer, retailType, shop, town, user_type FROM user $where ORDER BY id DESC LIMIT $offset,$limit";

        $result = mysqli_query($mysql, $query);
        $users = [];
        while ($row = mysqli_fetch_assoc($result)) {
            $users[] = $row;
        }

        $totalRes = mysqli_query($mysql, "SELECT COUNT(*) as cnt FROM user $where");
        $total = mysqli_fetch_assoc($totalRes)['cnt'];

        echo json_encode(['users' => $users, 'total' => $total]);
        exit;
    }

    // 💾 Save user (create/update)
    if ($action == 'saveUser') {
        $id     = !empty($_POST['id']) ? (int) $_POST['id'] : null;
        $name   = mysqli_real_escape_string($mysql, $_POST['name']);
        $email  = mysqli_real_escape_string($mysql, $_POST['email']);
        $mobile = mysqli_real_escape_string($mysql, $_POST['mobile']);
        $dealer = mysqli_real_escape_string($mysql, $_POST['dealer'] ?? '');
        $retailType = mysqli_real_escape_string($mysql, $_POST['retailType']);
        $shop   = mysqli_real_escape_string($mysql, $_POST['shop']);
        $town   = mysqli_real_escape_string($mysql, $_POST['town']);
        $user_type = mysqli_real_escape_string($mysql, $_POST['user_type'] ?? 'user');

        $userFields = array('name' => $_POST['name'], 'email' => $_POST['email'], 'mobile' => $_POST['mobile'], 'dealer' => $_POST['dealer'] ?? '',
            'retailType' => $_POST['retailType'], 'shop' => $_POST['shop'], 'town' => $_POST['town'], 'user_type' => $_POST['user_type'] ?? 'user');
        if ($id) {
            $beforeUser = mysqli_fetch_assoc(mysqli_query($mysql, "SELECT name, email, mobile, dealer, retailType, shop, town, user_type FROM user WHERE id = $id"));
            // Update user
            $sql = "UPDATE user SET 
                    name='$name', email='$email', mobile='$mobile',
                    dealer='$dealer', retailType='$retailType', shop='$shop', town='$town', user_type='$user_type'
                    WHERE id=$id";
            if (mysqli_query($mysql, $sql)) {
                activity_log($mysql, 'user.update', 'user', $userFields['mobile'], 'Changed user ' . $userFields['name'] . ' (' . $userFields['mobile'] . ')',
                    array('id' => $id, 'before' => $beforeUser, 'after' => $userFields));
            }
        } else {
            // Create new user
            $password = !empty($_POST['password']) ? password_hash($_POST['password'], PASSWORD_DEFAULT) : null;
            $created_at = time();
            $actual_date = date('Y-m-d');
            $sql = "INSERT INTO user 
                    (name,email,mobile,dealer,retailType,shop,town,password,actual_date,created_at,user_type) 
                    VALUES 
                    ('$name','$email','$mobile','$dealer','$retailType','$shop','$town','$password','$actual_date','$created_at','$user_type')";
            if (mysqli_query($mysql, $sql)) {
                activity_log($mysql, 'user.create', 'user', $userFields['mobile'], 'Added user ' . $userFields['name'] . ' (' . $userFields['mobile'] . ')',
                    array('id' => (int) mysqli_insert_id($mysql), 'after' => $userFields));
            }
        }

        echo json_encode(['status' => true]);
        exit;
    }

    // ❌ Delete user
    if ($action == 'deleteUser') {
        $id = (int)$_POST['id'];
        $beforeUser = mysqli_fetch_assoc(mysqli_query($mysql, "SELECT id, name, email, mobile, dealer, retailType, shop, town, user_type, actual_date FROM user WHERE id = $id"));
        if (mysqli_query($mysql, "DELETE FROM user WHERE id=$id") && $beforeUser && mysqli_affected_rows($mysql) > 0) {
            activity_log($mysql, 'user.delete', 'user', $beforeUser['mobile'], 'Deleted user ' . $beforeUser['name'] . ' (' . $beforeUser['mobile'] . ')',
                array('before' => $beforeUser));
        }
        echo json_encode(['status' => true]);
        exit;
    }

    // 🔑 Reset password
    if ($action == 'resetPassword') {
        $id = (int)$_POST['id'];
        $newPass = password_hash("123456", PASSWORD_DEFAULT);
        if (mysqli_query($mysql, "UPDATE user SET password='$newPass' WHERE id=$id")) {
            $u = mysqli_fetch_assoc(mysqli_query($mysql, "SELECT name, mobile FROM user WHERE id = $id"));
            if ($u) {
                activity_log($mysql, 'user.password_reset', 'user', $u['mobile'], 'Reset password of ' . $u['name'] . ' (' . $u['mobile'] . ') to the default', array('id' => $id));
            }
        }
        echo json_encode(['status' => true, 'message' => 'Password reset to 123456']);
        exit;
    }

    // 📤 Export Users to CSV
    if ($action == 'exportCSV') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=users_export.csv');

        $output = fopen('php://output', 'w');

        // CSV column headers
        fputcsv($output, ['ID', 'Name', 'Email', 'Mobile', 'Dealer', 'Retail Type', 'Shop', 'Town', 'User Type', 'Created At']);

        $query = "SELECT id, name, email, mobile, dealer, retailType, shop, town, user_type, FROM_UNIXTIME(created_at) as created_at FROM user";
        $result = mysqli_query($mysql, $query);

        while ($row = mysqli_fetch_assoc($result)) {
            fputcsv($output, $row);
        }

        fclose($output);
        exit;
    }
}
admin_header($mysql, 'users', 'Users', 'People who can sign in to the app');
?>
<div class="pg-row">
    <div class="pg-gap">
        <label class="visually-hidden" for="search">Search users</label>
        <input type="search" id="search" class="pg-input pg-search" placeholder="Search name, email or mobile">
    </div>
    <div class="pg-gap">
        <a class="pg-btn" href="createUsers.php?action=exportCSV">Export users</a>
        <button type="button" class="pg-btn pg-btn-primary" id="addUser">+ Add user</button>
    </div>
</div>

<div class="pg-card pg-table-wrap">
    <table class="pg-table" style="min-width: 760px">
        <thead>
            <tr>
                <th scope="col" style="width: 24%">Name</th>
                <th scope="col" style="width: 14%">Mobile</th>
                <th scope="col" style="width: 22%">Dealer / shop</th>
                <th scope="col" style="width: 12%">Town</th>
                <th scope="col" style="width: 8%">Type</th>
                <th scope="col" class="end" style="width: 20%">Actions</th>
            </tr>
        </thead>
        <tbody id="userRows"><tr><td colspan="6" class="pg-empty"><span class="pg-spin" aria-hidden="true"></span> Loading users…</td></tr></tbody>
    </table>
</div>
<div class="pg-row">
    <p class="pg-note" id="userCount"></p>
    <nav class="pg-pager" id="pagination" aria-label="Pages"></nav>
</div>

<!-- Add / edit user -->
<div class="modal fade" id="userModal" tabindex="-1" aria-labelledby="userTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form class="modal-content" id="userForm">
            <div class="modal-header border-0 pb-0">
                <h2 class="modal-title fs-5" id="userTitle">Add user</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="id" id="userId">
                <div class="row g-3">
                    <div class="col-md-6"><label class="pg-label" for="name">Name</label><input type="text" name="name" id="name" class="pg-input" required></div>
                    <div class="col-md-6"><label class="pg-label" for="mobile">Mobile</label><input type="text" name="mobile" id="mobile" class="pg-input" inputmode="numeric" required></div>
                    <div class="col-md-6"><label class="pg-label" for="email">Email</label><input type="email" name="email" id="email" class="pg-input" required></div>
                    <div class="col-md-6"><label class="pg-label" for="dealer">Dealer / depot</label><input type="text" name="dealer" id="dealer" class="pg-input" required></div>
                    <div class="col-md-6"><label class="pg-label" for="shop">Shop</label><input type="text" name="shop" id="shop" class="pg-input" required></div>
                    <div class="col-md-6"><label class="pg-label" for="town">Town</label><input type="text" name="town" id="town" class="pg-input" required></div>
                    <div class="col-md-6"><label class="pg-label" for="retailType">Retail type</label>
                        <select name="retailType" id="retailType" class="pg-select form-select"><option value="Retail">Retail</option><option value="Dealer">Dealer</option></select></div>
                    <div class="col-md-6"><label class="pg-label" for="user_type">Access</label>
                        <select name="user_type" id="user_type" class="pg-select form-select"><option value="user">App user</option><option value="admin">Admin</option></select></div>
                    <div class="col-md-6" id="passwordRow"><label class="pg-label" for="password">Password</label><input type="password" name="password" id="password" class="pg-input" autocomplete="new-password"></div>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="pg-btn" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="pg-btn pg-btn-primary">Save</button>
            </div>
        </form>
    </div>
</div>
<?php admin_footer(); ?>
<script>
    $(function () {
        var currentPage = 1;
        var userModal = new bootstrap.Modal('#userModal');
        var usersById = {};

        function loadUsers(page) {
            page = page || 1;
            $.get('createUsers.php', { action: 'getUsers', page: page, search: $('#search').val() }, function (res) {
                var data = typeof res === 'string' ? JSON.parse(res) : res;
                var e = pg.esc;
                usersById = {};
                var html = data.users.map(function (u) {
                    usersById[u.id] = u;
                    return '<tr>' +
                        '<td><div class="fw-medium">' + e(u.name) + '</div><div class="muted" style="font-size:12px">' + e(u.email) + '</div></td>' +
                        '<td class="pg-mono">' + e(u.mobile) + '</td>' +
                        '<td>' + e(u.dealer) + '<div class="muted" style="font-size:12px">' + e(u.shop) + (u.retailType ? ' · ' + e(u.retailType) : '') + '</div></td>' +
                        '<td class="muted">' + e(u.town) + '</td>' +
                        '<td><span class="pg-chip ' + (u.user_type === 'admin' ? 'admin' : '') + '">' + (u.user_type === 'admin' ? 'Admin' : 'User') + '</span></td>' +
                        '<td class="end"><span class="d-inline-flex gap-3">' +
                        '<a href="#" data-edit="' + e(u.id) + '">Edit</a>' +
                        '<a href="#" data-reset="' + e(u.id) + '">Reset password</a>' +
                        '<a href="#" class="text-danger" data-del="' + e(u.id) + '">Delete</a>' +
                        '</span></td></tr>';
                }).join('');
                $('#userRows').html(html || '<tr><td colspan="6" class="pg-empty">No users match.</td></tr>');
                var total = +data.total, pages = Math.max(1, Math.ceil(total / 10));
                $('#userCount').text(total ? ((page - 1) * 10 + 1) + '–' + Math.min(page * 10, total) + ' of ' + total + ' users' : '');
                $('#pagination').html(pages > 1 ?
                    '<button type="button" class="pg-btn pg-btn-sm" data-page="' + (page - 1) + '"' + (page <= 1 ? ' disabled' : '') + '>Previous</button>' +
                    '<span class="pg-note align-self-center">Page ' + page + ' of ' + pages + '</span>' +
                    '<button type="button" class="pg-btn pg-btn-sm" data-page="' + (page + 1) + '"' + (page >= pages ? ' disabled' : '') + '>Next</button>' : '');
                currentPage = page;
            });
        }

        $('#addUser').on('click', function () {
            $('#userForm')[0].reset();
            $('#userId').val('');
            $('#userTitle').text('Add user');
            $('#passwordRow').show();
            userModal.show();
        });
        $('#userRows').on('click', '[data-edit]', function (ev) {
            ev.preventDefault();
            var u = usersById[$(this).data('edit')];
            $('#userForm')[0].reset();
            $('#userTitle').text('Edit user');
            $('#userId').val(u.id);
            $('#name').val(u.name); $('#email').val(u.email); $('#mobile').val(u.mobile);
            $('#dealer').val(u.dealer || ''); $('#shop').val(u.shop); $('#town').val(u.town);
            $('#retailType').val(u.retailType || 'Retail'); $('#user_type').val(u.user_type || 'user');
            $('#passwordRow').hide();
            userModal.show();
        });
        $('#userRows').on('click', '[data-del]', function (ev) {
            ev.preventDefault();
            if (confirm('Delete this user?')) $.post('createUsers.php?action=deleteUser', { id: $(this).data('del') }, function () { loadUsers(currentPage); });
        });
        $('#userRows').on('click', '[data-reset]', function (ev) {
            ev.preventDefault();
            if (confirm('Reset this user\'s password to 123456?')) $.post('createUsers.php?action=resetPassword', { id: $(this).data('reset') }, function (res) { alert(JSON.parse(res).message); });
        });
        $('#pagination').on('click', '[data-page]', function () { loadUsers(+$(this).data('page')); });
        $('#userForm').on('submit', function (ev) {
            ev.preventDefault();
            $.post('createUsers.php?action=saveUser', $(this).serialize(), function () { userModal.hide(); loadUsers(currentPage); });
        });
        var t;
        $('#search').on('input', function () { clearTimeout(t); t = setTimeout(function () { loadUsers(1); }, 250); });
        loadUsers(1);
    });
</script>
<?php admin_close(); ?>
