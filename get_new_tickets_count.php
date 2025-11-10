<?php
session_start();
require_once 'connections.php';

// Only allow admins to access this endpoint
if (!isset($_SESSION['UserLogin']) || $_SESSION['Role'] !== 'admin') {
    header('HTTP/1.1 403 Forbidden');
    exit();
}

$conn = connection();

// Query to count new tickets (pending status and not assigned to anyone)
$query = "SELECT COUNT(*) as count FROM tickets 
          WHERE status = 'pending' AND (assigned_to IS NULL OR assigned_to = 0)";
$result = $conn->query($query);
$count = $result->fetch_assoc()['count'];

header('Content-Type: application/json');
echo json_encode(['count' => $count]);

$conn->close();
?>