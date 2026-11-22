
<?php

$db_host = "localhost";
$db_user = "root";
$db_pass = "";
$db_name = "school_lost_found_portal";

$conn = mysqli_connect(
    $db_host,
    $db_user,
    $db_pass,
    $db_name
);

if (!$conn) {
    error_log("Database connection failed: " . mysqli_connect_error());
    die("Unable to connect to the database. Please try again later.");
}

mysqli_set_charset($conn, "utf8mb4");

?>
