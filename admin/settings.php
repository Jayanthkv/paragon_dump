<?php
require_once("checkLogin.php");
require('../connection.php');
require_once('_layout.php');
require_once('../lib/activity.php');
header("Content-Type: text/html; charset=utf-8");

$notice = '';
$errors = array('app' => '', 'general' => '', 'password' => '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form = $_POST['form'] ?? '';
    if (!admin_csrf_ok($_POST['csrf'] ?? '')) {
        $errors[isset($errors[$form]) ? $form : 'app'] = 'Your session expired. Reload the page and try again.';
    } elseif ($form === 'app') {
        $version = trim((string) ($_POST['app_version'] ?? ''));
        $url = trim((string) ($_POST['app_update_url'] ?? ''));
        $whatsNew = trim((string) ($_POST['whats_new'] ?? ''));
        if (!preg_match('/^\d+(\.\d+){0,3}$/', $version)) {
            $errors['app'] = 'Enter the version as numbers with dots, like 3.1.0.';
        } elseif ($url === '') {
            $errors['app'] = 'Enter the download link.';
        } else {
            // app_update: yes = ask phones on older versions to update, no = don't ask,
            // false = out of service (the app stays on its start screen).
            $appUpdate = !empty($_POST['out_of_service']) ? 'false' : (!empty($_POST['show_prompt']) ? 'yes' : 'no');
            $need = !empty($_POST['force_update']) ? 'yes' : 'no';
            $beforeSettings = events_one($mysql, 'SELECT app_version, app_update, app_update_need, app_update_url, whats_new FROM app_settings WHERE id = 1');
            $ok = mysqli_query($mysql, "UPDATE app_settings SET app_version = " . events_q($mysql, $version)
                . ", app_update = " . events_q($mysql, $appUpdate) . ", app_update_need = " . events_q($mysql, $need)
                . ", app_update_url = " . events_q($mysql, $url) . ", whats_new = " . events_q($mysql, $whatsNew) . " WHERE id = 1");
            if ($ok) {
                $afterSettings = array('app_version' => $version, 'app_update' => $appUpdate, 'app_update_need' => $need, 'app_update_url' => $url, 'whats_new' => $whatsNew);
                $changed = array();
                foreach ($afterSettings as $k => $val) {
                    if (!$beforeSettings || (string) $beforeSettings[$k] !== (string) $val) {
                        $changed[] = $k;
                    }
                }
                if ($changed) {
                    activity_log($mysql, 'settings.app_update', 'settings', 'app_update',
                        'Changed app update settings: version ' . $version . ', ' . ($appUpdate === 'false' ? 'OUT OF SERVICE' : ($appUpdate === 'yes' ? 'prompt on' : 'prompt off')) . ', force ' . $need,
                        array('changed' => $changed, 'before' => $beforeSettings, 'after' => $afterSettings));
                }
                $_SESSION['settings_notice'] = 'App update settings saved.';
                header('Location: settings.php');
                exit;
            }
            $errors['app'] = 'Could not save the settings.';
        }
    } elseif ($form === 'general') {
        $name = trim((string) ($_POST['app_name'] ?? ''));
        if ($name === '') {
            $errors['general'] = 'Enter the app name.';
        } elseif (($oldName = events_one($mysql, 'SELECT app_name FROM app_settings WHERE id = 1')) !== false
            && mysqli_query($mysql, "UPDATE app_settings SET app_name = " . events_q($mysql, $name) . " WHERE id = 1")) {
            if (!$oldName || $oldName['app_name'] !== $name) {
                activity_log($mysql, 'settings.app_name', 'settings', 'app_name', 'Changed app name to ' . $name,
                    array('before' => $oldName ? $oldName['app_name'] : null, 'after' => $name));
            }
            $_SESSION['settings_notice'] = 'App name saved.';
            header('Location: settings.php');
            exit;
        } else {
            $errors['general'] = 'Could not save the app name.';
        }
    } elseif ($form === 'password') {
        $adminId = (int) ($_SESSION['admin_id'] ?? 0);
        $current = (string) ($_POST['current_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');
        $me = $adminId ? events_one($mysql, "SELECT id, password FROM user WHERE id = $adminId AND user_type = 'admin' LIMIT 1") : null;
        if (!$me) {
            $errors['password'] = 'Log out and sign in again, then change your password.';
        } elseif (!password_verify($current, $me['password'])) {
            $errors['password'] = 'Your current password is wrong.';
        } elseif (strlen($new) < 8) {
            $errors['password'] = 'Use at least 8 characters for the new password.';
        } elseif ($new !== (string) ($_POST['confirm_password'] ?? '')) {
            $errors['password'] = 'The two new passwords don\'t match.';
        } elseif (mysqli_query($mysql, "UPDATE user SET password = " . events_q($mysql, password_hash($new, PASSWORD_DEFAULT)) . " WHERE id = $adminId")) {
            activity_log($mysql, 'settings.password', 'settings', 'password', 'Changed own admin password');
            $_SESSION['settings_notice'] = 'Your password has been changed.';
            header('Location: settings.php');
            exit;
        } else {
            $errors['password'] = 'Could not change the password.';
        }
    }
}
if (!empty($_SESSION['settings_notice'])) {
    $notice = $_SESSION['settings_notice'];
    unset($_SESSION['settings_notice']);
}

$data = events_one($mysql, 'SELECT * FROM app_settings WHERE id = 1') ?: array();
$csrf = admin_csrf();
// After a failed save, keep what was typed.
$v = function ($key, $postKey = null) use ($data) {
    $postKey = $postKey ?: $key;
    return $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST[$postKey]) ? $_POST[$postKey] : ($data[$key] ?? '');
};
$appUpdate = $data['app_update'] ?? 'no';

admin_header($mysql, 'settings', 'App settings', 'Version control and forced update for the Android app');
?>
<?php if ($notice) { ?><div class="pg-alert pg-alert-ok"><?= admin_e($notice) ?></div><?php } ?>

<div class="row g-3 align-items-start">
    <div class="col-lg-6">
        <form class="pg-card pg-pad d-flex flex-column gap-3" method="post" action="settings.php" aria-labelledby="appUpdateTitle">
            <input type="hidden" name="form" value="app">
            <input type="hidden" name="csrf" value="<?= admin_e($csrf) ?>">
            <h2 class="pg-h2" style="font-size: 17px" id="appUpdateTitle">App update</h2>
            <?php if ($errors['app']) { ?><div class="pg-alert pg-alert-err"><?= admin_e($errors['app']) ?></div><?php } ?>
            <div>
                <label class="pg-label" for="app_version">Latest app version</label>
                <input class="pg-input" id="app_version" name="app_version" value="<?= admin_e($v('app_version')) ?>" required>
                <p class="pg-note mt-2">Phones on an older version are asked to update. Phones on this version or newer are not.</p>
            </div>
            <label class="pg-check"><input type="checkbox" name="show_prompt" id="show_prompt" <?= $appUpdate === 'yes' ? 'checked' : '' ?>> Show update prompt</label>
            <label class="pg-check"><input type="checkbox" name="force_update" id="force_update" <?= ($data['app_update_need'] ?? '') === 'yes' ? 'checked' : '' ?>> Force update (block the app until updated)</label>
            <label class="pg-check"><input type="checkbox" name="out_of_service" id="out_of_service" <?= $appUpdate === 'false' ? 'checked' : '' ?>> Out of service (the app stays on its start screen)</label>
            <div>
                <label class="pg-label" for="app_update_url">Download link</label>
                <input class="pg-input" id="app_update_url" name="app_update_url" value="<?= admin_e($v('app_update_url')) ?>" required>
            </div>
            <div>
                <label class="pg-label" for="whats_new">What's new</label>
                <textarea class="pg-input" id="whats_new" name="whats_new" rows="3"><?= admin_e($v('whats_new')) ?></textarea>
            </div>
            <div class="d-flex justify-content-end"><button type="submit" class="pg-btn pg-btn-primary">Save changes</button></div>
        </form>
    </div>
    <div class="col-lg-6 d-flex flex-column gap-3">
        <form class="pg-card pg-pad d-flex flex-column gap-3" method="post" action="settings.php" aria-labelledby="generalTitle">
            <input type="hidden" name="form" value="general">
            <input type="hidden" name="csrf" value="<?= admin_e($csrf) ?>">
            <h2 class="pg-h2" style="font-size: 17px" id="generalTitle">General</h2>
            <?php if ($errors['general']) { ?><div class="pg-alert pg-alert-err"><?= admin_e($errors['general']) ?></div><?php } ?>
            <div>
                <label class="pg-label" for="app_name">App name</label>
                <input class="pg-input" id="app_name" name="app_name" value="<?= admin_e($v('app_name')) ?>" required>
            </div>
            <div class="d-flex justify-content-end"><button type="submit" class="pg-btn pg-btn-primary">Save changes</button></div>
        </form>
        <form class="pg-card pg-pad d-flex flex-column gap-3" method="post" action="settings.php" aria-labelledby="passwordTitle">
            <input type="hidden" name="form" value="password">
            <input type="hidden" name="csrf" value="<?= admin_e($csrf) ?>">
            <h2 class="pg-h2" style="font-size: 17px" id="passwordTitle">Admin password</h2>
            <?php if ($errors['password']) { ?><div class="pg-alert pg-alert-err"><?= admin_e($errors['password']) ?></div><?php } ?>
            <div>
                <label class="pg-label" for="current_password">Current password</label>
                <input class="pg-input" type="password" id="current_password" name="current_password" autocomplete="current-password" required>
            </div>
            <div class="row g-2">
                <div class="col-sm-6"><label class="pg-label" for="new_password">New password</label><input class="pg-input" type="password" id="new_password" name="new_password" autocomplete="new-password" minlength="8" required></div>
                <div class="col-sm-6"><label class="pg-label" for="confirm_password">Repeat new password</label><input class="pg-input" type="password" id="confirm_password" name="confirm_password" autocomplete="new-password" minlength="8" required></div>
            </div>
            <div class="d-flex justify-content-end"><button type="submit" class="pg-btn pg-btn-primary">Change password</button></div>
        </form>
    </div>
</div>
<?php admin_footer(); ?>
<?php admin_close(); ?>
