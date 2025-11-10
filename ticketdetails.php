<?php
session_start();
require_once 'connections.php';

if (!isset($_SESSION['UserLogin'])) {
    header("Location: login.php");
    exit();
}

$conn = connection(); // Get the database connection

// Get ticket ID from URL
$ticketId = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($ticketId <= 0) {
    echo "Invalid ticket ID.";
    exit();
}

// Fetch ticket details
$query = "SELECT * FROM tickets WHERE id = $ticketId";
$result = $conn->query($query);
$ticket = $result->fetch_assoc();

if (!$ticket) {
    echo "Ticket not found.";
    exit();
}

// Handle status update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['resolve_ticket'])) {
    $updateQuery = "UPDATE tickets SET status = 'resolved' WHERE id = $ticketId";
    $conn->query($updateQuery);
    header("Location: viewtickets.php");
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ticket Details</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
</head>
<body>
    <?php include 'sidebar.php'; ?>

    <div class="content" style="margin-left: 260px; padding: 20px;">
        <h1>Ticket Details</h1>
        <p><strong>Subject:</strong> <?php echo htmlspecialchars($ticket['subject']); ?></p>
        <p><strong>Description:</strong> <?php echo nl2br(htmlspecialchars($ticket['description'])); ?></p>
        <p><strong>Status:</strong> <span class="badge <?php echo $ticket['status'] === 'pending' ? 'bg-warning text-dark' : 'bg-success'; ?>"><?php echo ucfirst($ticket['status']); ?></span></p>
        <p><strong>Created At:</strong> <?php echo $ticket['created_at']; ?></p>
        
        <a href="viewtickets.php" class="btn btn-secondary mt-3">Back to Tickets</a>
    </div>
</body>
</html>
