<?php
session_start();
require_once 'connections.php';

// Redirect if not tech support
if (!isset($_SESSION['UserLogin']) || $_SESSION['Role'] !== 'tech_support') {
    header("Location: login.php");
    exit();
}

$conn = connection();
$ticket_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$tech_support_id = $_SESSION['UserId'];

// Get ticket details
$ticketQuery = "SELECT t.*, u.first_name, u.last_name, u.department, u.email,
                a.first_name as assigned_first, a.last_name as assigned_last
                FROM tickets t
                JOIN users u ON t.user_id = u.id
                LEFT JOIN users a ON t.assigned_to = a.id
                WHERE t.id = ? AND t.assigned_to = ?";
$stmt = $conn->prepare($ticketQuery);
$stmt->bind_param("ii", $ticket_id, $tech_support_id);
$stmt->execute();
$ticket = $stmt->get_result()->fetch_assoc();

if (!$ticket) {
    header("Location: tech_support_tickets.php");
    exit();
}

// Get all messages for this ticket
$messagesQuery = "SELECT tm.*, u.first_name, u.last_name, u.role, u.department
                  FROM ticket_messages tm
                  JOIN users u ON tm.user_id = u.id
                  WHERE tm.ticket_id = ?
                  ORDER BY tm.created_at ASC";
$stmt = $conn->prepare($messagesQuery);
$stmt->bind_param("i", $ticket_id);
$stmt->execute();
$messages = $stmt->get_result();

// Mark non-tech-support messages as read
if ($messages->num_rows > 0) {
    $updateQuery = "UPDATE ticket_messages tm
                    JOIN users u ON tm.user_id = u.id
                    SET tm.is_read = TRUE 
                    WHERE tm.ticket_id = ? AND u.role != 'tech_support'";
    $stmt = $conn->prepare($updateQuery);
    $stmt->bind_param("i", $ticket_id);
    $stmt->execute();
}

// Handle reply submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['message'])) {
    $message = trim($_POST['message']);
    $file_path = null;
    
    // Handle file upload
    if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] == UPLOAD_ERR_OK) {
        $uploadDir = 'uploads/messages/';
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }
        
        $fileName = uniqid() . '_' . basename($_FILES['attachment']['name']);
        $targetPath = $uploadDir . $fileName;
        
        if (move_uploaded_file($_FILES['attachment']['tmp_name'], $targetPath)) {
            $file_path = $targetPath;
        }
    }
    
    // Insert message
    $insertQuery = "INSERT INTO ticket_messages (ticket_id, user_id, message, file_path, created_at)
                    VALUES (?, ?, ?, ?, NOW())";
    $stmt = $conn->prepare($insertQuery);
    $stmt->bind_param("iiss", $ticket_id, $tech_support_id, $message, $file_path);
    $stmt->execute();
    
    // Update ticket status if changed
    if (isset($_POST['status'])) {
        $new_status = $_POST['status'];
        $resolved_at = ($new_status === 'resolved') ? 'NOW()' : 'NULL';
        
        $updateQuery = "UPDATE tickets SET status = ?, updated_at = NOW(), resolved_at = $resolved_at WHERE id = ?";
        $stmt = $conn->prepare($updateQuery);
        $stmt->bind_param("si", $new_status, $ticket_id);
        $stmt->execute();
    }
    
    header("Location: view_ticket.php?id=$ticket_id");
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Tech Support View Ticket #<?= $ticket_id ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="css/viewtickets.css">
    <style>
        .message-container {
            max-height: 500px;
            overflow-y: auto;
        }
        .user-message {
            background-color: #f1f1f1;
            border-radius: 10px;
            padding: 10px;
            margin-bottom: 10px;
            max-width: 80%;
        }
        .support-message {
            background-color: #e3f2fd;
            border-radius: 10px;
            padding: 10px;
            margin-bottom: 10px;
            max-width: 80%;
            margin-left: auto;
        }
        .attachment-preview {
            max-width: 100%;
            max-height: 200px;
        }
        .status-badge {
            font-size: 0.9rem;
        }
        .department-badge {
            background-color: #6c757d;
            color: white;
        }
        .priority-badge {
            font-size: 0.9rem;
        }
    </style>
</head>
<body>

<?php include 'tech_support_sidebar.php'; ?>

<div class="content">
    <div class="container mt-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h1>
                <i class="bi bi-ticket-detailed"></i> 
                Ticket #<?= $ticket_id ?>
                <span class="status-badge badge bg-<?= 
                    $ticket['status'] === 'pending' ? 'warning text-dark' : 
                    ($ticket['status'] === 'in progress' ? 'info' : 
                    ($ticket['status'] === 'resolved' ? 'success' : 'danger')) 
                ?>">
                    <?= ucfirst($ticket['status']) ?>
                </span>
            </h1>
            <div>
                <span class="priority-badge badge bg-<?= 
                    $ticket['priority'] === 'Urgent' ? 'danger' : 
                    ($ticket['priority'] === 'High' ? 'warning text-dark' : 'success') 
                ?> me-2">
                    <?= $ticket['priority'] ?> Priority
                </span>
                <span class="badge department-badge">
                    <?= htmlspecialchars($ticket['department']) ?>
                </span>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header">
                <h4><?= htmlspecialchars($ticket['subject']) ?></h4>
                <small class="text-muted">
                    Created by <?= htmlspecialchars($ticket['first_name'].' '.$ticket['last_name']) ?>
                    on <?= date('F j, Y \a\t g:i A', strtotime($ticket['created_at'])) ?>
                </small>
            </div>
            <div class="card-body">
                <h5 class="card-title">Description:</h5>
                <p class="card-text"><?= nl2br(htmlspecialchars($ticket['description'])) ?></p>
                
                <?php if ($ticket['file_path']): ?>
                    <div class="mt-3">
                        <h5>Attachment:</h5>
                        <a href="uploads/<?= htmlspecialchars($ticket['file_path']) ?>" 
                           target="_blank" class="btn btn-outline-primary btn-sm">
                            <i class="bi bi-download"></i> View File
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <h3 class="mb-3"><i class="bi bi-chat-left-text"></i> Conversation</h3>
        <div class="message-container mb-4">
            <?php if ($messages->num_rows > 0): ?>
                <?php while ($message = $messages->fetch_assoc()): ?>
                    <div class="<?= $message['role'] === 'tech_support' ? 'support-message' : 'user-message' ?>">
                        <div class="d-flex justify-content-between mb-2">
                            <strong>
                                <?= htmlspecialchars($message['first_name'].' '.$message['last_name']) ?>
                                <small class="text-muted">
                                    (<?= ucfirst(str_replace('_', ' ', $message['role'])) ?> - <?= htmlspecialchars($message['department']) ?>)
                                </small>
                            </strong>
                            <small class="text-muted">
                                <?= date('M j, Y g:i A', strtotime($message['created_at'])) ?>
                                <?php if ($message['is_read'] && $message['role'] === 'tech_support'): ?>
                                    <i class="bi bi-check-all text-primary" title="Read"></i>
                                <?php endif; ?>
                            </small>
                        </div>
                        <p><?= nl2br(htmlspecialchars($message['message'])) ?></p>
                        
                        <?php if ($message['file_path']): ?>
                            <?php
                            $file_ext = pathinfo($message['file_path'], PATHINFO_EXTENSION);
                            $is_image = in_array(strtolower($file_ext), ['jpg', 'jpeg', 'png', 'gif']);
                            $is_video = in_array(strtolower($file_ext), ['mp4', 'mov']);
                            ?>
                            <div class="mt-2">
                                <?php if ($is_image): ?>
                                    <img src="uploads/messages/<?= htmlspecialchars($message['file_path']) ?>" 
                                         class="attachment-preview img-thumbnail mb-2">
                                <?php elseif ($is_video): ?>
                                    <video controls class="attachment-preview mb-2">
                                        <source src="uploads/messages/<?= htmlspecialchars($message['file_path']) ?>" 
                                                type="video/<?= $file_ext ?>">
                                    </video>
                                <?php endif; ?>
                                <a href="uploads/messages/<?= htmlspecialchars($message['file_path']) ?>" 
                                   target="_blank" class="btn btn-sm btn-outline-secondary">
                                    <i class="bi bi-download"></i> Download Attachment
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <div class="alert alert-info">No messages yet.</div>
            <?php endif; ?>
        </div>

        <div class="card">
            <div class="card-header bg-primary text-white">
                <h4><i class="bi bi-reply"></i> Tech Support Reply</h4>
            </div>
            <div class="card-body">
                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="ticket_id" value="<?= $ticket_id ?>">
                    <div class="mb-3">
                        <label for="message" class="form-label">Your Message</label>
                        <textarea class="form-control" id="message" name="message" rows="4" required></textarea>
                    </div>
                    <div class="mb-3">
                        <label for="attachment" class="form-label">Attachment (optional)</label>
                        <input class="form-control" type="file" id="attachment" name="attachment">
                        <small class="text-muted">Max size: 5MB. Allowed: images, videos, PDFs</small>
            </div>
                    <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                        <a href="tech_support_tickets.php" class="btn btn-outline-secondary me-md-2">
                            <i class="bi bi-arrow-left"></i> Back to Tickets
                        </a>
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-send"></i> Send Reply
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Auto-scroll to bottom of message container
    document.addEventListener('DOMContentLoaded', function() {
        const messageContainer = document.querySelector('.message-container');
        if (messageContainer) {
            messageContainer.scrollTop = messageContainer.scrollHeight;
        }
    });
</script>
</body>
</html>