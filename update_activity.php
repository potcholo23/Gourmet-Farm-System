<?php
require_once 'connections.php';
$con = connection();

session_start();

if (!isset($_SESSION['UserID'])) {
    header('HTTP/1.1 401 Unauthorized');
    exit();
}

$update = $con->prepare("UPDATE users SET last_activity = NOW() WHERE id = ?");
$update->bind_param("i", $_SESSION['UserID']);
$success = $update->execute();

header('Content-Type: application/json');
echo json_encode(['success' => $success]);
?>