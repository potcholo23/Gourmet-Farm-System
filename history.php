<?php
session_start();
require_once 'connections.php';

// Redirect if not logged in
if (!isset($_SESSION['UserLogin'])) {
    header("Location: login.php");
    exit();
}

// Check role from session - ensure only employees can access
if ($_SESSION['Role'] !== 'admin') {
    header("Location: historyticket.php");
    exit();
}

$conn = connection();
$username = $_SESSION['UserLogin'];

// Fetch Employee Details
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
$employee_name = $user['first_name'] . ' ' . $user['last_name'];

// Fetch all tickets for this employee only
$queryTickets = "SELECT * FROM tickets WHERE user_id = ? ORDER BY created_at DESC";
$stmt = $conn->prepare($queryTickets);
$stmt->bind_param("i", $employee_id);
$stmt->execute();
$tickets = $stmt->get_result();

// Handle ticket deletion
if (isset($_GET['delete'])) {
    $ticket_id = $_GET['delete'];
    
    // Verify ticket belongs to this user before deleting
    $checkQuery = "SELECT id FROM tickets WHERE id = ? AND user_id = ?";
    $checkStmt = $conn->prepare($checkQuery);
    $checkStmt->bind_param("ii", $ticket_id, $employee_id);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();
    
    if ($checkResult->num_rows > 0) {
        // Delete the ticket
        $deleteQuery = "DELETE FROM tickets WHERE id = ?";
        $deleteStmt = $conn->prepare($deleteQuery);
        $deleteStmt->bind_param("i", $ticket_id);
        
        if ($deleteStmt->execute()) {
            header("Location: employee_viewtickets.php?deleted=1");
            exit();
        } else {
            $errorMessage = "Error deleting ticket: " . $deleteStmt->error;
        }
    } else {
        $errorMessage = "You can only delete your own tickets.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>My Tickets</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        .content {
            margin-left: 260px;
            padding: 20px;
        }
        @media (max-width: 992px) {
            .content {
                margin-left: 0;
            }
        }
        .priority-high {
            background-color: #fff8f8;
            border-left: 4px solid #dc3545;
        }
        .priority-medium {
            background-color: #fffcf5;
            border-left: 4px solid #ffc107;
        }
        .priority-low {
            background-color: #f8f9fa;
            border-left: 4px solid #28a745;
        }
        .status-badge {
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 500;
        }
        .status-pending {
            background-color: #fff3cd;
            color: #856404;
        }
        .status-in-progress {
            background-color: #cce5ff;
            color: #004085;
        }
        .status-resolved {
            background-color: #d4edda;
            color: #155724;
        }
        .status-rejected {
            background-color: #f8d7da;
            color: #721c24;
        }
        .ticket-card {
            transition: all 0.3s ease;
        }
        .ticket-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
    </style>
</head>
<body>

<?php include 'sidebar.php'; ?>

<div class="content">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1>My Support Tickets</h1>
        <div>
            <a href="create_ticket.php" class="btn btn-primary me-2">
                <i class="bi bi-plus-circle"></i> New Ticket
            </a>
        </div>
    </div>
    
    <?php if (isset($_GET['created'])): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="bi bi-check-circle-fill"></i> Ticket #<?= htmlspecialchars($_GET['created']) ?> created successfully!
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>
    
    <?php if (isset($_GET['deleted'])): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="bi bi-check-circle-fill"></i> Ticket deleted successfully!
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>
    
    <?php if (isset($errorMessage)): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="bi bi-exclamation-triangle-fill"></i> <?= $errorMessage ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <?php if ($tickets->num_rows > 0): ?>
        <div class="row">
            <?php while ($ticket = $tickets->fetch_assoc()): 
                $priorityClass = '';
                if ($ticket['priority'] === 'Urgent') $priorityClass = 'priority-high';
                elseif ($ticket['priority'] === 'Priority') $priorityClass = 'priority-medium';
                else $priorityClass = 'priority-low';
                
                $statusClass = '';
                if ($ticket['status'] === 'pending') $statusClass = 'status-pending';
                elseif ($ticket['status'] === 'in progress') $statusClass = 'status-in-progress';
                elseif ($ticket['status'] === 'resolved') $statusClass = 'status-resolved';
                elseif ($ticket['status'] === 'rejected') $statusClass = 'status-rejected';
            ?>
                <div class="col-md-6 mb-4">
                    <div class="card ticket-card h-100 <?= $priorityClass ?>">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5 class="mb-0">Ticket #<?= $ticket['id'] ?></h5>
                            <span class="<?= $statusClass ?>"><?= ucfirst($ticket['status']) ?></span>
                        </div>
                        <div class="card-body">
                            <p class="card-text">
                                <?= htmlspecialchars(substr($ticket['description'], 0, 100)) ?>
                                <?php if (strlen($ticket['description']) > 100): ?>...<?php endif; ?>
                            </p>
                            
                            <?php if ($ticket['file_path']): ?>
                                <p class="text-muted mb-2">
                                    <i class="bi bi-paperclip"></i> Contains attachment
                                </p>
                            <?php endif; ?>
                            
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <span class="badge <?= 
                                        $ticket['priority'] === 'Urgent' ? 'bg-danger' : 
                                        ($ticket['priority'] === 'Priority' ? 'bg-warning text-dark' : 'bg-success') 
                                    ?>">
                                        <?= $ticket['priority'] ?>
                                    </span>
                                </div>
                                <small class="text-muted">
                                    Created: <?= date('M d, Y', strtotime($ticket['created_at'])) ?>
                                </small>
                            </div>
                        </div>
                        <div class="card-footer bg-transparent">
                            <div class="d-flex justify-content-between">
                                <a href="employee_ticket_details.php?id=<?= $ticket['id'] ?>" 
                                   class="btn btn-sm btn-outline-primary">
                                    <i class="bi bi-eye"></i> View Details
                                </a>
                                
                                <?php if ($ticket['status'] === 'pending'): ?>
                                    <div>
                                        <a href="employee_edit_ticket.php?id=<?= $ticket['id'] ?>" 
                                           class="btn btn-sm btn-outline-secondary me-2">
                                            <i class="bi bi-pencil"></i> Edit
                                        </a>
                                        <a href="employee_viewtickets.php?delete=<?= $ticket['id'] ?>" 
                                           class="btn btn-sm btn-outline-danger"
                                           onclick="return confirm('Are you sure you want to delete this ticket?');">
                                            <i class="bi bi-trash"></i> Delete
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
                <i class="bi bi-inbox" style="font-size: 3rem; color: #6c757d;"></i>
                <h3 class="mt-3">No Tickets Found</h3>
                <p class="text-muted">You haven't created any support tickets yet.</p>
                <a href="create_ticket.php" class="btn btn-primary mt-3">
                    <i class="bi bi-plus-circle"></i> Create Your First Ticket
                </a>
            </div>
        </div>
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>