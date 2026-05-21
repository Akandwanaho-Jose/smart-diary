<?php
session_start();
$_SESSION = [];
session_destroy();
header("Location: /nicoz-dairy-system/login.php");
exit;
?>
