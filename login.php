<?php
session_start();
require_once 'connections.php';

// Get login page settings
$conn = connection();
$query = "SELECT * FROM login_settings WHERE id = 1";
$result = $conn->query($query);
$settings = $result->fetch_assoc();
$conn->close();

$error = "";

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['login'])) {
    $conn = connection();
    $email = trim($_POST['email']);
    $password = trim($_POST['password']);

    // Get user details
    $query = "SELECT id, username, password, role, email FROM users WHERE email = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();

    if ($user && password_verify($password, $user['password'])) {
        // Generate 6-digit 2FA code
        $code = str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $expiry = date("Y-m-d H:i:s", strtotime('+5 minutes'));

        // Save 2FA code and expiry to DB
        $update = $conn->prepare("UPDATE users SET twofa_code = ?, twofa_expiry = ? WHERE id = ?");
        $update->bind_param("ssi", $code, $expiry, $user['id']);
        $update->execute();

        // Store TempUserID and the CODE in session (for testing)
        $_SESSION['TempUserID'] = $user['id'];
        $_SESSION['TempUserEmail'] = $user['email'];
        $_SESSION['Debug2FACode'] = $code; // Store code in session for testing

        // Redirect to 2FA page
        header("Location: verify_2fa.php");
        exit();
    } else {
        $error = " Invalid login credentials!";
    }
    $conn->close();
}
?>

<!DOCTYPE html>
<html lang="en" dir="ltr">
  <head>
    <meta charset="UTF-8">
    <title><?php echo htmlspecialchars($settings['login_title'] ?? 'Login'); ?></title>
    <link rel="stylesheet" href="css/login.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.3/css/all.min.css">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
      body {
        background-image: linear-gradient(to top, rgba(107, 206, 137, 0.42), rgba(255, 255, 255, 0)), url('<?php echo !empty($settings['bg_image_path']) ? $settings['bg_image_path'] : 'farm1.jpg'; ?>');
        background-size: cover;
        background-repeat: no-repeat;
        background-attachment: fixed;
        margin: 0;
        min-height: 100vh;
      }
      .login-description {
        text-align: center;
        margin-bottom: 20px;
        color: #555;
        font-size: 14px;
      }
    </style>
  </head>
  <body>
    <div class="container">
      <input type="checkbox" id="flip">
      <div class="cover">
        <div class="front">
          <img src="<?php echo !empty($settings['logo_path']) ? $settings['logo_path'] : 'images.png'; ?>" alt="Company Logo">
        </div>
      </div>
      <div class="forms">
          <div class="form-content">
            <!-- Login Form -->
            <div class="login-form">
              <div class="title"><?php echo htmlspecialchars($settings['login_title'] ?? 'Login'); ?></div>
              <?php if (!empty($settings['description'])): ?>
                <div class="login-description"><?php echo htmlspecialchars($settings['description']); ?></div>
              <?php endif; ?>
              <form method="post">
                <div class="input-boxes">
                  <div class="input-box">
                    <i class="fas fa-envelope"></i>
                    <input type="email" name="email" placeholder="Enter your email" required>
                  </div>
                  <div class="input-box">
                    <i class="fas fa-lock"></i>
                    <input type="password" name="password" placeholder="Enter your password" required>
                  </div>
                  <div class="button input-box">
                    <input type="submit" value="Login" name="login">
                  </div>
                  <?php if (!empty($error)) echo "<p style='color: red;'>$error</p>"; ?>
                  <div class="text sign-up-text">Don't have an account? <label for="flip">Signup now</label></div>
                </div>
              </form>
            </div>

            <!-- Signup Form (Only Message Displayed) -->
            <div class="signup-form">
              <div class="input-boxes">
                <p>Contact your admin or IT head to create you an account.</p>
              </div>
              <div class="text sign-up-text">Already have an account? <label for="flip">Login now</label></div>
            </div>
          </div>
      </div>
    </div>
  </body>
</html>
