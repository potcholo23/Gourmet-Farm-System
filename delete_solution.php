<?php
session_start();

// Redirect if not logged in or not an admin
if (!isset($_SESSION['UserLogin'])) {
    header("Location: login.php");
    exit();
}

if ($_SESSION['Role'] !== 'admin') {
    header("Location: dashboard.php");
    exit();
}

// Database connection
require_once 'connections.php';
$conn = connection();

// Initialize message variable
$message = '';

// Check if delete_id is provided
if (isset($_GET['delete_id'])) {
    $delete_id = $_GET['delete_id'];

    // Get the file path to delete the associated file
    $query = "SELECT file_path FROM knowledge_base WHERE id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $delete_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();

    if ($row) {
        // Delete the file if it exists
        if (!empty($row['file_path']) && file_exists($row['file_path'])) {
            unlink($row['file_path']);
        }

        // Delete the solution record from the database
        $query = "DELETE FROM knowledge_base WHERE id = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("i", $delete_id);

        if ($stmt->execute()) {
            // Success message
            $message = '<div class="alert alert-success">Solution deleted successfully!</div>';
        } else {
            // Error message
            $message = '<div class="alert alert-danger">Error deleting solution: ' . $conn->error . '</div>';
        }
    } else {
        $message = '<div class="alert alert-danger">Solution not found.</div>';
    }
} else {
    $message = '<div class="alert alert-danger">No solution ID specified for deletion.</div>';
}

// Redirect to knowledge_base.php with a message
header("Location: create_solution.php?message=" . urlencode($message));
exit();
?>
