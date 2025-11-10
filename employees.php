<?php
session_start();
require_once 'connections.php';

// Redirect if not logged in or not an employee
if (!isset($_SESSION['UserLogin']) || $_SESSION['Access'] !== 'employee') {
    header("Location: login.php");
    exit();
}

$conn = connection();

// Fetch Employee ID (Assuming `$_SESSION['UserLogin']` stores username)
$username = $_SESSION['UserLogin'];
$query = "SELECT id FROM users WHERE username = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("s", $username);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$employee_id = $user['id']; // Employee ID

// Handle ticket creation
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $subject = trim($_POST['subject']);
    $description = trim($_POST['description']);
    $status = 'pending';

    // Insert into database
    $query = "INSERT INTO tickets (user_id, subject, description, status, employee_id) VALUES (?, ?, ?, ?, ?)";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("isssi", $employee_id, $subject, $description, $status, $employee_id);

    if ($stmt->execute()) {
        header("Location: viewtickets.php");
        exit();
    } else {
        echo "❌ Error creating ticket: " . $stmt->error;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Employee Dashboard</title>
    <link rel="stylesheet" href="styles.css">
    <?php include 'employeesidebar.php'; ?> <!-- Include Sidebar -->
</head>
<body>
    <h1>Welcome, Employee!</h1>
    <a href="logout.php">Logout</a>
    <div class="ticket-container">
        <form method="POST" class="ticket-box">
            <h2>Create a New Ticket</h2>
            <input type="text" name="subject" placeholder="Subject" required><br>
            <textarea name="description" placeholder="Description" required></textarea><br>
            <button type="submit">Submit Ticket</button>
        </form>
    </div>
</body>
</html>
