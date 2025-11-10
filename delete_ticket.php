<?php
session_start();
require_once 'connections.php';

// Redirect if not logged in or if not an admin
if (!isset($_SESSION['UserLogin']) || $_SESSION['Role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

if (isset($_POST['ticket_id'])) {
    $ticketId = $_POST['ticket_id'];

    // Connect to database
    $conn = connection();

    // Start a transaction to ensure all deletions happen together
    $conn->begin_transaction();

    try {
        // First, delete all related messages from ticket_messages
        $queryDeleteMessages = "DELETE FROM ticket_messages WHERE ticket_id = ?";
        $stmtMessages = $conn->prepare($queryDeleteMessages);
        $stmtMessages->bind_param("i", $ticketId);
        $stmtMessages->execute();

        // Now delete the ticket itself
        $queryDeleteTicket = "DELETE FROM tickets WHERE id = ?";
        $stmtTicket = $conn->prepare($queryDeleteTicket);
        $stmtTicket->bind_param("i", $ticketId);
        $stmtTicket->execute();

        // Commit the transaction
        $conn->commit();

        // Redirect to the resolved tickets page after deletion
        header("Location: resolved.php");
        exit();
    } catch (Exception $e) {
        // If an error occurs, rollback the transaction
        $conn->rollback();

        // Error handling if the deletion fails
        $_SESSION['error_message'] = "Failed to delete the ticket: " . $e->getMessage();
        header("Location: resolved.php");
        exit();
    }
}
?>
