<?php
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../includes/auth.php";
require_once __DIR__ . "/../includes/functions.php";

$id = isset($_GET["id"]) ? "?id=" . (int)$_GET["id"] : "";
redirect_to("collection_centres/delete_centre.php" . $id);
?>
