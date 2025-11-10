<?php
require_once 'connections.php';
$con = connection();

session_start();
if (!isset($_SESSION['UserLogin']) || $_SESSION['Role'] !== 'admin') {
    header("HTTP/1.1 403 Forbidden");
    exit();
}

$section = $_GET['section'] ?? '';
$id = $_GET['id'] ?? 0;

if (!in_array($section, ['users', 'tickets', 'resolved', 'solutions']) || !is_numeric($id)) {
    header("HTTP/1.1 400 Bad Request");
    exit();
}

$response = ['success' => false, 'message' => ''];

try {
    $con->begin_transaction();

    switch ($section) {
        case 'users':
            $stmt = $con->prepare("SELECT * FROM archived_users WHERE id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $user = $stmt->get_result()->fetch_assoc();

            if (!$user) {
                throw new Exception('User not found in archive');
            }

            $check = $con->prepare("SELECT id FROM users WHERE id = ?");
            $check->bind_param("i", $user['id']);
            $check->execute();

            if ($check->get_result()->num_rows > 0) {
                throw new Exception('User already exists in active users');
            }

            $restore = $con->prepare("INSERT INTO users 
                (id, username, first_name, last_name, email, password, role, department, last_login, last_activity)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $restore->bind_param("isssssssss", 
                $user['id'],
                $user['username'],
                $user['first_name'],
                $user['last_name'],
                $user['email'],
                $user['password'],
                $user['role'],
                $user['department'],
                $user['last_login'],
                $user['last_activity']
            );
            if (!$restore->execute()) {
                throw new Exception('Error restoring user: ' . $con->error);
            }

            $delete = $con->prepare("DELETE FROM archived_users WHERE id = ?");
            $delete->bind_param("i", $id);
            $delete->execute();
            break;

        case 'tickets':
            $stmt = $con->prepare("SELECT * FROM archived_tickets WHERE id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $ticket = $stmt->get_result()->fetch_assoc();

            if (!$ticket) {
                throw new Exception('Ticket not found in archive');
            }

            $check = $con->prepare("SELECT id FROM tickets WHERE id = ?");
            $check->bind_param("i", $ticket['id']);
            $check->execute();

            if ($check->get_result()->num_rows > 0) {
                throw new Exception('Ticket already exists in active tickets');
            }

            $title = 'Ticket # ' . $ticket['id'];

            $restore = $con->prepare("INSERT INTO tickets 
                (id, user_id, title, description, status, priority, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $restore->bind_param("iissssss",
                $ticket['id'],
                $ticket['user_id'],
                $title,
                $ticket['description'],
                $ticket['status'],
                $ticket['priority'],
                $ticket['created_at'],
                $ticket['updated_at']
            );
            if (!$restore->execute()) {
                throw new Exception('Error restoring ticket: ' . $con->error);
            }

            $delete = $con->prepare("DELETE FROM archived_tickets WHERE id = ?");
            $delete->bind_param("i", $id);
            $delete->execute();
            break;

        case 'resolved':
            $stmt = $con->prepare("SELECT * FROM archived_resolved_tickets WHERE id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $ticket = $stmt->get_result()->fetch_assoc();

            if (!$ticket) {
                throw new Exception('Resolved ticket not found in archive');
            }

            $check = $con->prepare("SELECT id FROM tickets WHERE id = ?");
            $check->bind_param("i", $ticket['original_id']);
            $check->execute();

            if ($check->get_result()->num_rows > 0) {
                throw new Exception('Ticket already exists in active tickets');
            }

            $restoreTicket = $con->prepare("INSERT INTO tickets 
                (id, user_id, title, description, status, priority, deadline, file_path, 
                created_at, updated_at, assigned_to, first_name, last_name, department)
                VALUES (?, ?, ?, ?, 'resolved', ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $restoreTicket->bind_param("iisssssssisss",
                $ticket['original_id'],
                $ticket['user_id'],
                $ticket['title'],
                $ticket['description'],
                $ticket['priority'],
                $ticket['deadline'],
                $ticket['file_path'],
                $ticket['created_at'],
                $ticket['updated_at'],
                $ticket['assigned_to'],
                $ticket['first_name'],
                $ticket['last_name'],
                $ticket['department']
            );
            if (!$restoreTicket->execute()) {
                throw new Exception('Error restoring ticket: ' . $con->error);
            }

            $restoreResolved = $con->prepare("INSERT INTO resolved_tickets 
                (original_id, user_id, title, description, status, priority, created_at, resolved_at)
                VALUES (?, ?, ?, ?, 'resolved', ?, ?, ?)");
            $restoreResolved->bind_param("iisssss",
                $ticket['original_id'],
                $ticket['user_id'],
                $ticket['title'],
                $ticket['description'],
                $ticket['priority'],
                $ticket['created_at'],
                $ticket['updated_at']
            );
            if (!$restoreResolved->execute()) {
                throw new Exception('Error restoring resolution record: ' . $con->error);
            }

            // Restore ticket messages
            $stmtMessages = $con->prepare("SELECT * FROM archived_resolved_ticket_messages WHERE ticket_original_id = ?");
            $stmtMessages->bind_param("i", $ticket['original_id']);
            $stmtMessages->execute();
            $messages = $stmtMessages->get_result();

            if ($messages->num_rows > 0) {
                $restoreMessage = $con->prepare("INSERT INTO ticket_messages 
                    (ticket_id, user_id, message, file_path, created_at)
                    VALUES (?, ?, ?, ?, ?)");

                while ($message = $messages->fetch_assoc()) {
                    $restoreMessage->bind_param("iisss",
                        $ticket['original_id'],
                        $message['user_id'],
                        $message['message'],
                        $message['file_path'],
                        $message['created_at']
                    );
                    if (!$restoreMessage->execute()) {
                        throw new Exception('Error restoring message: ' . $con->error);
                    }
                }
            }

            $delete1 = $con->prepare("DELETE FROM archived_resolved_tickets WHERE id = ?");
            $delete1->bind_param("i", $id);
            $delete1->execute();

            $delete2 = $con->prepare("DELETE FROM archived_resolved_ticket_messages WHERE ticket_original_id = ?");
            $delete2->bind_param("i", $ticket['original_id']);
            $delete2->execute();
            break;

        case 'solutions':
            $stmt = $con->prepare("SELECT * FROM archived_solutions WHERE id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $solution = $stmt->get_result()->fetch_assoc();

            if (!$solution) {
                throw new Exception('Solution not found in archive');
            }

            $check = $con->prepare("SELECT id FROM knowledge_base WHERE id = ?");
            $check->bind_param("i", $solution['id']);
            $check->execute();

            if ($check->get_result()->num_rows > 0) {
                throw new Exception('Solution already exists in knowledge base');
            }

            $created_by = $solution['created_by'] ?? $_SESSION['UserLogin'];
            $created_at = $solution['created_at'] ?? date('Y-m-d H:i:s');

            $restore = $con->prepare("INSERT INTO knowledge_base 
                (id, title, description, department, file_path, created_by, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?)");
            $restore->bind_param("issssss", 
                $solution['id'],
                $solution['title'],
                $solution['solution'],
                $solution['department'],
                $solution['file_path'],
                $created_by,
                $created_at
            );
            if (!$restore->execute()) {
                throw new Exception('Error restoring solution: ' . $con->error);
            }

            $delete = $con->prepare("DELETE FROM archived_solutions WHERE id = ?");
            $delete->bind_param("i", $id);
            $delete->execute();
            break;
    }

    $con->commit();
    $response = ['success' => true, 'message' => ucfirst($section) . ' restored successfully'];

} catch (Exception $e) {
    $con->rollback();
    $response = ['success' => false, 'message' => $e->getMessage()];
}

header('Content-Type: application/json');
echo json_encode($response);
?>
