<?php
// Shared page frame for the admin panel: sidebar, header and the "Running now" badge.
// Each page calls admin_header(), prints its content, then admin_footer() and its own scripts,
// then admin_close().
require_once(__DIR__ . '/../lib/events.php');

if (!function_exists('admin_e')) {
    function admin_e($v)
    {
        return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    }
}

/** One CSRF token per session for the admin's own forms. */
function admin_csrf()
{
    if (empty($_SESSION['admin_csrf'])) {
        $_SESSION['admin_csrf'] = bin2hex(function_exists('random_bytes') ? random_bytes(16) : openssl_random_pseudo_bytes(16));
    }
    return $_SESSION['admin_csrf'];
}

function admin_csrf_ok($token)
{
    return !empty($_SESSION['admin_csrf']) && hash_equals($_SESSION['admin_csrf'], (string) $token);
}

/** "05 Jan 2027, 9:00 AM" */
function admin_dt($v)
{
    $t = strtotime((string) $v);
    return $t ? date('d M Y, g:i A', $t) : '-';
}

/** CSS class for an event status chip. */
function admin_chip_class($status)
{
    $map = array('Running' => 'running', 'Upcoming' => 'upcoming', 'Legacy' => 'legacy');
    return isset($map[$status]) ? $map[$status] : '';
}

function admin_header($mysql, $active, $title, $subtitle)
{
    $nav = array(
        'overview' => array('index.php', 'Overview'),
        'events' => array('events.php', 'Events'),
        'reports' => array('reports.php', 'Reports'),
        'articles' => array('articleV2.php', 'Articles'),
        'users' => array('createUsers.php', 'Users'),
        'settings' => array('settings.php', 'App settings'),
        'activity' => array('activity.php', 'Activity log'),
    );
    $running = getActiveEvent($mysql);
    $who = !empty($_SESSION['admin_name']) ? $_SESSION['admin_name'] : 'admin';
    $initials = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $who), 0, 2)) ?: 'AD';
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?= admin_e($title) ?> | Paragon admin</title>
    <link rel="icon" href="seeklogo.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link href="assets/admin.css?v=4" rel="stylesheet">
</head>

<body class="pg">
    <div class="pg-shell">
        <nav class="pg-side" aria-label="Admin">
            <a class="pg-brand" href="index.php">
                <span class="pg-logo">P</span>
                <span><span class="pg-brand-name">Paragon</span><span class="pg-brand-sub">Admin console</span></span>
            </a>
            <div class="pg-nav">
                <?php foreach ($nav as $key => $item) { ?>
                    <a href="<?= $item[0] ?>" class="<?= $key === $active ? 'active' : '' ?>" <?= $key === $active ? 'aria-current="page"' : '' ?>><?= $item[1] ?></a>
                <?php } ?>
            </div>
            <div class="pg-me">
                <span class="pg-avatar" aria-hidden="true"><?= admin_e($initials) ?></span>
                <span><span class="pg-me-name"><?= admin_e($who) ?></span><a href="logout.php">Log out</a></span>
            </div>
        </nav>
        <main class="pg-main">
            <header class="pg-head">
                <div>
                    <h1 class="pg-title"><?= admin_e($title) ?></h1>
                    <p class="pg-sub"><?= admin_e($subtitle) ?></p>
                </div>
                <div class="pg-head-badges">
                    <?php if ($running) { ?>
                        <span class="pg-live">Running now: <?= admin_e($running['name']) ?><?= $running['location_name'] !== null ? ' · ' . admin_e($running['location_name']) : '' ?></span>
                    <?php } else { ?>
                        <span class="pg-idle">No event running</span>
                    <?php } ?>
                </div>
            </header>
<?php
}

function admin_footer()
{
?>
        </main>
    </div>
    <script src="https://ajax.googleapis.com/ajax/libs/jquery/3.6.1/jquery.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
    <script src="assets/admin.js?v=2"></script>
<?php
}

function admin_close()
{
    echo "\n</body>\n\n</html>\n";
}
