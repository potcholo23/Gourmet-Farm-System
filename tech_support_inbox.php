<?php
session_start();
require_once 'connections.php';

// Redirect if not logged in or not tech support
if (!isset($_SESSION['UserLogin']) || $_SESSION['Role'] !== 'tech_support') {
    header("Location: login.php");
    exit();
}

$conn = connection();

// Handle marking messages as read
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['mark_as_read'])) {
    if (!isset($_POST['ticket_id']) || !is_numeric($_POST['ticket_id'])) {
        $_SESSION['error'] = "Invalid ticket ID";
        header("Location: tech_support_inbox.php");
        exit();
    }

    $ticket_id = (int)$_POST['ticket_id'];
    
    // Mark all messages in this ticket as read
    $updateQuery = "UPDATE ticket_messages SET is_read = TRUE 
                    WHERE ticket_id = ? AND is_read = FALSE";
    $stmt = $conn->prepare($updateQuery);
    $stmt->bind_param("i", $ticket_id);
    
    if ($stmt->execute()) {
        $_SESSION['success'] = "Messages marked as read";
    } else {
        $_SESSION['error'] = "Error updating message status";
    }
    
    header("Location: tech_support_inbox.php");
    exit();
}

// Get UserId from database if not in session
if (!isset($_SESSION['UserId'])) {
    $stmt = $conn->prepare("SELECT id FROM users WHERE username = ?");
    $stmt->bind_param("s", $_SESSION['UserLogin']);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result && $result->num_rows > 0) {
        $_SESSION['UserId'] = $result->fetch_assoc()['id'];
    } else {
        $_SESSION['error'] = "User session expired";
        header("Location: login.php");
        exit();
    }
}
$tech_support_id = $_SESSION['UserId'];

// Get all tickets assigned to this tech support with their latest message and unread count
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$per_page = 10;
$offset = ($page - 1) * $per_page;

// Count total tickets assigned to this tech support
$countQuery = "SELECT COUNT(DISTINCT t.id) as total 
               FROM tickets t
               JOIN ticket_messages tm ON t.id = tm.ticket_id
               WHERE t.assigned_to = ?";
$stmt = $conn->prepare($countQuery);
$stmt->bind_param("i", $tech_support_id);
$stmt->execute();
$total_tickets = $stmt->get_result()->fetch_assoc()['total'];
$total_pages = ceil($total_tickets / $per_page);

// Get paginated tickets with their latest message and unread count
$query = "SELECT 
            t.id as ticket_id,
            t.subject,
            t.status as ticket_status,
            u.first_name as user_first, 
            u.last_name as user_last,
            u.department as user_department,
            (SELECT COUNT(*) FROM ticket_messages WHERE ticket_id = t.id AND is_read = FALSE) as unread_count,
            (SELECT MAX(created_at) FROM ticket_messages WHERE ticket_id = t.id) as last_message_date,
            (SELECT message FROM ticket_messages WHERE ticket_id = t.id ORDER BY created_at DESC LIMIT 1) as last_message,
            (SELECT file_path FROM ticket_messages WHERE ticket_id = t.id AND file_path IS NOT NULL ORDER BY created_at DESC LIMIT 1) as last_attachment
          FROM tickets t
          JOIN users u ON t.user_id = u.id
          WHERE t.assigned_to = ?
          GROUP BY t.id
          ORDER BY unread_count > 0 DESC, last_message_date DESC
          LIMIT ? OFFSET ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("iii", $tech_support_id, $per_page, $offset);
$stmt->execute();
$tickets = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Tech Support Inbox</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="css/viewtickets.css">
    <style>
        .unread {
            background-color: #f0f8ff;
            border-left: 4px solid #0d6efd;
        }
        .ticket-card {
            transition: all 0.3s;
            margin-bottom: 15px;
        }
        .ticket-card:hover {
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        .attachment-badge {
            cursor: pointer;
        }
        .ticket-status {
            font-weight: bold;
        }
        .status-pending { color: #ffc107; }
        .status-in-progress { color: #0dcaf0; }
        .status-resolved { color: #198754; }
        .status-rejected { color: #dc3545; }
        .pagination .page-item.active .page-link {
            background-color: #0d6efd;
            border-color: #0d6efd;
        }
        .user-department {
            font-size: 0.85rem;
            background-color: #e9ecef;
            padding: 2px 6px;
            border-radius: 4px;
        }
        .unread-badge {
            position: absolute;
            top: -8px;
            right: -8px;
            font-size: 0.7rem;
        }
        .ticket-header {
            position: relative;
        }
    </style>
</head>
<body>

<?php include 'tech_support_sidebar.php'; ?>

<div class="content">
    <div class="container mt-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h1><i class="bi bi-inbox"></i> Tech Support Inbox</h1>
            <div>
                <span class="badge bg-primary">
                    <?= $total_tickets ?> Ticket(s)
                </span>
                <a href="viewtickets.php" class="btn btn-success ms-3">
                    <i class="bi bi-ticket-detailed"></i> View Tickets
                </a>
            </div>
        </div>

        <!-- Display alerts -->
        <?php if (isset($_SESSION['success'])): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <?= $_SESSION['success'] ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php unset($_SESSION['success']); ?>
        <?php endif; ?>

        <?php if (isset($_SESSION['error'])): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <?= $_SESSION['error'] ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php unset($_SESSION['error']); ?>
        <?php endif; ?>

        <?php if ($tickets->num_rows > 0): ?>
            <div class="row">
                <?php while ($ticket = $tickets->fetch_assoc()): ?>
                    <div class="col-md-12">
                        <div class="card ticket-card <?= $ticket['unread_count'] > 0 ? 'unread' : '' ?>">
                            <div class="card-header ticket-header">
                                <div>
                                    <h5>
                                        Ticket #<?= $ticket['ticket_id'] ?> - <?= htmlspecialchars($ticket['subject']) ?>
                                        <span class="ticket-status status-<?= str_replace(' ', '-', $ticket['ticket_status']) ?>">
                                            (<?= ucfirst($ticket['ticket_status']) ?>)
                                        </span>
                                        <?php if ($ticket['unread_count'] > 0): ?>
                                            <span class="badge bg-danger unread-badge">
                                                <?= $ticket['unread_count'] ?> unread
                                            </span>
                                        <?php endif; ?>
                                    </h5>
                                    <small class="text-muted">
                                        From: <?= htmlspecialchars($ticket['user_first'].' '.$ticket['user_last']) ?>
                                        <span class="user-department ms-2">
                                            <?= htmlspecialchars($ticket['user_department']) ?>
                                        </span>
                                    </small>
                                </div>
                                <div>
                                    <small class="text-muted">
                                        Last updated: <?= date('M j, Y g:i A', strtotime($ticket['last_message_date'])) ?>
                                    </small>
                                    <?php if ($ticket['unread_count'] > 0): ?>
                                        <form method="POST" class="d-inline ms-2">
                                            <input type="hidden" name="ticket_id" value="<?= $ticket['ticket_id'] ?>">
                                            <button type="submit" name="mark_as_read" class="btn btn-sm btn-outline-success">
                                                Mark as read
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <div class="card-body">
                                <!-- Latest message preview -->
                                <div class="message-content mb-3">
                                    <strong>Latest message:</strong><br>
                                    <?= nl2br(htmlspecialchars($ticket['last_message'])) ?>
                                </div>
                                
                                <?php if ($ticket['last_attachment']): ?>
                                    <?php
                                    $file_ext = pathinfo($ticket['last_attachment'], PATHINFO_EXTENSION);
                                    $is_image = in_array(strtolower($file_ext), ['jpg', 'jpeg', 'png', 'gif']);
                                    $is_video = in_array(strtolower($file_ext), ['mp4', 'mov']);
                                    ?>
                                    <div class="attachments mt-3">
                                        <h6><i class="bi bi-paperclip"></i> Latest Attachment:</h6>
                                        <div class="d-flex align-items-center mt-2">
                                            <?php if ($is_image): ?>
                                                <img src="uploads/messages/<?= htmlspecialchars($ticket['last_attachment']) ?>" 
                                                     class="img-thumbnail me-3" 
                                                     style="max-height: 100px;" 
                                                     alt="Attachment">
                                            <?php elseif ($is_video): ?>
                                                <i class="bi bi-file-earmark-play-fill fs-1 me-3"></i>
                                            <?php else: ?>
                                                <i class="bi bi-file-earmark-text fs-1 me-3"></i>
                                            <?php endif; ?>
                                            <div>
                                                <span class="badge bg-light text-dark attachment-badge" 
                                                      onclick="window.open('uploads/messages/<?= htmlspecialchars($ticket['last_attachment']) ?>', '_blank')">
                                                    <i class="bi bi-download"></i> <?= htmlspecialchars($ticket['last_attachment']) ?>
                                                </span>
                                                <small class="d-block text-muted mt-1">
                                                    <?= strtoupper($file_ext) ?> file
                                                </small>
                                            </div>
                                        </div>
                                    </div>
                                <?php endif; ?>
                                
                                <div class="mt-3">
                                    <a href="view_ticket.php?id=<?= $ticket['ticket_id'] ?>" class="btn btn-primary btn-sm">
                                        <i class="bi bi-ticket-detailed"></i> View Full Conversation
                                    </a>
                                    <a href="view_ticket.php?id=<?= $ticket['ticket_id'] ?>#reply" class="btn btn-success btn-sm ms-2">
                                        <i class="bi bi-reply"></i> Reply
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endwhile; ?>
            </div>

            <!-- Pagination -->
            <nav aria-label="Page navigation">
                <ul class="pagination justify-content-center mt-4">
                    <?php if ($page > 1): ?>
                        <li class="page-item">
                            <a class="page-link" href="tech_support_inbox.php?page=<?= $page - 1 ?>" aria-label="Previous">
                                <span aria-hidden="true">&laquo;</span>
                            </a>
                        </li>
                    <?php endif; ?>

                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                        <li class="page-item <?= $i == $page ? 'active' : '' ?>">
                            <a class="page-link" href="tech_support_inbox.php?page=<?= $i ?>"><?= $i ?></a>
                        </li>
                    <?php endfor; ?>

                    <?php if ($page < $total_pages): ?>
                        <li class="page-item">
                            <a class="page-link" href="tech_support_inbox.php?page=<?= $page + 1 ?>" aria-label="Next">
                                <span aria-hidden="true">&raquo;</span>
                            </a>
                        </li>
                    <?php endif; ?>
                </ul>
            </nav>
        <?php else: ?>
            <div class="card">
                <div class="card-body text-center py-5">
                    <i class="bi bi-inbox fs-1 text-muted mb-3"></i>
                    <h3>No Tickets Found</h3>
                    <p class="text-muted">You don't have any assigned tickets with messages yet.</p>
                    <a href="viewtickets.php" class="btn btn-primary mt-3">
                        <i class="bi bi-ticket-detailed"></i> View Tickets
                    </a>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Auto-close alerts after 5 seconds
    setTimeout(() => {
        const alerts = document.querySelectorAll('.alert');
        alerts.forEach(alert => {
            new bootstrap.Alert(alert).close();
        });
    }, 5000);
</script>
</body>
</html>