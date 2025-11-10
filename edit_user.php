<?php
require_once 'connections.php';
$con = connection();

// Start session and check admin privileges
session_start();
if (!isset($_SESSION['UserLogin']) || $_SESSION['Role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

// Fetch user details for editing
if (isset($_GET['id'])) {
    $userId = $_GET['id'];
    $userQuery = $con->prepare("SELECT id, first_name, last_name, username, email, department FROM users WHERE id = ?");
    $userQuery->bind_param("s", $userId);
    $userQuery->execute();
    $user = $userQuery->get_result()->fetch_assoc();

    if (!$user) {
        echo "<script>alert('❌ User not found.'); window.location.href='manage_users.php';</script>";
        exit();
    }
}

// Update user details
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = $_POST['id'];
    $firstName = $_POST['first_name'];
    $lastName = $_POST['last_name'];
    $username = $_POST['username'];
    $email = $_POST['email'];
    $department = $_POST['department'];
    $password = $_POST['password'];
    
    // Basic validation
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo "<script>alert('❌ Please enter a valid email address.');</script>";
    } else {
        // Hash the password if it's set
        if (!empty($password)) {
            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
            $updateQuery = $con->prepare("UPDATE users SET id = ?, first_name = ?, last_name = ?, username = ?, email = ?, department = ?, password = ? WHERE id = ?");
            $updateQuery->bind_param("ssssssss", $id, $firstName, $lastName, $username, $email, $department, $hashedPassword, $userId);
        } else {
            $updateQuery = $con->prepare("UPDATE users SET id = ?, first_name = ?, last_name = ?, username = ?, email = ?, department = ? WHERE id = ?");
            $updateQuery->bind_param("sssssss", $id, $firstName, $lastName, $username, $email, $department, $userId);
        }

        if ($updateQuery->execute()) {
            echo "<script>alert('✅ User details updated successfully.'); window.location.href='manage_users.php';</script>";
            exit();
        } else {
            echo "<script>alert('❌ Error updating user details: " . addslashes($con->error) . "');</script>";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Edit User</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .container {
            max-width: 800px;
        }
        .form-container {
            background: white;
            padding: 2rem;
            border-radius: 8px;
            box-shadow: 0 0 15px rgba(0,0,0,0.1);
        }
        .id-field {
            background-color: #f8f9fa;
        }
    </style>
</head>
<body class="bg-light">
<div class="container mt-5">
    <div class="form-container">
        <h2 class="mb-4">Edit User Information</h2>
        <form method="POST">
            <div class="mb-3">
                <label for="id" class="form-label">User ID</label>
                <input type="text" class="form-control id-field" id="id" name="id" 
                       value="<?= htmlspecialchars($user['id']) ?>" required readonly>
                <div class="form-text">Note: ID is used for system reference</div>
            </div>
            
            <div class="row mb-3">
                <div class="col-md-6">
                    <label for="first_name" class="form-label">First Name</label>
                    <input type="text" class="form-control" id="first_name" name="first_name" 
                           value="<?= htmlspecialchars($user['first_name']) ?>" required>
                </div>
                <div class="col-md-6">
                    <label for="last_name" class="form-label">Last Name</label>
                    <input type="text" class="form-control" id="last_name" name="last_name" 
                           value="<?= htmlspecialchars($user['last_name']) ?>" required>
                </div>
            </div>
            
            <div class="row mb-3">
                <div class="col-md-6">
                    <label for="username" class="form-label">Username</label>
                    <input type="text" class="form-control" id="username" name="username" 
                           value="<?= htmlspecialchars($user['username']) ?>" required>
                </div>
                <div class="col-md-6">
                    <label for="email" class="form-label">Email</label>
                    <input type="email" class="form-control" id="email" name="email" 
                           value="<?= htmlspecialchars($user['email']) ?>" required>
                </div>
            </div>
            
            <div class="mb-3">
    <label for="department" class="form-label">Department</label>
    <select class="form-select" id="department" name="department" required>
        <option value="" disabled <?= empty($user['department']) ? 'selected' : '' ?>>Select Department</option>
        <option value="OK" <?= $user['department'] == 'OK' ? 'selected' : '' ?>>OK</option>
        <option value="Coffee & Tea" <?= $user['department'] == 'Coffee & Tea' ? 'selected' : '' ?>>Coffee & Tea</option>
        <option value="Washing" <?= $user['department'] == 'Washing' ? 'selected' : '' ?>>Washing</option>
        <option value="LEMISTIN TRADING" <?= $user['department'] == 'LEMISTIN TRADING' ? 'selected' : '' ?>>LEMISTIN TRADING</option>
        <option value="RND RESEARCH" <?= $user['department'] == 'RND RESEARCH' ? 'selected' : '' ?>>RND Research</option>
        <option value="Q.A" <?= $user['department'] == 'Q.A' ? 'selected' : '' ?>>Q.A</option>
        <option value="ENGR" <?= $user['department'] == 'ENGR' ? 'selected' : '' ?>>ENGR</option>
        <option value="COUNTRY STORE / DELL" <?= $user['department'] == 'COUNTRY STORE / DELL' ? 'selected' : '' ?>>Country Store / Deli</option>
        <option value="TDR" <?= $user['department'] == 'TDR' ? 'selected' : '' ?>>TDR</option>
        <option value="PURCHASING DEPT" <?= $user['department'] == 'PURCHASING DEPT' ? 'selected' : '' ?>>Purchasing Dept</option>
        <option value="ACCOUNTING" <?= $user['department'] == 'ACCOUNTING' ? 'selected' : '' ?>>Accounting</option>
        <option value="EXECUTIVE" <?= $user['department'] == 'EXECUTIVE' ? 'selected' : '' ?>>Executive</option>
        <option value="HR DEPT" <?= $user['department'] == 'HR DEPT' ? 'selected' : '' ?>>HR Dept</option>
    </select>
</div>

            
            <div class="mb-4">
                <label for="password" class="form-label">New Password (leave blank to keep current)</label>
                <input type="password" class="form-control" id="password" name="password">
                <div class="form-text">Minimum 8 characters</div>
            </div>
            
            <div class="d-flex justify-content-between">
                <a href="manage_users.php" class="btn btn-outline-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">Update User</button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>