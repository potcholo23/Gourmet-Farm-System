<?php
session_start();
require_once 'connections.php';

if (!isset($_SESSION['2fa_user_id'])) {
    header("Location: login.php");
    exit();
}

// Function to generate a random 6-digit code
function generate2FACode() {
    return str_pad(rand(0, 999999), 6, '0', STR_PAD_LEFT);
}

// Function to send email
function send2FACode($email, $code) {
    $subject = "Your 2FA Verification Code";
    $message = "Your verification code is: $code\n\nThis code will expire in 10 minutes.";
    $headers = "From: no-reply@yourdomain.com";
    
    return mail($email, $subject, $message, $headers);
}

$conn = connection();

// Generate and store new 2FA code
$code = generate2FACode();
$expires_at = date('Y-m-d H:i:s', strtotime('+10 minutes'));

// Store code in database
$query = "INSERT INTO user_2fa_codes (user_id, code, expires_at) 
         VALUES (?, ?, ?) 
         ON DUPLICATE KEY UPDATE code = ?, expires_at = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("issss", $_SESSION['2fa_user_id'], $code, $expires_at, $code, $expires_at);
$stmt->execute();

// Send code to user's email
if (send2FACode($_SESSION['2fa_email'], $code)) {
    header("Location: login.php?2fa=1&resent=1");
} else {
    header("Location: login.php?2fa=1&error=1");
}
exit();
?>