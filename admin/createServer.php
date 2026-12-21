<?php
// Adding a server now happens in a dialog on the Overview page.
require_once("checkLogin.php");
header('Location: index.php?add=1');
exit;
