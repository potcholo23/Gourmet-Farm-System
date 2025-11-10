<?php
session_start();
require_once 'connections.php';

// Redirect if not logged in
if (!isset($_SESSION['UserLogin'])) {
    header("Location: login.php");
    exit();
}

$conn = connection();

// Check if ticket ID is provided
if (isset($_POST['ticket_id']) && is_numeric($_POST['ticket_id'])) {
    $ticket_id = $_POST['ticket_id'];

    // Update ticket status to resolved
    $query = "UPDATE tickets SET status = 'resolved' WHERE id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $ticket_id);

    if ($stmt->execute()) {
        // Redirect back to tickets page after success
        header("Location: viewtickets.php?resolved=true");
        exit();
    } else {
        // Handle the error
        echo "Error: " . $stmt->error;
    }
} else {
    // If ticket ID is not valid
    echo "Invalid Ticket ID.";
}
?>
