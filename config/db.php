<?php
$host = "localhost";
$username = "root";
$password = "1234";
$database = "nicoz_dairy";

$conn = mysqli_connect($host, $username, $password, $database);

if (!$conn) {
    die("Database connection failed: " . mysqli_connect_error());
}

mysqli_set_charset($conn, "utf8mb4");

define("BASE_URL", "/nicoz-dairy-system/");
define("APP_NAME", "Nicoz Dairy Management System");
?>
