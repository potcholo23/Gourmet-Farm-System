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
$query = "SELECT id FROM users WHERE username = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("s", $username);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();

if (!$user) {
    die("User not found");
}

$employee_id = $user['id'];

$successMessage = "";
$errorMessage = "";

// Process Form Submission
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $description = trim($_POST['description'] ?? '');
    $priority = $_POST['priority'] ?? 'Normal';
    $deadline_date = $_POST['deadline_date'] ?? '';
    $deadline_time = $_POST['deadline_time'] ?? '';

    // Combine date and time into DATETIME format
    $deadline = NULL;
    if (!empty($deadline_date) && !empty($deadline_time)) {
        $deadline = $deadline_date . ' ' . $deadline_time . ':00';
    } elseif (!empty($deadline_date)) {
        $deadline = $deadline_date . ' 00:00:00';
    }

    // Handle File Upload
    $file_path = NULL;
    if (!empty($_FILES["file"]["name"])) {
        $target_dir = "uploads/";
        if (!is_dir($target_dir)) {
            mkdir($target_dir, 0755, true);
        }

        $file_name = time() . '_' . preg_replace('/[^a-zA-Z0-9\._-]/', '', basename($_FILES["file"]["name"]));
        $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
        $allowed_ext = ['jpg', 'png', 'jpeg', 'pdf', 'mp4', 'mov', 'avi', 'mkv', 'webm'];
        $max_file_size = 1024 * 1024 * 1024; // 1GB

        // Validate file
        if ($_FILES["file"]["size"] > $max_file_size) {
            $errorMessage = "❌ File size exceeds 1GB limit.";
        } elseif (!in_array($file_ext, $allowed_ext)) {
            $errorMessage = "❌ Invalid file format. Allowed: JPG, PNG, JPEG, PDF, MP4, MOV, AVI, MKV, WEBM.";
        } elseif ($_FILES["file"]["error"] !== UPLOAD_ERR_OK) {
            $errorMessage = "❌ Upload error: " . $_FILES["file"]["error"];
        } else {
            $file_path = $file_name;
            $target_file = $target_dir . $file_path;

            if (!move_uploaded_file($_FILES["file"]["tmp_name"], $target_file)) {
                $errorMessage = "❌ Error uploading file. Please try again.";
            }
        }
    }

    // Insert into tickets table
    if (empty($errorMessage) && !empty($description)) {
        $queryInsert = "INSERT INTO tickets (user_id, description, priority, deadline, file_path, status, created_at) 
                        VALUES (?, ?, ?, ?, ?, 'pending', NOW())";

        $stmt = $conn->prepare($queryInsert);
        $stmt->bind_param("issss", $employee_id, $description, $priority, $deadline, $file_path);

        if ($stmt->execute()) {
            $ticket_id = $stmt->insert_id;
            header("Location: create_ticket.php?created=" . $ticket_id);
            exit();
        } else {
            $errorMessage = "❌ Database Error: " . $stmt->error;
        }
    }
}

// Show success message if ticket was created
if (isset($_GET['created'])) {
    $successMessage = "✅ Ticket #" . htmlspecialchars($_GET['created']) . " created successfully!";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create New Ticket</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        :root {
            --primary-color: #4e73df;
            --secondary-color: #f8f9fc;
            --accent-color: #2e59d9;
            --text-color: #5a5c69;
            --success-color: #1cc88a;
            --danger-color: #e74a3b;
            --warning-color: #f6c23e;
        }
        
        body {
            font-family: 'Nunito', -apple-system, BlinkMacSystemFont, sans-serif;
            background-color: var(--secondary-color);
            color: var(--text-color);
        }
        
        .sidebar {
            min-height: 100vh;
        }
        
        .content {
            margin-left: 250px;
            padding: 2rem;
            transition: all 0.3s;
        }
        
        @media (max-width: 992px) {
            .content {
                margin-left: 0;
            }
        }
        
        .card {
            border: none;
            border-radius: 0.35rem;
            box-shadow: 0 0.15rem 1.75rem 0 rgba(58, 59, 69, 0.15);
        }
        
        .card-header {
            background-color: var(--primary-color);
            color: white;
            font-weight: 600;
            border-radius: 0.35rem 0.35rem 0 0 !important;
        }
        
        .form-control, .form-select {
            border: 1px solid #d1d3e2;
            border-radius: 0.35rem;
            padding: 0.75rem 1rem;
        }
        
        .form-control:focus, .form-select:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 0.2rem rgba(78, 115, 223, 0.25);
        }
        
        .btn-primary {
            background-color: var(--primary-color);
            border-color: var(--primary-color);
            padding: 0.5rem 1.5rem;
        }
        
        .btn-primary:hover {
            background-color: var(--accent-color);
            border-color: var(--accent-color);
        }
        
        .priority-badge {
            padding: 0.35em 0.65em;
            font-size: 0.75em;
            font-weight: 700;
            border-radius: 0.25rem;
        }
        
        .priority-Normal {
            background-color: #858796;
            color: white;
        }
        
        .priority-Priority {
            background-color: var(--warning-color);
            color: #000;
        }
        
        .priority-Urgent {
            background-color: var(--danger-color);
            color: white;
        }
        
        .file-upload-container {
            border: 2px dashed #d1d3e2;
            border-radius: 0.35rem;
            padding: 2rem;
            text-align: center;
            background-color: #f8f9fc;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .file-upload-container:hover {
            border-color: var(--primary-color);
            background-color: rgba(78, 115, 223, 0.05);
        }
        
        .file-upload-container.dragover {
            border-color: var(--success-color);
            background-color: rgba(28, 200, 138, 0.05);
        }
        
        .file-preview {
            margin-top: 1rem;
            display: none;
        }
        
        .file-preview img, .file-preview video {
            max-width: 100%;
            max-height: 300px;
            border-radius: 0.35rem;
            display: block;
            margin: 0 auto;
        }
        
        .file-icon {
            font-size: 3rem;
            color: #6c757d;
        }
        
        .file-info-box {
            background-color: #f8f9fa;
            border-radius: 0.35rem;
            padding: 1rem;
            margin-top: 1rem;
        }
        
        .required-field::after {
            content: " *";
            color: var(--danger-color);
        }
        
        .ticket-success {
            background-color: rgba(28, 200, 138, 0.1);
            border-left: 4px solid var(--success-color);
        }
        
        .progress {
            height: 10px;
            margin-top: 10px;
            display: none;
        }
        
        .file-type-icon {
            font-size: 2.5rem;
            margin-right: 15px;
        }
    </style>
</head>
<body>
    <div class="d-flex">
        <?php include 'employeesidebar.php'; ?>
        
        <div class="content w-100">
            <div class="container-fluid">
                <div class="d-sm-flex align-items-center justify-content-between mb-4">
                    <h1 class="h3 mb-0 text-gray-800">Create New Ticket</h1>
                </div>
                
                <?php if (!empty($successMessage)): ?>
                    <div class="alert alert-success ticket-success alert-dismissible fade show" role="alert">
                        <?= $successMessage ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>
                
                <?php if (!empty($errorMessage)): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <?= $errorMessage ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>
                
                <div class="card shadow mb-4">
                    <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
                        <h6 class="m-0 font-weight-bold">Ticket Details</h6>
                        <div class="dropdown no-arrow">
                            <a class="dropdown-toggle" href="#" role="button" id="dropdownMenuLink" 
                               data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="bi bi-three-dots-vertical"></i>
                            </a>
                            <ul class="dropdown-menu dropdown-menu-end shadow" aria-labelledby="dropdownMenuLink">
                                <li><a class="dropdown-item" href="#"><i class="bi bi-question-circle me-2"></i> Help</a></li>
                                <li><a class="dropdown-item" href="view_tickets.php"><i class="bi bi-list-ul me-2"></i> My Tickets</a></li>
                            </ul>
                        </div>
                    </div>
                    <div class="card-body">
                        <form method="POST" action="create_ticket.php" enctype="multipart/form-data" id="ticketForm">
                            <div class="row mb-4">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label class="form-label required-field">Description</label>
                                        <textarea name="description" class="form-control" rows="5" required 
                                                  placeholder="Describe your issue in detail..."><?= 
                                            htmlspecialchars($_POST['description'] ?? '') ?></textarea>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label class="form-label">Attachments</label>
                                        <div class="file-upload-container" id="fileDropArea">
                                            <i class="bi bi-cloud-arrow-up display-4 text-muted mb-3"></i>
                                            <p class="mb-2">Drag & drop files here or click to browse</p>
                                            <p class="small text-muted">Supported formats: JPG, PNG, PDF, MP4, MOV, AVI </p>
                                            <input type="file" name="file" id="fileInput" class="d-none" 
                                                   accept=".jpg,.jpeg,.png,.pdf,.mp4,.mov,.avi,.mkv,.webm">
                                            <button type="button" class="btn btn-sm btn-outline-primary mt-2" 
                                                    onclick="document.getElementById('fileInput').click()">
                                                <i class="bi bi-folder2-open"></i> Select File
                                            </button>
                                            <div class="progress" id="uploadProgress">
                                                <div class="progress-bar progress-bar-striped progress-bar-animated" 
                                                     role="progressbar" style="width: 0%"></div>
                                            </div>
                                        </div>
                                        <div class="file-preview mt-3" id="filePreview">
                                            <div class="d-flex align-items-center mb-3">
                                                <i class="bi bi-file-earmark file-type-icon" id="fileTypeIcon"></i>
                                                <div>
                                                    <h6 id="fileName" class="mb-1"></h6>
                                                    <span id="fileSize" class="small text-muted"></span>
                                                </div>
                                            </div>
                                            <img id="previewImage" src="#" alt="Preview">
                                            <video id="previewVideo" controls></video>
                                            <button type="button" class="btn btn-sm btn-danger mt-2" id="removeFileBtn" 
                                                    style="display: none;">
                                                <i class="bi bi-trash"></i> Remove File
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-4">
                                    <div class="form-group mb-3">
                                        <label class="form-label">Priority</label>
                                        <select name="priority" class="form-select" required>
                                            <option value="Normal" <?= ($_POST['priority'] ?? '') === 'Normal' ? 'selected' : '' ?>>
                                                <span class="priority-badge priority-Normal">Normal</span>
                                            </option>
                                            <option value="Priority" <?= ($_POST['priority'] ?? '') === 'Priority' ? 'selected' : '' ?>>
                                                <span class="priority-badge priority-Priority">Priority</span>
                                            </option>
                                            <option value="Urgent" <?= ($_POST['priority'] ?? '') === 'Urgent' ? 'selected' : '' ?>>
                                                <span class="priority-badge priority-Urgent">Urgent</span>
                                            </option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group mb-3">
                                        <label class="form-label">Deadline Date </label>
                                        <input type="date" name="deadline_date" class="form-control" 
                                               min="<?= date('Y-m-d') ?>" 
                                               value="<?= htmlspecialchars($_POST['deadline_date'] ?? '') ?>">
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group mb-3">
                                        <label class="form-label">Deadline Time</label>
                                        <input type="time" name="deadline_time" class="form-control" 
                                               value="<?= htmlspecialchars($_POST['deadline_time'] ?? '') ?>">
                                    </div>
                                </div>
                            </div>
                            
                            <div class="d-flex justify-content-between mt-4">
                                <button type="reset" class="btn btn-outline-secondary" id="resetBtn">
                                    <i class="bi bi-arrow-counterclockwise"></i> Reset Form
                                </button>
                                <button type="submit" class="btn btn-primary">
                                    <i class="bi bi-send-fill"></i> Submit Ticket
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
                
                <div class="card shadow mb-4">
                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold"><i class="bi bi-lightbulb"></i> Tips for Effective Tickets</h6>
                    </div>
                    <div class="card-body">
                        <ul class="list-group list-group-flush">
                            <li class="list-group-item">
                                <i class="bi bi-check-circle text-success me-2"></i>
                                Be specific about the issue you're experiencing
                            </li>
                            <li class="list-group-item">
                                <i class="bi bi-check-circle text-success me-2"></i>
                                Include any error messages you've received
                            </li>
                            <li class="list-group-item">
                                <i class="bi bi-check-circle text-success me-2"></i>
                                Attach screenshots or documents when possible
                            </li>
                            <li class="list-group-item">
                                <i class="bi bi-check-circle text-success me-2"></i>
                                Set appropriate priority based on business impact
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // File upload handling with preview
        const fileInput = document.getElementById('fileInput');
        const fileDropArea = document.getElementById('fileDropArea');
        const filePreview = document.getElementById('filePreview');
        const previewImage = document.getElementById('previewImage');
        const previewVideo = document.getElementById('previewVideo');
        const fileName = document.getElementById('fileName');
        const fileSize = document.getElementById('fileSize');
        const fileTypeIcon = document.getElementById('fileTypeIcon');
        const removeFileBtn = document.getElementById('removeFileBtn');
        const uploadProgress = document.getElementById('uploadProgress');
        const resetBtn = document.getElementById('resetBtn');
        const progressBar = document.querySelector('.progress-bar');

        // File type icons mapping
        const fileTypeIcons = {
            'image': 'bi-file-image',
            'video': 'bi-file-play',
            'pdf': 'bi-file-pdf',
            'default': 'bi-file-earmark'
        };

        // Handle drag and drop events
        ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
            fileDropArea.addEventListener(eventName, preventDefaults, false);
            document.body.addEventListener(eventName, preventDefaults, false);
        });

        function preventDefaults(e) {
            e.preventDefault();
            e.stopPropagation();
        }

        ['dragenter', 'dragover'].forEach(eventName => {
            fileDropArea.addEventListener(eventName, highlight, false);
        });

        ['dragleave', 'drop'].forEach(eventName => {
            fileDropArea.addEventListener(eventName, unhighlight, false);
        });

        function highlight() {
            fileDropArea.classList.add('dragover');
        }

        function unhighlight() {
            fileDropArea.classList.remove('dragover');
        }

        fileDropArea.addEventListener('drop', handleDrop, false);

        function handleDrop(e) {
            const dt = e.dataTransfer;
            const files = dt.files;
            handleFiles(files);
        }

        fileInput.addEventListener('change', function() {
            if (this.files.length > 0) {
                handleFiles(this.files);
            }
        });

        function handleFiles(files) {
            const file = files[0];
            const fileSizeMB = (file.size / (1024 * 1024)).toFixed(2);
            
            // Validate file size
            if (file.size > 1024 * 1024 * 1024) { // 1GB
                alert('File size exceeds 1GB limit. Please choose a smaller file.');
                return;
            }

            // Update file info display
            fileName.textContent = file.name;
            fileSize.textContent = `${fileSizeMB} MB`;
            
            // Set appropriate file type icon
            if (file.type.match('image.*')) {
                fileTypeIcon.className = 'bi ' + fileTypeIcons.image + ' file-type-icon';
            } else if (file.type.match('video.*')) {
                fileTypeIcon.className = 'bi ' + fileTypeIcons.video + ' file-type-icon';
            } else if (file.type.match('pdf')) {
                fileTypeIcon.className = 'bi ' + fileTypeIcons.pdf + ' file-type-icon';
            } else {
                fileTypeIcon.className = 'bi ' + fileTypeIcons.default + ' file-type-icon';
            }

            // Hide previous previews
            previewImage.style.display = 'none';
            previewVideo.style.display = 'none';
            
            // Show appropriate preview
            if (file.type.match('image.*')) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    previewImage.src = e.target.result;
                    previewImage.style.display = 'block';
                }
                reader.readAsDataURL(file);
            } 
            else if (file.type.match('video.*')) {
                previewVideo.src = URL.createObjectURL(file);
                previewVideo.style.display = 'block';
            }
            
            // Show preview and remove button
            filePreview.style.display = 'block';
            removeFileBtn.style.display = 'block';
            
            // Set the file to the input
            fileInput.files = files;
        }

        // Remove file button
        removeFileBtn.addEventListener('click', function() {
            fileInput.value = '';
            filePreview.style.display = 'none';
            removeFileBtn.style.display = 'none';
            previewImage.style.display = 'none';
            previewVideo.style.display = 'none';
        });

        // Reset form button
        resetBtn.addEventListener('click', function() {
            fileInput.value = '';
            filePreview.style.display = 'none';
            removeFileBtn.style.display = 'none';
            previewImage.style.display = 'none';
            previewVideo.style.display = 'none';
        });

        // Form submission with progress indicator
        document.getElementById('ticketForm').addEventListener('submit', function(e) {
            const description = this.elements['description'].value.trim();
            if (!description) {
                e.preventDefault();
                alert('Please enter a description for your ticket');
                this.elements['description'].focus();
                return;
            }

            // Show upload progress if file is selected
            if (fileInput.files.length > 0) {
                uploadProgress.style.display = 'block';
                
                const xhr = new XMLHttpRequest();
                xhr.upload.addEventListener('progress', function(e) {
                    if (e.lengthComputable) {
                        const percentComplete = (e.loaded / e.total) * 100;
                        progressBar.style.width = percentComplete + '%';
                    }
                }, false);
            }
        });
    </script>
</body>
</html>