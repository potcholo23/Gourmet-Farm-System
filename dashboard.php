<?php
session_start();

// Check admin authentication
if (!isset($_SESSION['UserLogin']) || $_SESSION['Role'] !== "admin") {
    header("Location: login.php");
    exit();
}

require_once 'connections.php';

$conn = connection();
$userLogin = $_SESSION['UserLogin'];

// Dashboard data queries
$queries = [
    "total_tickets" => "SELECT COUNT(*) AS count FROM tickets",
    "pending_tickets" => "SELECT COUNT(*) AS count FROM tickets WHERE status = 'pending'",
    "resolved_tickets" => "SELECT COUNT(*) AS count FROM tickets WHERE status = 'resolved'",
    "overdue_tickets" => "SELECT COUNT(*) AS count FROM tickets WHERE deadline < NOW() AND status <> 'resolved'",
    "priority_distribution" => "SELECT priority, COUNT(*) AS count FROM tickets GROUP BY priority",
    "monthly_issues" => "SELECT issue_type, COUNT(*) AS count FROM tickets WHERE MONTH(created_at) = MONTH(CURRENT_DATE()) GROUP BY issue_type ORDER BY count DESC LIMIT 3",
    "recent_tickets" => "SELECT * FROM tickets ORDER BY created_at DESC LIMIT 5",
    "weekly_trend" => "SELECT DAYNAME(created_at) AS day, COUNT(*) AS count FROM tickets WHERE WEEK(created_at) = WEEK(CURRENT_DATE()) GROUP BY day ORDER BY FIELD(day, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday')"
];

// Execute queries and store results
$dashboard_data = [];
foreach ($queries as $key => $query) {
    $result = $conn->query($query);
    if ($result) {
        if (in_array($key, ['priority_distribution', 'monthly_issues', 'recent_tickets', 'weekly_trend'])) {
            $dashboard_data[$key] = $result->fetch_all(MYSQLI_ASSOC);
        } else {
            $dashboard_data[$key] = $result->fetch_assoc()['count'] ?? 0;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | Ticket System</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        /* Global Styles */
        :root {
            --primary-color: #4361ee;
            --secondary-color: #3f37c9;
            --success-color: #4cc9f0;
            --warning-color: #f8961e;
            --danger-color: #f72585;
            --light-bg: #f8f9fa;
            --card-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.05);
        }

        body {
            background-color: var(--light-bg);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .dashboard-container {
            margin-left: 250px;
            padding: 2rem;
            transition: all 0.3s;
        }

        .stat-card {
            border: none;
            border-radius: 10px;
            box-shadow: var(--card-shadow);
            transition: transform 0.3s, box-shadow 0.3s;
            height: 100%;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 0.5rem 1.5rem rgba(0, 0, 0, 0.1);
        }

        .stat-icon {
            font-size: 2.5rem;
            opacity: 0.8;
        }

        .card-primary { border-left: 4px solid var(--primary-color); }
        .card-warning { border-left: 4px solid var(--warning-color); }
        .card-success { border-left: 4px solid var(--success-color); }
        .card-danger { border-left: 4px solid var(--danger-color); }

        .chart-container {
            background: white;
            border-radius: 10px;
            box-shadow: var(--card-shadow);
            padding: 1.5rem;
            margin-bottom: 1.5rem;
        }

        .recent-issues {
            background: white;
            border-radius: 10px;
            box-shadow: var(--card-shadow);
            padding: 1.5rem;
        }

        .issue-badge {
            padding: 0.35rem 0.65rem;
            border-radius: 50px;
            font-size: 0.75rem;
            font-weight: 600;
        }

        .badge-low { background-color: #d0f4de; color: #1b4332; }
        .badge-medium { background-color: #bde0fe; color: #1d3557; }
        .badge-high { background-color: #ffcdb2; color: #6d6875; }
        .badge-critical { background-color: #ffb3c1; color: #590d22; }
        
        /* Media Queries */
        @media (max-width: 992px) {
            .dashboard-container {
                margin-left: 0;
                padding: 1rem;
            }
            .fw-bold {
                font-weight: bold;
                padding-left: 60px;
                font-size: 20px; 
            }
        }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    
    <div class="dashboard-container">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2 class="fw-bold">Dashboard Overview</h2>
            <div class="text-muted">Welcome back, <?php echo htmlspecialchars($userLogin); ?></div>
        </div>

        <!-- Stats Cards Row -->
        <div class="row g-4 mb-4">
            <div class="col-md-6 col-lg-3">
                <div class="stat-card card card-primary">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="text-muted mb-2">Total Tickets</h6>
                                <h3 class="mb-0"><?php echo $dashboard_data['total_tickets']; ?></h3>
                            </div>
                            <i class="bi bi-ticket-detailed stat-icon text-primary"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-6 col-lg-3">
                <div class="stat-card card card-warning">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="text-muted mb-2">Pending</h6>
                                <h3 class="mb-0"><?php echo $dashboard_data['pending_tickets']; ?></h3>
                            </div>
                            <i class="bi bi-hourglass-top stat-icon text-warning"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-6 col-lg-3">
                <div class="stat-card card card-success">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="text-muted mb-2">Resolved</h6>
                                <h3 class="mb-0"><?php echo $dashboard_data['resolved_tickets']; ?></h3>
                            </div>
                            <i class="bi bi-check-circle stat-icon text-success"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-6 col-lg-3">
                <div class="stat-card card card-danger">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="text-muted mb-2">Overdue Tickets</h6>
                                <h3 class="mb-0"><?php echo $dashboard_data['overdue_tickets']; ?></h3>
                            </div>
                            <i class="bi bi-clock history-icon text-danger"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Charts Row -->
        <div class="row g-4 mb-4">
            <div class="col-lg-6">
                <div class="chart-container">
                    <h5 class="fw-bold mb-3">Ticket Status Distribution</h5>
                    <canvas id="statusChart"></canvas>
                </div>
            </div>
            
            <div class="col-lg-6">
                <div class="chart-container">
                    <h5 class="fw-bold mb-3">Weekly Ticket Trend</h5>
                    <canvas id="trendChart"></canvas>
                </div>
            </div>
        </div>
        
        <!-- Recent Tickets -->
        <div class="row g-4">
            <div class="col-lg-6">
                <div class="chart-container">
                    <h5 class="fw-bold mb-3">Recent Tickets</h5>
                    <div class="list-group">
                        <?php if (!empty($dashboard_data['recent_tickets'])): ?>
                            <?php foreach ($dashboard_data['recent_tickets'] as $ticket): ?>
                                <div class="list-group-item py-3">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <span><?php echo htmlspecialchars($ticket['issue_type']); ?> (ID: <?php echo $ticket['id']; ?>)</span>
                                        <span class="badge bg-light text-dark"><?php echo date('Y-m-d', strtotime($ticket['created_at'])); ?></span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="alert alert-info">No recent tickets available.</div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <div class="col-lg-6">
                <div class="chart-container">
                    <h5 class="fw-bold mb-3">Priority Distribution</h5>
                    <canvas id="priorityChart"></canvas>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Status Distribution Chart
        const statusCtx = document.getElementById('statusChart').getContext('2d');
        new Chart(statusCtx, {
            type: 'doughnut',
            data: {
                labels: ['Resolved', 'Pending'],
                datasets: [{
                    data: [
                        <?php echo $dashboard_data['resolved_tickets']; ?>,
                        <?php echo $dashboard_data['pending_tickets']; ?>
                    ],
                    backgroundColor: [
                        '#4cc9f0',
                        '#f8961e'
                    ],
                    borderWidth: 0
                }]
            },
            options: {
                cutout: '70%',
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            padding: 20,
                            usePointStyle: true,
                            pointStyle: 'circle'
                        }
                    }
                }
            }
        });
        
        // Weekly Trend Chart
        const trendCtx = document.getElementById('trendChart').getContext('2d');
        
        // Prepare weekly data (fill missing days with 0)
        const daysOfWeek = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        const weeklyData = {};
        
        <?php foreach ($dashboard_data['weekly_trend'] as $day): ?>
            weeklyData["<?php echo $day['day']; ?>"] = <?php echo $day['count']; ?>;
        <?php endforeach; ?>
        
        const trendData = daysOfWeek.map(day => weeklyData[day] || 0);
        
        new Chart(trendCtx, {
            type: 'line',
            data: {
                labels: ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'],
                datasets: [{
                    label: 'Tickets',
                    data: trendData,
                    backgroundColor: 'rgba(67, 97, 238, 0.1)',
                    borderColor: '#4361ee',
                    borderWidth: 2,
                    tension: 0.3,
                    fill: true,
                    pointBackgroundColor: '#4361ee',
                    pointRadius: 4,
                    pointHoverRadius: 6
                }]
            },
            options: {
                scales: {
                    y: {
                        beginAtZero: true,
                        grid: {
                            drawBorder: false
                        }
                    },
                    x: {
                        grid: {
                            display: false
                        }
                    }
                },
                plugins: {
                    legend: {
                        display: false
                    }
                }
            }
        });
        
        // Priority Distribution Chart
        const priorityCtx = document.getElementById('priorityChart').getContext('2d');
        
        const priorityLabels = [];
        const priorityData = [];
        
        <?php foreach ($dashboard_data['priority_distribution'] as $priority): ?>
            priorityLabels.push("<?php echo $priority['priority']; ?>");
            priorityData.push(<?php echo $priority['count']; ?>);
        <?php endforeach; ?>
        
        new Chart(priorityCtx, {
            type: 'bar',
            data: {
                labels: priorityLabels,
                datasets: [{
                    label: 'Tickets by Priority',
                    data: priorityData,
                    backgroundColor: [
                        'rgba(67, 97, 238, 0.7)',
                        'rgba(248, 150, 30, 0.7)',
                        'rgba(247, 37, 133, 0.7)',
                        'rgba(76, 201, 240, 0.7)'
                    ],
                    borderColor: [
                        '#4361ee',
                        '#f8961e',
                        '#f72585',
                        '#4cc9f0'
                    ],
                    borderWidth: 1
                }]
            },
            options: {
                scales: {
                    y: {
                        beginAtZero: true,
                        grid: {
                            drawBorder: false
                        }
                    },
                    x: {
                        grid: {
                            display: false
                        }
                    }
                },
                plugins: {
                    legend: {
                        display: false
                    }
                }
            }
        });
    </script>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>