<?php
require_once("checkLogin.php");
require('../connection.php');
require_once('../lib/activity.php');
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = intval($_POST['id']);
    $scheme = mysqli_real_escape_string($mysql, $_POST['scheme']);

    $allowedSchemes = ['Scheme 1', 'Scheme 2', 'Scheme 3', 'Scheme 4'];

    if (!in_array($scheme, $allowedSchemes)) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid scheme']);
        exit;
    }

    $before = mysqli_fetch_assoc(mysqli_query($mysql, "SELECT * FROM dumpv2 WHERE id = $id AND deleted_at IS NULL LIMIT 1"));
    if (!$before) {
        echo json_encode(['status' => 'error', 'message' => 'This article no longer exists. Reload the page.']);
        exit;
    }
    $query = "UPDATE dumpv2 SET scheme = '$scheme' WHERE id = $id AND deleted_at IS NULL";
    $result = mysqli_query($mysql, $query);

    if ($result) {
        if ($before['scheme'] !== $_POST['scheme']) {
            activity_log($mysql, 'article.scheme', 'article', $before['article'],
                'Changed scheme of ' . $before['article'] . ' (' . $before['size'] . '): ' . $before['scheme'] . ' -> ' . $_POST['scheme'],
                array('id' => $id, 'size' => $before['size'], 'before' => $before['scheme'], 'after' => $_POST['scheme']));
        }
        echo json_encode(['status' => 'success']);
    } else {
        echo json_encode(['status' => 'error', 'message' => mysqli_error($mysql)]);
    }
}
