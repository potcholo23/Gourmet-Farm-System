<?php
session_start();
require_once 'connections.php';

if (!isset($_SESSION['UserLogin'])) {
    header("Location: login.php");
    exit();
}

if ($_SESSION['Role'] === 'admin') {
    header("Location: viewtickets.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] != 'POST') {
    $_SESSION['error'] = "Invalid request method";
    header("Location: employeeinbox.php");
    exit();
}

// Validate required fields
if (!isset($_POST['ticket_id']) || !isset($_POST['message'])) {
    $_SESSION['error'] = "Required fields are missing";
    header("Location: employeeinbox.php");
    exit();
}

$conn = connection();
$user_id = $_SESSION['UserID'];
$ticket_id = (int)$_POST['ticket_id'];
$message = trim($_POST['message']);

// Validate message content
if (empty($message)) {
    $_SESSION['error'] = "Message cannot be empty";
    header("Location: emp_view_tickets.php?id=".$ticket_id);
    exit();
}

// Verify the ticket belongs to this user
$verifyQuery = "SELECT id, status FROM tickets WHERE id = ? AND user_id = ?";
$stmt = $conn->prepare($verifyQuery);
$stmt->bind_param("ii", $ticket_id, $user_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows == 0) {
    $_SESSION['error'] = "Ticket not found or access denied";
    header("Location: employeeinbox.php");
    exit();
}

$ticket = $result->fetch_assoc();

// File upload handling
$file_path = null;
$upload_error = null;

if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] == UPLOAD_ERR_OK) {
    // Validate file
    $max_size = 5 * 1024 * 1024; // 5MB
    if ($_FILES['attachment']['size'] > $max_size) {
        $upload_error = "File size exceeds 5MB limit";
    }

    $allowed_types = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'video/mp4' => 'mp4',
        'video/quicktime' => 'mov',
        'application/pdf' => 'pdf'
    ];
    
    $file_type = $_FILES['attachment']['type'];
    if (!array_key_exists($file_type, $allowed_types)) {
        $upload_error = "Invalid file type. Allowed: JPG, PNG, GIF, MP4, MOV, PDF";
    }

    if (!$upload_error) {
        $upload_dir = 'uploads/messages/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }
        
        $file_ext = $allowed_types[$file_type];
        $file_name = uniqid() . '_' . bin2hex(random_bytes(8)) . '.' . $file_ext;
        $target_path = $upload_dir . $file_name;
        
        if (move_uploaded_file($_FILES['attachment']['tmp_name'], $target_path)) {
            $file_path = $file_name;
        } else {
            $upload_error = "Error uploading file";
        }
    }
}

if ($upload_error) {
    $_SESSION['error'] = $upload_error;
    header("Location: emp_view_tickets.php?id=".$ticket_id);
    exit();
}

// Insert the message
$insertQuery = "INSERT INTO ticket_messages (ticket_id, user_id, message, file_path) VALUES (?, ?, ?, ?)";
$stmt = $conn->prepare($insertQuery);
$stmt->bind_param("iiss", $ticket_id, $user_id, $message, $file_path);

if (!$stmt->execute()) {
    $_SESSION['error'] = "Error sending message: " . $conn->error;
    header("Location: emp_view_tickets.php?id=".$ticket_id);
    exit();
}

// Update ticket status and timestamp
$new_status = $ticket['status'] === 'resolved' ? 'in progress' : $ticket['status'];
$updateQuery = "UPDATE tickets SET updated_at = NOW(), status = ? WHERE id = ?";
$stmt = $conn->prepare($updateQuery);
$stmt->bind_param("si", $new_status, $ticket_id);
$stmt->execute();

$_SESSION['success'] = "Your reply has been sent successfully";
header("Location: emp_view_tickets.php?id=".$ticket_id);
exit();
?>