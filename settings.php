<?php
session_start();
require_once 'connections.php';

// Check admin access
if (!isset($_SESSION['UserLogin']) || $_SESSION['Role'] != 'admin') {
    header("Location: login.php");
    exit();
}

// Ensure upload directories exist
$upload_dirs = ['uploads/logo', 'uploads/backgrounds'];
foreach ($upload_dirs as $dir) {
    if (!file_exists($dir)) {
        mkdir($dir, 0777, true);
        file_put_contents($dir.'/.htaccess', "Deny from all\n<FilesMatch '\.(jpg|jpeg|png|gif)$'>\n    Allow from all\n</FilesMatch>");
    }
}

// Initialize variables
$message = '';
$error = '';

// Get all settings
$conn = connection();

// Create tables if they don't exist
$conn->query("CREATE TABLE IF NOT EXISTS login_settings (
    id INT PRIMARY KEY DEFAULT 1,
    login_title VARCHAR(255) NOT NULL DEFAULT 'Login',
    description TEXT,
    logo_path VARCHAR(255),
    bg_image_path VARCHAR(255)
)");

$conn->query("INSERT IGNORE INTO login_settings (id) VALUES (1)");

$conn->query("CREATE TABLE IF NOT EXISTS company_settings (
    id INT PRIMARY KEY DEFAULT 1,
    company_name VARCHAR(255),
    email VARCHAR(255),
    phone VARCHAR(255),
    address TEXT,
    map_location TEXT,
    working_hours TEXT,
    social_facebook VARCHAR(255),
    social_twitter VARCHAR(255),
    social_linkedin VARCHAR(255),
    social_instagram VARCHAR(255),
    social_tiktok VARCHAR(255),
    social_telegram VARCHAR(255))
");

$conn->query("INSERT IGNORE INTO company_settings (id) VALUES (1)");

// Get settings
$login_query = "SELECT * FROM login_settings WHERE id = 1";
$login_result = $conn->query($login_query);
$login_settings = $login_result->fetch_assoc() ?? [
    'login_title' => 'Login',
    'description' => 'Welcome back! Please login to your account.',
    'logo_path' => '',
    'bg_image_path' => ''
];

$company_query = "SELECT * FROM company_settings WHERE id = 1";
$company_result = $conn->query($company_query);
$company_settings = $company_result->fetch_assoc() ?? [
    'company_name' => '',
    'email' => '',
    'phone' => '',
    'address' => '',
    'map_location' => '',
    'working_hours' => 'Monday-Friday: 9AM-5PM',
    'social_facebook' => '',
    'social_twitter' => '',
    'social_linkedin' => '',
    'social_instagram' => '',
    'social_tiktok' => '',
    'social_telegram' => ''
];

// Handle form submission
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    try {
        // Process form data
        $login_title = trim($_POST['login_title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $company_name = trim($_POST['company_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $map_location = trim($_POST['map_location'] ?? '');
        $working_hours = trim($_POST['working_hours'] ?? '');
        $social_facebook = trim($_POST['social_facebook'] ?? '');
        $social_twitter = trim($_POST['social_twitter'] ?? '');
        $social_linkedin = trim($_POST['social_linkedin'] ?? '');
        $social_instagram = trim($_POST['social_instagram'] ?? '');
        $social_tiktok = trim($_POST['social_tiktok'] ?? '');
        $social_telegram = trim($_POST['social_telegram'] ?? '');

        // Handle file uploads
        $logo_path = $login_settings['logo_path'] ?? '';
        $bg_image_path = $login_settings['bg_image_path'] ?? '';
        
        if (isset($_POST['remove_logo']) && $_POST['remove_logo'] == '1') {
            $logo_path = removeImageFile($login_settings['logo_path'] ?? '');
        }
        if (isset($_POST['remove_bg_image']) && $_POST['remove_bg_image'] == '1') {
            $bg_image_path = removeImageFile($login_settings['bg_image_path'] ?? '');
        }
        
        if (!empty($_FILES['logo']['name'])) {
            $logo_path = handleFileUpload('logo', 'uploads/logo/');
        }
        if (!empty($_FILES['bg_image']['name'])) {
            $bg_image_path = handleFileUpload('bg_image', 'uploads/backgrounds/');
        }

        // Update database
        $login_stmt = $conn->prepare("UPDATE login_settings SET 
            login_title = ?, description = ?, logo_path = ?, bg_image_path = ?
            WHERE id = 1");
        $login_stmt->bind_param("ssss", $login_title, $description, $logo_path, $bg_image_path);
        $login_stmt->execute();
        
        $company_stmt = $conn->prepare("INSERT INTO company_settings 
            (id, company_name, email, phone, address, map_location, working_hours, 
             social_facebook, social_twitter, social_linkedin, social_instagram, social_tiktok, social_telegram) 
            VALUES (1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE 
            company_name = VALUES(company_name),
            email = VALUES(email),
            phone = VALUES(phone),
            address = VALUES(address),
            map_location = VALUES(map_location),
            working_hours = VALUES(working_hours),
            social_facebook = VALUES(social_facebook),
            social_twitter = VALUES(social_twitter),
            social_linkedin = VALUES(social_linkedin),
            social_instagram = VALUES(social_instagram),
            social_tiktok = VALUES(social_tiktok),
            social_telegram = VALUES(social_telegram)");
        
        $company_stmt->bind_param("ssssssssssss", 
            $company_name, $email, $phone, $address, $map_location, $working_hours,
            $social_facebook, $social_twitter, $social_linkedin, $social_instagram, $social_tiktok, $social_telegram);
        $company_stmt->execute();
        
        if ($login_stmt->affected_rows > 0 || $company_stmt->affected_rows > 0) {
            $message = "Settings updated successfully!";
            // Refresh settings
            $login_result = $conn->query($login_query);
            $login_settings = $login_result->fetch_assoc();
            $company_result = $conn->query($company_query);
            $company_settings = $company_result->fetch_assoc();
        } else {
            $error = "No changes were made.";
        }
        
        $login_stmt->close();
        $company_stmt->close();
        
    } catch (Exception $e) {
        $error = "Error: " . $e->getMessage();
    }
}

$conn->close();

function handleFileUpload($fieldName, $targetDir) {
    if (!empty($_FILES[$fieldName]['name'])) {
        if ($_FILES[$fieldName]['error'] !== UPLOAD_ERR_OK) {
            throw new Exception("File upload error: " . $_FILES[$fieldName]['error']);
        }
        
        if (!file_exists($targetDir)) mkdir($targetDir, 0777, true);
        
        $fileExtension = strtolower(pathinfo($_FILES[$fieldName]['name'], PATHINFO_EXTENSION));
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif'];
        
        if (!in_array($fileExtension, $allowedExtensions)) {
            throw new Exception("Invalid file type. Only JPG, PNG, GIF allowed.");
        }
        if ($_FILES[$fieldName]['size'] > 5000000) {
            throw new Exception("File too large. Max 5MB allowed.");
        }
        
        $newFileName = $fieldName . '_' . time() . '.' . $fileExtension;
        $targetFile = $targetDir . $newFileName;
        
        if (move_uploaded_file($_FILES[$fieldName]['tmp_name'], $targetFile)) {
            if (!empty($GLOBALS['login_settings'][$fieldName.'_path'])) {
                removeImageFile($GLOBALS['login_settings'][$fieldName.'_path']);
            }
            return $targetFile;
        } else {
            throw new Exception("Failed to upload file.");
        }
    }
    return null;
}

function removeImageFile($filePath) {
    if (!empty($filePath) && file_exists($filePath)) {
        unlink($filePath);
    }
    return '';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Settings | Admin Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
       :root {
    --primary: #4361ee;
    --primary-light: #4895ef;
    --primary-dark: #3a0ca3;
    --secondary: #4cc9f0;
    --accent: #f72585;
    --success: #4ade80;
    --warning: #fbbf24;
    --danger: #f87171;
    --dark: #1e293b;
    --darker: #0f172a;
    --light: #f8fafc;
    --lighter: #ffffff;
    --gray: #94a3b8;
    --gray-light: #e2e8f0;
    --border-radius: 0.5rem;
    --border-radius-lg: 1rem;
    --shadow-sm: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
    --shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
    --shadow-md: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
    --shadow-lg: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
    --transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
    background-color: #f1f5f9;
    color: var(--dark);
    line-height: 1.5;
    -webkit-font-smoothing: antialiased;
}

.dashboard-wrapper {
    display: flex;
    min-height: 100vh;
}

.main-content {
    flex: 1;
    padding: 2rem;
    transition: margin-left 0.3s ease;
    max-width: 1200px;
    margin: 0 auto;
    width: 100%;
}

.header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 2rem;
    padding-bottom: 1.5rem;
    border-bottom: 1px solid var(--gray-light);
}

.page-title {
    font-size: 1.75rem;
    font-weight: 700;
    color: var(--darker);
    display: flex;
    align-items: center;
    gap: 0.75rem;
}

.page-title i {
    color: var(--primary);
    font-size: 1.5rem;
}

/* Alert Messages */
.alert {
    padding: 1rem 1.25rem;
    border-radius: var(--border-radius);
    margin-bottom: 1.5rem;
    display: flex;
    align-items: flex-start;
    gap: 0.75rem;
    font-size: 0.9375rem;
    box-shadow: var(--shadow-sm);
    border-left: 4px solid transparent;
}

.alert-success {
    background-color: var(--lighter);
    color: #166534;
    border-left-color: var(--success);
}

.alert-error {
    background-color: var(--lighter);
    color: #991b1b;
    border-left-color: var(--danger);
}

.alert-icon {
    font-size: 1.25rem;
    margin-top: 0.125rem;
}

/* Cards */
.card {
    background: var(--lighter);
    border-radius: var(--border-radius-lg);
    box-shadow: var(--shadow);
    overflow: hidden;
    margin-bottom: 2rem;
    transition: var(--transition);
    border: 1px solid var(--gray-light);
}

.card:hover {
    box-shadow: var(--shadow-md);
    transform: translateY(-2px);
}

.card-header {
    padding: 1.25rem 1.5rem;
    background-color: var(--lighter);
    border-bottom: 1px solid var(--gray-light);
}

.card-title {
    font-size: 1.125rem;
    font-weight: 600;
    color: var(--darker);
    display: flex;
    align-items: center;
    gap: 0.75rem;
}

.card-title i {
    color: var(--primary);
    font-size: 1.1rem;
}

.card-body {
    padding: 1.5rem;
}

/* Form Elements */
.form-group {
    margin-bottom: 1.5rem;
}

.form-label {
    display: block;
    margin-bottom: 0.5rem;
    font-weight: 500;
    color: var(--darker);
    font-size: 0.9375rem;
}

.form-control {
    width: 100%;
    padding: 0.75rem 1rem;
    border: 1px solid var(--gray-light);
    border-radius: var(--border-radius);
    font-size: 0.9375rem;
    transition: var(--transition);
    background-color: var(--lighter);
    color: var(--dark);
}

.form-control:focus {
    outline: none;
    border-color: var(--primary);
    box-shadow: 0 0 0 3px rgba(67, 97, 238, 0.15);
}

textarea.form-control {
    min-height: 120px;
    resize: vertical;
    line-height: 1.6;
}

/* File Upload */
.file-upload-wrapper {
    margin-bottom: 1.5rem;
}

.file-upload-input {
    width: 0.1px;
    height: 0.1px;
    opacity: 0;
    overflow: hidden;
    position: absolute;
    z-index: -1;
}

.file-upload-label {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 2rem;
    border: 2px dashed var(--gray-light);
    border-radius: var(--border-radius);
    background-color: var(--lighter);
    cursor: pointer;
    transition: var(--transition);
}

.file-upload-label:hover {
    border-color: var(--primary);
    background-color: rgba(67, 97, 238, 0.05);
}

.file-upload-icon {
    font-size: 1.75rem;
    color: var(--gray);
    margin-bottom: 0.75rem;
}

.file-upload-text {
    color: var(--gray);
    text-align: center;
    font-size: 0.875rem;
}

.file-upload-text:last-child {
    color: var(--gray);
    font-size: 0.8125rem;
}

/* Image Preview */
.image-preview {
    display: flex;
    flex-wrap: wrap;
    gap: 1rem;
    margin-top: 1rem;
}

.preview-item {
    position: relative;
    border-radius: var(--border-radius);
    overflow: hidden;
    max-width: 200px;
    box-shadow: var(--shadow-sm);
    border: 1px solid var(--gray-light);
}

.preview-item img {
    display: block;
    width: 100%;
    height: auto;
    aspect-ratio: 1/1;
    object-fit: contain;
    background: var(--light);
}

.preview-actions {
    position: absolute;
    bottom: 0;
    left: 0;
    right: 0;
    background: rgba(0, 0, 0, 0.7);
    padding: 0.5rem;
    display: flex;
    justify-content: center;
}

/* Buttons */
.btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 0.625rem 1.25rem;
    border-radius: var(--border-radius);
    font-weight: 500;
    font-size: 0.9375rem;
    cursor: pointer;
    transition: var(--transition);
    border: none;
    gap: 0.5rem;
}

.btn-sm {
    padding: 0.375rem 0.75rem;
    font-size: 0.8125rem;
}

.btn-primary {
    background-color: var(--primary);
    color: white;
}

.btn-primary:hover {
    background-color: var(--primary-dark);
    box-shadow: var(--shadow-md);
}

.btn-secondary {
    background-color: var(--gray-light);
    color: var(--dark);
}

.btn-secondary:hover {
    background-color: var(--gray);
    color: white;
}

.btn-danger {
    background-color: var(--danger);
    color: white;
}

.btn-danger:hover {
    background-color: #dc2626;
    box-shadow: var(--shadow-md);
}

/* Form Actions */
.form-actions {
    display: flex;
    justify-content: flex-end;
    gap: 1rem;
    margin-top: 2rem;
    padding-top: 1.5rem;
    border-top: 1px solid var(--gray-light);
}

/* Social Inputs */
.social-inputs {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 1rem;
}

.social-input-group {
    display: flex;
    align-items: center;
    gap: 0.75rem;
}

.social-icon {
    font-size: 1.25rem;
    width: 40px;
    height: 40px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: var(--border-radius);
    background-color: var(--light);
    flex-shrink: 0;
}

.fa-facebook-f { color: #1877f2; background-color: rgba(24, 119, 242, 0.1); }
.fa-twitter { color: #1da1f2; background-color: rgba(29, 161, 242, 0.1); }
.fa-linkedin-in { color: #0a66c2; background-color: rgba(10, 102, 194, 0.1); }
.fa-instagram { color: #e4405f; background-color: rgba(228, 64, 95, 0.1); }
.fa-tiktok { color: #000000; background-color: rgba(0, 0, 0, 0.1); }
.fa-telegram { color: #0088cc; background-color: rgba(0, 136, 204, 0.1); }

/* Preview Section */
.preview-section {
    margin-top: 3rem;
}

.preview-header {
    margin-bottom: 1.5rem;
}

.preview-title {
    font-size: 1.5rem;
    font-weight: 700;
    color: var(--darker);
    display: flex;
    align-items: center;
    gap: 0.75rem;
}

.preview-title i {
    color: var(--primary);
}

.preview-content {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
    gap: 1.5rem;
}

.preview-card {
    background: var(--lighter);
    border-radius: var(--border-radius);
    padding: 1.5rem;
    box-shadow: var(--shadow-sm);
    border: 1px solid var(--gray-light);
}

.preview-card-title {
    font-size: 1.125rem;
    font-weight: 600;
    margin-bottom: 1rem;
    color: var(--primary);
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.preview-card p {
    margin-bottom: 0.75rem;
    font-size: 0.9375rem;
}

.preview-card strong {
    font-weight: 600;
    color: var(--darker);
}

.preview-image {
    max-width: 100%;
    height: auto;
    border-radius: var(--border-radius);
    margin-top: 0.5rem;
    border: 1px solid var(--gray-light);
}

.social-preview {
    display: flex;
    gap: 0.75rem;
    flex-wrap: wrap;
}

.social-preview a {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 36px;
    height: 36px;
    border-radius: 50%;
    background-color: var(--light);
    color: var(--dark);
    font-size: 1rem;
    transition: var(--transition);
}

.social-preview a:hover {
    transform: translateY(-2px);
    box-shadow: var(--shadow-sm);
}

.map-preview {
    width: 100%;
    height: 200px;
    border-radius: var(--border-radius);
    overflow: hidden;
    margin-top: 1rem;
    border: 1px solid var(--gray-light);
}

.map-preview iframe {
    width: 100%;
    height: 100%;
    border: none;
}

/* Responsive */
@media (max-width: 1024px) {
    .main-content {
        padding: 1.5rem;
    }
}

@media (max-width: 768px) {
    .preview-content {
        grid-template-columns: 1fr;
    }
    
    .social-inputs {
        grid-template-columns: 1fr;
    }
    
    .form-actions {
        flex-direction: column;
    }
    
    .btn {
        width: 100%;
    }
    
    .header {
        flex-direction: column;
        align-items: flex-start;
        gap: 1rem;
    }
}

/* Utility Classes */
.highlight {
    border-color: var(--primary) !important;
    background-color: rgba(67, 97, 238, 0.05) !important;
}
    </style>
</head>
<body>
    <div class="dashboard-wrapper">
        <?php include 'sidebar.php'; ?>
        
        <main class="main-content">
            <div class="header">
                <h1 class="page-title"> System Settings</h1>
            </div>
            
            <?php if (!empty($message)): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle alert-icon"></i>
                    <div><?= htmlspecialchars($message) ?></div>
                </div>
            <?php endif; ?>
            
            <?php if (!empty($error)): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-circle alert-icon"></i>
                    <div><?= htmlspecialchars($error) ?></div>
                </div>
            <?php endif; ?>
            
            <form id="settingsForm" method="post" enctype="multipart/form-data">
                <!-- Login Settings Section -->
                <div class="card">
                    <div class="card-header">
                        <h2 class="card-title"><i class="fas fa-sign-in-alt"></i> Login Page Settings</h2>
                    </div>
                    <div class="card-body">
                        <div class="form-group">
                            <label for="login_title" class="form-label">Login Title</label>
                            <input type="text" id="login_title" name="login_title" class="form-control" 
                                   value="<?= htmlspecialchars($login_settings['login_title']) ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="description" class="form-label">Description</label>
                            <textarea id="description" name="description" class="form-control" placeholder="Text that appears below the title"><?= 
                                htmlspecialchars($login_settings['description']) 
                            ?></textarea>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Logo</label>
                            <div class="file-upload-wrapper">
                                <input type="file" id="logo" name="logo" class="file-upload-input" accept="image/*">
                                <label for="logo" class="file-upload-label">
                                    <i class="fas fa-cloud-upload-alt file-upload-icon"></i>
                                    <span class="file-upload-text">Click to upload or drag and drop</span>
                                    <span class="file-upload-text">PNG, JPG, GIF (Max 5MB)</span>
                                </label>
                            </div>
                            <?php if (!empty($login_settings['logo_path'])): ?>
                            <div class="image-preview">
                                <div class="preview-item" data-original="1">
                                    <img src="<?= $login_settings['logo_path'] ?>" alt="Current Logo">
                                    <div class="preview-actions">
                                        <button type="button" class="btn btn-danger btn-sm" 
                                                onclick="document.getElementById('remove_logo').value='1'; this.closest('.preview-item').style.display='none'">
                                            <i class="fas fa-trash"></i> Remove
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <input type="hidden" id="remove_logo" name="remove_logo" value="0">
                            <?php endif; ?>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Background Image</label>
                            <div class="file-upload-wrapper">
                                <input type="file" id="bg_image" name="bg_image" class="file-upload-input" accept="image/*">
                                <label for="bg_image" class="file-upload-label">
                                    <i class="fas fa-cloud-upload-alt file-upload-icon"></i>
                                    <span class="file-upload-text">Click to upload or drag and drop</span>
                                    <span class="file-upload-text">PNG, JPG, GIF (Max 5MB)</span>
                                </label>
                            </div>
                            <?php if (!empty($login_settings['bg_image_path'])): ?>
                            <div class="image-preview">
                                <div class="preview-item" data-original="1">
                                    <img src="<?= $login_settings['bg_image_path'] ?>" alt="Current Background">
                                    <div class="preview-actions">
                                        <button type="button" class="btn btn-danger btn-sm" 
                                                onclick="document.getElementById('remove_bg_image').value='1'; this.closest('.preview-item').style.display='none'">
                                            <i class="fas fa-trash"></i> Remove
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <input type="hidden" id="remove_bg_image" name="remove_bg_image" value="0">
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                
                <!-- Company Information Section -->
                <div class="card">
                    <div class="card-header">
                        <h2 class="card-title"><i class="fas fa-building"></i> Company Information</h2>
                    </div>
                    <div class="card-body">
                        <div class="form-group">
                            <label for="company_name" class="form-label">Company Name</label>
                            <input type="text" id="company_name" name="company_name" class="form-control" 
                                   value="<?= htmlspecialchars($company_settings['company_name']) ?>" placeholder="Your company name">
                        </div>
                        
                        <div class="form-group">
                            <label for="email" class="form-label">Contact Email</label>
                            <input type="email" id="email" name="email" class="form-control" 
                                   value="<?= htmlspecialchars($company_settings['email']) ?>" placeholder="contact@company.com">
                        </div>
                        
                        <div class="form-group">
                            <label for="phone" class="form-label">Phone Number</label>
                            <input type="tel" id="phone" name="phone" class="form-control" 
                                   value="<?= htmlspecialchars($company_settings['phone']) ?>" placeholder="+1 (123) 456-7890">
                        </div>
                        
                        <div class="form-group">
                            <label for="address" class="form-label">Address</label>
                            <textarea id="address" name="address" class="form-control" placeholder="Company physical address"><?= 
                                htmlspecialchars($company_settings['address']) 
                            ?></textarea>
                        </div>
                        
                        <div class="form-group">
                            <label for="map_location" class="form-label">Map Embed Code</label>
                            <textarea id="map_location" name="map_location" class="form-control" placeholder="<iframe src='...'></iframe>"><?= 
                                htmlspecialchars($company_settings['map_location']) 
                            ?></textarea>
                            <small style="color: var(--gray); display: block; margin-top: 0.5rem;">
                                Paste Google Maps iframe code here
                            </small>
                        </div>
                        
                        <div class="form-group">
                            <label for="working_hours" class="form-label">Working Hours</label>
                            <textarea id="working_hours" name="working_hours" class="form-control" placeholder="Monday-Friday: 9AM-5PM\nSaturday: 10AM-2PM"><?= 
                                htmlspecialchars($company_settings['working_hours']) 
                            ?></textarea>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Social Media Links</label>
                            <div class="social-inputs">
                                <div class="social-input-group">
                                    <i class="fab fa-facebook-f social-icon"></i>
                                    <input type="url" name="social_facebook" class="form-control" 
                                           placeholder="https://facebook.com/yourpage" value="<?= htmlspecialchars($company_settings['social_facebook']) ?>">
                                </div>
                                <div class="social-input-group">
                                    <i class="fab fa-twitter social-icon"></i>
                                    <input type="url" name="social_twitter" class="form-control" 
                                           placeholder="https://twitter.com/yourhandle" value="<?= htmlspecialchars($company_settings['social_twitter']) ?>">
                                </div>
                                <div class="social-input-group">
                                    <i class="fab fa-linkedin-in social-icon"></i>
                                    <input type="url" name="social_linkedin" class="form-control" 
                                           placeholder="https://linkedin.com/company/yourcompany" value="<?= htmlspecialchars($company_settings['social_linkedin']) ?>">
                                </div>
                                <div class="social-input-group">
                                    <i class="fab fa-instagram social-icon"></i>
                                    <input type="url" name="social_instagram" class="form-control" 
                                           placeholder="https://instagram.com/yourprofile" value="<?= htmlspecialchars($company_settings['social_instagram']) ?>">
                                </div>
                                <div class="social-input-group">
                                    <i class="fab fa-tiktok social-icon"></i>
                                    <input type="url" name="social_tiktok" class="form-control" 
                                           placeholder="https://tiktok.com/@yourprofile" value="<?= htmlspecialchars($company_settings['social_tiktok']) ?>">
                                </div>
                                <div class="social-input-group">
                                    <i class="fab fa-telegram social-icon"></i>
                                    <input type="url" name="social_telegram" class="form-control" 
                                           placeholder="https://t.me/yourchannel" value="<?= htmlspecialchars($company_settings['social_telegram']) ?>">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="form-actions">
                    <button type="button" id="resetBtn" class="btn btn-secondary">
                        <i class="fas fa-undo"></i> Reset Changes
                    </button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> Save All Settings
                    </button>
                </div>
            </form>
            
            <!-- Settings Preview Section -->
            <div class="preview-section">
                <div class="preview-header">
                    <h2 class="preview-title"><i class="fas fa-eye"></i> Current Settings Preview</h2>
                </div>
                
                <div class="preview-content">
                    <!-- Login Preview -->
                    <div class="preview-card">
                        <h3 class="preview-card-title"><i class="fas fa-sign-in-alt"></i> Login Page</h3>
                        <p><strong>Title:</strong> <?= htmlspecialchars($login_settings['login_title']) ?></p>
                        <p><strong>Description:</strong> <?= nl2br(htmlspecialchars($login_settings['description'])) ?></p>
                        <?php if (!empty($login_settings['logo_path'])): ?>
                        <p><strong>Logo:</strong></p>
                        <img src="<?= $login_settings['logo_path'] ?>" class="preview-image" style="max-height: 100px;">
                        <?php endif; ?>
                        <?php if (!empty($login_settings['bg_image_path'])): ?>
                        <p><strong>Background:</strong></p>
                        <img src="<?= $login_settings['bg_image_path'] ?>" class="preview-image" style="max-height: 100px;">
                        <?php endif; ?>
                    </div>
                    
                    <!-- Company Preview -->
                    <div class="preview-card">
                        <h3 class="preview-card-title"><i class="fas fa-building"></i> Company Information</h3>
                        <p><strong>Name:</strong> <?= htmlspecialchars($company_settings['company_name']) ?></p>
                        <p><strong>Email:</strong> <?= htmlspecialchars($company_settings['email']) ?></p>
                        <p><strong>Phone:</strong> <?= htmlspecialchars($company_settings['phone']) ?></p>
                        <p><strong>Address:</strong> <?= nl2br(htmlspecialchars($company_settings['address'])) ?></p>
                        <p><strong>Hours:</strong> <?= nl2br(htmlspecialchars($company_settings['working_hours'])) ?></p>
                    </div>
                    
                    <!-- Social Media Preview -->
                    <div class="preview-card">
                        <h3 class="preview-card-title"><i class="fas fa-share-alt"></i> Social Media</h3>
                        <div class="social-preview">
                            <?php if (!empty($company_settings['social_facebook'])): ?>
                            <a href="<?= htmlspecialchars($company_settings['social_facebook']) ?>" target="_blank">
                                <i class="fab fa-facebook-f"></i>
                            </a>
                            <?php endif; ?>
                            <?php if (!empty($company_settings['social_twitter'])): ?>
                            <a href="<?= htmlspecialchars($company_settings['social_twitter']) ?>" target="_blank">
                                <i class="fab fa-twitter"></i>
                            </a>
                            <?php endif; ?>
                            <?php if (!empty($company_settings['social_linkedin'])): ?>
                            <a href="<?= htmlspecialchars($company_settings['social_linkedin']) ?>" target="_blank">
                                <i class="fab fa-linkedin-in"></i>
                            </a>
                            <?php endif; ?>
                            <?php if (!empty($company_settings['social_instagram'])): ?>
                            <a href="<?= htmlspecialchars($company_settings['social_instagram']) ?>" target="_blank">
                                <i class="fab fa-instagram"></i>
                            </a>
                            <?php endif; ?>
                            <?php if (!empty($company_settings['social_tiktok'])): ?>
                            <a href="<?= htmlspecialchars($company_settings['social_tiktok']) ?>" target="_blank">
                                <i class="fab fa-tiktok"></i>
                            </a>
                            <?php endif; ?>
                            <?php if (!empty($company_settings['social_telegram'])): ?>
                            <a href="<?= htmlspecialchars($company_settings['social_telegram']) ?>" target="_blank">
                                <i class="fab fa-telegram"></i>
                            </a>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <!-- Map Preview -->
                    <?php if (!empty($company_settings['map_location'])): ?>
                    <div class="preview-card">
                        <h3 class="preview-card-title"><i class="fas fa-map-marked-alt"></i> Location Map</h3>
                        <div class="map-preview">
                            <?= htmlspecialchars_decode($company_settings['map_location']) ?>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>
    
    <script>
        // File Upload Preview
        document.querySelectorAll('.file-upload-input').forEach(input => {
            const label = input.nextElementSibling;
            
            // Highlight when dragging over
            ['dragenter', 'dragover'].forEach(eventName => {
                label.addEventListener(eventName, () => label.classList.add('highlight'));
            });
            
            // Remove highlight
            ['dragleave', 'drop'].forEach(eventName => {
                label.addEventListener(eventName, () => label.classList.remove('highlight'));
            });
            
            // Prevent default behaviors
            ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
                label.addEventListener(eventName, e => e.preventDefault());
            });
            
            // Handle dropped files
            label.addEventListener('drop', e => {
                input.files = e.dataTransfer.files;
                updatePreview(input);
            });
            
            // Handle selected files
            input.addEventListener('change', () => updatePreview(input));
            
            function updatePreview(input) {
                const previewContainer = input.closest('.form-group').querySelector('.image-preview');
                if (!previewContainer) return;
                
                // Clear any temporary previews (not marked as original)
                const tempPreviews = previewContainer.querySelectorAll('.preview-item:not([data-original])');
                tempPreviews.forEach(preview => preview.remove());
                
                if (input.files.length > 0) {
                    const reader = new FileReader();
                    reader.onload = e => {
                        const previewItem = document.createElement('div');
                        previewItem.className = 'preview-item';
                        previewItem.innerHTML = `
                            <img src="${e.target.result}" alt="Preview">
                            <div class="preview-actions">
                                <button type="button" class="btn btn-danger btn-sm" 
                                        onclick="this.closest('.preview-item').remove()">
                                    <i class="fas fa-trash"></i> Remove
                                </button>
                            </div>
                        `;
                        previewContainer.appendChild(previewItem);
                    };
                    reader.readAsDataURL(input.files[0]);
                }
            }
        });

        // Reset Button
        document.getElementById('resetBtn').addEventListener('click', function() {
            if (confirm('Are you sure you want to reset all changes? Any unsaved changes will be lost.')) {
                // Reset form fields to their original values
                document.getElementById('login_title').value = '<?= addslashes($login_settings["login_title"]) ?>';
                document.getElementById('description').value = '<?= addslashes($login_settings["description"]) ?>';
                document.getElementById('company_name').value = '<?= addslashes($company_settings["company_name"]) ?>';
                document.getElementById('email').value = '<?= addslashes($company_settings["email"]) ?>';
                document.getElementById('phone').value = '<?= addslashes($company_settings["phone"]) ?>';
                document.getElementById('address').value = '<?= addslashes($company_settings["address"]) ?>';
                document.getElementById('map_location').value = '<?= addslashes($company_settings["map_location"]) ?>';
                document.getElementById('working_hours').value = '<?= addslashes($company_settings["working_hours"]) ?>';
                document.querySelector('input[name="social_facebook"]').value = '<?= addslashes($company_settings["social_facebook"]) ?>';
                document.querySelector('input[name="social_twitter"]').value = '<?= addslashes($company_settings["social_twitter"]) ?>';
                document.querySelector('input[name="social_linkedin"]').value = '<?= addslashes($company_settings["social_linkedin"]) ?>';
                document.querySelector('input[name="social_instagram"]').value = '<?= addslashes($company_settings["social_instagram"]) ?>';
                document.querySelector('input[name="social_tiktok"]').value = '<?= addslashes($company_settings["social_tiktok"]) ?>';
                document.querySelector('input[name="social_telegram"]').value = '<?= addslashes($company_settings["social_telegram"]) ?>';
                
                // Reset file inputs
                document.getElementById('logo').value = '';
                document.getElementById('bg_image').value = '';
                
                // Reset remove flags
                document.getElementById('remove_logo').value = '0';
                document.getElementById('remove_bg_image').value = '0';
                
                // Show existing images again
                document.querySelectorAll('.preview-item[data-original]').forEach(item => {
                    item.style.display = '';
                });
                
                // Clear any new previews
                document.querySelectorAll('.image-preview').forEach(container => {
                    const newPreviews = container.querySelectorAll('.preview-item:not([data-original])');
                    newPreviews.forEach(preview => preview.remove());
                });
            }
        });

        // Mobile Menu Toggle
        const mobileMenuBtn = document.querySelector('.mobile-menu-btn');
        const sidebar = document.querySelector('.sidebar');
        
        function checkScreenSize() {
            if (window.innerWidth <= 1024) {
                if (mobileMenuBtn) mobileMenuBtn.style.display = 'flex';
                if (sidebar) sidebar.classList.remove('active');
            } else {
                if (mobileMenuBtn) mobileMenuBtn.style.display = 'none';
                if (sidebar) sidebar.classList.add('active');
            }
        }
        
        if (mobileMenuBtn) {
            mobileMenuBtn.addEventListener('click', () => {
                if (sidebar) sidebar.classList.toggle('active');
            });
        }
        
        window.addEventListener('resize', checkScreenSize);
        checkScreenSize();
    </script>
</body>
</html>