<?php
// Start session
session_start();

// Check if user is logged in
if (!isset($_SESSION['UserLogin'])) {
    header("Location: login.php");
    exit();
}

// Database connection
require_once 'connections.php';
$conn = connection();

// Get current user's department
$user_department = 'General'; // Default value
if (isset($_SESSION['UserLogin'])) {
    $username = $_SESSION['UserLogin'];
    $query = "SELECT department FROM users WHERE username = ? LIMIT 1";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $user = $result->fetch_assoc();
        $user_department = $user['department'];
    }
}

// Get search and filter parameters
$search = isset($_GET['search']) ? $_GET['search'] : '';
$dept_filter = isset($_GET['department']) ? $_GET['department'] : '';

// Build query for knowledge base articles
$query = "SELECT * FROM knowledge_base 
          WHERE (department = ? OR department = 'General')";
$params = [$user_department];
$types = "s";

// Add search filter if provided
if (!empty($search)) {
    $query .= " AND (title LIKE ? OR description LIKE ?)";
    $search_term = "%$search%";
    $params[] = $search_term;
    $params[] = $search_term;
    $types .= "ss";
}

// Add department filter if provided (for admins)
if (!empty($dept_filter) && ($_SESSION['Role'] === 'admin')) {
    $query .= " AND department = ?";
    $params[] = $dept_filter;
    $types .= "s";
}

$query .= " ORDER BY title ASC";

// Prepare and execute query
$stmt = $conn->prepare($query);

if ($types) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();
$articles = $result->fetch_all(MYSQLI_ASSOC);

// Get departments for filter dropdown
$departments = ['General', 'IT', 'HR', 'Finance', 'Operations', 'Sales'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Knowledge Base</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        body {
            background-color: #f8f9fa;
        }
        .kb-card {
            transition: all 0.3s ease;
            margin-bottom: 20px;
            border-left: 4px solid #4e73df;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }
        .kb-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 20px rgba(0,0,0,0.1);
        }
        .kb-media {
            max-width: 100%;
            max-height: 200px;
            margin-bottom: 15px;
            border-radius: 8px;
        }
        .solution-content {
            display: none;
            padding: 15px;
            background-color: #f1f3f5;
            border-radius: 0 0 8px 8px;
        }
        .department-badge {
            font-size: 0.8rem;
        }
        .search-box {
            max-width: 500px;
        }
        .content-container {
            margin-left: 230px; /* Adjust this based on sidebar width */
            padding: 20px;
        }
        .kb-title {
            font-size: 1.5rem;
            color: #333;
        }
    </style>
</head>
<body>
    <?php include 'employeesidebar.php'; ?>
    
    <div class="content-container">
        <div class="container py-4">
            <div class="row mb-4">
                <div class="col-md-8">
                    <h2 class="kb-title"><i class="bi bi-lightbulb"></i> Gourmet solutions</h2>
                    <p class="text-muted">Find solutions to common problems</p>
                </div>
                <?php if ($_SESSION['Role'] === 'admin'): ?>
                <div class="col-md-4 text-end">
                    <a href="create_solution.php" class="btn btn-primary">
                        <i class="bi bi-plus-circle"></i> Add New Solution
                    </a>
                </div>
                <?php endif; ?>
            </div>
            
            <!-- Search and Filter Section -->
            <div class="row mb-4">
                <div class="col-md-8">
                    <form method="GET" class="d-flex">
                        <div class="input-group">
                            <input type="text" class="form-control" name="search" placeholder="Search solutions..." 
                                   value="<?php echo htmlspecialchars($search); ?>">
                            <button class="btn btn-outline-secondary" type="submit">
                                <i class="bi bi-search"></i>
                            </button>
                        </div>
                    </form>
                </div>
                <?php if ($_SESSION['Role'] === 'admin'): ?>
                <div class="col-md-4">
                    <form method="GET" class="d-flex">
                        <select class="form-select" name="department" onchange="this.form.submit()">
                            <option value="">All Departments</option>
                            <?php foreach ($departments as $dept): ?>
                                <option value="<?php echo $dept; ?>" <?php echo ($dept_filter === $dept) ? 'selected' : ''; ?>>
                                    <?php echo $dept; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (!empty($search)): ?>
                            <input type="hidden" name="search" value="<?php echo htmlspecialchars($search); ?>">
                        <?php endif; ?>
                    </form>
                </div>
                <?php endif; ?>
            </div>
            
            <!-- Knowledge Base Content -->
            <?php if (!empty($articles)): ?>
                <div class="row">
                    <?php foreach ($articles as $article): ?>
                        <div class="col-md-6">
                            <div class="card kb-card">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between">
                                        <h5 class="card-title"><?php echo htmlspecialchars($article['title']); ?></h5>
                                        <span class="department-badge badge bg-secondary">
                                            <?php echo htmlspecialchars($article['department']); ?>
                                        </span>
                                    </div>
                                    <p class="card-text text-muted">
                                        <?php echo htmlspecialchars($article['description']); ?>
                                    </p>
                                    
                                    <?php if (!empty($article['file_path'])): ?>
                                        <?php if (strpos($article['file_path'], '.mp4') !== false || strpos($article['file_path'], '.webm') !== false): ?>
                                            <video class="kb-media" controls>
                                                <source src="<?php echo htmlspecialchars($article['file_path']); ?>" type="video/mp4">
                                            </video>
                                        <?php else: ?>
                                            <img src="<?php echo htmlspecialchars($article['file_path']); ?>" class="kb-media" alt="Solution image">
                                        <?php endif; ?>
                                    <?php endif; ?>
                                    
                                    <div id="sol-<?php echo $article['id']; ?>" class="solution-content mt-3">
                                        <?php echo $article['solution']; // Note: This is HTML from TinyMCE ?>
                                        
                                        <div class="mt-3">
                                            <small class="text-muted">
                                                Created by <?php echo htmlspecialchars($article['created_by']); ?> 
                                                on <?php echo date('M j, Y', strtotime($article['created_at'])); ?>
                                            </small>
                                            <?php if ($_SESSION['Role'] === 'admin'): ?>
                                                <div class="mt-2">
                                                    <a href="edit_solution.php?id=<?php echo $article['id']; ?>" class="btn btn-sm btn-outline-secondary">
                                                        <i class="bi bi-pencil"></i> Edit
                                                    </a>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="text-center py-5">
                    <i class="bi bi-lightbulb-off" style="font-size: 3rem; color: #6c757d;"></i>
                    <h4 class="mt-3">No solutions found</h4>
                    <p class="text-muted">Try adjusting your search or filters</p>
                    <?php if ($_SESSION['Role'] === 'admin'): ?>
                        <a href="create_solution.php" class="btn btn-primary mt-2">
                            <i class="bi bi-plus-circle"></i> Create First Solution
                        </a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Toggle solution visibility
        function toggleSolution(id, button) {
            const solution = document.getElementById(id);
            const isVisible = solution.style.display === 'block';
            
            solution.style.display = isVisible ? 'none' : 'block';
            
            // Change button icon and text
            const icon = button.querySelector('i');
            if (isVisible) {
                icon.classList.remove('bi-chevron-up');
                icon.classList.add('bi-chevron-down');
                button.innerHTML = button.innerHTML.replace('Hide', 'View');
            } else {
                icon.classList.remove('bi-chevron-down');
                icon.classList.add('bi-chevron-up');
                button.innerHTML = button.innerHTML.replace('View', 'Hide');
            }
        }
        
        // Open solution if URL has #sol-{id}
        window.addEventListener('DOMContentLoaded', function() {
            if (window.location.hash && window.location.hash.startsWith('#sol-')) {
                const id = window.location.hash.substring(1);
                const solution = document.getElementById(id);
                const button = document.querySelector(`button[onclick*="${id}"]`);
                
                if (solution && button) {
                    solution.style.display = 'block';
                    const icon = button.querySelector('i');
                    icon.classList.remove('bi-chevron-down');
                    icon.classList.add('bi-chevron-up');
                    button.innerHTML = button.innerHTML.replace('View', 'Hide');
                    
                    // Scroll to the solution
                    solution.scrollIntoView({ behavior: 'smooth' });
                }
            }
        });
    </script>
</body>
</html>
