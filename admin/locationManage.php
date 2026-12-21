<?php
// The server page is now the Reports page, with this server picked.
require_once("checkLogin.php");
header('Location: reports.php' . (isset($_GET['id']) ? '?server=' . (int) $_GET['id'] : ''));
exit;
