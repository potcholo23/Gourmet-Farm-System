<?php
require_once 'connections.php';
$con = connection();

session_start();
if (!isset($_SESSION['UserLogin']) || $_SESSION['Role'] !== 'admin') {
    header("HTTP/1.1 403 Forbidden");
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit();
}

$section = $_GET['section'] ?? '';
$id = $_GET['id'] ?? 0;

if (empty($section) || !is_numeric($id)) {
    header("HTTP/1.1 400 Bad Request");
    echo json_encode(['success' => false, 'message' => 'Invalid parameters']);
    exit();
}

try {
    $con->begin_transaction();
    
    switch ($section) {
        case 'users':
            $table = 'archived_users';
            break;
        case 'tickets':
            $table = 'archived_tickets';
            // First delete any related solutions
            $con->query("DELETE FROM archived_solutions WHERE ticket_id = $id");
            break;
        case 'resolved':
            $table = 'archived_resolved_tickets';
            // First delete any related solutions
            $con->query("DELETE FROM archived_solutions WHERE ticket_id = $id");
            break;
        case 'solutions':
            $table = 'archived_solutions';
            break;
        default:
            header("HTTP/1.1 400 Bad Request");
            echo json_encode(['success' => false, 'message' => 'Invalid section']);
            exit();
    }
    
    $delete = $con->prepare("DELETE FROM $table WHERE id = ?");
    $delete->bind_param("i", $id);
    
    if ($delete->execute()) {
        $con->commit();
        echo json_encode(['success' => true, 'message' => ucfirst($section) . ' permanently deleted']);
    } else {
        $con->rollback();
        echo json_encode(['success' => false, 'message' => 'Error deleting ' . $section . ': ' . $con->error]);
    }
} catch (Exception $e) {
    $con->rollback();
    error_log("Delete error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
}