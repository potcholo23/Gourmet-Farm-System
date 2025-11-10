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

// Handle delete action
if (isset($_GET['delete'])) {
    $deleteId = $_GET['delete'];
    
    // Prevent self-deletion
    if ($deleteId == $_SESSION['UserID']) {
        $_SESSION['error'] = "You cannot delete your own account!";
        header("Location: manage_users.php");
        exit();
    }
    
    // Check if user exists
    $checkUser = $con->prepare("SELECT * FROM users WHERE id = ?");
    $checkUser->bind_param("i", $deleteId);
    $checkUser->execute();
    $userToArchive = $checkUser->get_result()->fetch_assoc();
    
    if (!$userToArchive) {
        $_SESSION['error'] = "User not found.";
        header("Location: manage_users.php");
        exit();
    }
    
    // Archive the user
    $archive = $con->prepare("INSERT INTO archived_users 
                             (id, username, first_name, last_name, email, password, role, department, last_login, last_activity, archived_by, archived_by_name)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    
    $archive->bind_param("isssssssssis", 
        $userToArchive['id'],
        $userToArchive['username'],
        $userToArchive['first_name'],
        $userToArchive['last_name'],
        $userToArchive['email'],
        $userToArchive['password'],
        $userToArchive['role'],
        $userToArchive['department'],
        $userToArchive['last_login'],
        $userToArchive['last_activity'],
        $_SESSION['UserID'],
        $_SESSION['UserLogin']
    );
    
    if ($archive->execute()) {
        // Now delete from users table
        $delete = $con->prepare("DELETE FROM users WHERE id = ?");
        $delete->bind_param("i", $deleteId);
        
        if ($delete->execute()) {
            $_SESSION['success'] = "User archived successfully.";
        } else {
            $_SESSION['error'] = "User could not be deleted after archiving.";
        }
    } else {
        $_SESSION['error'] = "Error archiving user: " . $con->error;
    }
    
    header("Location: manage_users.php");
    exit();
}

// Function to get ticket statistics for a user
function getUserTicketStats($con, $userId) {
    $stats = [
        'total' => 0,
        'resolved' => 0,
        'pending' => 0,
        'overdue' => 0,
        'in_progress' => 0
    ];
    
    // Get total tickets assigned to user
    $query = "SELECT COUNT(*) as total FROM tickets WHERE assigned_to = ?";
    $stmt = $con->prepare($query);
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $stats['total'] = $row['total'];
    }
    
    // Get resolved tickets
    $query = "SELECT COUNT(*) as resolved FROM tickets WHERE assigned_to = ? AND status = 'resolved'";
    $stmt = $con->prepare($query);
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $stats['resolved'] = $row['resolved'];
    }
    
    // Get pending tickets
    $query = "SELECT COUNT(*) as pending FROM tickets WHERE assigned_to = ? AND status = 'pending'";
    $stmt = $con->prepare($query);
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $stats['pending'] = $row['pending'];
    }
    
    // Get overdue tickets
    $query = "SELECT COUNT(*) as overdue FROM tickets WHERE assigned_to = ? AND deadline < NOW() AND status NOT IN ('resolved', 'closed')";
    $stmt = $con->prepare($query);
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $stats['overdue'] = $row['overdue'];
    }
    
    // Get in-progress tickets
    $query = "SELECT COUNT(*) as in_progress FROM tickets WHERE assigned_to = ? AND status = 'in_progress'";
    $stmt = $con->prepare($query);
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $stats['in_progress'] = $row['in_progress'];
    }
    
    return $stats;
}

// Search functionality
$search = isset($_GET['search']) ? trim($_GET['search']) : '';

// Base query - using last_login for inactive days calculation
$query = "SELECT *, 
          (last_activity > NOW() - INTERVAL 2 MINUTE) AS is_active_now,
          TIMESTAMPDIFF(DAY, last_login, NOW()) AS inactive_days
          FROM users WHERE 1=1";
$params = [];
$types = '';

// Add search conditions
if (!empty($search)) {
    $query .= " AND (username LIKE ? OR first_name LIKE ? OR last_name LIKE ? OR email LIKE ?)";
    $search_term = "%$search%";
    $params = array_merge($params, [$search_term, $search_term, $search_term, $search_term]);
    $types .= 'ssss';
}

// Add sorting
$sort = isset($_GET['sort']) ? $_GET['sort'] : 'id';
$order = isset($_GET['order']) && strtoupper($_GET['order']) === 'DESC' ? 'DESC' : 'ASC';

// Validate sort column
$allowed_sort_columns = ['id', 'username', 'first_name', 'last_name', 'email', 'role', 'department', 'last_login', 'last_activity'];
if (!in_array($sort, $allowed_sort_columns)) {
    $sort = 'id';
}

$query .= " ORDER BY $sort $order";

// Fetch users
$stmt = $con->prepare($query);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        :root {
            --sidebar-width: 250px;
            --header-height: 64px;
            --primary-color: #4285F4;
            --hover-color: #f1f3f4;
            --border-color: #dadce0;
            --online-color: #0fcc45;
            --offline-color: #9e9e9e;
            --away-color: #fbbc04;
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
        
        .gmail-header {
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
        
        .user-list-container {
            background: white;
            border-radius: 8px;
            box-shadow: 0 1px 2px 0 rgba(60,64,67,0.3), 0 1px 3px 1px rgba(60,64,67,0.15);
            overflow: hidden;
        }
        
        .user-item {
            display: flex;
            align-items: center;
            padding: 12px 16px;
            border-bottom: 1px solid var(--border-color);
            transition: background 0.2s;
        }
        
        .user-item:hover {
            background-color: var(--hover-color);
            box-shadow: inset 0 -1px 0 0 var(--border-color);
        }
        
        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background-color: var(--primary-color);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 500;
            margin-right: 16px;
            position: relative;
        }
        
        .status-indicator {
            position: absolute;
            width: 10px;
            height: 10px;
            border-radius: 50%;
            border: 2px solid white;
            bottom: 0;
            right: 0;
        }
        
        .status-online {
            background-color: var(--online-color);
        }
        
        .status-offline {
            background-color: var(--offline-color);
        }
        
        .status-away {
            background-color: var(--away-color);
        }
        
        .user-info {
            flex-grow: 1;
            min-width: 0;
        }
        
        .user-name {
            font-weight: 500;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        
        .user-email {
            color: #5f6368;
            font-size: 0.875rem;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        
        .user-role {
            font-size: 0.75rem;
            padding: 2px 8px;
            border-radius: 10px;
            background: #e8f0fe;
            color: var(--primary-color);
        }
        
        .user-actions {
            opacity: 0;
            transition: opacity 0.2s;
        }
        
        .user-item:hover .user-actions {
            opacity: 1;
        }
        
        .fab {
            position: fixed;
            bottom: 24px;
            right: 24px;
            width: 56px;
            height: 56px;
            border-radius: 50%;
            background-color: var(--primary-color);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 2px 5px 0 rgba(0,0,0,0.26);
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .fab:hover {
            background-color: #3367d6;
            box-shadow: 0 4px 8px 0 rgba(0,0,0,0.4);
        }
        
        .activity-status {
            font-size: 0.75rem;
            color: #5f6368;
        }
        
        @media (max-width: 768px) {
            .user-details {
                display: none;
            }
        }
        
        .ticket-stats {
            display: flex;
            gap: 15px;
            flex-wrap: wrap;
            margin-top: 15px;
        }
        
        .stat-card {
            flex: 1;
            min-width: 120px;
            background: #f8f9fa;
            border-radius: 8px;
            padding: 15px;
            text-align: center;
        }
        
        .stat-value {
            font-size: 1.5rem;
            font-weight: bold;
            color: var(--primary-color);
        }
        
        .stat-label {
            font-size: 0.8rem;
            color: #6c757d;
        }
        
        .modal-user-avatar {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            background-color: var(--primary-color);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 2rem;
            margin: 0 auto 15px;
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

    <div class="gmail-header mb-4">
        <h1 class="h5 mb-0 flex-grow-1">Account Management</h1>
        <div class="search-bar">
            <form method="GET" action="manage_users.php" class="d-flex">
                <i class="bi bi-search me-2"></i>
                <input type="text" name="search" placeholder="Search users..." value="<?= htmlspecialchars($search) ?>">
                <?php if (!empty($search)): ?>
                    <a href="manage_users.php" class="ms-2 text-decoration-none">
                        <i class="bi bi-x"></i>
                    </a>
                <?php endif; ?>
            </form>
        </div>
    </div>

    <div class="user-list-container">
        <?php if ($result->num_rows > 0): ?>
            <?php while ($row = $result->fetch_assoc()): 
                $initials = substr($row['first_name'], 0, 1) . substr($row['last_name'], 0, 1);
                $full_name = htmlspecialchars($row['first_name'] . ' ' . $row['last_name']);
                
                // Determine status
                $status_class = 'status-offline';
                $status_text = 'Offline';
                $activity_status = '';
                
                if ($row['is_active_now']) {
                    $status_class = 'status-online';
                    $status_text = 'Active now';
                    $activity_status = 'Active';
                } elseif ($row['last_activity'] && strtotime($row['last_activity']) > strtotime('-5 minutes')) {
                    $status_class = 'status-away';
                    $status_text = 'Away';
                    $activity_status = 'Active recently';
                } elseif ($row['last_login']) {
                    $inactive_days = $row['inactive_days'];
                    $activity_status = "Inactive for $inactive_days day" . ($inactive_days != 1 ? 's' : '');
                } else {
                    $activity_status = "Never logged in";
                }
                
                // Get ticket stats for tech support and admin users
                $showTicketStats = in_array($row['role'], ['admin', 'tech_support']);
                $ticketStats = $showTicketStats ? getUserTicketStats($con, $row['id']) : null;
            ?>
                <div class="user-item" data-user-id="<?= $row['id'] ?>">
                    <div class="user-avatar">
                        <?= $initials ?>
                        <div class="status-indicator <?= $status_class ?>" title="<?= $status_text ?>"></div>
                    </div>
                    <div class="user-info">
                        <div class="d-flex align-items-center">
                            <div class="user-name me-2"><?= $full_name ?></div>
                            <span class="user-role"><?= ucfirst($row['role']) ?></span>
                        </div>
                        <div class="user-email"><?= htmlspecialchars($row['email'] ?? 'No email') ?></div>
                        <div class="activity-status"><?= $activity_status ?></div>
                    </div>
                    <div class="user-details me-3">
                        <?php if (!empty($row['department'])): ?>
                            <span class="text-muted"><?= htmlspecialchars($row['department']) ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="user-last-login me-3">
                        <small class="text-muted"><?= $status_text ?></small>
                    </div>
                    <div class="user-actions">
                        <div class="btn-group btn-group-sm">
                            <?php if ($showTicketStats): ?>
                                <button class="btn btn-outline-primary view-stats" data-user-id="<?= $row['id'] ?>" data-bs-toggle="modal" data-bs-target="#userStatsModal">
                                    <i class="bi bi-eye"></i>
                                </button>
                            <?php endif; ?>
                            <a href="edit_user.php?id=<?= $row['id'] ?>" class="btn btn-outline-secondary">
                                <i class="bi bi-pencil"></i>
                            </a>
                            <a href="manage_users.php?delete=<?= $row['id'] ?>" 
                               class="btn btn-outline-danger"
                               onclick="return confirm('Delete <?= $full_name ?>? This cannot be undone.')">
                                <i class="bi bi-trash"></i>
                            </a>
                        </div>
                    </div>
                </div>
            <?php endwhile; ?>
        <?php else: ?>
            <div class="text-center py-5">
                <i class="bi bi-people display-4 text-muted mb-3"></i>
                <h3 class="h5">No users found</h3>
                <p class="text-muted"><?= !empty($search) ? 'Try a different search term' : 'Add your first user' ?></p>
            </div>
        <?php endif; ?>
    </div>
    
    <a href="registeracc.php" class="fab" title="Add new user">
        <i class="bi bi-plus-lg fs-4"></i>
    </a>
</div>

<!-- User Stats Modal -->
<div class="modal fade" id="userStatsModal" tabindex="-1" aria-labelledby="userStatsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="userStatsModalLabel">User Ticket Statistics</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="userStatsContent">
                <!-- Content will be loaded via AJAX -->
                <div class="text-center py-5">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Update current user's activity every minute
    setInterval(updateUserActivity, 60000);
    
    // Check all users' activity every 30 seconds
    setInterval(checkUserActivities, 30000);
    
    // Initial check
    checkUserActivities();
    
    // Also update on user interaction
    document.addEventListener('mousemove', debounce(updateUserActivity, 10000));
    document.addEventListener('keypress', debounce(updateUserActivity, 10000));
    
    // Handle view stats button clicks
    document.querySelectorAll('.view-stats').forEach(button => {
        button.addEventListener('click', function() {
            const userId = this.getAttribute('data-user-id');
            loadUserStats(userId);
        });
    });
    
    // Load stats when modal is shown
    document.getElementById('userStatsModal').addEventListener('show.bs.modal', function(event) {
        const button = event.relatedTarget;
        const userId = button.getAttribute('data-user-id');
        loadUserStats(userId);
    });
});

function updateUserActivity() {
    fetch('update_activity.php')
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                console.log('Activity updated');
            }
        });
}

function checkUserActivities() {
    const userIds = Array.from(document.querySelectorAll('.user-item')).map(el => el.dataset.userId);
    
    fetch('check_activities.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
        },
        body: JSON.stringify({userIds: userIds})
    })
    .then(response => response.json())
    .then(data => {
        data.forEach(user => {
            const indicator = document.querySelector(`.user-item[data-user-id="${user.id}"] .status-indicator`);
            const statusText = document.querySelector(`.user-item[data-user-id="${user.id}"] .user-last-login small`);
            const activityStatus = document.querySelector(`.user-item[data-user-id="${user.id}"] .activity-status`);
            
            if (indicator && statusText && activityStatus) {
                // Remove all status classes
                indicator.classList.remove('status-online', 'status-away', 'status-offline');
                
                // Add the appropriate class
                if (user.is_active_now) {
                    indicator.classList.add('status-online');
                    statusText.textContent = 'Active now';
                    activityStatus.textContent = 'Active';
                } else if (user.last_activity && new Date(user.last_activity) > new Date(Date.now() - 5 * 60 * 1000)) {
                    indicator.classList.add('status-away');
                    statusText.textContent = 'Away';
                    activityStatus.textContent = 'Active recently';
                } else {
                    indicator.classList.add('status-offline');
                    if (user.last_login) {
                        const inactiveDays = Math.floor((new Date() - new Date(user.last_login)) / (1000 * 60 * 60 * 24));
                        statusText.textContent = 'Offline';
                        activityStatus.textContent = "Inactive for " + inactiveDays + " day" + (inactiveDays !== 1 ? 's' : '');
                    } else {
                        statusText.textContent = 'Offline';
                        activityStatus.textContent = "Never logged in";
                    }
                }
            }
        });
    });
}

function loadUserStats(userId) {
    fetch('get_user_stats.php?user_id=' + userId)
        .then(response => response.json())
        .then(data => {
            if (data.error) {
                document.getElementById('userStatsContent').innerHTML = `
                    <div class="alert alert-danger">${data.error}</div>
                `;
                return;
            }
            
            const user = data.user;
            const stats = data.stats;
            const initials = (user.first_name ? user.first_name.charAt(0) : '') + (user.last_name ? user.last_name.charAt(0) : '');
            
            document.getElementById('userStatsContent').innerHTML = `
                <div class="text-center mb-4">
                    <div class="modal-user-avatar">${initials}</div>
                    <h4>${user.first_name} ${user.last_name}</h4>
                    <p class="text-muted">${user.email}</p>
                    <span class="badge bg-primary">${user.role}</span>
                    ${user.department ? `<span class="badge bg-secondary ms-2">${user.department}</span>` : ''}
                </div>
                
                <h5 class="mb-3">Ticket Statistics</h5>
                <div class="ticket-stats">
                    <div class="stat-card">
                        <div class="stat-value">${stats.total}</div>
                        <div class="stat-label">Total Tickets</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-value">${stats.resolved}</div>
                        <div class="stat-label">Resolved</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-value">${stats.pending}</div>
                        <div class="stat-label">Pending</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-value">${stats.overdue}</div>
                        <div class="stat-label">Overdue</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-value">${stats.in_progress}</div>
                        <div class="stat-label">In Progress</div>
                    </div>
                </div>
                
                <div class="mt-4">
                    <h5>Activity</h5>
                </div>
            `;
        })
        .catch(error => {
            document.getElementById('userStatsContent').innerHTML = `
                <div class="alert alert-danger">Error loading user statistics</div>
            `;
            console.error('Error:', error);
        });
}

function formatTimeAgo(dateString) {
    const date = new Date(dateString);
    const now = new Date();
    const diffInSeconds = Math.floor((now - date) / 1000);
    
    if (diffInSeconds < 60) return 'just now';
    if (diffInSeconds < 3600) return Math.floor(diffInSeconds / 60) + ' minutes ago';
    if (diffInSeconds < 86400) return Math.floor(diffInSeconds / 3600) + ' hours ago';
    return Math.floor(diffInSeconds / 86400) + ' days ago';
}

function debounce(func, wait) {
    let timeout;
    return function() {
        const context = this, args = arguments;
        clearTimeout(timeout);
        timeout = setTimeout(() => {
            func.apply(context, args);
        }, wait);
    };
}
</script>
</body>
</html>