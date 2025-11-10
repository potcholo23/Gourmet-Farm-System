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
        .notification-badge {
            margin-left: auto;
            background-color: #dc3545;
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
        }
    </style>
</head>
<body>

<!-- Sidebar -->
<button class="toggle-btn" onclick="toggleSidebar()">☰</button>
<div class="sidebar" id="sidebar">
    <!-- Logo & Title -->
    <div class="logo-container">
        <img src="images.png" alt="Company Logo">
        <h2>Smart Support System</h2>
    </div>

    <!-- Navigation Links -->
    <ul class="nav flex-column">
        <li class="nav-item">
            <a href="emp_dashboard.php" class="nav-link">Dashboard</a>
        </li>
        <li class="nav-item">
            <a href="create_ticket.php" class="nav-link">Create Tickets</a>
        </li>
        <li class="nav-item">
            <a href="employeeinbox.php" class="nav-link">
                Inbox
                <span id="unreadMessagesBadge" class="notification-badge" style="display: none;"></span>
            </a>
        </li>
        <li class="nav-item">
            <a href="emp_settings.php" class="nav-link">Settings</a>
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

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>

<script>
    // Toggle sidebar
    function toggleSidebar() {
        document.getElementById("sidebar").classList.toggle("show");
    }

    // Set active link
    document.addEventListener("DOMContentLoaded", function() {
        const links = document.querySelectorAll('.nav-link');
        const currentPage = window.location.pathname.split('/').pop();
        
        links.forEach(link => {
            if (link.getAttribute('href') === currentPage) {
                link.classList.add('active');
            }
        });

        loadMessageCount();
        setInterval(loadMessageCount, 60000);
    });

    // Load message count
    function loadMessageCount() {
        fetch('get_unread_messages_employee.php')
            .then(response => {
                if (!response.ok) throw new Error('Network response was not ok');
                return response.json();
            })
            .then(data => {
                const badge = document.getElementById('unreadMessagesBadge');
                updateBadge(badge, data.count);
            })
            .catch(error => {
                console.error('Error fetching message count:', error);
            });
    }

    // Update badge display
    function updateBadge(badge, count) {
        if (!badge) return;
        
        if (count > 0) {
            badge.style.display = 'inline-block';
            badge.textContent = count;
            
            if (count > parseInt(badge.textContent || 0)) {
                badge.classList.add('pulse-animation');
                setTimeout(() => {
                    badge.classList.remove('pulse-animation');
                }, 2000);
            }
        } else {
            badge.style.display = 'none';
        }
    }
</script>

</body>
</html>