<?php
session_start();
require_once 'connections.php';

if (!isset($_SESSION['UserLogin'])) {
    header('HTTP/1.1 403 Forbidden');
    exit();
}

$conn = connection();
$tech_id = $_SESSION['UserID'];

// Count unread messages in tickets assigned to this tech
$query = "SELECT COUNT(*) as count FROM ticket_messages tm
          JOIN tickets t ON tm.ticket_id = t.id
          WHERE tm.is_read = FALSE 
          AND tm.user_id != ? 
          AND t.assigned_to = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("ii", $tech_id, $tech_id);
$stmt->execute();
$result = $stmt->get_result();
$count = $result->fetch_assoc()['count'];

header('Content-Type: application/json');
echo json_encode(['count' => $count]);

$stmt->close();
$conn->close();
?>