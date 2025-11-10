<?php
session_start();
require_once 'connections.php';

// Redirect if not logged in
if (!isset($_SESSION['UserLogin'])) {
    header("Location: login.php");
    exit();
}

// Check role from session
if ($_SESSION['Role'] !== 'employee') {
    header("Location: create_ticket.php");
    exit();
}

$conn = connection();
$username = $_SESSION['UserLogin'];

// Fetch Employee ID
$query = "SELECT id, first_name, last_name FROM users WHERE username = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("s", $username);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();

if (!$user) {
    die("User not found");
}

$employee_id = $user['id'];
$user_fullname = $user['first_name'] . ' ' . $user['last_name'];

$successMessage = "";
$errorMessage = "";

// Process Form Submission
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $description = trim($_POST['description'] ?? '');
    $priority = $_POST['priority'] ?? 'Normal';
    $deadline = !empty($_POST['deadline']) ? $_POST['deadline'] : NULL;
    $category = $_POST['category'] ?? 'General';

    // Handle File Upload
    $file_path = NULL;
    if (!empty($_FILES["file"]["name"])) {
        $target_dir = "uploads/";
        if (!is_dir($target_dir)) {
            mkdir($target_dir, 0755, true);
        }
        
        $file_name = time() . '_' . preg_replace('/[^a-zA-Z0-9\._-]/', '', basename($_FILES["file"]["name"]));
        $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
        $allowed_ext = ['jpg', 'png', 'jpeg', 'pdf', 'mp4', 'doc', 'docx', 'xls', 'xlsx'];

        if (in_array($file_ext, $allowed_ext)) {
            $file_path = $file_name;
            $target_file = $target_dir . $file_path;
            
            if (!move_uploaded_file($_FILES["file"]["tmp_name"], $target_file)) {
                $errorMessage = "❌ Error uploading file.";
            }
        } else {
            $errorMessage = "❌ Invalid file format. Allowed: JPG, PNG, JPEG, PDF, MP4, DOC, XLS.";
        }
    }

    // Insert into tickets table
    if (empty($errorMessage) && !empty($description)) {
        $queryInsert = "INSERT INTO tickets (user_id, description, priority, deadline, file_path, status, category, created_at) 
                        VALUES (?, ?, ?, ?, ?, 'pending', ?, NOW())";

        $stmt = $conn->prepare($queryInsert);
        $stmt->bind_param("isssss", $employee_id, $description, $priority, $deadline, $file_path, $category);

        if ($stmt->execute()) {
            $ticket_id = $stmt->insert_id;
            header("Location: create_ticket.php?created=" . $ticket_id);
            exit();
        } else {
            $errorMessage = "❌ Database Error: " . $stmt->error;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create New Ticket | Gourmet Farm Inc.</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    <style>
        :root {
            --primary-color: #2c3e50;
            --secondary-color: #3498db;
            --accent-color: #e74c3c;
            --light-bg: #f8f9fa;
            --dark-bg: #343a40;
        }
        
        body {
            background-color: #f5f7fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .sidebar {
            background: var(--primary-color);
            color: white;
            min-height: 100vh;
            box-shadow: 2px 0 10px rgba(0,0,0,0.1);
        }
        
        .main-content {
            margin-left: 250px;
            padding: 30px;
            transition: all 0.3s;
        }
        
        @media (max-width: 992px) {
            .main-content {
                margin-left: 0;
            }
        }
        
        .card {
            border: none;
            border-radius: 10px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            margin-bottom: 30px;
            overflow: hidden;
        }
        
        .card-header {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            color: white;
            padding: 20px;
            border-bottom: none;
        }
        
        .form-control, .form-select {
            border-radius: 8px;
            padding: 12px 15px;
            border: 1px solid #e0e0e0;
            transition: all 0.3s;
        }
        
        .form-control:focus, .form-select:focus {
            border-color: var(--secondary-color);
            box-shadow: 0 0 0 0.25rem rgba(52, 152, 219, 0.25);
        }
        
        .btn-primary {
            background-color: var(--secondary-color);
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
            font-weight: 500;
            transition: all 0.3s;
        }
        
        .btn-primary:hover {
            background-color: #2980b9;
            transform: translateY(-2px);
        }
        
        .priority-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            margin-right: 8px;
        }
        
        .priority-normal {
            background-color: #2ecc71;
            color: white;
        }
        
        .priority-priority {
            background-color: #f39c12;
            color: white;
        }
        
        .priority-urgent {
            background-color: #e74c3c;
            color: white;
        }
        
        .user-profile {
            display: flex;
            align-items: center;
            margin-bottom: 30px;
        }
        
        .user-avatar {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background-color: var(--secondary-color);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            font-weight: bold;
            margin-right: 15px;
        }
        
        .file-upload {
            position: relative;
            overflow: hidden;
            display: inline-block;
        }
        
        .file-upload-btn {
            border: 2px dashed #ddd;
            border-radius: 8px;
            padding: 30px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
            width: 100%;
        }
        
        .file-upload-btn:hover {
            border-color: var(--secondary-color);
            background-color: rgba(52, 152, 219, 0.05);
        }
        
        .file-upload-input {
            position: absolute;
            left: 0;
            top: 0;
            opacity: 0;
            width: 100%;
            height: 100%;
            cursor: pointer;
        }
        
        .progress-container {
            margin-top: 15px;
            display: none;
        }
        
        .category-tag {
            display: inline-block;
            padding: 5px 12px;
            background-color: #e0f7fa;
            border-radius: 20px;
            font-size: 12px;
            color: #00838f;
            margin-right: 8px;
            margin-bottom: 8px;
        }
        
        .ticket-preview {
            background-color: white;
            border-radius: 8px;
            padding: 20px;
            margin-top: 20px;
            border: 1px solid #eee;
        }
    </style>
</head>
<body>

<?php include 'employeesidebar.php'; ?>

<div class="main-content">
    <div class="container-fluid">
        <!-- User Profile Header -->
        <div class="user-profile">
            <div class="user-avatar">
                <?= strtoupper(substr($user['first_name'], 0, 1) . substr($user['last_name'], 0, 1)) ?>
            </div>
            <div>
                <h3>Create New Support Ticket</h3>
                <p class="text-muted"><?= htmlspecialchars($user_fullname) ?> | <?= htmlspecialchars($username) ?></p>
            </div>
        </div>

        <?php if (!empty($errorMessage)): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <?= $errorMessage ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <?php if (isset($_GET['created'])): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="bi bi-check-circle-fill"></i> Ticket #<?= htmlspecialchars($_GET['created']) ?> created successfully!
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <div class="row">
            <div class="col-lg-8">
                <div class="card">
                    <div class="card-header">
                        <h4 class="mb-0"><i class="bi bi-ticket-detailed"></i> Ticket Details</h4>
                    </div>
                    <div class="card-body">
                        <form method="POST" action="create_ticket.php" enctype="multipart/form-data" id="ticketForm">
                            <!-- Category -->
                            <div class="mb-4">
                                <label class="form-label">Category</label>
                                <select name="category" class="form-select" required>
                                    <option value="General" selected>General Inquiry</option>
                                    <option value="Technical">Technical Issue</option>
                                    <option value="Hardware">Hardware Problem</option>
                                    <option value="Software">Software Problem</option>
                                    <option value="Account">Account Issue</option>
                                    <option value="Other">Other</option>
                                </select>
                            </div>

                            <!-- Description -->
                            <div class="mb-4">
                                <label class="form-label">Description <span class="text-danger">*</span></label>
                                <textarea name="description" class="form-control" rows="6" required 
                                    placeholder="Describe your issue in detail..."><?= htmlspecialchars($_POST['description'] ?? '') ?></textarea>
                            </div>

                            <!-- File Upload -->
                            <div class="mb-4">
                                <label class="form-label">Attachments (Optional)</label>
                                <div class="file-upload">
                                    <label class="file-upload-btn">
                                        <i class="bi bi-cloud-arrow-up" style="font-size: 24px;"></i>
                                        <p class="mt-2">Drag & drop files here or click to browse</p>
                                        <small class="text-muted">Max file size: 10MB • Allowed: JPG, PNG, PDF, DOC, XLS, MP4</small>
                                        <input type="file" name="file" class="file-upload-input" id="fileInput">
                                    </label>
                                </div>
                                <div class="progress-container" id="progressContainer">
                                    <div class="progress mt-3">
                                        <div class="progress-bar" role="progressbar" style="width: 0%"></div>
                                    </div>
                                    <small class="text-muted" id="fileInfo"></small>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-6">
                                    <!-- Priority -->
                                    <div class="mb-4">
                                        <label class="form-label">Priority</label>
                                        <select name="priority" class="form-select" required>
                                            <option value="Normal" selected>
                                                <span class="priority-badge priority-normal">Normal</span> Standard request
                                            </option>
                                            <option value="Priority">
                                                <span class="priority-badge priority-priority">Priority</span> Important issue
                                            </option>
                                            <option value="Urgent">
                                                <span class="priority-badge priority-urgent">Urgent</span> Critical problem
                                            </option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <!-- Deadline -->
                                    <div class="mb-4">
                                        <label class="form-label">Deadline (Optional)</label>
                                        <input type="date" name="deadline" class="form-control" 
                                            value="<?= htmlspecialchars($_POST['deadline'] ?? '') ?>" id="deadlinePicker">
                                    </div>
                                </div>
                            </div>

                            <div class="d-flex justify-content-between mt-4">
                                <a href="view_tickets.php" class="btn btn-outline-secondary">
                                    <i class="bi bi-arrow-left"></i> Back to Tickets
                                </a>
                                <button type="submit" class="btn btn-primary">
                                    <i class="bi bi-send-fill"></i> Submit Ticket
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            
            <div class="col-lg-4">
                <div class="card">
                    <div class="card-header">
                        <h4 class="mb-0"><i class="bi bi-info-circle"></i> Ticket Guidelines</h4>
                    </div>
                    <div class="card-body">
                        <h5>Before submitting:</h5>
                        <ul class="list-unstyled">
                            <li class="mb-2"><i class="bi bi-check-circle text-success"></i> Provide clear description</li>
                            <li class="mb-2"><i class="bi bi-check-circle text-success"></i> Include relevant screenshots</li>
                            <li class="mb-2"><i class="bi bi-check-circle text-success"></i> Select proper category</li>
                            <li class="mb-2"><i class="bi bi-check-circle text-success"></i> Set realistic deadline</li>
                        </ul>
                        
                        <hr>
                        
                        <h5>What happens next?</h5>
                        <ol>
                            <li class="mb-2">Ticket is assigned to support team</li>
                            <li class="mb-2">You'll receive confirmation email</li>
                            <li class="mb-2">Support agent will contact you</li>
                            <li class="mb-2">Progress updates via email</li>
                        </ol>
                        
                        <div class="alert alert-info mt-3">
                            <i class="bi bi-clock-history"></i> Average response time: <strong>2-4 business hours</strong>
                        </div>
                    </div>
                </div>
                
                <div class="card mt-4">
                    <div class="card-header">
                        <h4 class="mb-0"><i class="bi bi-lightning-charge"></i> Quick Actions</h4>
                    </div>
                    <div class="card-body">
                        <a href="knowledge_base.php" class="btn btn-outline-primary w-100 mb-2">
                            <i class="bi bi-book"></i> Knowledge Base
                        </a>
                        <a href="faq.php" class="btn btn-outline-primary w-100 mb-2">
                            <i class="bi bi-question-circle"></i> FAQ
                        </a>
                        <a href="live_chat.php" class="btn btn-outline-primary w-100">
                            <i class="bi bi-chat-dots"></i> Live Chat
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script>
    // Initialize date picker
    flatpickr("#deadlinePicker", {
        minDate: "today",
        dateFormat: "Y-m-d",
        allowInput: true
    });
    
    // File upload handling
    document.getElementById('fileInput').addEventListener('change', function(e) {
        const file = e.target.files[0];
        const progressContainer = document.getElementById('progressContainer');
        const fileInfo = document.getElementById('fileInfo');
        const progressBar = progressContainer.querySelector('.progress-bar');
        
        if (file) {
            // Show file info
            fileInfo.textContent = `Selected: ${file.name} (${(file.size / 1024 / 1024).toFixed(2)} MB)`;
            progressContainer.style.display = 'block';
            
            // Simulate upload progress (in a real app, you'd use AJAX)
            let progress = 0;
            const interval = setInterval(() => {
                progress += 5;
                progressBar.style.width = `${progress}%`;
                
                if (progress >= 100) {
                    clearInterval(interval);
                    progressBar.classList.add('bg-success');
                    fileInfo.innerHTML += ' <i class="bi bi-check-circle text-success"></i>';
                }
            }, 100);
        }
    });
    
    // Form submission handling
    document.getElementById('ticketForm').addEventListener('submit', function(e) {
        // You could add additional validation here
        const description = this.elements['description'].value.trim();
        if (description.length < 20) {
            e.preventDefault();
            alert('Please provide a more detailed description (at least 20 characters)');
        }
    });
</script>
</body>
</html>