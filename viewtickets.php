<?php
session_start();
require_once 'connections.php';

// Redirect if not logged in
if (!isset($_SESSION['UserLogin'])) {
    header("Location: login.php");
    exit();
}

// Check if user is admin
if ($_SESSION['Role'] !== 'admin') {
    header("Location: dashboard.php");
    exit();
}

$conn = connection();

// Handle filtering
$statusFilter = isset($_GET['status']) ? $_GET['status'] : '';
$priorityFilter = isset($_GET['priority']) ? $_GET['priority'] : '';
$departmentFilter = isset($_GET['department']) ? $_GET['department'] : '';
$showOverdue = isset($_GET['show_overdue']) ? true : false;
$showForwarded = isset($_GET['show_forwarded']) ? true : false;

// Modify the query to apply filters - now includes tech support name
$queryTickets = "SELECT t.*, u.first_name, u.last_name, u.department, u.username, 
                tech.first_name as tech_first_name, tech.last_name as tech_last_name
                FROM tickets t 
                JOIN users u ON t.user_id = u.id 
                LEFT JOIN users tech ON t.assigned_to = tech.id
                WHERE 1=1";

// Only show non-forwarded tickets by default unless specifically requested
if (!$showForwarded) {
    $queryTickets .= " AND (t.assigned_to IS NULL OR t.assigned_to = 0)";
}

// Apply other filters securely
if ($statusFilter) {
    $statusFilter = $conn->real_escape_string($statusFilter);
    $queryTickets .= " AND t.status = '$statusFilter'";
} else {
    // Default filter - show only non-resolved tickets unless specifically requested
    if (!isset($_GET['status'])) {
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
    
    if ($new_status == 'rejected') {
        // Archive the ticket instead of deleting it
        $conn->begin_transaction();
        try {
            // Get ticket data
            $ticketQuery = "SELECT t.*, u.username, u.first_name, u.last_name 
                           FROM tickets t
                           JOIN users u ON t.user_id = u.id
                           WHERE t.id = ?";
            $stmt = $conn->prepare($ticketQuery);
            $stmt->bind_param("i", $ticket_id);
            $stmt->execute();
            $ticketData = $stmt->get_result()->fetch_assoc();
            
            if ($ticketData) {
                // Insert into archived_tickets table
                $archiveQuery = "INSERT INTO archived_tickets 
                                (id, user_id, title, description, status, priority, deadline, file_path, 
                                 created_at, updated_at, assigned_to, archived_at, archived_by, 
                                 username, first_name, last_name)
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?, ?, ?)";
                $stmt = $conn->prepare($archiveQuery);
                $stmt->bind_param(
                    'iisssssssiissss', 
                    $ticketData['id'],
                    $ticketData['user_id'],
                    $ticketData['title'],
                    $ticketData['description'],
                    $ticketData['status'],
                    $ticketData['priority'],
                    $ticketData['deadline'],
                    $ticketData['file_path'],
                    $ticketData['created_at'],
                    $ticketData['updated_at'],
                    $ticketData['assigned_to'],
                    $_SESSION['UserID'],
                    $ticketData['username'],
                    $ticketData['first_name'],
                    $ticketData['last_name']
                );
                $stmt->execute();
                
                // Archive all messages for this ticket
                $archiveMessagesQuery = "INSERT INTO archived_ticket_messages
                                        (ticket_id, user_id, message, file_path, created_at, archived_at)
                                        SELECT ticket_id, user_id, message, file_path, created_at, NOW()
                                        FROM ticket_messages
                                        WHERE ticket_id = ?";
                $stmt = $conn->prepare($archiveMessagesQuery);
                $stmt->bind_param("i", $ticket_id);
                $stmt->execute();
                
                // Delete all messages first
                $deleteMessages = "DELETE FROM ticket_messages WHERE ticket_id = ?";
                $stmt = $conn->prepare($deleteMessages);
                $stmt->bind_param("i", $ticket_id);
                $stmt->execute();
                
                // Then delete the ticket
                $deleteTicket = "DELETE FROM tickets WHERE id = ?";
                $stmt = $conn->prepare($deleteTicket);
                $stmt->bind_param("i", $ticket_id);
                $stmt->execute();
                
                $conn->commit();
                header("Location: viewtickets.php?deleted=" . $ticket_id);
                exit();
            } else {
                throw new Exception("Ticket not found");
            }
        } catch (Exception $e) {
            $conn->rollback();
            $errorMessage = "Error archiving ticket: " . $e->getMessage();
        }
    } else {
        // Normal status update
        $updateQuery = "UPDATE tickets SET status = ?, updated_at = NOW() WHERE id = ?";
        $stmt = $conn->prepare($updateQuery);
        $stmt->bind_param("si", $new_status, $ticket_id);
        
        if ($stmt->execute()) {
            if ($new_status == 'resolved') {
                header("Location: viewtickets.php?resolved=" . $ticket_id);
            } else {
                header("Location: viewtickets.php?updated=" . $ticket_id);
            }
            exit();
        } else {
            $errorMessage = "Error updating ticket: " . $stmt->error;
        }
    }
}

// Handle forwarding to tech support
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['forward_to_tech'])) {
    $ticket_id = $_POST['ticket_id'];
    $tech_support_id = $_POST['tech_support_id'];
    
    $updateQuery = "UPDATE tickets SET assigned_to = ?, status = 'pending', updated_at = NOW() WHERE id = ?";
    $stmt = $conn->prepare($updateQuery);
    $stmt->bind_param("ii", $tech_support_id, $ticket_id);
    
    if ($stmt->execute()) {
        header("Location: viewtickets.php?forwarded=" . $ticket_id);
        exit();
    } else {
        $errorMessage = "Error forwarding ticket: " . $stmt->error;
    }
}

// Get list of tech support users
$techSupportUsers = $conn->query("SELECT id, first_name, last_name FROM users WHERE role = 'tech_support'");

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
            
            header("Location: viewtickets.php?ticket_id=$ticket_id#messages");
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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - View All Tickets</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <!-- Magnific Popup CSS -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/magnific-popup.js/1.1.0/magnific-popup.min.css">
    <style>
        /* Base styles */
        body {
            overflow-x: hidden;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
        }
        
        .content {
            padding: 20px;
            margin-left: 250px;
            transition: margin 0.3s;
        }
        
        @media (max-width: 992px) {
            .content {
                margin-left: 0;
                padding-top: 70px;
            }
            
            .submittedt {
                font-size: 1.5rem;
                padding-left: 0;
            }
        }
        
        /* Ticket card styles */
        .ticket-card {
            margin-bottom: 15px;
            border-radius: 8px !important;
            overflow: hidden;
            box-shadow: 0 0 10px rgba(0, 0, 0, 0.05);
            transition: all 0.3s ease;
            border: 1px solid #dee2e6;
        }
        
        .ticket-header {
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
            padding: 1rem;
            cursor: pointer;
            background-color: #f8f9fa;
        }
        
        .ticket-summary {
            display: flex;
            justify-content: space-between;
            width: 100%;
            align-items: center;
            flex-wrap: wrap;
        }
        
        .ticket-summary-left {
            flex: 1;
            min-width: 0;
            margin-bottom: 8px;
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
            font-size: 1rem;
        }
        
        .ticket-meta {
            font-size: 0.85rem;
            color: #6c757d;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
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
        
        .status-rejected {
            color: #dc3545;
            font-weight: bold;
        }
        
        /* Overdue ticket styles */
        .ticket-overdue {
            border-left: 5px solid #dc3545 !important;
            animation: fadePulse 2s infinite;
        }
        
        .overdue-badge {
            background-color: #dc3545 !important;
            animation: fadePulse 2s infinite;
        }
        
        .overdue-text {
            color: #dc3545;
            font-weight: bold;
        }
        
        @keyframes fadePulse {
            0% { opacity: 1; }
            50% { opacity: 0.7; }
            100% { opacity: 1; }
        }
        
        /* Forwarded ticket styles */
        .ticket-forwarded {
            border-left: 5px solid #6f42c1;
        }
        
        .forwarded-badge {
            background-color: #6f42c1;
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
            max-height: 5000px;
            opacity: 1;
            display: block;
        }
        
        .fold-indicator {
            transition: transform 0.3s ease;
        }
        
        .ticket-folded .fold-indicator {
            transform: rotate(-90deg);
        }
        
        /* Messages section */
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
        
        .admin-message {
            background-color: #e3f2fd;
            margin-left: 10%;
            border-bottom-right-radius: 0;
        }
        
        .user-message {
            background-color: #f1f1f1;
            margin-right: 10%;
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
            cursor: pointer;
            transition: transform 0.2s;
        }
        
        .attachment-preview:hover {
            transform: scale(1.02);
            box-shadow: 0 0 10px rgba(0,0,0,0.2);
        }
        
        .video-preview {
            width: 100%;
            max-height: 200px;
            background: #000;
            cursor: pointer;
        }
        
        /* Responsive adjustments */
        @media (max-width: 768px) {
            .ticket-summary {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .ticket-summary-right {
                margin-left: 0;
                margin-top: 8px;
                width: 100%;
            }
            
            .ticket-title {
                white-space: normal;
                overflow: visible;
                text-overflow: clip;
            }
            
            .ticket-meta {
                white-space: normal;
                overflow: visible;
                text-overflow: clip;
            }
            
            .admin-message, .user-message {
                margin-left: 0;
                margin-right: 0;
            }
            
            .filter-section .col-md-4 {
                margin-bottom: 15px;
            }
            
            .filter-section .btn {
                width: 100%;
                margin-bottom: 10px;
            }
        }
        
        /* Toast notification */
        .toast-container {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 1100;
            max-width: 350px;
            width: 100%;
        }
        
        /* File upload styles */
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
        
        /* Form card */
        .form-card {
            background-color: #fff;
            border-radius: 8px;
            padding: 20px;
            box-shadow: 0 0 10px rgba(0,0,0,0.05);
            margin-bottom: 20px;
        }
    </style>
</head>
<body>

<?php include 'sidebar.php'; ?>

<div class="content">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap">
        <h1 class="submittedt">All Submitted Tickets</h1>
        <div class="d-flex flex-wrap gap-2 mt-2 mt-md-0">
            <span class="badge bg-primary">
                Total Tickets: <?= $tickets->num_rows ?>
            </span>
            <?php if ($showOverdue): ?>
                <a href="viewtickets.php" class="btn btn-sm btn-danger">
                    <i class="bi bi-exclamation-triangle"></i> Hide Overdue
                </a>
            <?php else: ?>
                <a href="viewtickets.php?show_overdue=1" class="btn btn-sm btn-warning">
                    <i class="bi bi-exclamation-triangle"></i> Show Overdue Only
                </a>
            <?php endif; ?>
            <?php if ($showForwarded): ?>
                <a href="viewtickets.php" class="btn btn-sm btn-secondary">
                    <i class="bi bi-arrow-left"></i> Hide Forwarded
                </a>
            <?php else: ?>
                <a href="viewtickets.php?show_forwarded=1" class="btn btn-sm btn-info">
                    <i class="bi bi-send-check"></i> Show Forwarded
                </a>
            <?php endif; ?>
            <button id="toggle-fold-all" class="btn btn-sm btn-outline-primary">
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

    <?php if (isset($_GET['deleted'])): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="bi bi-check-circle-fill"></i> Ticket #<?= htmlspecialchars($_GET['deleted']) ?> has been rejected and archived!
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['resolved'])): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="bi bi-check-circle-fill"></i> Ticket #<?= htmlspecialchars($_GET['resolved']) ?> has been resolved!
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['forwarded'])): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="bi bi-check-circle-fill"></i> Ticket #<?= htmlspecialchars($_GET['forwarded']) ?> has been forwarded to tech support!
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
        <div class="form-card">
            <h5 class="mb-3"><i class="bi bi-funnel me-2"></i>Filter Tickets</h5>
            <form method="GET" class="row g-3">
                <div class="col-md-4">
                    <label for="status" class="form-label">Status</label>
                    <select name="status" id="status" class="form-select">
                        <option value="">All Statuses</option>
                        <option value="pending" <?= isset($_GET['status']) && $_GET['status'] == 'pending' ? 'selected' : '' ?>>Pending</option>
                        <option value="in_progress" <?= isset($_GET['status']) && $_GET['status'] == 'in_progress' ? 'selected' : '' ?>>In Progress</option>
                        <option value="resolved" <?= isset($_GET['status']) && $_GET['status'] == 'resolved' ? 'selected' : '' ?>>Resolved</option>
                        <option value="rejected" <?= isset($_GET['status']) && $_GET['status'] == 'rejected' ? 'selected' : '' ?>>Rejected</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label for="priority" class="form-label">Priority</label>
                    <select name="priority" id="priority" class="form-select">
                        <option value="">All Priorities</option>
                        <option value="Urgent" <?= isset($_GET['priority']) && $_GET['priority'] == 'Urgent' ? 'selected' : '' ?>>Urgent</option>
                        <option value="Priority" <?= isset($_GET['priority']) && $_GET['priority'] == 'Priority' ? 'selected' : '' ?>>High Priority</option>
                        <option value="Normal" <?= isset($_GET['priority']) && $_GET['priority'] == 'Normal' ? 'selected' : '' ?>>Normal</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label for="department" class="form-label">Department</label>
                    <select name="department" id="department" class="form-select">
                        <option value="">All Departments</option>
                        <?php
                        $dept_query = $conn->query("SELECT * FROM departments ORDER BY name ASC");
                        while ($dept = $dept_query->fetch_assoc()):
                        ?>
                        <option value="<?= htmlspecialchars($dept['name']) ?>" <?= isset($_GET['department']) && $_GET['department'] == $dept['name'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($dept['name']) ?>
                        </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="col-12">
                    <div class="d-flex justify-content-end gap-2 flex-wrap">
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-funnel me-1"></i> Apply Filters
                        </button>
                        <a href="viewtickets.php" class="btn btn-outline-secondary">
                            <i class="bi bi-arrow-counterclockwise me-1"></i> Reset
                        </a>
                    </div>
                </div>
            </form>
        </div>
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
                elseif ($ticket['status'] === 'rejected') $statusClass = 'status-rejected';
                
                // Check if ticket is forwarded
                $isForwarded = $ticket['assigned_to'] && $ticket['assigned_to'] != 0;
                
                // Determine if this ticket should be initially expanded
                $initiallyExpanded = isset($_GET['ticket_id']) && $_GET['ticket_id'] == $ticket['id'];
            ?>
                <div class="card ticket-card <?= $priorityClass ?> <?= $isOverdue ? 'ticket-overdue' : '' ?> <?= $isForwarded ? 'ticket-forwarded' : '' ?> <?= $initiallyExpanded ? 'ticket-expanded' : 'ticket-folded' ?>">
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
                                    <?php if ($isForwarded): ?>
                                        <span class="badge forwarded-badge ms-2">
                                            <i class="bi bi-send-check"></i> Forwarded to <?= htmlspecialchars($ticket['tech_first_name'] . ' ' . $ticket['tech_last_name']) ?>
                                        </span>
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
                                                <a href="uploads/<?= htmlspecialchars($ticket['file_path']) ?>" class="image-popup">
                                                    <img src="uploads/<?= htmlspecialchars($ticket['file_path']) ?>" 
                                                         class="img-fluid file-preview attachment-preview" 
                                                         alt="Ticket Attachment">
                                                </a>
                                                <div class="mt-2">
                                                    <a href="uploads/<?= htmlspecialchars($ticket['file_path']) ?>" 
                                                       target="_blank" class="btn btn-sm btn-outline-primary me-2">
                                                        <i class="bi bi-download"></i> Download
                                                    </a>
                                                </div>
                                            <?php elseif (in_array(strtolower($file_ext), ['mp4', 'mov'])): ?>
                                                <a href="uploads/<?= htmlspecialchars($ticket['file_path']) ?>" class="video-popup">
                                                    <video class="video-preview">
                                                        <source src="uploads/<?= htmlspecialchars($ticket['file_path']) ?>" 
                                                                type="video/<?= $file_ext ?>">
                                                        Your browser does not support the video tag.
                                                    </video>
                                                </a>
                                                <div class="mt-2">
                                                    <a href="uploads/<?= htmlspecialchars($ticket['file_path']) ?>" 
                                                       target="_blank" class="btn btn-sm btn-outline-primary">
                                                        <i class="bi bi-download"></i> View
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
                                  
                                    <?php if (!$isForwarded): ?>
                                        <!-- Status Update Form -->
                                        <form method="POST" class="mt-4" onsubmit="return confirmStatusChange(this)">
                                            <input type="hidden" name="ticket_id" value="<?= $ticket['id'] ?>">
                                            <div class="mb-3">
                                                <label for="status" class="form-label">Update Status:</label>
                                                <select name="status" id="status" class="form-select" required>
                                                    <option value="pending" <?= $ticket['status'] === 'pending' ? 'selected' : '' ?>>Pending</option>
                                                    <option value="in_progress" <?= $ticket['status'] === 'in_progress' ? 'selected' : '' ?>>In Progress</option>
                                                    <option value="resolved" <?= $ticket['status'] === 'resolved' ? 'selected' : '' ?>>Resolved</option>
                                                    <option value="rejected" <?= $ticket['status'] === 'rejected' ? 'selected' : '' ?>>Reject & Archive</option>
                                                </select>
                                            </div>
                                            <button type="submit" name="update_status" class="btn btn-primary w-100">
                                                <i class="bi bi-check-circle"></i> Update Status
                                            </button>
                                        </form>
                                        
                                        <!-- Forward to Tech Support Form -->
                                        <form method="POST" class="mt-3">
                                            <input type="hidden" name="ticket_id" value="<?= $ticket['id'] ?>">
                                            <div class="input-group">
                                                <select name="tech_support_id" class="form-select" required>
                                                    <option value="">Select Tech Support</option>
                                                    <?php while ($tech = $techSupportUsers->fetch_assoc()): ?>
                                                        <option value="<?= $tech['id'] ?>"><?= htmlspecialchars($tech['first_name'] . ' ' . $tech['last_name']) ?></option>
                                                    <?php endwhile; ?>
                                                    <?php $techSupportUsers->data_seek(0); // Reset pointer ?>
                                                </select>
                                                <button type="submit" name="forward_to_tech" class="btn btn-warning">
                                                    <i class="bi bi-send"></i> Forward
                                                </button>
                                            </div>
                                        </form>
                                    <?php else: ?>
                                        <div class="alert alert-info mt-4">
                                            <i class="bi bi-info-circle"></i> This ticket has been forwarded to <?= htmlspecialchars($ticket['tech_first_name'] . ' ' . $ticket['tech_last_name']) ?>.
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <!-- Messages Section -->
                            <div id="messages" class="mt-4">
                                <h5 class="mb-3">Conversation</h5>
                                
                                <?php if (isset($_GET['ticket_id']) && $_GET['ticket_id'] == $ticket['id']): ?>
                                    <div class="message-container">
                                        <?php if (!empty($messages)): ?>
                                            <?php foreach ($messages as $message): ?>
                                                <div class="message <?= $message['role'] === 'admin' ? 'admin-message' : 'user-message' ?>">
                                                    <div class="message-meta">
                                                        <strong><?= htmlspecialchars($message['first_name'] . ' ' . $message['last_name']) ?></strong>
                                                        (<?= $message['role'] === 'admin' ? 'Admin' : 'User' ?>)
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
                                                                    <a href="uploads/messages/<?= htmlspecialchars($message['file_path']) ?>" class="image-popup">
                                                                        <img src="uploads/messages/<?= htmlspecialchars($message['file_path']) ?>" 
                                                                             class="attachment-preview" 
                                                                             alt="Message Attachment">
                                                                    </a>
                                                                    <div class="mt-2">
                                                                        <a href="uploads/messages/<?= htmlspecialchars($message['file_path']) ?>" 
                                                                           target="_blank" class="btn btn-sm btn-outline-primary">
                                                                            <i class="bi bi-download"></i> View
                                                                        </a>
                                                                    </div>
                                                                </div>
                                                            <?php elseif (in_array(strtolower($file_ext), ['mp4', 'mov'])): ?>
                                                                <div class="mt-2">
                                                                    <a href="uploads/messages/<?= htmlspecialchars($message['file_path']) ?>" class="video-popup">
                                                                        <video controls class="video-preview">
                                                                            <source src="uploads/messages/<?= htmlspecialchars($message['file_path']) ?>" 
                                                                                    type="video/<?= $file_ext ?>">
                                                                            Your browser does not support the video tag.
                                                                        </video>
                                                                    </a>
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
                                        <a href="viewtickets.php" class="btn btn-outline-secondary ms-2">
                                            <i class="bi bi-x"></i> Close Conversation
                                        </a>
                                    </form>
                                <?php else: ?>
                                    <div class="text-center">
                                        <a href="viewtickets.php?ticket_id=<?= $ticket['id'] ?>#messages" class="btn btn-outline-primary">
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
                <h3>No Tickets Found</h3>
                <p class="text-muted">No tickets match your current filters.</p>
                <a href="viewtickets.php" class="btn btn-primary">Reset Filters</a>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- Toast notification for overdue tickets -->
<div class="toast-container">
    <?php if ($overdueTickets > 0 && !$showOverdue && !$showForwarded): ?>
        <div class="toast show" role="alert" aria-live="assertive" aria-atomic="true">
            <div class="toast-header bg-danger text-white">
                <strong class="me-auto">
                    <i class="bi bi-exclamation-triangle-fill"></i> Overdue Tickets
                </strong>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="toast" aria-label="Close"></button>
            </div>
            <div class="toast-body">
                You have <strong><?= $overdueTickets ?></strong> overdue ticket<?= $overdueTickets > 1 ? 's' : '' ?>!
                <a href="viewtickets.php?show_overdue=1" class="alert-link text-white">View them now</a>
            </div>
        </div>
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<!-- Magnific Popup JS -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/magnific-popup.js/1.1.0/jquery.magnific-popup.min.js"></script>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
    // Initialize Magnific Popup
    $(document).ready(function() {
        // Image popup
        $('.image-popup').magnificPopup({
            type: 'image',
            closeOnContentClick: true,
            closeBtnInside: false,
            fixedContentPos: true,
            mainClass: 'mfp-no-margins mfp-with-zoom',
            image: {
                verticalFit: true
            },
            zoom: {
                enabled: true,
                duration: 300
            }
        });

        // Video popup
        $('.video-popup').magnificPopup({
            type: 'iframe',
            mainClass: 'mfp-fade',
            removalDelay: 160,
            preloader: false,
            fixedContentPos: false
        });
    });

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
        <?php if ($overdueTickets > 0 && !$showOverdue && !$showForwarded): ?>
            const overdueToast = new bootstrap.Toast(document.querySelector('.toast'));
            overdueToast.show();
        <?php endif; ?>
    });

    // Confirm before rejecting/archiving a ticket
    function confirmStatusChange(form) {
        const status = form.querySelector('select[name="status"]').value;
        if (status === 'rejected') {
            return confirm('Are you sure you want to reject and archive this ticket?\n\nThe ticket and its messages will be moved to the archive.');
        }
        return true;
    }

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