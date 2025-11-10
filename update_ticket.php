<?php
session_start();
require_once 'connections.php';

if (!isset($_SESSION['UserLogin'])) {
    header("Location: login.php");
    exit();
}

$conn = connection();

// Get ticket ID from URL
$ticketId = $_GET['id'] ?? null;
if (!$ticketId) {
    die("Invalid Ticket ID");
}

// Fetch ticket details
$query = "SELECT * FROM tickets WHERE id = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $ticketId);
$stmt->execute();
$result = $stmt->get_result();
$ticket = $result->fetch_assoc();
if (!$ticket) {
    die("Ticket not found");
}

// Handle status update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $newStatus = $_POST['status'];
    $adminResponse = $_POST['response'];

    $updateQuery = "UPDATE tickets SET status = ?, admin_response = ? WHERE id = ?";
    $updateStmt = $conn->prepare($updateQuery);
    $updateStmt->bind_param("ssi", $newStatus, $adminResponse, $ticketId);
    $updateStmt->execute();

    header("Location: view_tickets.php");
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Update Ticket</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="content" style="margin-left: 260px; padding: 20px;">
        <h1>Update Ticket</h1>
        <p><strong>Subject:</strong> <?php echo htmlspecialchars($ticket['subject']); ?></p>
        <p><strong>Description:</strong> <?php echo htmlspecialchars($ticket['description']); ?></p>
        <p><strong>Status:</strong> <?php echo htmlspecialchars($ticket['status']); ?></p>

        <form method="POST">
            <label for="status" class="form-label">Update Status:</label>
            <select name="status" id="status" class="form-select" required>
                <option value="pending" <?php echo $ticket['status'] === 'pending' ? 'selected' : ''; ?>>Pending</option>
                <option value="resolved" <?php echo $ticket['status'] === 'resolved' ? 'selected' : ''; ?>>Resolved</option>
            </select>
            
            <label for="response" class="form-label mt-3">Admin Response (optional):</label>
            <textarea name="response" id="response" class="form-control" rows="3"><?php echo htmlspecialchars($ticket['admin_response'] ?? ''); ?></textarea>
            
            <button type="submit" class="btn btn-primary mt-3">Update Ticket</button>
        </form>
    </div>
</body>
</html>
