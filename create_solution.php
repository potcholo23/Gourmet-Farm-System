<?php
// Start session and check if user is admin
session_start();
if (!isset($_SESSION['UserLogin'])) {
    header("Location: login.php");
    exit();
}

// Only allow admins to access this page
if ($_SESSION['Role'] !== 'admin') {
    header("Location: dashboard.php");
    exit();
}

// Database connection
require_once 'connections.php';
$conn = connection();

// Initialize message variable
$message = '';

// Upload error messages
$upload_errors = [
    UPLOAD_ERR_OK => 'There is no error, the file uploaded with success.',
    UPLOAD_ERR_INI_SIZE => 'The uploaded file exceeds the upload_max_filesize directive in php.ini.',
    UPLOAD_ERR_FORM_SIZE => 'The uploaded file exceeds the MAX_FILE_SIZE directive that was specified in the HTML form.',
    UPLOAD_ERR_PARTIAL => 'The uploaded file was only partially uploaded.',
    UPLOAD_ERR_NO_FILE => 'No file was uploaded.',
    UPLOAD_ERR_NO_TMP_DIR => 'Missing a temporary folder.',
    UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk.',
    UPLOAD_ERR_EXTENSION => 'A PHP extension stopped the file upload.',
];

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = $_POST['title'];
    $description = $_POST['description'];
    $department = isset($_POST['department']) ? $_POST['department'] : '';
    $apply_to_all = isset($_POST['apply_to_all']) && $_POST['apply_to_all'] === '1';
    
    // Handle file upload (image/video)
    $file_path = '';
    if (isset($_FILES['media_file']) && $_FILES['media_file']['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($_FILES['media_file']['error'] !== UPLOAD_ERR_OK) {
            $message = '<div class="alert alert-danger">Upload error: ' . $upload_errors[$_FILES['media_file']['error']] . '</div>';
        } else {
            $upload_dir = 'uploads/solutions/';
            if (!file_exists($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            
            $file_name = time() . '_' . basename($_FILES['media_file']['name']);
            $target_path = $upload_dir . $file_name;
            
            // Check file type and size (1GB limit)
            $allowed_types = ['image/jpeg', 'image/png', 'image/gif', 
                             'video/mp4', 'video/webm', 'video/quicktime',
                             'video/x-msvideo', 'video/x-flv', 'video/x-matroska',
                             'video/3gpp', 'video/3gpp2'];
            $max_file_size = 1024 * 1024 * 1024; // 1GB in bytes
            $file_type = $_FILES['media_file']['type'];
            $file_size = $_FILES['media_file']['size'];
            $file_ext = strtolower(pathinfo($_FILES['media_file']['name'], PATHINFO_EXTENSION));
            
            // Additional security checks
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $detected_type = finfo_file($finfo, $_FILES['media_file']['tmp_name']);
            finfo_close($finfo);
            
            $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif', 
                                  'mp4', 'webm', 'mov', 'avi', 
                                  'flv', 'mkv', '3gp', '3g2'];
            
            if (!in_array($file_ext, $allowed_extensions)) {
                $message = '<div class="alert alert-danger">Invalid file extension. Only ' . implode(', ', $allowed_extensions) . ' are allowed.</div>';
            } elseif (!in_array($detected_type, $allowed_types)) {
                $message = '<div class="alert alert-danger">Invalid file type detected. Only images and videos are allowed.</div>';
            } elseif ($file_size > $max_file_size) {
                $message = '<div class="alert alert-danger">File too large. Maximum size is 1GB.</div>';
            } else {
                // Use chunked upload for files larger than 10MB
                if ($file_size > (10 * 1024 * 1024)) {
                    if (chunkedUpload($_FILES['media_file']['tmp_name'], $target_path)) {
                        $file_path = $target_path;
                    } else {
                        $message = '<div class="alert alert-danger">Error uploading large file.</div>';
                    }
                } else {
                    // Regular upload for smaller files
                    if (move_uploaded_file($_FILES['media_file']['tmp_name'], $target_path)) {
                        $file_path = $target_path;
                    } else {
                        $message = '<div class="alert alert-danger">Error uploading file.</div>';
                    }
                }
            }
        }
    }
    
    // Insert into database if no errors
    if (empty($message)) {
        if ($apply_to_all) {
            // Get all departments
            $departments_result = $conn->query("SELECT name FROM departments ORDER BY name");
            $success_count = 0;
            $total_departments = $departments_result->num_rows;
            
            while ($dept = $departments_result->fetch_assoc()) {
                $query = "INSERT INTO knowledge_base (title, description, department, file_path, created_by) 
                          VALUES (?, ?, ?, ?, ?)";
                $stmt = $conn->prepare($query);
                $stmt->bind_param("sssss", $title, $description, $dept['name'], $file_path, $_SESSION['UserLogin']);
                
                if ($stmt->execute()) {
                    $success_count++;
                }
            }
            
            if ($success_count === $total_departments) {
                $message = '<div class="alert alert-success">Solution created successfully for all departments!</div>';
            } else {
                $message = '<div class="alert alert-warning">Solution created for ' . $success_count . ' out of ' . $total_departments . ' departments.</div>';
            }
        } else {
            // Insert for single department
            $query = "INSERT INTO knowledge_base (title, description, department, file_path, created_by) 
                      VALUES (?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($query);
            $stmt->bind_param("sssss", $title, $description, $department, $file_path, $_SESSION['UserLogin']);
            
            if ($stmt->execute()) {
                $message = '<div class="alert alert-success">Solution created successfully!</div>';
            } else {
                // Delete the uploaded file if database insertion failed
                if (!empty($file_path)) {
                    @unlink($file_path);
                }
                $message = '<div class="alert alert-danger">Error creating solution: ' . $conn->error . '</div>';
            }
        }
        
        // Clear form
        $_POST = [];
    }
}

// Handle delete request
if (isset($_GET['delete_id'])) {
    $delete_id = $_GET['delete_id'];
    $admin_id = $_SESSION['UserID']; // Current admin ID
    
    // 1. Get the solution to archive
    $stmt = $conn->prepare("SELECT * FROM knowledge_base WHERE id = ?");
    $stmt->bind_param("i", $delete_id);
    $stmt->execute();
    $solution = $stmt->get_result()->fetch_assoc();
    
    if (!$solution) {
        $_SESSION['error'] = "Solution not found";
        header("Location: create_solution.php");
        exit();
    }
    
    // 2. Archive the solution (with NULL for ticket_id and user_id)
    $stmt = $conn->prepare("INSERT INTO archived_solutions 
                          (title, department, solution, file_path, created_at, archived_by) 
                          VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("sssssi", 
        $solution['title'],
        $solution['department'],
        $solution['description'],
        $solution['file_path'],
        $solution['created_at'],
        $admin_id
    );
    
    if ($stmt->execute()) {
        // 3. Delete from knowledge_base and remove the file
        $conn->query("DELETE FROM knowledge_base WHERE id = $delete_id");
        if (!empty($solution['file_path']) && file_exists($solution['file_path'])) {
            @unlink($solution['file_path']);
        }
        $_SESSION['success'] = "Solution archived successfully";
    } else {
        $_SESSION['error'] = "Failed to archive solution";
    }
    
    header("Location: create_solution.php");
    exit();
}

// Chunked upload function
function chunkedUpload($source, $destination) {
    $chunkSize = 5 * 1024 * 1024; // 5MB chunks
    $handle = fopen($source, 'rb');
    $fp = fopen($destination, 'wb');
    
    if ($handle === false || $fp === false) {
        return false;
    }
    
    while (!feof($handle)) {
        $chunk = fread($handle, $chunkSize);
        if (fwrite($fp, $chunk) === false) {
            return false;
        }
        // Flush the output buffer to prevent memory issues
        if (ob_get_level() > 0) {
            ob_flush();
        }
        flush();
    }
    
    fclose($handle);
    fclose($fp);
    return true;
}

// Get departments for dropdown
$departments_result = $conn->query("SELECT name FROM departments ORDER BY name");
$departments = [];
while ($row = $departments_result->fetch_assoc()) {
    $departments[] = $row['name'];
}

// Fetch created solutions
$query_solutions = "SELECT id, title, description, department, file_path, created_by, created_at FROM knowledge_base ORDER BY created_at DESC";
$solutions_result = $conn->query($query_solutions);

// Display any message passed via URL
if (isset($_GET['message'])) {
    $message = urldecode($_GET['message']);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create New Solution</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        :root {
            --primary-color: #4e73df;
            --secondary-color: #f8f9fc;
            --accent-color: #2e59d9;
            --text-color: #5a5c69;
        }
        
        body {
            background-color: var(--secondary-color);
            color: var(--text-color);
            font-family: 'Nunito', -apple-system, BlinkMacSystemFont, sans-serif;
        }
        
        .main-container {
            margin-left: 250px;
            padding: 20px;
            transition: all 0.3s;
        }
        
        @media (max-width: 768px) {
            .main-container {
                margin-left: 0;
            }
        }
        
        .card {
            border: none;
            border-radius: 0.35rem;
            box-shadow: 0 0.15rem 1.75rem 0 rgba(58, 59, 69, 0.15);
            margin-bottom: 2rem;
        }
        
        .card-header {
            background-color: #f8f9fc;
            border-bottom: 1px solid #e3e6f0;
            padding: 1rem 1.35rem;
            border-radius: 0.35rem 0.35rem 0 0 !important;
        }
        
        .card-title {
            font-weight: 600;
            color: var(--text-color);
            margin-bottom: 0;
        }
        
        .form-label {
            font-weight: 600;
            color: var(--text-color);
        }
        
        .btn-primary {
            background-color: var(--primary-color);
            border-color: var(--primary-color);
        }
        
        .btn-primary:hover {
            background-color: var(--accent-color);
            border-color: var(--accent-color);
        }
        
        .media-preview-container {
            border: 2px dashed #d1d3e2;
            border-radius: 0.35rem;
            padding: 1rem;
            text-align: center;
            margin: 1rem 0;
            background-color: #f8f9fc;
        }
        
        .preview-media {
            max-width: 100%;
            max-height: 300px;
            border-radius: 0.25rem;
            display: none;
        }
        
        .solution-item {
            padding: 1.5rem;
            border-bottom: 1px solid #e3e6f0;
            transition: all 0.2s;
        }
        
        .solution-item:last-child {
            border-bottom: none;
        }
        
        .solution-item:hover {
            background-color: #f8f9fc;
        }
        
        .solution-title {
            color: var(--primary-color);
            font-weight: 600;
        }
        
        .department-badge {
            background-color: var(--primary-color);
            color: white;
            font-size: 0.75rem;
            font-weight: 600;
            padding: 0.35em 0.65em;
            border-radius: 0.25rem;
        }
        
        .file-upload-label {
            display: block;
            cursor: pointer;
            padding: 1rem;
            border-radius: 0.35rem;
            background-color: #f8f9fc;
            border: 1px dashed #d1d3e2;
            text-align: center;
            transition: all 0.3s;
        }
        
        .file-upload-label:hover {
            background-color: #e9ecef;
            border-color: #bac8f3;
        }
        
        .file-upload-icon {
            font-size: 2rem;
            color: var(--primary-color);
            margin-bottom: 0.5rem;
        }
        
        .delete-btn {
            transition: all 0.2s;
        }
        
        .delete-btn:hover {
            transform: scale(1.1);
        }
        
        .upload-progress {
            margin-top: 1rem;
        }
        
        .progress {
            height: 1.5rem;
            border-radius: 0.25rem;
        }
        
        .progress-bar {
            transition: width 0.3s ease;
        }
        
        .upload-status {
            font-size: 0.875rem;
            color: #6c757d;
        }
        
        /* Video preview styling */
        #video_preview {
            width: 100%;
            max-height: 300px;
            background-color: #000;
        }
        
        .apply-all-container {
            margin: 1rem 0;
            padding: 0.75rem;
            background-color: #f8f9fc;
            border-radius: 0.35rem;
            border: 1px solid #e3e6f0;
        }
        
        .form-check-input:checked {
            background-color: var(--primary-color);
            border-color: var(--primary-color);
        }
        
        .form-check-label {
            font-weight: 500;
        }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    
    <div class="main-container">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h1 class="h3 mb-0 text-gray-800">Create solution</h1>
        </div>
        
        <!-- Success/Error Message -->
        <?php if (!empty($message)): ?>
            <div class="row">
                <div class="col-12">
                    <?php echo $message; ?>
                </div>
            </div>
        <?php endif; ?>
        
        <div class="row">
            <!-- Create Solution Form -->
            <div class="col-lg-6">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title"><i class="bi bi-plus-circle me-2"></i>Create New Solution</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" enctype="multipart/form-data" id="solutionForm">
                            <div class="mb-3">
                                <label for="title" class="form-label">Title*</label>
                                <input type="text" class="form-control" id="title" name="title" 
                                       value="<?php echo isset($_POST['title']) ? htmlspecialchars($_POST['title']) : ''; ?>" required>
                            </div>
                            
                            <div class="mb-3">
                                <label for="department" class="form-label">Department*</label>
                                <select class="form-select" id="department" name="department" required>
                                    <option value="">Select Department</option>
                                    <?php foreach ($departments as $dept): ?>
                                        <option value="<?php echo $dept; ?>" <?php echo (isset($_POST['department']) && $_POST['department'] === $dept) ? 'selected' : ''; ?>>
                                            <?php echo $dept; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <!-- Apply to all departments checkbox -->
                            <div class="apply-all-container mb-3">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="apply_to_all" name="apply_to_all" value="1"
                                        <?php echo (isset($_POST['apply_to_all']) && $_POST['apply_to_all'] === '1') ? 'checked' : ''; ?>>
                                    <label class="form-check-label" for="apply_to_all">
                                        Apply this solution to ALL departments
                                    </label>
                                </div>
                                <div class="small text-muted mt-1">
                                    When checked, this solution will be available to all departments regardless of the selected department above.
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <label for="description" class="form-label">Description*</label>
                                <textarea class="form-control" id="description" name="description" rows="4" required><?php 
                                    echo isset($_POST['description']) ? htmlspecialchars($_POST['description']) : ''; 
                                ?></textarea>
                            </div>
                            
                            <div class="mb-4">
                                <label for="media_file" class="form-label">Attach Image/Video</label>
                                <label for="media_file" class="file-upload-label">
                                    <div class="file-upload-icon"><i class="bi bi-cloud-arrow-up"></i></div>
                                    <div>Click to browse or drag & drop</div>
                                    <div class="small text-muted">Supports: JPG, PNG, GIF, MP4, WebM, MOV, AVI, FLV, MKV, 3GP</div>
                                    <input type="file" class="d-none" id="media_file" name="media_file" accept="image/*,video/*">
                                </label>
                                <div class="media-preview-container">
                                    <img id="image_preview" class="preview-media" alt="Image preview">
                                    <video id="video_preview" class="preview-media" controls></video>
                                </div>
                                <div class="upload-progress mt-3" style="display: none;">
                                    <div class="progress">
                                        <div class="progress-bar progress-bar-striped progress-bar-animated" role="progressbar" style="width: 0%"></div>
                                    </div>
                                    <div class="upload-status text-center small mt-2"></div>
                                </div>
                            </div>
                            
                            <div class="d-grid">
                                <button type="submit" class="btn btn-primary btn-lg" id="submitBtn">
                                    <i class="bi bi-save me-2"></i> Save Solution
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            
            <!-- Existing Solutions -->
            <div class="col-lg-6">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="card-title"><i class="bi bi-collection me-2"></i>Existing Solutions</h5>
                        <span class="badge bg-primary rounded-pill"><?php echo $solutions_result->num_rows; ?></span>
                    </div>
                    <div class="card-body p-0">
                        <?php if ($solutions_result->num_rows > 0): ?>
                            <div class="list-group list-group-flush">
                                <?php while ($solution = $solutions_result->fetch_assoc()): ?>
                                    <div class="solution-item">
                                        <div class="d-flex justify-content-between align-items-start mb-2">
                                            <div>
                                                <h5 class="solution-title mb-0"><?php echo htmlspecialchars($solution['title']); ?></h5>
                                                <span class="department-badge"><?php echo htmlspecialchars($solution['department']); ?></span>
                                            </div>
                                            <div>
                                                <a href="create_solution.php?delete_id=<?php echo $solution['id']; ?>" 
                                                   class="btn btn-sm btn-danger delete-btn" 
                                                   onclick="return confirm('Are you sure you want to delete this solution?')">
                                                    <i class="bi bi-trash"></i>
                                                </a>
                                            </div>
                                        </div>
                                        <p class="mb-2"><?php echo nl2br(htmlspecialchars($solution['description'])); ?></p>
                                        <?php if (!empty($solution['file_path'])): ?>
                                            <div class="mt-2">
                                                <?php 
                                                $file_ext = strtolower(pathinfo($solution['file_path'], PATHINFO_EXTENSION));
                                                $video_extensions = ['mp4', 'webm', 'mov', 'avi', 'flv', 'mkv', '3gp', '3g2'];
                                                if (in_array($file_ext, $video_extensions)): ?>
                                                    <video width="100%" controls class="rounded">
                                                        <source src="<?php echo $solution['file_path']; ?>" type="video/<?php echo $file_ext; ?>">
                                                        Your browser does not support the video tag.
                                                    </video>
                                                <?php else: ?>
                                                    <img src="<?php echo $solution['file_path']; ?>" alt="Solution Media" class="img-fluid rounded">
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                        <div class="small text-muted mt-2">
                                            Created by <?php echo htmlspecialchars($solution['created_by']); ?> 
                                            on <?php echo date('M j, Y g:i A', strtotime($solution['created_at'])); ?>
                                        </div>
                                    </div>
                                <?php endwhile; ?>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-4">
                                <i class="bi bi-info-circle fs-1 text-muted"></i>
                                <p class="mt-3">No solutions created yet.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Preview media file before upload
        document.getElementById('media_file').addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (!file) return;
            
            const imagePreview = document.getElementById('image_preview');
            const videoPreview = document.getElementById('video_preview');
            
            // Hide both previews first
            imagePreview.style.display = 'none';
            videoPreview.style.display = 'none';
            
            if (file.type.startsWith('image/')) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    imagePreview.src = e.target.result;
                    imagePreview.style.display = 'block';
                }
                reader.readAsDataURL(file);
            } 
            else if (file.type.startsWith('video/')) {
                videoPreview.src = URL.createObjectURL(file);
                videoPreview.style.display = 'block';
            }
            
            // Show the preview container
            document.querySelector('.media-preview-container').style.display = 'block';
            
            // Show file size info
            const fileSizeMB = (file.size / (1024 * 1024)).toFixed(2);
            document.querySelector('.upload-status').textContent = `Selected file: ${file.name} (${fileSizeMB} MB)`;
        });
        
        // Drag and drop functionality
        const fileUploadLabel = document.querySelector('.file-upload-label');
        
        fileUploadLabel.addEventListener('dragover', (e) => {
            e.preventDefault();
            fileUploadLabel.style.backgroundColor = '#e9ecef';
            fileUploadLabel.style.borderColor = '#bac8f3';
        });
        
        fileUploadLabel.addEventListener('dragleave', () => {
            fileUploadLabel.style.backgroundColor = '#f8f9fc';
            fileUploadLabel.style.borderColor = '#d1d3e2';
        });
        
        fileUploadLabel.addEventListener('drop', (e) => {
            e.preventDefault();
            fileUploadLabel.style.backgroundColor = '#f8f9fc';
            fileUploadLabel.style.borderColor = '#d1d3e2';
            
            if (e.dataTransfer.files.length) {
                document.getElementById('media_file').files = e.dataTransfer.files;
                const event = new Event('change');
                document.getElementById('media_file').dispatchEvent(event);
            }
        });
        
        // AJAX form submission for large files
        document.getElementById('solutionForm').addEventListener('submit', function(e) {
            const fileInput = document.getElementById('media_file');
            if (fileInput.files.length > 0) {
                const file = fileInput.files[0];
                const largeFileThreshold = 10 * 1024 * 1024; // 10MB
                
                if (file.size > largeFileThreshold) {
                    e.preventDefault();
                    
                    const progressBar = document.querySelector('.progress-bar');
                    const progressContainer = document.querySelector('.upload-progress');
                    const statusText = document.querySelector('.upload-status');
                    const submitBtn = document.getElementById('submitBtn');
                    
                    // Show progress UI
                    progressContainer.style.display = 'block';
                    submitBtn.disabled = true;
                    submitBtn.innerHTML = '<i class="bi bi-cloud-upload me-2"></i> Uploading...';
                    
                    const formData = new FormData(this);
                    const xhr = new XMLHttpRequest();
                    
                    xhr.upload.addEventListener('progress', function(e) {
                        if (e.lengthComputable) {
                            const percentComplete = (e.loaded / e.total) * 100;
                            progressBar.style.width = percentComplete + '%';
                            statusText.textContent = `Uploading: ${Math.round(percentComplete)}% (${formatBytes(e.loaded)} of ${formatBytes(e.total)})`;
                        }
                    });
                    
                    xhr.addEventListener('load', function() {
                        if (xhr.status === 200) {
                            statusText.textContent = 'Upload complete! Processing...';
                            progressBar.classList.remove('progress-bar-striped', 'progress-bar-animated');
                            progressBar.classList.add('bg-success');
                            
                            // Reload the page to show the new solution
                            setTimeout(() => {
                                window.location.reload();
                            }, 1000);
                        } else {
                            statusText.textContent = 'Upload failed: ' + xhr.statusText;
                            progressBar.classList.remove('progress-bar-striped', 'progress-bar-animated');
                            progressBar.classList.add('bg-danger');
                            submitBtn.disabled = false;
                            submitBtn.innerHTML = '<i class="bi bi-save me-2"></i> Save Solution';
                        }
                    });
                    
                    xhr.addEventListener('error', function() {
                        statusText.textContent = 'Upload failed. Please try again.';
                        progressBar.classList.remove('progress-bar-striped', 'progress-bar-animated');
                        progressBar.classList.add('bg-danger');
                        submitBtn.disabled = false;
                        submitBtn.innerHTML = '<i class="bi bi-save me-2"></i> Save Solution';
                    });
                    
                    xhr.open('POST', 'create_solution.php', true);
                    xhr.send(formData);
                }
            }
        });
        
        // Helper function to format bytes
        function formatBytes(bytes, decimals = 2) {
            if (bytes === 0) return '0 Bytes';
            const k = 1024;
            const dm = decimals < 0 ? 0 : decimals;
            const sizes = ['Bytes', 'KB', 'MB', 'GB'];
            const i = Math.floor(Math.log(bytes) / Math.log(k));
            return parseFloat((bytes / Math.pow(k, i)).toFixed(dm)) + ' ' + sizes[i];
        }
        
        // Toggle department select when "Apply to all" is checked
        document.getElementById('apply_to_all').addEventListener('change', function() {
            const departmentSelect = document.getElementById('department');
            departmentSelect.disabled = this.checked;
        });
        
        // Initialize department select state based on checkbox
        document.addEventListener('DOMContentLoaded', function() {
            const applyToAll = document.getElementById('apply_to_all');
            const departmentSelect = document.getElementById('department');
            departmentSelect.disabled = applyToAll.checked;
        });
    </script>
</body>
</html>