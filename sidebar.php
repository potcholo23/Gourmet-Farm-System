<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sidebar</title>

    <!-- Include Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="css/sidebar.css" rel="stylesheet">
    <style>
         .new-ticket-badge {
            margin-left: auto;
            background-color:rgb(250, 12, 36);
            color: white;
            border-radius: 10px;
            padding: 2px 8px;
            font-size: 0.7rem;
            font-weight: bold;
        }

        @media (max-width: 992px) {
            .sidebar {
                left: -250px;
            }
            
            .toggle-btn {
                display: block;
            }
            
            .content {
                margin-left: 0;
            }
        }

        .content {
            margin-left: 250px;
            transition: all 0.3s;
            padding: 20px;
        }
        .notification-badge {
            margin-left: auto;
            color: white;
            border-radius: 10px;
            padding: 2px 8px;
            font-size: 0.7rem;
            font-weight: bold;
        }

        .ticket-badge {
            background-color: #dc3545; /* Red for tickets */
        }

        .message-badge {
            background-color:rgb(247, 0, 0); /* Teal for messages */
        }

        @media (max-width: 992px) {
            .sidebar {
                left: -250px;
            }
            
            .toggle-btn {
                display: block;
            }
            
            .content {
                margin-left: 0;
            }
        }

        .content {
            margin-left: 250px;
            transition: all 0.3s;
            padding: 20px;
        }
    </style>
</head>
<body>

<!-- Sidebar -->
<button class="toggle-btn" onclick="toggleSidebar()">☰</button>
<div class="sidebar" id="sidebar">
    <!-- Logo & Title -->
    <div class="logo-container">
        <img src="images.png" alt="Company Logo"> <!-- Replace with your logo -->
        <h2>Smart Support System</h2>
    </div>

    <!-- Navigation Links -->
    <ul class="nav flex-column">
        <li class="nav-item">
            <a href="dashboard.php" class="nav-link">Dashboard</a>
        </li>
        <li class="nav-item">
            <a href="viewtickets.php" class="nav-link">
                View Ticket
                <span id="newTicketsBadge" class="notification-badge ticket-badge" style="display: none;">0</span>
            </a>
        </li>
        <li class="nav-item">
            <a href="resolved.php" class="nav-link">Resolved Tickets</a>
        </li>
        <li class="nav-item">
            <a href="create_solution.php" class="nav-link">Create Solution</a>
        </li>
        <li class="nav-item">
            <a href="admin_inbox.php" class="nav-link">
                Inbox
                <span id="unreadMessagesBadge" class="notification-badge message-badge" style="display: none;">0</span>
            </a>
        </li>
        <li class="nav-item">
            <a href="archive.php" class="nav-link">Archive</a>
        </li>
        <li class="nav-item">
            <a href="manage_users.php" class="nav-link"> Accounts</a>
        </li>
        <li class="nav-item">
            <a href="Department.php" class="nav-link">Departments</a>
        </li>
        <li class="nav-item">
            <a href="settings.php" class="nav-link">Settings</a>
        </li>
        <li class="nav-item">
            <a href="logout.php" class="nav-link">Logout</a>
        </li>
    </ul>

    <!-- Footer -->
    <div class="sidebar-footer">
        &copy; 2025 Gourmet Farm Inc.<br>
        All rights reserved.
    </div>
</div>

<!-- Include Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>

<script>
    // Function to toggle sidebar visibility on mobile
    function toggleSidebar() {
        document.getElementById("sidebar").classList.toggle("show");
    }

    // JavaScript to keep sidebar link active after reload
    document.addEventListener("DOMContentLoaded", function () {
        let sidebarLinks = document.querySelectorAll('.nav-link');

        // Get current URL path
        let currentPath = window.location.pathname.split("/").pop();

        // Loop through links to add 'active' class
        sidebarLinks.forEach(link => {
            if (link.getAttribute("href") === currentPath) {
                link.classList.add("active");
            }
        });

        // Fetch counts when page loads
        fetchNewTicketCount();
        fetchUnreadMessageCount();
        
        // Set up periodic refresh (every 60 seconds)
        setInterval(fetchNewTicketCount, 60000);
        setInterval(fetchUnreadMessageCount, 60000);
    });

    // Function to fetch new ticket count
    function fetchNewTicketCount() {
        fetch('get_new_tickets_count.php')
            .then(response => response.json())
            .then(data => {
                const badge = document.getElementById('newTicketsBadge');
                if (data.count > 0) {
                    badge.style.display = 'inline-block';
                    badge.textContent = data.count;
                    
                    // Add animation for new tickets
                    if (data.count > parseInt(badge.textContent || 0)) {
                        badge.classList.add('pulse-animation');
                        setTimeout(() => {
                            badge.classList.remove('pulse-animation');
                        }, 2000);
                    }
                } else {
                    badge.style.display = 'none';
                }
            })
            .catch(error => {
                console.error('Error fetching new ticket count:', error);
            });
    }

    // Function to fetch unread message count
    function fetchUnreadMessageCount() {
        fetch('get_unread_messages_count.php')
            .then(response => response.json())
            .then(data => {
                const badge = document.getElementById('unreadMessagesBadge');
                if (data.count > 0) {
                    badge.style.display = 'inline-block';
                    badge.textContent = data.count;
                    
                    // Add animation for new messages
                    if (data.count > parseInt(badge.textContent || 0)) {
                        badge.classList.add('pulse-animation');
                        setTimeout(() => {
                            badge.classList.remove('pulse-animation');
                        }, 2000);
                    }
                } else {
                    badge.style.display = 'none';
                }
            })
            .catch(error => {
                console.error('Error fetching unread message count:', error);
            });
    }
</script>

<style>
    /* Animation for notification badges */
    .pulse-animation {
        animation: pulse 0.5s 3;
    }
    
    @keyframes pulse {
        0% { transform: scale(1); }
        50% { transform: scale(1.2); }
        100% { transform: scale(1); }
    }
</style>

</body>
</html>