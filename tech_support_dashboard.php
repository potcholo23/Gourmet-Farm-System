<?php
session_start();
require_once 'connections.php';

// Check if user is logged in and has tech_support role
if (!isset($_SESSION['UserLogin']) || $_SESSION['Role'] !== 'tech_support') {
    header("Location: login.php");
    exit();
}

$username = $_SESSION['UserLogin'];
$user_id = $_SESSION['UserID'];

// Database connection
$conn = connection();

// Get ticket counts
$queryCounts = "SELECT 
    SUM(CASE WHEN status = 'pending' AND assigned_to = $user_id THEN 1 ELSE 0 END) as pending_tickets,
    SUM(CASE WHEN status = 'in_progress' AND assigned_to = $user_id THEN 1 ELSE 0 END) as assigned_tickets,
    SUM(CASE WHEN status = 'resolved' AND assigned_to = $user_id AND DATE(updated_at) = CURDATE() THEN 1 ELSE 0 END) as resolved_today,
    SUM(CASE WHEN assigned_to = $user_id THEN 1 ELSE 0 END) as total_tickets,
    SUM(CASE WHEN priority = 'Urgent' AND assigned_to = $user_id AND status != 'resolved' THEN 1 ELSE 0 END) as urgent_tickets,
    SUM(CASE WHEN deadline IS NOT NULL AND deadline < NOW() AND assigned_to = $user_id AND status != 'resolved' THEN 1 ELSE 0 END) as overdue_tickets
FROM tickets";
$countResult = $conn->query($queryCounts);
$counts = $countResult->fetch_assoc();

// Get urgent tickets (limit to 5)
$queryUrgent = "SELECT t.id, t.subject, t.priority, t.status, t.created_at, 
               u.first_name, u.last_name, u.department 
               FROM tickets t 
               JOIN users u ON t.user_id = u.id 
               WHERE t.priority = 'Urgent' 
               AND t.assigned_to = $user_id 
               AND t.status != 'resolved'
               ORDER BY t.created_at DESC 
               LIMIT 5";
$urgentTickets = $conn->query($queryUrgent);

// Get overdue tickets (limit to 5)
$queryOverdue = "SELECT t.id, t.subject, t.priority, t.status, t.created_at, t.deadline,
                u.first_name, u.last_name, u.department 
                FROM tickets t 
                JOIN users u ON t.user_id = u.id 
                WHERE t.deadline IS NOT NULL 
                AND t.deadline < NOW() 
                AND t.assigned_to = $user_id 
                AND t.status != 'resolved'
                ORDER BY t.deadline ASC 
                LIMIT 5";
$overdueTickets = $conn->query($queryOverdue);

// Get recently assigned tickets (limit to 5)
$queryRecent = "SELECT t.id, t.subject, t.priority, t.status, t.created_at, 
               u.first_name, u.last_name, u.department 
               FROM tickets t 
               JOIN users u ON t.user_id = u.id 
               WHERE t.assigned_to = $user_id 
               AND t.status != 'resolved'
               ORDER BY t.created_at DESC 
               LIMIT 5";
$recentTickets = $conn->query($queryRecent);

// Get top ticket submitters (limit to 5)
$querySubmitters = "SELECT u.id, u.first_name, u.last_name, u.department, 
                   COUNT(t.id) as ticket_count 
                   FROM tickets t 
                   JOIN users u ON t.user_id = u.id 
                   WHERE t.assigned_to = $user_id 
                   GROUP BY u.id 
                   ORDER BY ticket_count DESC 
                   LIMIT 5";
$topSubmitters = $conn->query($querySubmitters);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tech Support Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary-color: #4a6bff;
            --secondary-color: #3a56d4;
            --dark-color: #2c3e50;
            --light-color: #f8f9fa;
            --danger-color: #ff4757;
            --warning-color: #ffa502;
            --info-color: #1e90ff;
            --success-color: #2ed573;
            --urgent-color: #ff4757;
            --overdue-color: #ff6b81;
            --border-color: #e0e6ed;
            --card-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
        }
        
        body {
            background-color: #f5f7fa;
            color: #2c3e50;
            line-height: 1.6;
        }
        
        .wrapper {
            display: flex;
            min-height: 100vh;
        }
        
        /* Main Content Styles */
        .main-content {
            flex: 1;
            padding: 20px;
            transition: margin-left 0.3s;
            background-color: #f5f7fa;
        }
        
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px 25px;
            background-color: white;
            box-shadow: var(--card-shadow);
            margin-bottom: 25px;
            border-radius: 10px;
        }
        
        .header h2 {
            color: var(--dark-color);
            font-weight: 700;
            font-size: 1.5rem;
        }
        
        .user-info {
            display: flex;
            align-items: center;
        }
        
        .user-info img {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            margin-right: 12px;
            object-fit: cover;
            border: 2px solid var(--border-color);
        }
        
        .user-info span {
            font-weight: 500;
            color: var(--dark-color);
        }
        
        .logout-btn {
            background-color: var(--danger-color);
            color: white;
            border: none;
            padding: 8px 16px;
            border-radius: 6px;
            cursor: pointer;
            margin-left: 15px;
            transition: all 0.3s;
            font-weight: 500;
            display: flex;
            align-items: center;
        }
        
        .logout-btn i {
            margin-right: 6px;
        }
        
        .logout-btn:hover {
            background-color: #ff3f4f;
            transform: translateY(-1px);
        }
        
        /* Dashboard Cards */
        .dashboard-cards {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .card {
            background-color: white;
            border-radius: 12px;
            padding: 20px;
            box-shadow: var(--card-shadow);
            transition: all 0.3s ease;
            position: relative;
            border: 1px solid var(--border-color);
        }
        
        .card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.08);
        }
        
        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }
        
        .card-header h4 {
            font-size: 1rem;
            color: #5a6a85;
            font-weight: 500;
        }
        
        .card-icon {
            width: 50px;
            height: 50px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
        }
        
        .card-icon.pending {
            background-color: rgba(255, 165, 2, 0.1);
            color: var(--warning-color);
        }
        
        .card-icon.resolved {
            background-color: rgba(46, 213, 115, 0.1);
            color: var(--success-color);
        }
        
        .card-icon.assigned {
            background-color: rgba(30, 144, 255, 0.1);
            color: var(--info-color);
        }
        
        .card-icon.total {
            background-color: rgba(159, 90, 253, 0.1);
            color: #9f5afd;
        }
        
        .card-icon.urgent {
            background-color: rgba(255, 71, 87, 0.1);
            color: var(--urgent-color);
        }
        
        .card-icon.overdue {
            background-color: rgba(255, 107, 129, 0.1);
            color: var(--overdue-color);
        }
        
        .card-body h3 {
            font-size: 2rem;
            margin-bottom: 5px;
            color: var(--dark-color);
            font-weight: 700;
        }
        
        .card-body p {
            color: #7f8fa4;
            font-size: 0.9rem;
        }
        
        /* Alert badge for urgent/overdue */
        .alert-badge {
            position: absolute;
            top: -10px;
            right: -10px;
            background-color: var(--urgent-color);
            color: white;
            border-radius: 50%;
            width: 25px;
            height: 25px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.75rem;
            font-weight: 600;
            box-shadow: 0 2px 5px rgba(255, 71, 87, 0.3);
        }
        
        /* Ticket Tables */
        .ticket-section {
            background-color: white;
            border-radius: 12px;
            padding: 25px;
            box-shadow: var(--card-shadow);
            margin-bottom: 25px;
            border: 1px solid var(--border-color);
        }
        
        .ticket-section h3 {
            margin-bottom: 20px;
            color: var(--dark-color);
            display: flex;
            align-items: center;
            font-size: 1.25rem;
            font-weight: 600;
        }
        
        .ticket-section h3 i {
            margin-right: 12px;
            font-size: 1.1rem;
        }
        
        table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
        }
        
        th, td {
            padding: 14px 16px;
            text-align: left;
            border-bottom: 1px solid var(--border-color);
            font-size: 0.9rem;
        }
        
        th {
            background-color: #f8fafc;
            font-weight: 600;
            color: #4a5568;
            text-transform: uppercase;
            font-size: 0.8rem;
            letter-spacing: 0.5px;
        }
        
        tr:hover {
            background-color: #f8fafc;
        }
        
        .status-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            display: inline-block;
            min-width: 90px;
            text-align: center;
        }
        
        .status-pending {
            background-color: rgba(255, 165, 2, 0.1);
            color: var(--warning-color);
        }
        
        .status-in-progress {
            background-color: rgba(30, 144, 255, 0.1);
            color: var(--info-color);
        }
        
        .status-resolved {
            background-color: rgba(46, 213, 115, 0.1);
            color: var(--success-color);
        }
        
        .priority-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            display: inline-block;
            min-width: 70px;
            text-align: center;
        }
        
        .priority-urgent {
            background-color: rgba(255, 71, 87, 0.1);
            color: var(--urgent-color);
        }
        
        .priority-high {
            background-color: rgba(255, 165, 2, 0.1);
            color: var(--warning-color);
        }
        
        .priority-normal {
            background-color: rgba(46, 213, 115, 0.1);
            color: var(--success-color);
        }
        
        .view-btn {
            background-color: var(--primary-color);
            color: white;
            border: none;
            padding: 6px 12px;
            border-radius: 6px;
            cursor: pointer;
            transition: all 0.3s;
            font-size: 0.8rem;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
        }
        
        .view-btn i {
            margin-right: 5px;
            font-size: 0.8rem;
        }
        
        .view-btn:hover {
            background-color: var(--secondary-color);
            transform: translateY(-1px);
        }
        
        /* Submitter cards */
        .submitter-card {
            display: flex;
            align-items: center;
            padding: 15px;
            background-color: white;
            border-radius: 10px;
            box-shadow: var(--card-shadow);
            margin-bottom: 15px;
            transition: all 0.3s;
            border: 1px solid var(--border-color);
        }
        
        .submitter-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
        }
        
        .submitter-avatar {
            width: 48px;
            height: 48px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            margin-right: 15px;
            flex-shrink: 0;
            font-size: 1rem;
        }
        
        .submitter-info {
            flex: 1;
        }
        
        .submitter-name {
            font-weight: 600;
            margin-bottom: 3px;
            color: var(--dark-color);
        }
        
        .submitter-department {
            font-size: 0.8rem;
            color: #7f8fa4;
            margin-bottom: 5px;
        }
        
        .submitter-tickets {
            font-size: 0.85rem;
            color: var(--dark-color);
        }
        
        .submitter-tickets span {
            font-weight: 600;
            color: var(--primary-color);
        }
        
        /* Two-column layout for urgent/overdue sections */
        .two-column {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 25px;
        }
        
        /* Empty state styles */
        .empty-state {
            text-align: center;
            padding: 30px 0;
            color: #7f8fa4;
        }
        
        .empty-state i {
            font-size: 2rem;
            margin-bottom: 15px;
            color: #cbd5e0;
        }
        
        /* Animation for overdue tickets */
        @keyframes pulse {
            0% { box-shadow: 0 0 0 0 rgba(255, 107, 129, 0.2); }
            70% { box-shadow: 0 0 0 8px rgba(255, 107, 129, 0); }
            100% { box-shadow: 0 0 0 0 rgba(255, 107, 129, 0); }
        }
        
        .overdue-row {
            position: relative;
            background-color: rgba(255, 107, 129, 0.03);
        }
        
        .overdue-row::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            height: 100%;
            width: 4px;
            background-color: var(--overdue-color);
            border-radius: 4px 0 0 4px;
        }
        
        .urgent-row {
            background-color: rgba(255, 71, 87, 0.03);
        }
        
        .urgent-row::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            height: 100%;
            width: 4px;
            background-color: var(--urgent-color);
            border-radius: 4px 0 0 4px;
        }
        
        /* Responsive styles */
        @media (max-width: 1200px) {
            .two-column {
                grid-template-columns: 1fr;
            }
        }
        
        @media (max-width: 992px) {
            .dashboard-cards {
                grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
            }
        }
        
        @media (max-width: 768px) {
            .main-content {
                padding: 15px;
            }
            
            .header {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .user-info {
                margin-top: 15px;
                width: 100%;
                justify-content: space-between;
            }
        }
        
        @media (max-width: 576px) {
            .dashboard-cards {
                grid-template-columns: 1fr;
            }
            
            .header h2 {
                font-size: 1.3rem;
            }
            
            .ticket-section {
                padding: 20px 15px;
            }
            
            th, td {
                padding: 12px 10px;
            }
        }
    </style>
</head>
<body>
    <div class="wrapper">
        <?php include 'tech_support_sidebar.php'; ?>
        
        <!-- Main Content -->
        <main class="main-content">
            <div class="header">
                <h2>Tech Support Dashboard</h2>
                <div class="user-info">
                    <img src="https://ui-avatars.com/api/?name=<?php echo urlencode($username); ?>&background=4a6bff&color=fff" alt="User Avatar">
                    <span><?php echo htmlspecialchars($username); ?></span>
                    <form action="logout.php" method="post" style="display: inline;">
                        <button type="submit" class="logout-btn">
                            <i class="fas fa-sign-out-alt"></i> Logout
                        </button>
                    </form>
                </div>
            </div>
            
            <!-- Dashboard Cards -->
            <div class="dashboard-cards">
                <div class="card">
                    <div class="card-header">
                        <h4>Pending Tickets</h4>
                        <div class="card-icon pending">
                            <i class="fas fa-clock"></i>
                        </div>
                    </div>
                    <div class="card-body">
                        <h3><?php echo $counts['pending_tickets']; ?></h3>
                        <p>Waiting for your response</p>
                    </div>
                </div>
                
                <div class="card">
                    <div class="card-header">
                        <h4>Assigned to You</h4>
                        <div class="card-icon assigned">
                            <i class="fas fa-user-check"></i>
                        </div>
                    </div>
                    <div class="card-body">
                        <h3><?php echo $counts['assigned_tickets']; ?></h3>
                        <p>Currently working on</p>
                    </div>
                </div>
                
                <div class="card">
                    <div class="card-header">
                        <h4>Resolved Today</h4>
                        <div class="card-icon resolved">
                            <i class="fas fa-check-circle"></i>
                        </div>
                    </div>
                    <div class="card-body">
                        <h3><?php echo $counts['resolved_today']; ?></h3>
                        <p>Completed tickets</p>
                    </div>
                </div>
                
                <div class="card">
                    <div class="card-header">
                        <h4>Total Tickets</h4>
                        <div class="card-icon total">
                            <i class="fas fa-ticket-alt"></i>
                        </div>
                    </div>
                    <div class="card-body">
                        <h3><?php echo $counts['total_tickets']; ?></h3>
                        <p>All time tickets</p>
                    </div>
                </div>
                
                <div class="card">
                    <?php if ($counts['urgent_tickets'] > 0): ?>
                        <div class="alert-badge"><?php echo $counts['urgent_tickets']; ?></div>
                    <?php endif; ?>
                    <div class="card-header">
                        <h4>Urgent Tickets</h4>
                        <div class="card-icon urgent">
                            <i class="fas fa-exclamation-triangle"></i>
                        </div>
                    </div>
                    <div class="card-body">
                        <h3><?php echo $counts['urgent_tickets']; ?></h3>
                        <p>Require immediate attention</p>
                    </div>
                </div>
                
                <div class="card">
                    <?php if ($counts['overdue_tickets'] > 0): ?>
                        <div class="alert-badge"><?php echo $counts['overdue_tickets']; ?></div>
                    <?php endif; ?>
                    <div class="card-header">
                        <h4>Overdue Tickets</h4>
                        <div class="card-icon overdue">
                            <i class="fas fa-exclamation-circle"></i>
                        </div>
                    </div>
                    <div class="card-body">
                        <h3><?php echo $counts['overdue_tickets']; ?></h3>
                        <p>Past their deadline</p>
                    </div>
                </div>
            </div>
            
            <!-- Urgent and Overdue Tickets -->
            <div class="two-column">
                <!-- Urgent Tickets Section -->
                <div class="ticket-section">
                    <h3><i class="fas fa-exclamation-triangle" style="color: var(--urgent-color);"></i> Urgent Tickets</h3>
                    <?php if ($urgentTickets->num_rows > 0): ?>
                        <table>
                            <thead>
                                <tr>
                                    <th>Ticket ID</th>
                                    <th>Subject</th>
                                    <th>Client</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($ticket = $urgentTickets->fetch_assoc()): ?>
                                    <tr class="urgent-row">
                                        <td>#<?php echo $ticket['id']; ?></td>
                                        <td><?php echo htmlspecialchars($ticket['subject']); ?></td>
                                        <td><?php echo htmlspecialchars($ticket['first_name'] . ' ' . $ticket['last_name']); ?></td>
                                        <td>
                                            <span class="status-badge <?php 
                                                echo $ticket['status'] == 'pending' ? 'status-pending' : 
                                                     ($ticket['status'] == 'in_progress' ? 'status-in-progress' : 'status-resolved');
                                            ?>">
                                                <?php echo ucfirst(str_replace('_', ' ', $ticket['status'])); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <a href="tech_support_tickets.php?ticket_id=<?php echo $ticket['id']; ?>" class="view-btn">
                                                <i class="fas fa-eye"></i> View
                                            </a>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="fas fa-check-circle"></i>
                            <p>No urgent tickets assigned to you</p>
                        </div>
                    <?php endif; ?>
                </div>
                
                <!-- Overdue Tickets Section -->
                <div class="ticket-section">
                    <h3><i class="fas fa-exclamation-circle" style="color: var(--overdue-color);"></i> Overdue Tickets</h3>
                    <?php if ($overdueTickets->num_rows > 0): ?>
                        <table>
                            <thead>
                                <tr>
                                    <th>Ticket ID</th>
                                    <th>Subject</th>
                                    <th>Client</th>
                                    <th>Deadline</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($ticket = $overdueTickets->fetch_assoc()): ?>
                                    <tr class="overdue-row">
                                        <td>#<?php echo $ticket['id']; ?></td>
                                        <td><?php echo htmlspecialchars($ticket['subject']); ?></td>
                                        <td><?php echo htmlspecialchars($ticket['first_name'] . ' ' . $ticket['last_name']); ?></td>
                                        <td>
                                            <?php echo date('M j, Y', strtotime($ticket['deadline'])); ?>
                                            <br>
                                            <small style="color: var(--overdue-color); font-size: 0.8rem;">
                                                <?php echo round((time() - strtotime($ticket['deadline'])) / (60 * 60 * 24)); ?> days overdue
                                            </small>
                                        </td>
                                        <td>
                                            <a href="tech_support_tickets.php?ticket_id=<?php echo $ticket['id']; ?>" class="view-btn">
                                                <i class="fas fa-eye"></i> View
                                            </a>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="fas fa-check-circle"></i>
                            <p>No overdue tickets assigned to you</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Recent Tickets and Top Submitters -->
            <div class="two-column">
                <!-- Recent Tickets Section -->
                <div class="ticket-section">
                    <h3><i class="fas fa-history"></i> Recently Assigned Tickets</h3>
                    <?php if ($recentTickets->num_rows > 0): ?>
                        <table>
                            <thead>
                                <tr>
                                    <th>Ticket ID</th>
                                    <th>Subject</th>
                                    <th>Client</th>
                                    <th>Priority</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($ticket = $recentTickets->fetch_assoc()): ?>
                                    <tr>
                                        <td>#<?php echo $ticket['id']; ?></td>
                                        <td><?php echo htmlspecialchars($ticket['subject']); ?></td>
                                        <td><?php echo htmlspecialchars($ticket['first_name'] . ' ' . $ticket['last_name']); ?></td>
                                        <td>
                                            <span class="priority-badge <?php 
                                                echo $ticket['priority'] == 'Urgent' ? 'priority-urgent' : 
                                                     ($ticket['priority'] == 'High' ? 'priority-high' : 'priority-normal');
                                            ?>">
                                                <?php echo $ticket['priority']; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <a href="tech_support_tickets.php?ticket_id=<?php echo $ticket['id']; ?>" class="view-btn">
                                                <i class="fas fa-eye"></i> View
                                            </a>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="fas fa-ticket-alt"></i>
                            <p>No recently assigned tickets</p>
                        </div>
                    <?php endif; ?>
                </div>
                
                <!-- Top Submitters Section -->
                <div class="ticket-section">
                    <h3><i class="fas fa-users"></i>Ticket Submitters</h3>
                    <?php if ($topSubmitters->num_rows > 0): ?>
                        <div class="submitters-list">
                            <?php while ($submitter = $topSubmitters->fetch_assoc()): ?>
                                <div class="submitter-card">
                                    <div class="submitter-avatar">
                                        <?php echo strtoupper(substr($submitter['first_name'], 0, 1)) . strtoupper(substr($submitter['last_name'], 0, 1)); ?>
                                    </div>
                                    <div class="submitter-info">
                                        <div class="submitter-name">
                                            <?php echo htmlspecialchars($submitter['first_name'] . ' ' . $submitter['last_name']); ?>
                                        </div>
                                        <div class="submitter-department">
                                            <?php echo htmlspecialchars($submitter['department']); ?> Department
                                        </div>
                                        <div class="submitter-tickets">
                                            Submitted <span><?php echo $submitter['ticket_count']; ?></span> tickets
                                        </div>
                                    </div>
                                </div>
                            <?php endwhile; ?>
                        </div>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="fas fa-user-friends"></i>
                            <p>No ticket submitters data available</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>
</body>
</html>