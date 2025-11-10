<?php
require_once 'connections.php';
$con = connection();

// Start session and check admin privileges
session_start();
if (!isset($_SESSION['UserLogin'])) {
    header("Location: login.php");
    exit();
}

if ($_SESSION['Role'] !== 'admin') {
    $_SESSION['error'] = "You don't have permission to access this page.";
    header("Location: dashboard.php");
    exit();
}

// Update last activity time for the current user
if (isset($_SESSION['UserID'])) {
    $updateActivity = $con->prepare("UPDATE users SET last_activity = NOW() WHERE id = ?");
    $updateActivity->bind_param("i", $_SESSION['UserID']);
    $updateActivity->execute();
}

// Determine which section to show
$section = isset($_GET['section']) ? $_GET['section'] : 'users';
$valid_sections = ['users', 'tickets', 'resolved', 'solutions'];
if (!in_array($section, $valid_sections)) {
    $section = 'users';
}

// Search functionality
$search = isset($_GET['search']) ? trim($_GET['search']) : '';

// Fetch archived items based on section
switch ($section) {
    case 'users':
        $query = "SELECT * FROM archived_users WHERE 1=1";
        if (!empty($search)) {
            $query .= " AND (username LIKE ? OR first_name LIKE ? OR last_name LIKE ? OR email LIKE ?)";
            $search_term = "%$search%";
            $stmt = $con->prepare($query);
            $stmt->bind_param("ssss", $search_term, $search_term, $search_term, $search_term);
        } else {
            $stmt = $con->prepare($query);
        }
        $title = "Archived Users";
        $empty_message = "No archived users found";
        break;
        
    case 'tickets':
        $query = "SELECT t.*, u.username, u.first_name, u.last_name 
                 FROM archived_tickets t
                 LEFT JOIN users u ON t.user_id = u.id
                 WHERE 1=1";
        if (!empty($search)) {
            $query .= " AND (t.title LIKE ? OR t.description LIKE ? OR u.username LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ?)";
            $search_term = "%$search%";
            $stmt = $con->prepare($query);
            $stmt->bind_param("sssss", $search_term, $search_term, $search_term, $search_term, $search_term);
        } else {
            $stmt = $con->prepare($query);
        }
        $title = "Archived Tickets";
        $empty_message = "No archived tickets found";
        break;
        
    case 'resolved':
        $query = "SELECT t.*, u.username, u.first_name, u.last_name 
                 FROM archived_resolved_tickets t
                 LEFT JOIN users u ON t.user_id = u.id
                 WHERE 1=1";
        if (!empty($search)) {
            $query .= " AND (t.title LIKE ? OR t.description LIKE ? OR u.username LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ?)";
            $search_term = "%$search%";
            $stmt = $con->prepare($query);
            $stmt->bind_param("sssss", $search_term, $search_term, $search_term, $search_term, $search_term);
        } else {
            $stmt = $con->prepare($query);
        }
        $title = "Archived Resolved Tickets";
        $empty_message = "No archived resolved tickets found";
        break;
        
    case 'solutions':
        $query = "SELECT s.*, t.title AS ticket_title, u.username, u.first_name, u.last_name 
                 FROM archived_solutions s
                 LEFT JOIN archived_tickets t ON s.ticket_id = t.id
                 LEFT JOIN users u ON s.user_id = u.id
                 WHERE 1=1";
        if (!empty($search)) {
            $query .= " AND (s.solution LIKE ? OR t.title LIKE ? OR u.username LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ?)";
            $search_term = "%$search%";
            $stmt = $con->prepare($query);
            $stmt->bind_param("sssss", $search_term, $search_term, $search_term, $search_term, $search_term);
        } else {
            $stmt = $con->prepare($query);
        }
        $title = "Archived Solutions";
        $empty_message = "No archived solutions found";
        break;
}

$stmt->execute();
$result = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Archive System - <?= $title ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        :root {
            --sidebar-width: 250px;
            --header-height: 64px;
            --primary-color: #4285F4;
            --hover-color: #f1f3f4;
            --border-color: #dadce0;
        }
        
        body {
            font-family: 'Google Sans', Roboto, Arial, sans-serif;
            background-color: #f8f9fa;
        }
        
        .main-container {
            margin-left: var(--sidebar-width);
            padding: 20px;
            transition: margin-left 0.3s;
        }
        
        @media (max-width: 992px) {
            .main-container {
                margin-left: 0;
            }
        }
        
        .archive-header {
            height: var(--header-height);
            border-bottom: 1px solid var(--border-color);
            background: white;
            display: flex;
            align-items: center;
            padding: 0 20px;
            position: sticky;
            top: 0;
            z-index: 100;
        }
        
        .search-bar {
            background: #f1f3f4;
            border-radius: 8px;
            padding: 8px 15px;
            width: 100%;
            max-width: 720px;
            margin: 0 auto;
        }
        
        .search-bar input {
            background: transparent;
            border: none;
            outline: none;
            width: 100%;
        }
        
        .archive-list-container {
            background: white;
            border-radius: 8px;
            box-shadow: 0 1px 2px 0 rgba(60,64,67,0.3), 0 1px 3px 1px rgba(60,64,67,0.15);
            overflow: hidden;
        }
        
        .archive-item {
            display: flex;
            align-items: center;
            padding: 12px 16px;
            border-bottom: 1px solid var(--border-color);
            transition: background 0.2s;
        }
        
        .archive-item:hover {
            background-color: var(--hover-color);
            box-shadow: inset 0 -1px 0 0 var(--border-color);
        }
        
        .archive-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background-color: #f1f3f4;
            color: #5f6368;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 16px;
        }
        
        .archive-info {
            flex-grow: 1;
            min-width: 0;
        }
        
        .archive-title {
            font-weight: 500;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        
        .archive-details {
            color: #5f6368;
            font-size: 0.875rem;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        
        .archive-date {
            font-size: 0.75rem;
            color: #5f6368;
        }
        
        .section-nav {
            background: white;
            border-radius: 8px;
            padding: 10px;
            margin-bottom: 20px;
        }
        
        .section-link {
            padding: 8px 16px;
            border-radius: 20px;
            text-decoration: none;
            color: #5f6368;
            margin-right: 8px;
            transition: all 0.2s;
        }
        
        .section-link:hover, .section-link.active {
            background-color: var(--primary-color);
            color: white;
        }
        
        .restore-btn {
            background-color: #34a853;
            color: white;
            border: none;
            padding: 5px 10px;
            border-radius: 4px;
            font-size: 0.875rem;
            transition: all 0.2s;
        }
        
        .restore-btn:hover {
            background-color: #2d9248;
            color: white;
        }
    </style>
</head>
<body>

<?php include 'sidebar.php'; ?>

<div class="main-container">
    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success alert-dismissible fade show mb-3" role="alert">
            <i class="bi bi-check-circle-fill"></i> <?= $_SESSION['success'] ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        <?php unset($_SESSION['success']); ?>
    <?php endif; ?>
    
    <?php if (isset($_SESSION['error'])): ?>
        <div class="alert alert-danger alert-dismissible fade show mb-3" role="alert">
            <i class="bi bi-exclamation-triangle-fill"></i> <?= $_SESSION['error'] ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        <?php unset($_SESSION['error']); ?>
    <?php endif; ?>

    <div class="archive-header mb-4">
        <h1 class="h5 mb-0 flex-grow-1"><?= $title ?></h1>
        <div class="search-bar">
            <form method="GET" action="archive.php" class="d-flex">
                <input type="hidden" name="section" value="<?= $section ?>">
                <i class="bi bi-search me-2"></i>
                <input type="text" name="search" placeholder="Search <?= $section ?>..." value="<?= htmlspecialchars($search) ?>">
                <?php if (!empty($search)): ?>
                    <a href="archive.php?section=<?= $section ?>" class="ms-2 text-decoration-none">
                        <i class="bi bi-x"></i>
                    </a>
                <?php endif; ?>
            </form>
        </div>
    </div>

    <div class="section-nav">
        <a href="archive.php?section=users" class="section-link <?= $section === 'users' ? 'active' : '' ?>">
            <i class="bi bi-people me-1"></i> Users
        </a>
        <a href="archive.php?section=tickets" class="section-link <?= $section === 'tickets' ? 'active' : '' ?>">
            <i class="bi bi-ticket-detailed me-1"></i> Tickets
        </a>
        <a href="archive.php?section=resolved" class="section-link <?= $section === 'resolved' ? 'active' : '' ?>">
            <i class="bi bi-check-circle me-1"></i> Resolved Tickets
        </a>
        <a href="archive.php?section=solutions" class="section-link <?= $section === 'solutions' ? 'active' : '' ?>">
            <i class="bi bi-lightbulb me-1"></i> Solutions
        </a>
    </div>

    <div class="archive-list-container">
        <?php if ($result->num_rows > 0): ?>
            <?php while ($row = $result->fetch_assoc()): ?>
                <div class="archive-item">
                    <div class="archive-icon">
                        <?php if ($section === 'users'): ?>
                            <i class="bi bi-person"></i>
                        <?php elseif ($section === 'tickets' || $section === 'resolved'): ?>
                            <i class="bi bi-ticket-detailed"></i>
                        <?php else: ?>
                            <i class="bi bi-lightbulb"></i>
                        <?php endif; ?>
                    </div>
                    <div class="archive-info">
                        <div class="archive-title">
                            <?php if ($section === 'users'): ?>
                                <?= htmlspecialchars($row['first_name'] . ' ' . $row['last_name']) ?>
                                <small class="text-muted">(@<?= htmlspecialchars($row['username']) ?>)</small>
                            <?php elseif ($section === 'tickets' || $section === 'resolved'): ?>
                                <?= htmlspecialchars($row['title']) ?>
                                <small class="text-muted">(by <?= htmlspecialchars($row['first_name'] . ' ' . $row['last_name']) ?>)</small>
                            <?php else: ?>
                                Solution for: <?= htmlspecialchars($row['ticket_title'] ?? 'Ticket #' . $row['ticket_id']) ?>
                                <small class="text-muted">(by <?= htmlspecialchars($row['first_name'] . ' ' . $row['last_name']) ?>)</small>
                            <?php endif; ?>
                        </div>
                        <div class="archive-details">
                            <?php if ($section === 'users'): ?>
                                <?= htmlspecialchars($row['email']) ?> • <?= ucfirst($row['role']) ?>
                            <?php elseif ($section === 'tickets' || $section === 'resolved'): ?>
                                <?= substr(htmlspecialchars($row['description']), 0, 100) ?>...
                            <?php else: ?>
                                <?= substr(htmlspecialchars($row['solution']), 0, 100) ?>...
                            <?php endif; ?>
                        </div>
                        <div class="archive-date">
                            Archived on: <?= date('M j, Y g:i A', strtotime($row['archived_at'])) ?>
                            <?php if (isset($row['archived_by_name'])): ?>
                                by <?= htmlspecialchars($row['archived_by_name']) ?>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="archive-actions">
                        <button class="restore-btn me-2" onclick="restoreItem('<?= $section ?>', <?= $row['id'] ?>)">
                            <i class="bi bi-arrow-counterclockwise"></i> Restore
                        </button>
                        <button class="btn btn-outline-danger btn-sm" 
                                onclick="confirmPermanentDelete('<?= $section ?>', <?= $row['id'] ?>)">
                            <i class="bi bi-trash"></i> Delete
                        </button>
                    </div>
                </div>
            <?php endwhile; ?>
        <?php else: ?>
            <div class="text-center py-5">
                <i class="bi bi-archive display-4 text-muted mb-3"></i>
                <h3 class="h5"><?= $empty_message ?></h3>
                <p class="text-muted"><?= !empty($search) ? 'Try a different search term' : '' ?></p>
            </div>
        <?php endif; ?>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function restoreItem(section, id) {
    if (confirm(`Are you sure you want to restore this ${section}?`)) {
        fetch(`restore_item.php?section=${section}&id=${id}`)
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert(data.message);
                    window.location.reload();
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('An error occurred while restoring the item.');
            });
    }
}

function confirmPermanentDelete(section, id) {
    if (confirm(`Are you sure you want to permanently delete this ${section}? This cannot be undone!`)) {
        fetch(`delete_permanently.php?section=${section}&id=${id}`)
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert(data.message);
                    window.location.reload();
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('An error occurred while deleting the item.');
            });
    }
}

// Update current user's activity every minute
setInterval(function() {
    fetch('update_activity.php')
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                console.log('Activity updated');
            }
        });
}, 60000);
</script>
</body>
</html>