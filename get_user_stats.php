<?php
require_once 'connections.php';
$con = connection();

// Check if user_id is provided
if (!isset($_GET['user_id']) || !is_numeric($_GET['user_id'])) {
    echo json_encode(['error' => 'Invalid user ID']);
    exit();
}

$userId = $_GET['user_id'];

// Get user details
$userQuery = $con->prepare("SELECT * FROM users WHERE id = ?");
$userQuery->bind_param("i", $userId);
$userQuery->execute();
$userResult = $userQuery->get_result();

if ($userResult->num_rows === 0) {
    echo json_encode(['error' => 'User not found']);
    exit();
}

$user = $userResult->fetch_assoc();

// Get ticket stats (same function as in your manage_users.php)
function getUserTicketStats($con, $userId) {
    $stats = [
        'total' => 0,
        'resolved' => 0,
        'pending' => 0,
        'overdue' => 0,
        'in_progress' => 0
    ];
    
    $query = "SELECT COUNT(*) as total FROM tickets WHERE assigned_to = ?";
    $stmt = $con->prepare($query);
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $stats['total'] = $row['total'];
    }
    
    $query = "SELECT COUNT(*) as resolved FROM tickets WHERE assigned_to = ? AND status = 'resolved'";
    $stmt = $con->prepare($query);
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $stats['resolved'] = $row['resolved'];
    }
    
    $query = "SELECT COUNT(*) as pending FROM tickets WHERE assigned_to = ? AND status = 'pending'";
    $stmt = $con->prepare($query);
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $stats['pending'] = $row['pending'];
    }
    
    $query = "SELECT COUNT(*) as overdue FROM tickets WHERE assigned_to = ? AND deadline < NOW() AND status NOT IN ('resolved', 'closed')";
    $stmt = $con->prepare($query);
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $stats['overdue'] = $row['overdue'];
    }
    
    $query = "SELECT COUNT(*) as in_progress FROM tickets WHERE assigned_to = ? AND status = 'in_progress'";
    $stmt = $con->prepare($query);
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $stats['in_progress'] = $row['in_progress'];
    }
    
    return $stats;
}

$stats = getUserTicketStats($con, $userId);

// Return JSON response
header('Content-Type: application/json');
echo json_encode([
    'user' => $user,
    'stats' => $stats
]);
?>