
<?php
session_start();

$_SESSION = [];

session_destroy();

header("Location: ../front-end/login.html?status=logout");
exit();
?>
