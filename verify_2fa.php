<?php
session_start();
require_once 'connections.php';

if (!isset($_SESSION['TempUserID'])) {
    header("Location: login.php");
    exit();
}

$conn = connection();
$error = "";

// Get user role and check if 2FA should be skipped
$user_id = $_SESSION['TempUserID'];
$stmt = $conn->prepare("SELECT id, username, role, twofa_code, twofa_expiry FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();

// If user is not admin, bypass 2FA and log them in directly
if ($user && $user['role'] !== 'admin') {
    // Clear any existing 2FA code
    $clear = $conn->prepare("UPDATE users SET twofa_code = NULL, twofa_expiry = NULL WHERE id = ?");
    $clear->bind_param("i", $user['id']);
    $clear->execute();

    // Set full login session
    $_SESSION['UserLogin'] = $user['username'];
    $_SESSION['UserID'] = $user['id'];
    $_SESSION['Role'] = $user['role'];
    unset($_SESSION['TempUserID']);
    unset($_SESSION['TempUserEmail']);
    unset($_SESSION['Debug2FACode']);

    // Redirect based on role
    switch ($_SESSION['Role']) {
        case 'tech_support':
            header("Location: tech_support_dashboard.php");
            break;
        default:
            header("Location: emp_dashboard.php");
    }
    exit();
}

// For admin users, proceed with 2FA verification

// Display the debug code (only for testing)
$debugCode = isset($_SESSION['Debug2FACode']) ? $_SESSION['Debug2FACode'] : null;

// Check for secret reveal request
$revealCode = false;
if (isset($_POST['secret_reveal'])) {
    $revealCode = true;
}

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['code'])) {
    $code = trim($_POST['code']);

    if ($user && $user['twofa_code'] == $code && strtotime($user['twofa_expiry']) > time()) {
        // Clear 2FA code after success
        $clear = $conn->prepare("UPDATE users SET twofa_code = NULL, twofa_expiry = NULL WHERE id = ?");
        $clear->bind_param("i", $user['id']);
        $clear->execute();

        // Set full login session
        $_SESSION['UserLogin'] = $user['username'];
        $_SESSION['UserID'] = $user['id'];
        $_SESSION['Role'] = $user['role'];
        unset($_SESSION['TempUserID']);
        unset($_SESSION['TempUserEmail']);
        unset($_SESSION['Debug2FACode']); // Clear debug code

        header("Location: dashboard.php");
        exit();
    } else {
        $error = "Invalid or expired 2FA code.";
    }
    $conn->close();
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Verify 2FA</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.3/css/all.min.css">
    <style>
        body {
            font-family: Arial, sans-serif;
            background-color: #f4f4f9;
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100vh;
            margin: 0;
        }
        .container {
            background: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            text-align: center;
            max-width: 400px;
            width: 100%;
            position: relative;
        }
        h2 {
            color: #333;
            margin-bottom: 20px;
        }
        p {
            color: #666;
            margin-bottom: 20px;
        }
        .debug-code {
            background: #f0f0f0;
            padding: 10px;
            border-radius: 4px;
            font-family: monospace;
            font-size: 18px;
            margin: 15px 0;
            color: #d35400;
            display: <?php echo ($revealCode) ? 'block' : 'none'; ?>;
        }
        .debug-placeholder {
            background: #f0f0f0;
            padding: 10px;
            border-radius: 4px;
            font-family: monospace;
            font-size: 18px;
            margin: 15px 0;
            color: #999;
            display: <?php echo ($revealCode) ? 'none' : 'block'; ?>;
        }
        input[type="text"] {
            width: 100%;
            padding: 12px;
            margin: 10px 0;
            border: 1px solid #ddd;
            border-radius: 4px;
            box-sizing: border-box;
            font-size: 16px;
            text-align: center;
            letter-spacing: 2px;
        }
        input[type="submit"] {
            background-color: #4CAF50;
            color: white;
            padding: 12px 20px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 16px;
            width: 100%;
        }
        input[type="submit"]:hover {
            background-color: #45a049;
        }
        .error {
            color: red;
            margin: 10px 0;
        }
        .secret-reveal {
            position: absolute;
            top: 10px;
            right: 10px;
            width: 20px;
            height: 20px;
            opacity: 0.1;
            cursor: pointer;
            transition: opacity 0.3s;
        }
        .secret-reveal:hover {
            opacity: 0.3;
        }
        .hidden-form {
            display: none;
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Secret reveal button -->
        <form method="post" class="hidden-form" id="secret-reveal-form">
            <input type="hidden" name="secret_reveal" value="1">
        </form>
        <div class="secret-reveal" onclick="document.getElementById('secret-reveal-form').submit()" 
             title="Reveal debug code"></div>
        
        <h2>Two-Factor Authentication</h2>
        <p>Enter the 6-digit code sent to your email to proceed.</p>
        
        <!-- Debug code section -->
        <?php if ($debugCode): ?>
            <div class="debug-placeholder">[Enter code]</div>
            <div class="debug-code">
                <?php echo htmlspecialchars($debugCode); ?>
            </div>
        <?php endif; ?>
        
        <form method="post">
            <input type="text" name="code" placeholder="Enter 6-digit code" required maxlength="6" pattern="\d{6}" title="Please enter exactly 6 digits">
            <input type="submit" value="Verify">
            <?php if (!empty($error)) echo "<div class='error'>$error</div>"; ?>
        </form>
    </div>
</body>
</html>