<?php
session_start();
require_once 'connections.php';

// Check employee access
if (!isset($_SESSION['UserLogin']) || $_SESSION['Role'] != 'tech_support') {
    header("Location: login.php");
    exit();
}

// Get company settings (read-only)
$conn = connection();
$company_query = "SELECT * FROM company_settings WHERE id = 1";
$company_result = $conn->query($company_query);
$company_settings = $company_result->fetch_assoc() ?? [
    'company_name' => '',
    'email' => '',
    'phone' => '',
    'address' => '',
    'map_location' => '',
    'working_hours' => '',
    'social_facebook' => '',
    'social_twitter' => '',
    'social_linkedin' => '',
    'social_instagram' => ''
];

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Company Information | Employee Portal</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #4361ee;
            --primary-light: #eef2ff;
            --secondary: #3f37c9;
            --dark: #1e293b;
            --light: #f8fafc;
            --gray: #94a3b8;
            --gray-light: #e2e8f0;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Inter', sans-serif;
            background-color: #f1f5f9;
            color: var(--dark);
            line-height: 1.6;
        }
        
        .dashboard-wrapper {
            display: flex;
            min-height: 100vh;
        }
        
        /* Sidebar styles would be in employeesidebar.php */
        
        .main-content {
            flex: 1;
            padding: 2rem;
            transition: margin-left 0.3s ease;
        }
        
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
        }
        
        .page-title {
            font-size: 1.75rem;
            font-weight: 600;
            color: var(--dark);
        }
        
        .card-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .card {
            background: white;
            border-radius: 0.75rem;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            overflow: hidden;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        
        .card:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
        }
        
        .card-header {
            padding: 1.25rem 1.5rem;
            border-bottom: 1px solid var(--gray-light);
        }
        
        .card-title {
            font-size: 1.25rem;
            font-weight: 600;
            color: var(--dark);
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }
        
        .card-title i {
            color: var(--primary);
        }
        
        .card-body {
            padding: 1.5rem;
        }
        
        .info-item {
            margin-bottom: 1.25rem;
        }
        
        .info-label {
            font-size: 0.875rem;
            font-weight: 500;
            color: var(--gray);
            margin-bottom: 0.25rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .info-value {
            font-size: 1rem;
            font-weight: 500;
            color: var(--dark);
            padding: 0.75rem;
            background-color: var(--primary-light);
            border-radius: 0.5rem;
            border-left: 3px solid var(--primary);
        }
        
        .info-value.address {
            white-space: pre-line;
        }
        
        .social-links {
            display: flex;
            gap: 1rem;
            margin-top: 1rem;
        }
        
        .social-link {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background-color: var(--primary-light);
            color: var(--primary);
            transition: all 0.2s ease;
        }
        
        .social-link:hover {
            background-color: var(--primary);
            color: white;
            transform: translateY(-2px);
        }
        
        .map-container {
            width: 100%;
            height: 300px;
            border-radius: 0.5rem;
            overflow: hidden;
            margin-top: 1rem;
        }
        
        .map-container iframe {
            width: 100%;
            height: 100%;
            border: none;
        }
        
        .contact-methods {
            display: flex;
            flex-wrap: wrap;
            gap: 1rem;
            margin-top: 1.5rem;
        }
        
        .contact-method {
            flex: 1;
            min-width: 200px;
            padding: 1rem;
            background-color: var(--primary-light);
            border-radius: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }
        
        .contact-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background-color: var(--primary);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        
        .contact-details {
            flex: 1;
        }
        
        .contact-type {
            font-size: 0.75rem;
            color: var(--gray);
            margin-bottom: 0.25rem;
        }
        
        .contact-info {
            font-weight: 500;
            color: var(--dark);
        }
        
        .working-hours {
            margin-top: 1rem;
        }
        
        .hours-list {
            list-style: none;
        }
        
        .hours-item {
            display: flex;
            justify-content: space-between;
            padding: 0.5rem 0;
            border-bottom: 1px dashed var(--gray-light);
        }
        
        .hours-day {
            font-weight: 500;
        }
        
        .hours-time {
            color: var(--primary);
        }
        
        @media (max-width: 768px) {
            .main-content {
                padding: 1rem;
            }
            
            .card-grid {
                grid-template-columns: 1fr;
            }
            
            .contact-method {
                min-width: 100%;
            }
        }
    </style>
</head>
<body>
    <div class="dashboard-wrapper">
        <?php include 'tech_support_sidebar.php'; ?>
        
        <main class="main-content">
            <div class="header">
                <h1 class="page-title">Company Information</h1>
            </div>
            
            <div class="card-grid">
                <!-- Company Overview Card -->
                <div class="card">
                    <div class="card-header">
                        <h2 class="card-title"><i class="fas fa-building"></i> Company Overview</h2>
                    </div>
                    <div class="card-body">
                        <div class="info-item">
                            <div class="info-label"><i class="fas fa-signature"></i> Company Name</div>
                            <div class="info-value"><?= htmlspecialchars($company_settings['company_name']) ?></div>
                        </div>
                        
                        <div class="info-item">
                            <div class="info-label"><i class="fas fa-map-marker-alt"></i> Address</div>
                            <div class="info-value address"><?= nl2br(htmlspecialchars($company_settings['address'])) ?></div>
                        </div>
                    </div>
                </div>
                
                <!-- Contact Information Card -->
                <div class="card">
                    <div class="card-header">
                        <h2 class="card-title"><i class="fas fa-address-book"></i> Contact Information</h2>
                    </div>
                    <div class="card-body">
                        <div class="contact-methods">
                            <div class="contact-method">
                                <div class="contact-icon">
                                    <i class="fas fa-envelope"></i>
                                </div>
                                <div class="contact-details">
                                    <div class="contact-type">Email</div>
                                    <div class="contact-info"><?= htmlspecialchars($company_settings['email']) ?></div>
                                </div>
                            </div>
                            
                            <div class="contact-method">
                                <div class="contact-icon">
                                    <i class="fas fa-phone"></i>
                                </div>
                                <div class="contact-details">
                                    <div class="contact-type">Phone</div>
                                    <div class="contact-info"><?= htmlspecialchars($company_settings['phone']) ?></div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="info-item">
                            <div class="info-label"><i class="fas fa-share-alt"></i> Social Media</div>
                            <div class="social-links">
                                <?php if ($company_settings['social_facebook']): ?>
                                <a href="<?= htmlspecialchars($company_settings['social_facebook']) ?>" class="social-link" target="_blank" rel="noopener noreferrer">
                                    <i class="fab fa-facebook-f"></i>
                                </a>
                                <?php endif; ?>
                                <?php if ($company_settings['social_twitter']): ?>
                                <a href="<?= htmlspecialchars($company_settings['social_twitter']) ?>" class="social-link" target="_blank" rel="noopener noreferrer">
                                    <i class="fab fa-twitter"></i>
                                </a>
                                <?php endif; ?>
                                <?php if ($company_settings['social_linkedin']): ?>
                                <a href="<?= htmlspecialchars($company_settings['social_linkedin']) ?>" class="social-link" target="_blank" rel="noopener noreferrer">
                                    <i class="fab fa-linkedin-in"></i>
                                </a>
                                <?php endif; ?>
                                <?php if ($company_settings['social_instagram']): ?>
                                <a href="<?= htmlspecialchars($company_settings['social_instagram']) ?>" class="social-link" target="_blank" rel="noopener noreferrer">
                                    <i class="fab fa-instagram"></i>
                                </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Working Hours Card -->
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title"><i class="fas fa-clock"></i> Working Hours</h2>
                </div>
                <div class="card-body">
                    <div class="working-hours">
                        <?php if ($company_settings['working_hours']): ?>
                            <?php 
                            $hours = explode("\n", $company_settings['working_hours']);
                            echo '<ul class="hours-list">';
                            foreach ($hours as $hour) {
                                if (trim($hour)) {
                                    $parts = explode(":", $hour, 2);
                                    echo '<li class="hours-item">';
                                    echo '<span class="hours-day">' . htmlspecialchars(trim($parts[0] ?? '')) . '</span>';
                                    echo '<span class="hours-time">' . htmlspecialchars(trim($parts[1] ?? '')) . '</span>';
                                    echo '</li>';
                                }
                            }
                            echo '</ul>';
                            ?>
                        <?php else: ?>
                            <div class="info-value">Working hours not specified</div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <!-- Map Location Card -->
            <?php if ($company_settings['map_location']): ?>
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title"><i class="fas fa-map-marked-alt"></i> Our Location</h2>
                </div>
                <div class="card-body">
                    <div class="map-container">
                        <?= htmlspecialchars_decode($company_settings['map_location']) ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </main>
    </div>
    
    <script>
        // Mobile Menu Toggle
        const mobileMenuBtn = document.querySelector('.mobile-menu-btn');
        const sidebar = document.querySelector('.sidebar');
        
        function checkScreenSize() {
            if (window.innerWidth <= 1024) {
                if (mobileMenuBtn) mobileMenuBtn.style.display = 'flex';
                if (sidebar) sidebar.classList.remove('active');
            } else {
                if (mobileMenuBtn) mobileMenuBtn.style.display = 'none';
                if (sidebar) sidebar.classList.add('active');
            }
        }
        
        if (mobileMenuBtn) {
            mobileMenuBtn.addEventListener('click', () => {
                if (sidebar) sidebar.classList.toggle('active');
            });
        }
        
        window.addEventListener('resize', checkScreenSize);
        checkScreenSize();
    </script>
</body>
</html>