<?php
$host = 'localhost';
$user = 'root'; // Change if needed
$pass = ''; // Change if needed
$db = 'ticketing_gourmet'; // Change to your actual database name

function connection() {
    global $host, $user, $pass, $db;
    $con = new mysqli($host, $user, $pass, $db);
    if ($con->connect_error) {
        die("Connection failed: " . $con->connect_error);
    }
    return $con;
}
?>
