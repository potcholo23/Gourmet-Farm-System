<?php
require_once 'connections.php';
$con = connection();

// Start session and check admin privileges
session_start();
if (!isset($_SESSION['UserLogin'])) {
    header("Location: login.php");
    exit();
}

if ($_SESSION['Role'] !== 'admin') {
    $_SESSION['error'] = "You don't have permission to access this page.";
    header("Location: dashboard.php");
    exit();
}

// Check if delete request is valid
if (!isset($_GET['delete']) || !isset($_GET['csrf_token'])) {
    $_SESSION['error'] = "Invalid request.";
    header("Location: manage_users.php");
    exit();
}

// CSRF protection
if ($_GET['csrf_token'] !== $_SESSION['csrf_token']) {
    $_SESSION['error'] = "Invalid CSRF token. Please try again.";
    header("Location: manage_users.php");
    exit();
}

$deleteId = (int)$_GET['delete'];

// Prevent self-deletion
if ($deleteId == $_SESSION['UserID']) {
    $_SESSION['error'] = "You cannot delete your own account!";
    header("Location: manage_users.php");
    exit();
}

// Check if user exists
$checkUser = $con->prepare("SELECT id FROM users WHERE id = ?");
$checkUser->bind_param("i", $deleteId);
$checkUser->execute();
$checkUser->store_result();

if ($checkUser->num_rows === 0) {
    $_SESSION['error'] = "User not found.";
    header("Location: manage_users.php");
    exit();
}

// Begin transaction for atomic operations
$con->begin_transaction();

try {
    // Prepare and execute deletion
    $delete = $con->prepare("DELETE FROM users WHERE id = ?");
    $delete->bind_param("i", $deleteId);
    
    if (!$delete->execute()) {
        throw new Exception("Error deleting user: " . $con->error);
    }
    
    // Log the deletion
    $log = $con->prepare("INSERT INTO audit_log (user_id, action, details, ip_address, user_agent) VALUES (?, ?, ?, ?, ?)");
    $action = "User Deletion";
    $details = "Deleted user ID: $deleteId";
    $ip_address = $_SERVER['REMOTE_ADDR'];
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
    $log->bind_param("issss", $_SESSION['UserID'], $action, $details, $ip_address, $user_agent);
    
    if (!$log->execute()) {
        throw new Exception("Error logging deletion: " . $con->error);
    }
    
    $con->commit();
    $_SESSION['success'] = "User deleted successfully.";
} catch (Exception $e) {
    $con->rollback();
    $_SESSION['error'] = $e->getMessage();
}

// Redirect back to manage users page
header("Location: manage_users.php");
exit();
?>