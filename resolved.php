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
$priorityFilter = isset($_GET['priority']) ? $_GET['priority'] : '';
$departmentFilter = isset($_GET['department']) ? $_GET['department'] : '';

// Handle reopening ticket
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['reopen_ticket'])) {
    $ticket_id = $_POST['ticket_id'];
    
    $updateQuery = "UPDATE tickets SET status = 'pending', updated_at = NOW() WHERE id = ?";
    $stmt = $conn->prepare($updateQuery);
    $stmt->bind_param("i", $ticket_id);
    
    if ($stmt->execute()) {
        header("Location: viewtickets.php?reopened=" . $ticket_id);
        exit();
    } else {
        $errorMessage = "Error reopening ticket: " . $stmt->error;
    }
}

// Base query for resolved tickets
$queryResolvedTickets = "SELECT t.*, u.first_name, u.last_name, u.department, u.username 
                         FROM tickets t 
                         JOIN users u ON t.user_id = u.id 
                         WHERE t.status = 'resolved'";

// Apply filters securely
if ($priorityFilter) {
    $priorityFilter = $conn->real_escape_string($priorityFilter);
    $queryResolvedTickets .= " AND t.priority = '$priorityFilter'";
}

if ($departmentFilter) {
    $departmentFilter = $conn->real_escape_string($departmentFilter);
    $queryResolvedTickets .= " AND u.department = '$departmentFilter'";
}

$queryResolvedTickets .= " ORDER BY t.updated_at DESC";
$resolvedTickets = $conn->query($queryResolvedTickets);

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['delete_ticket'])) {
    $ticket_id = $_POST['ticket_id'];
    
    $conn->begin_transaction();
    try {
        // 1. First get the ticket data
        $getTicketQuery = "SELECT t.*, u.first_name, u.last_name, u.username, u.department 
                          FROM tickets t 
                          JOIN users u ON t.user_id = u.id 
                          WHERE t.id = ?";
        $stmt = $conn->prepare($getTicketQuery);
        $stmt->bind_param("i", $ticket_id);
        $stmt->execute();
        $ticketData = $stmt->get_result()->fetch_assoc();
        
        if ($ticketData) {
            // Prepare all values as variables with NULL checks
            $original_id = $ticketData['id'];
            $user_id = $ticketData['user_id'];
            $title = $ticketData['title'] ?? '';
            $description = $ticketData['description'] ?? '';
            $status = $ticketData['status'] ?? 'resolved';
            $priority = $ticketData['priority'] ?? 'Normal';
            $deadline = isset($ticketData['deadline']) ? $ticketData['deadline'] : null;
            $file_path = $ticketData['file_path'] ?? null;
            $created_at = $ticketData['created_at'];
            $updated_at = $ticketData['updated_at'];
            $assigned_to = $ticketData['assigned_to'] ?? null;
            $archived_by = $_SESSION['UserID'];
            $first_name = $ticketData['first_name'];
            $last_name = $ticketData['last_name'];
            $username = $ticketData['username'];
            $department = $ticketData['department'];

            // 2. Insert into archived_resolved_tickets table
            $archiveQuery = "INSERT INTO archived_resolved_tickets 
                            (original_id, user_id, title, description, status, priority, deadline, file_path, 
                             created_at, updated_at, assigned_to, archived_at, archived_by, 
                             first_name, last_name, username, department)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($archiveQuery);
            
            // Bind parameters using variables
            $stmt->bind_param(
                "iisssssssiisssss",
                $original_id,
                $user_id,
                $title,
                $description,
                $status,
                $priority,
                $deadline,
                $file_path,
                $created_at,
                $updated_at,
                $assigned_to,
                $archived_by,
                $first_name,
                $last_name,
                $username,
                $department
            );
            
            $stmt->execute();
            
            // 3. Archive all messages for this ticket
            $archiveMessagesQuery = "INSERT INTO archived_resolved_ticket_messages 
                                    (ticket_original_id, user_id, message, file_path, created_at, archived_at)
                                    SELECT ?, user_id, message, file_path, created_at, NOW()
                                    FROM ticket_messages 
                                    WHERE ticket_id = ?";
            $stmt = $conn->prepare($archiveMessagesQuery);
            $stmt->bind_param("ii", $original_id, $ticket_id);
            $stmt->execute();
            
            // 4. Delete all messages first
            $deleteMessages = "DELETE FROM ticket_messages WHERE ticket_id = ?";
            $stmt = $conn->prepare($deleteMessages);
            $stmt->bind_param("i", $ticket_id);
            $stmt->execute();
            
            // 5. Then delete the ticket
            $deleteTicket = "DELETE FROM tickets WHERE id = ?";
            $stmt = $conn->prepare($deleteTicket);
            $stmt->bind_param("i", $ticket_id);
            $stmt->execute();
            
            $conn->commit();
            header("Location: resolved.php?archived=" . $ticket_id);
            exit();
        } else {
            throw new Exception("Ticket not found");
        }
    } catch (Exception $e) {
        $conn->rollback();
        $errorMessage = "Error archiving resolved ticket: " . $e->getMessage();
        error_log("Archive error: " . $e->getMessage());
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

// Get stats for resolved tickets
$statsQuery = "SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN priority = 'Urgent' THEN 1 ELSE 0 END) as urgent,
                SUM(CASE WHEN priority = 'Priority' THEN 1 ELSE 0 END) as `high_priority`,
                SUM(CASE WHEN priority = 'Normal' THEN 1 ELSE 0 END) as normal
              FROM tickets 
              WHERE status = 'resolved'";
$statsResult = $conn->query($statsQuery);
$stats = $statsResult->fetch_assoc();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admin - Resolved Tickets History</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="css/viewtickets.css">
    <style>
        /* Additional styles for resolved tickets */
        .resolved-badge {
            background-color: #198754;
        }
        
        .resolution-time {
            font-weight: bold;
            color: #198754;
        }
        
        /* Stats cards */
        .stats-card {
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 20px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        .stats-card .stats-value {
            font-size: 1.8rem;
            font-weight: bold;
        }
        
        .stats-card .stats-label {
            font-size: 0.9rem;
            color: #6c757d;
        }
        
        /* Enhanced filters */
        .filter-section {
            background-color: #f8f9fa;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        
        /* Message styles */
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
        
        /* Action buttons container */
        .action-buttons {
            display: flex;
            flex-direction: column;
            gap: 10px;
            margin-top: 20px;
        }
        
        /* Reopen button style */
        .btn-reopen {
            background-color: #ffc107;
            border-color: #ffc107;
            color: #212529;
        }
        
        .btn-reopen:hover {
            background-color: #e0a800;
            border-color: #d39e00;
            color: #212529;
        }
    </style>
</head>
<body>

<?php include 'sidebar.php'; ?>

<div class="content">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="submittedt">Resolved Tickets</h1>
        <div>
            <span class="badge bg-primary">
                Total Resolved: <?= $resolvedTickets->num_rows ?>
            </span>
            <button id="toggle-fold-all" class="btn btn-sm btn-outline-primary ms-2">
                <i class="bi bi-chevron-double-up"></i> Fold All
            </button>
        </div>
    </div>

    <?php if (isset($_GET['archived'])): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="bi bi-check-circle-fill"></i> Ticket #<?= htmlspecialchars($_GET['archived']) ?> has been archived!
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['reopened'])): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="bi bi-check-circle-fill"></i> Ticket #<?= htmlspecialchars($_GET['reopened']) ?> has been reopened and moved back to pending tickets!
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
    <div class="filter-section">
        <form method="GET" class="row g-3">
            <div class="col-md-4">
                <label for="priority" class="form-label">Priority</label>
                <select name="priority" id="priority" class="form-select">
                    <option value="">All Priorities</option>
                    <option value="Urgent" <?= $priorityFilter == 'Urgent' ? 'selected' : '' ?>>Urgent</option>
                    <option value="Priority" <?= $priorityFilter == 'Priority' ? 'selected' : '' ?>>High Priority</option>
                    <option value="Normal" <?= $priorityFilter == 'Normal' ? 'selected' : '' ?>>Normal</option>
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
            <div class="col-md-4 d-flex align-items-end">
                <button type="submit" class="btn btn-primary me-2">
                    <i class="bi bi-funnel"></i> Apply Filters
                </button>
                <a href="resolved.php" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-counterclockwise"></i> Reset
                </a>
            </div>
        </form>
    </div>

    <?php if ($resolvedTickets->num_rows > 0): ?>
        <div class="ticket-list">
            <?php while ($ticket = $resolvedTickets->fetch_assoc()): 
                $priorityClass = '';
                if ($ticket['priority'] === 'Urgent') $priorityClass = 'priority-urgent';
                elseif ($ticket['priority'] === 'Priority') $priorityClass = 'priority-high';
                else $priorityClass = 'priority-normal';
                
                // Calculate resolution time
                $created = new DateTime($ticket['created_at']);
                $resolved = new DateTime($ticket['updated_at']);
                $resolutionTime = $created->diff($resolved);
                $resolutionText = '';
                
                if ($resolutionTime->d > 0) {
                    $resolutionText = $resolutionTime->d . ' day' . ($resolutionTime->d > 1 ? 's' : '');
                } elseif ($resolutionTime->h > 0) {
                    $resolutionText = $resolutionTime->h . ' hour' . ($resolutionTime->h > 1 ? 's' : '');
                } else {
                    $resolutionText = $resolutionTime->i . ' minute' . ($resolutionTime->i > 1 ? 's' : '');
                }
                
                // Determine if this ticket should be initially expanded
                $initiallyExpanded = isset($_GET['ticket_id']) && $_GET['ticket_id'] == $ticket['id'];
            ?>
                <div class="card ticket-card <?= $priorityClass ?> <?= $initiallyExpanded ? 'ticket-expanded' : 'ticket-folded' ?>">
                    <div class="card-header ticket-header" onclick="toggleTicket(this)">
                        <div class="ticket-summary">
                            <div class="ticket-summary-left">
                                <div class="ticket-title">
                                    <i class="bi bi-chevron-down fold-indicator me-2"></i>
                                    Ticket #<?= $ticket['id'] ?>: 
                                    <span class="status-resolved">Resolved</span>
                                    <small class="resolution-time ms-2">
                                        (Resolved in <?= $resolutionText ?>)
                                    </small>
                                </div>
                                <div class="ticket-meta">
                                    <?= htmlspecialchars($ticket['first_name'] . ' ' . $ticket['last_name']) ?> • 
                                    <?= date('M j, Y', strtotime($ticket['created_at'])) ?>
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
                                        
                                        <dt class="col-sm-3">Resolved:</dt>
                                        <dd class="col-sm-9"><?= date('F j, Y \a\t g:i A', strtotime($ticket['updated_at'])) ?></dd>
                                        
                                        <dt class="col-sm-3">Deadline:</dt>
                                        <dd class="col-sm-9"><?= $ticket['deadline'] ? date('F j, Y \a\t g:i A', strtotime($ticket['deadline'])) : 'Not specified' ?></dd>
                                        
                                        <dt class="col-sm-3">Resolution Time:</dt>
                                        <dd class="col-sm-9 resolution-time"><?= $resolutionText ?></dd>
                                        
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
                                                        <i class="bi bi-download"></i> View Image
                                                    </a>
                                                </div>
                                            <?php else: ?>
                                                <div class="d-flex align-items-center">
                                                    <i class="bi bi-file-earmark-text fs-1 me-3"></i>
                                                    <div>
                                                        <p class="mb-1"><?= htmlspecialchars($ticket['file_path']) ?></p>
                                                        <a href="uploads/<?= htmlspecialchars($ticket['file_path']) ?>" 
                                                           target="_blank" class="btn btn-sm btn-outline-primary">
                                                            <i class="bi bi-download"></i> Download File
                                                        </a>
                                                    </div>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php else: ?>
                                        <p class="text-muted">No attachments</p>
                                    <?php endif; ?>
                                    
                                    <!-- Action Buttons -->
                                    <div class="action-buttons">
                                        <!-- Reopen Ticket Button -->
                                        <form method="POST">
                                            <input type="hidden" name="ticket_id" value="<?= $ticket['id'] ?>">
                                            <button type="submit" name="reopen_ticket" class="btn btn-reopen w-100" 
                                                    onclick="return confirm('Are you sure you want to reopen this ticket? It will be moved back to pending tickets.');">
                                                <i class="bi bi-arrow-counterclockwise"></i> Retrive Ticket
                                            </button>
                                        </form>
                                        
                                        <!-- Delete Button -->
                                        <form method="POST">
                                            <input type="hidden" name="ticket_id" value="<?= $ticket['id'] ?>">
                                            <button type="submit" name="delete_ticket" class="btn btn-danger w-100" 
                                                    onclick="return confirm('Are you sure you want to permanently delete this resolved ticket? This action cannot be undone!');">
                                                <i class="bi bi-trash"></i> Delete Ticket
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Messages Section -->
                            <div id="messages" class="mt-4">
                                <h5 class="mb-3">Conversation History</h5>
                                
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
                                            <p class="text-muted">No messages in this ticket.</p>
                                        <?php endif; ?>
                                    </div>
                                <?php else: ?>
                                    <div class="text-center">
                                        <a href="resolved.php?ticket_id=<?= $ticket['id'] ?>#messages" class="btn btn-outline-primary">
                                            <i class="bi bi-chat-left-text"></i> View Conversation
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
                <h3>No Resolved Tickets Found</h3>
                <p class="text-muted">No resolved tickets match your current filters.</p>
                <a href="resolved.php" class="btn btn-primary">Reset Filters</a>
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
            button.innerHTML = '<i class="bi bi-chevron-double-down"></i> Fold All';
        } else {
            // Unfold all
            allTickets.forEach(ticket => {
                ticket.classList.remove('ticket-folded');
                ticket.classList.add('ticket-expanded');
            });
            button.innerHTML = '<i class="bi bi-chevron-double-up"></i> Unfold All';
        }
    });
</script>
</body>
</html>