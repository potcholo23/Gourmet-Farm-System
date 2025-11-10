<?php
session_start();
require_once 'connections.php';

// Redirect if not logged in or not tech support
if (!isset($_SESSION['UserLogin']))  {
    header("Location: login.php");
    exit();
}

// Check if user is tech support
if ($_SESSION['Role'] !== 'tech_support') {
    header("Location: dashboard.php");
    exit();
}

$conn = connection();
$tech_support_id = $_SESSION['UserID'];

// Handle filtering
$statusFilter = isset($_GET['status']) ? $_GET['status'] : '';
$priorityFilter = isset($_GET['priority']) ? $_GET['priority'] : '';
$departmentFilter = isset($_GET['department']) ? $_GET['department'] : '';
$showOverdue = isset($_GET['show_overdue']) ? true : false;
$showResolved = isset($_GET['show_resolved']) ? true : false;

// Base query for assigned tickets
$queryTickets = "SELECT t.*, u.first_name, u.last_name, u.department, u.username 
                FROM tickets t 
                JOIN users u ON t.user_id = u.id 
                WHERE t.assigned_to = $tech_support_id";

// Apply filters securely
if ($statusFilter) {
    $statusFilter = $conn->real_escape_string($statusFilter);
    $queryTickets .= " AND t.status = '$statusFilter'";
} else {
    // Default filter - show only non-resolved tickets unless specifically requested
    if (!$showResolved) {
        $queryTickets .= " AND t.status != 'resolved'";
    }
}

if ($priorityFilter) {
    $priorityFilter = $conn->real_escape_string($priorityFilter);
    $queryTickets .= " AND t.priority = '$priorityFilter'";
}
if ($departmentFilter) {
    $departmentFilter = $conn->real_escape_string($departmentFilter);
    $queryTickets .= " AND u.department = '$departmentFilter'";
}
if ($showOverdue) {
    $queryTickets .= " AND t.deadline IS NOT NULL AND t.deadline < NOW()";
}

$queryTickets .= " ORDER BY t.created_at DESC";
$tickets = $conn->query($queryTickets);

// Handle status updates
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_status'])) {
    $ticket_id = $_POST['ticket_id'];
    $new_status = $_POST['status'];
    
    // Only allow certain status changes
    if (in_array($new_status, ['pending', 'in_progress', 'resolved'])) {
        $updateQuery = "UPDATE tickets SET status = ?, updated_at = NOW() WHERE id = ? AND assigned_to = ?";
        $stmt = $conn->prepare($updateQuery);
        $stmt->bind_param("sii", $new_status, $ticket_id, $tech_support_id);
        
        if ($stmt->execute()) {
            if ($new_status == 'resolved') {
                header("Location: tech_support_tickets.php?resolved=" . $ticket_id);
            } else {
                header("Location: tech_support_tickets.php?updated=" . $ticket_id);
            }
            exit();
        } else {
            $errorMessage = "Error updating ticket: " . $stmt->error;
        }
    } else {
        $errorMessage = "Invalid status change requested.";
    }
}

// Handle new messages
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['send_message'])) {
    $ticket_id = $_POST['ticket_id'];
    $user_id = $_SESSION['UserID'];
    $message = $_POST['message'];
    
    // File upload handling
    $file_path = null;
    if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] == UPLOAD_ERR_OK) {
        $upload_dir = 'uploads/messages/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }
        
        $file_name = uniqid() . '_' . basename($_FILES['attachment']['name']);
        $target_path = $upload_dir . $file_name;
        
        // Check file type
        $allowed_types = ['image/jpeg', 'image/png', 'image/gif', 'video/mp4', 'video/quicktime', 'application/pdf'];
        $file_type = $_FILES['attachment']['type'];
        
        if (in_array($file_type, $allowed_types)) {
            if (move_uploaded_file($_FILES['attachment']['tmp_name'], $target_path)) {
                $file_path = $file_name;
            } else {
                $errorMessage = "Error uploading file.";
            }
        } else {
            $errorMessage = "Invalid file type. Allowed types: JPEG, PNG, GIF, MP4, MOV, PDF.";
        }
    }
    
    if (!isset($errorMessage)) {
        $insertQuery = "INSERT INTO ticket_messages (ticket_id, user_id, message, file_path) VALUES (?, ?, ?, ?)";
        $stmt = $conn->prepare($insertQuery);
        $stmt->bind_param("iiss", $ticket_id, $user_id, $message, $file_path);
        
        if ($stmt->execute()) {
            // Update ticket's updated_at timestamp
            $updateQuery = "UPDATE tickets SET updated_at = NOW() WHERE id = ?";
            $stmt = $conn->prepare($updateQuery);
            $stmt->bind_param("i", $ticket_id);
            $stmt->execute();
            
            header("Location: tech_support_tickets.php?ticket_id=$ticket_id#messages");
            exit();
        } else {
            $errorMessage = "Error sending message: " . $stmt->error;
        }
    }
}

// Get messages for a specific ticket if ticket_id is set
$messages = [];
if (isset($_GET['ticket_id'])) {
    $ticket_id = $_GET['ticket_id'];
    $queryMessages = "SELECT tm.*, u.first_name, u.last_name, u.username, u.role 
                     FROM ticket_messages tm
                     JOIN users u ON tm.user_id = u.id
                     WHERE tm.ticket_id = ?
                     ORDER BY tm.created_at ASC";
    $stmt = $conn->prepare($queryMessages);
    $stmt->bind_param("i", $ticket_id);
    $stmt->execute();
    $messages = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Tech Support - Assigned Tickets</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="css/viewtickets.css">
    <style>
        /* Message styles (same as admin version) */
        .message-container {
            max-height: 400px;
            overflow-y: auto;
            padding: 15px;
            background-color: #f8f9fa;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        
        .message {
            margin-bottom: 15px;
            padding: 10px 15px;
            border-radius: 8px;
            position: relative;
        }
        
        .tech-message {
            background-color: #e3f2fd;
            margin-left: 20%;
            border-bottom-right-radius: 0;
        }
        
        .user-message {
            background-color: #f1f1f1;
            margin-right: 20%;
            border-bottom-left-radius: 0;
        }
        
        .message-meta {
            font-size: 0.8rem;
            color: #6c757d;
            margin-bottom: 5px;
        }
        
        .message-content {
            word-wrap: break-word;
        }
        
        .attachment-preview {
            max-width: 100%;
            max-height: 200px;
            margin-top: 10px;
            border-radius: 4px;
        }
        
        .video-preview {
            width: 100%;
            max-height: 200px;
            background: #000;
        }
        
        .file-download {
            display: inline-block;
            padding: 8px 12px;
            background-color: #e9ecef;
            border-radius: 4px;
            margin-top: 5px;
        }
        
        #message-form {
            margin-top: 20px;
        }
        
        .file-upload-label {
            cursor: pointer;
            display: inline-block;
            padding: 6px 12px;
            background-color: #f8f9fa;
            border: 1px solid #dee2e6;
            border-radius: 4px;
        }
        
        .file-upload-label:hover {
            background-color: #e9ecef;
        }

        /* Overdue ticket styles */
        .ticket-overdue {
            border-left: 5px solid #dc3545 !important;
            animation: pulse 2s infinite;
        }
        
        .overdue-badge {
            background-color: #dc3545 !important;
            animation: pulse 2s infinite;
        }
        
        .overdue-text {
            color: #dc3545;
            font-weight: bold;
        }
        
        @keyframes pulse {
            0% { opacity: 1; }
            50% { opacity: 0.7; }
            100% { opacity: 1; }
        }
        
        /* Status colors */
        .status-pending {
            color: #6c757d;
            font-weight: bold;
        }
        
        .status-in-progress {
            color: #0d6efd;
            font-weight: bold;
        }
        
        .status-resolved {
            color: #198754;
            font-weight: bold;
        }
        
        /* Priority colors */
        .priority-urgent {
            border-left: 5px solid #dc3545;
        }
        
        .priority-high {
            border-left: 5px solid #fd7e14;
        }
        
        .priority-normal {
            border-left: 5px solid #28a745;
        }
        
        /* Deadline time styling */
        .deadline-time {
            font-weight: bold;
        }

        /* Ticket card styles */
        .ticket-card {
            margin-bottom: 15px;
            border-radius: 8px !important;
            overflow: hidden;
            box-shadow: 0 0 10px rgba(0, 0, 0, 0.05);
            transition: all 0.3s ease;
        }
        
        .ticket-header {
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
            padding: 1rem;
            cursor: pointer;
        }
        
        .ticket-summary {
            display: flex;
            justify-content: space-between;
            width: 100%;
            align-items: center;
        }
        
        .ticket-summary-left {
            flex: 1;
            min-width: 0;
        }
        
        .ticket-summary-right {
            flex-shrink: 0;
            margin-left: 15px;
        }
        
        .ticket-title {
            font-weight: bold;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            margin-bottom: 3px;
        }
        
        .ticket-meta {
            font-size: 0.85rem;
            color: #6c757d;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        
        .ticket-priority {
            margin-right: 10px;
        }
        
        .ticket-status {
            margin-right: 10px;
        }
        
        .ticket-department {
            background-color: #e9ecef;
        }
        
        .ticket-overdue-badge {
            animation: pulse 2s infinite;
        }
        
        /* Foldable content */
        .ticket-content {
            overflow: hidden;
            transition: max-height 0.3s ease, opacity 0.3s ease;
        }
        
        .ticket-folded .ticket-content {
            max-height: 0;
            opacity: 0;
            display: none;
        }
        
        .ticket-expanded .ticket-content {
            max-height: 5000px; /* Large enough to accommodate content */
            opacity: 1;
            display: block;
        }
        
        .fold-indicator {
            transition: transform 0.3s ease;
        }
        
        .ticket-folded .fold-indicator {
            transform: rotate(-90deg);
        }
        
        /* Toast notification */
        .toast-container {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 1100;
        }
        
        /* Batch action controls */
        .batch-actions {
            background-color: #f8f9fa;
            padding: 10px;
            border-radius: 5px;
            margin-bottom: 15px;
            display: none;
        }
        
        .batch-actions.show {
            display: block;
        }
        
        .ticket-checkbox {
            position: absolute;
            left: 15px;
            top: 15px;
            z-index: 1;
            display: none;
        }
        
        .batch-mode .ticket-checkbox {
            display: block;
        }
        
        .batch-mode .ticket-summary-left {
            margin-left: 25px;
        }
    </style>
</head>
<body>

<?php include 'tech_support_sidebar.php'; ?>

<div class="content">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="submittedt">Assigned Tickets</h1>
        <div>
            <span class="badge bg-primary">
                Total Tickets: <?= $tickets->num_rows ?>
            </span>
            <?php if ($showOverdue): ?>
                <a href="tech_support_tickets.php" class="btn btn-sm btn-danger ms-2">
                    <i class="bi bi-exclamation-triangle"></i> Hide Overdue
                </a>
            <?php else: ?>
                <a href="tech_support_tickets.php?show_overdue=1" class="btn btn-sm btn-warning ms-2">
                    <i class="bi bi-exclamation-triangle"></i> Show Overdue Only
                </a>
            <?php endif; ?>
            <?php if ($showResolved): ?>
                <a href="tech_support_tickets.php" class="btn btn-sm btn-secondary ms-2">
                    <i class="bi bi-check-circle"></i> Hide Resolved
                </a>
            <?php else: ?>
                <a href="tech_support_tickets.php?show_resolved=1" class="btn btn-sm btn-success ms-2">
                    <i class="bi bi-check-circle"></i> Show Resolved Tickets
                </a>
            <?php endif; ?>
            <button id="toggle-fold-all" class="btn btn-sm btn-outline-primary ms-2">
                <i class="bi bi-chevron-double-up"></i> Fold All
            </button>
        </div>
    </div>

    <?php if (isset($_GET['updated'])): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="bi bi-check-circle-fill"></i> Ticket #<?= htmlspecialchars($_GET['updated']) ?> updated successfully!
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['resolved'])): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="bi bi-check-circle-fill"></i> Ticket #<?= htmlspecialchars($_GET['resolved']) ?> has been resolved!
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <?php if (isset($errorMessage)): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="bi bi-exclamation-triangle-fill"></i> <?= $errorMessage ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- Filter Section -->
    <div class="filter-section mb-4">
        <form method="GET" class="row g-3">
            <div class="col-md-3">
                <label for="status" class="form-label">Status</label>
                <select name="status" id="status" class="form-select">
                    <option value="">All Statuses</option>
                    <option value="pending" <?= $statusFilter == 'pending' ? 'selected' : '' ?>>Pending</option>
                    <option value="in_progress" <?= $statusFilter == 'in_progress' ? 'selected' : '' ?>>In Progress</option>
                    <option value="resolved" <?= $statusFilter == 'resolved' ? 'selected' : '' ?>>Resolved</option>
                </select>
            </div>
            <div class="col-md-3">
                <label for="priority" class="form-label">Priority</label>
                <select name="priority" id="priority" class="form-select">
                    <option value="">All Priorities</option>
                    <option value="Urgent" <?= $priorityFilter == 'Urgent' ? 'selected' : '' ?>>Urgent</option>
                    <option value="Priority" <?= $priorityFilter == 'Priority' ? 'selected' : '' ?>>High Priority</option>
                    <option value="Normal" <?= $priorityFilter == 'Normal' ? 'selected' : '' ?>>Normal</option>
                </select>
            </div>
            <div class="col-md-3">
                <label for="department" class="form-label">Department</label>
                <select name="department" id="department" class="form-select">
                    <option value="">All Departments</option>
                    <option value="HR" <?= $departmentFilter == 'HR' ? 'selected' : '' ?>>HR</option>
                    <option value="IT" <?= $departmentFilter == 'IT' ? 'selected' : '' ?>>IT</option>
                    <option value="Finance" <?= $departmentFilter == 'Finance' ? 'selected' : '' ?>>Finance</option>
                    <option value="Marketing" <?= $departmentFilter == 'Marketing' ? 'selected' : '' ?>>Marketing</option>
                    <option value="Sales" <?= $departmentFilter == 'Sales' ? 'selected' : '' ?>>Sales</option>
                </select>
            </div>
            <div class="col-md-3 d-flex align-items-end">
                <button type="submit" class="btn btn-primary me-2">
                    <i class="bi bi-funnel"></i> Filter
                </button>
                <a href="tech_support_tickets.php" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-counterclockwise"></i> Reset
                </a>
            </div>
        </form>
    </div>

    <?php if ($tickets->num_rows > 0): ?>
        <div class="ticket-list">
            <?php 
            $overdueTickets = 0;
            while ($ticket = $tickets->fetch_assoc()): 
                // Check if ticket is overdue (including time)
                $isOverdue = false;
                if ($ticket['deadline'] && strtotime($ticket['deadline']) < time() && $ticket['status'] != 'resolved') {
                    $isOverdue = true;
                    $overdueTickets++;
                }
                
                $priorityClass = '';
                if ($ticket['priority'] === 'Urgent') $priorityClass = 'priority-urgent';
                elseif ($ticket['priority'] === 'Priority') $priorityClass = 'priority-high';
                else $priorityClass = 'priority-normal';
                
                $statusClass = '';
                if ($ticket['status'] === 'pending') $statusClass = 'status-pending';
                elseif ($ticket['status'] === 'in_progress') $statusClass = 'status-in-progress';
                elseif ($ticket['status'] === 'resolved') $statusClass = 'status-resolved';
                
                // Determine if this ticket should be initially expanded
                $initiallyExpanded = isset($_GET['ticket_id']) && $_GET['ticket_id'] == $ticket['id'];
            ?>
                <div class="card ticket-card <?= $priorityClass ?> <?= $isOverdue ? 'ticket-overdue' : '' ?> <?= $initiallyExpanded ? 'ticket-expanded' : 'ticket-folded' ?>">
                    <input type="checkbox" class="ticket-checkbox form-check-input" data-ticket-id="<?= $ticket['id'] ?>">
                    
                    <div class="card-header ticket-header" onclick="toggleTicket(this)">
                        <div class="ticket-summary">
                            <div class="ticket-summary-left">
                                <div class="ticket-title">
                                    <i class="bi bi-chevron-down fold-indicator me-2"></i>
                                    Ticket #<?= $ticket['id'] ?>: 
                                    <span class="<?= $statusClass ?>"><?= ucfirst(str_replace('_', ' ', $ticket['status'])) ?></span>
                                    <?php if ($isOverdue): ?>
                                        <span class="badge bg-danger overdue-badge ms-2">OVERDUE</span>
                                    <?php endif; ?>
                                </div>
                                <div class="ticket-meta">
                                    <?= htmlspecialchars($ticket['first_name'] . ' ' . $ticket['last_name']) ?> • 
                                    <?= date('M j, Y', strtotime($ticket['created_at'])) ?>
                                    <?php if ($ticket['deadline']): ?>
                                        • Deadline: <?= date('M j, Y', strtotime($ticket['deadline'])) ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="ticket-summary-right">
                                <span class="badge bg-<?= 
                                    $ticket['priority'] === 'Urgent' ? 'danger' : 
                                    ($ticket['priority'] === 'Priority' ? 'warning text-dark' : 'success') 
                                ?> me-2">
                                    <?= $ticket['priority'] ?>
                                </span>
                                <span class="badge bg-secondary">
                                    <?= htmlspecialchars($ticket['department']) ?>
                                </span>
                            </div>
                        </div>
                    </div>
                    <div class="ticket-content">
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-8">
                                    <dl class="row ticket-details">
                                        <dt class="col-sm-3">Submitted By:</dt>
                                        <dd class="col-sm-9">
                                            <?= htmlspecialchars($ticket['first_name'] . ' ' . $ticket['last_name']) ?>
                                            <small class="text-muted">(@<?= htmlspecialchars($ticket['username']) ?>)</small>
                                        </dd>
                                        <dt class="col-sm-3">Department:</dt>
                                        <dd class="col-sm-9"><?= htmlspecialchars($ticket['department']) ?></dd>
                                        <dt class="col-sm-3">Created:</dt>
                                        <dd class="col-sm-9"><?= date('F j, Y \a\t g:i A', strtotime($ticket['created_at'])) ?></dd>
                                        <dt class="col-sm-3">Deadline:</dt>
                                        <dd class="col-sm-9 <?= $isOverdue ? 'overdue-text' : '' ?>">
                                            <?php if ($ticket['deadline']): ?>
                                                <?= date('F j, Y', strtotime($ticket['deadline'])) ?>
                                                <span class="deadline-time">at <?= date('g:i A', strtotime($ticket['deadline'])) ?></span>
                                                <?php if ($isOverdue): ?>
                                                    <span class="badge bg-danger ms-2">OVERDUE</span>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                Not specified
                                            <?php endif; ?>
                                        </dd>
                                        <dt class="col-sm-3">Description:</dt>
                                        <dd class="col-sm-9"><?= nl2br(htmlspecialchars($ticket['description'])) ?></dd>
                                    </dl>
                                </div>
                                <div class="col-md-4">
                                    <?php if ($ticket['file_path']): ?>
                                        <div class="mb-3">
                                            <h5>Attachment:</h5>
                                            <?php 
                                            $file_ext = pathinfo($ticket['file_path'], PATHINFO_EXTENSION);
                                            if (in_array(strtolower($file_ext), ['jpg', 'jpeg', 'png', 'gif'])): ?>
                                                <img src="uploads/<?= htmlspecialchars($ticket['file_path']) ?>" 
                                                     class="img-fluid file-preview" 
                                                     alt="Ticket Attachment">
                                                <div class="mt-2">
                                                    <a href="uploads/<?= htmlspecialchars($ticket['file_path']) ?>" 
                                                       target="_blank" class="btn btn-sm btn-outline-primary me-2">
                                                        <i class="bi bi-download"></i> View image
                                                    </a>
                                                </div>
                                            <?php else: ?>
                                                <div class="d-flex align-items-center">
                                                    <i class="bi bi-file-earmark-text fs-1 me-3"></i>
                                                    <div>
                                                        <p class="mb-1"><?= htmlspecialchars($ticket['file_path']) ?></p>
                                                        <a href="uploads/<?= htmlspecialchars($ticket['file_path']) ?>" 
                                                           target="_blank" class="btn btn-sm btn-outline-primary">
                                                            <i class="bi bi-download"></i> View File
                                                        </a>
                                                    </div>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php else: ?>
                                        <p class="text-muted">No attachments</p>
                                    <?php endif; ?>
                                  
                                    <!-- Status Update Form -->
                                    <form method="POST" class="mt-4">
                                        <input type="hidden" name="ticket_id" value="<?= $ticket['id'] ?>">
                                        <div class="mb-3">
                                            <label for="status" class="form-label">Update Status:</label>
                                            <select name="status" id="status" class="form-select" required>
                                                <option value="pending" <?= $ticket['status'] === 'pending' ? 'selected' : '' ?>>Pending</option>
                                                <option value="in_progress" <?= $ticket['status'] === 'in_progress' ? 'selected' : '' ?>>In Progress</option>
                                                <option value="resolved" <?= $ticket['status'] === 'resolved' ? 'selected' : '' ?>>Resolved</option>
                                            </select>
                                        </div>
                                        <button type="submit" name="update_status" class="btn btn-primary w-100">
                                            <i class="bi bi-check-circle"></i> Update Status
                                        </button>
                                    </form>
                                </div>
                            </div>
                            
                            <!-- Messages Section -->
                            <div id="messages" class="mt-4">
                                <h5 class="mb-3">Conversation</h5>
                                
                                <?php if (isset($_GET['ticket_id']) && $_GET['ticket_id'] == $ticket['id']): ?>
                                    <div class="message-container">
                                        <?php if (!empty($messages)): ?>
                                            <?php foreach ($messages as $message): ?>
                                                <div class="message <?= $message['role'] === 'tech_support' ? 'tech-message' : 'user-message' ?>">
                                                    <div class="message-meta">
                                                        <strong><?= htmlspecialchars($message['first_name'] . ' ' . $message['last_name']) ?></strong>
                                                        (<?= $message['role'] === 'tech_support' ? 'Tech Support' : 'User' ?>)
                                                        <span class="text-muted float-end">
                                                            <?= date('M j, Y g:i A', strtotime($message['created_at'])) ?>
                                                        </span>
                                                    </div>
                                                    <div class="message-content">
                                                        <?= nl2br(htmlspecialchars($message['message'])) ?>
                                                        
                                                        <?php if ($message['file_path']): ?>
                                                            <?php 
                                                            $file_ext = pathinfo($message['file_path'], PATHINFO_EXTENSION);
                                                            if (in_array(strtolower($file_ext), ['jpg', 'jpeg', 'png', 'gif'])): ?>
                                                                <div class="mt-2">
                                                                    <img src="uploads/messages/<?= htmlspecialchars($message['file_path']) ?>" 
                                                                         class="attachment-preview" 
                                                                         alt="Message Attachment">
                                                                    <div class="mt-2">
                                                                        <a href="uploads/messages/<?= htmlspecialchars($message['file_path']) ?>" 
                                                                           target="_blank" class="btn btn-sm btn-outline-primary">
                                                                            <i class="bi bi-download"></i> Download
                                                                        </a>
                                                                    </div>
                                                                </div>
                                                            <?php elseif (in_array(strtolower($file_ext), ['mp4', 'mov'])): ?>
                                                                <div class="mt-2">
                                                                    <video controls class="video-preview">
                                                                        <source src="uploads/messages/<?= htmlspecialchars($message['file_path']) ?>" 
                                                                                type="video/<?= $file_ext ?>">
                                                                        Your browser does not support the video tag.
                                                                    </video>
                                                                    <div class="mt-2">
                                                                        <a href="uploads/messages/<?= htmlspecialchars($message['file_path']) ?>" 
                                                                           target="_blank" class="btn btn-sm btn-outline-primary">
                                                                            <i class="bi bi-download"></i> Download
                                                                        </a>
                                                                    </div>
                                                                </div>
                                                            <?php else: ?>
                                                                <div class="file-download mt-2">
                                                                    <i class="bi bi-file-earmark"></i> 
                                                                    <a href="uploads/messages/<?= htmlspecialchars($message['file_path']) ?>" 
                                                                       target="_blank">
                                                                        Download Attachment
                                                                    </a>
                                                                </div>
                                                            <?php endif; ?>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <p class="text-muted">No messages yet. Start the conversation.</p>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <!-- Message Form -->
                                    <form id="message-form" method="POST" enctype="multipart/form-data">
                                        <input type="hidden" name="ticket_id" value="<?= $ticket['id'] ?>">
                                        <div class="mb-3">
                                            <label for="message" class="form-label">Your Message:</label>
                                            <textarea name="message" id="message" class="form-control" rows="3" required></textarea>
                                        </div>
                                        <div class="mb-3">
                                            <label for="attachment" class="form-label">Attachment (optional):</label>
                                            <input type="file" name="attachment" id="attachment" class="form-control">
                                            <small class="text-muted">Allowed: images (JPG, PNG, GIF), videos (MP4, MOV), PDF</small>
                                        </div>
                                        <button type="submit" name="send_message" class="btn btn-primary">
                                            <i class="bi bi-send"></i> Send Message
                                        </button>
                                        <a href="tech_support_tickets.php" class="btn btn-outline-secondary ms-2">
                                            <i class="bi bi-x"></i> Close Conversation
                                        </a>
                                    </form>
                                <?php else: ?>
                                    <div class="text-center">
                                        <a href="tech_support_tickets.php?ticket_id=<?= $ticket['id'] ?>#messages" class="btn btn-outline-primary">
                                            <i class="bi bi-chat-left-text"></i> View/Add Messages
                                        </a>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endwhile; ?>
        </div>
    <?php else: ?>
        <div class="card">
            <div class="card-body text-center py-5">
                <i class="bi bi-inbox fs-1 text-muted mb-3"></i>
                <h3>No Tickets Assigned</h3>
                <p class="text-muted">You don't have any tickets assigned to you matching your current filters.</p>
                <a href="tech_support_tickets.php" class="btn btn-primary">Reset Filters</a>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- Toast notification for overdue tickets -->
<div class="toast-container">
    <?php if ($overdueTickets = 0 && !$showOverdue && !$showResolved): ?>
        <div class="toast show" role="alert" aria-live="assertive" aria-atomic="true">
            <div class="toast-header bg-danger text-white">
                <strong class="me-auto">
                    <i class="bi bi-exclamation-triangle-fill"></i> Overdue Tickets
                </strong>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="toast" aria-label="Close"></button>
            </div>
            <div class="toast-body">
                You have <strong><?= $overdueTickets ?></strong> overdue ticket<?= $overdueTickets > 1 ? 's' : '' ?>!
                <a href="tech_support_tickets.php?show_overdue=1" class="alert-link text-white">View them now</a>
            </div>
        </div>
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Auto-scroll to the bottom of the message container
    document.addEventListener('DOMContentLoaded', function() {
        const messageContainer = document.querySelector('.message-container');
        if (messageContainer) {
            messageContainer.scrollTop = messageContainer.scrollHeight;
        }
        
        // If we have a hash in the URL (like #messages), scroll to that section
        if (window.location.hash) {
            const element = document.querySelector(window.location.hash);
            if (element) {
                element.scrollIntoView({ behavior: 'smooth' });
            }
        }
        
        // Show overdue alert if there are overdue tickets
        <?php if ($overdueTickets > 0 && !$showOverdue && !$showResolved): ?>
            const overdueToast = new bootstrap.Toast(document.querySelector('.toast'));
            overdueToast.show();
        <?php endif; ?>
    });
    
    // Toggle individual ticket folding
    function toggleTicket(headerElement) {
        const ticketCard = headerElement.closest('.ticket-card');
        if (ticketCard.classList.contains('ticket-folded')) {
            ticketCard.classList.remove('ticket-folded');
            ticketCard.classList.add('ticket-expanded');
        } else {
            ticketCard.classList.remove('ticket-expanded');
            ticketCard.classList.add('ticket-folded');
        }
    }
    
    // Fold/Unfold all tickets
    document.getElementById('toggle-fold-all').addEventListener('click', function() {
        const allTickets = document.querySelectorAll('.ticket-card');
        const button = this;
        
        // Check if any tickets are unfolded
        const anyUnfolded = Array.from(allTickets).some(ticket => 
            ticket.classList.contains('ticket-expanded')
        );
        
        if (anyUnfolded) {
            // Fold all
            allTickets.forEach(ticket => {
                ticket.classList.remove('ticket-expanded');
                ticket.classList.add('ticket-folded');
            });
            button.innerHTML = '<i class="bi bi-chevron-double-down"></i> Unfold All';
        } else {
            // Unfold all
            allTickets.forEach(ticket => {
                ticket.classList.remove('ticket-folded');
                ticket.classList.add('ticket-expanded');
            });
            button.innerHTML = '<i class="bi bi-chevron-double-up"></i> Fold All';
        }
    });

</script>
</body>
</html>