<?php
require_once 'connections.php';
$con = connection();

header('Content-Type: application/json');

$input = json_decode(file_get_contents('php://input'), true);
if (!$input || !isset($input['userIds'])) {
    echo json_encode([]);
    exit();
}

$placeholders = implode(',', array_fill(0, count($input['userIds']), '?'));
$query = "SELECT id, last_activity, last_login,
          (last_activity > NOW() - INTERVAL 2 MINUTE) AS is_active_now,
          TIMESTAMPDIFF(DAY, last_login, NOW()) AS inactive_days
          FROM users WHERE id IN ($placeholders)";
$stmt = $con->prepare($query);

$types = str_repeat('i', count($input['userIds']));
$stmt->bind_param($types, ...$input['userIds']);
$stmt->execute();
$result = $stmt->get_result();

$users = [];
while ($row = $result->fetch_assoc()) {
    $users[] = [
        'id' => $row['id'],
        'last_activity' => $row['last_activity'],
        'last_login' => $row['last_login'],
        'is_active_now' => (bool)$row['is_active_now'],
        'inactive_days' => $row['inactive_days']
    ];
}

echo json_encode($users);
?>