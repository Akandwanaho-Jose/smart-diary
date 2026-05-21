<?php
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/auth.php";
require_once __DIR__ . "/functions.php";
require_once __DIR__ . "/module_configs.php";

$config = module_config($moduleKey, $conn);
if (!$config) {
    die("Invalid module.");
}

$id = isset($_GET["id"]) ? (int)$_GET["id"] : 0;
if ($id <= 0) {
    set_flash("error", "Invalid record selected.");
    redirect_to($config["view"]);
}

if ($config["table"] === "users" && $id === (int)($_SESSION["user_id"] ?? 0)) {
    set_flash("error", "You cannot delete the user account you are currently using.");
    redirect_to($config["view"]);
}

$record = null;
if (!empty($config["delete_blockers"])) {
    $record = db_one($conn, "SELECT * FROM {$config["table"]} WHERE {$config["id"]} = ?", "i", [$id]);
    if (!$record) {
        set_flash("error", "Record was not found.");
        redirect_to($config["view"]);
    }
}

foreach (($config["delete_blockers"] ?? []) as $blocker) {
    $field = $blocker["field"];
    $value = $record[$field] ?? "";
    $count = db_one($conn, $blocker["sql"], "s", [$value]);
    if ((int)($count["total"] ?? 0) > 0) {
        set_flash("error", $blocker["message"]);
        redirect_to($config["view"]);
    }
}

if (db_exec($conn, "DELETE FROM {$config["table"]} WHERE {$config["id"]} = ?", "i", [$id])) {
    set_flash("success", "Record deleted successfully.");
} else {
    set_flash("error", "Record could not be deleted because it is linked to other records.");
}
redirect_to($config["view"]);
?>
