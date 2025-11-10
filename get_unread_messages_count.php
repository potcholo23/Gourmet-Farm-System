<?php
session_start();
require_once 'connections.php';

// Only allow admins to access this endpoint
if (!isset($_SESSION['UserLogin'])) {
    header('HTTP/1.1 403 Forbidden');
    exit();
}

$conn = connection();

// Query to count unread messages for admin
$query = "SELECT COUNT(*) as count FROM ticket_messages tm
          JOIN users u ON tm.user_id = u.id
          WHERE tm.is_read = FALSE AND u.role != 'admin'";
$result = $conn->query($query);
$count = $result->fetch_assoc()['count'];

header('Content-Type: application/json');
echo json_encode(['count' => $count]);

$conn->close();
?>