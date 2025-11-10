<?php
// Start session and check if user is admin
session_start();
if (!isset($_SESSION['UserLogin'])) {
    header("Location: login.php");
    exit();
}

// Only allow admins to access this page
if ($_SESSION['Role'] !== 'admin') {
    header("Location: dashboard.php");
    exit();
}

// Database connection
require_once 'connections.php';
$conn = connection();

// Initialize message variable
$message = '';

// Handle form submission for adding new department
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_department'])) {
    $department_name = trim($_POST['department_name']);
    
    if (!empty($department_name)) {
        // Check if department already exists
        $check_stmt = $conn->prepare("SELECT id FROM departments WHERE name = ?");
        $check_stmt->bind_param("s", $department_name);
        $check_stmt->execute();
        $check_stmt->store_result();
        
        if ($check_stmt->num_rows > 0) {
            $message = '<div class="alert alert-warning">Department already exists!</div>';
        } else {
            // Insert new department
            $insert_stmt = $conn->prepare("INSERT INTO departments (name) VALUES (?)");
            $insert_stmt->bind_param("s", $department_name);
            
            if ($insert_stmt->execute()) {
                $message = '<div class="alert alert-success">Department added successfully!</div>';
            } else {
                $message = '<div class="alert alert-danger">Error adding department: ' . $conn->error . '</div>';
            }
        }
    } else {
        $message = '<div class="alert alert-danger">Department name cannot be empty!</div>';
    }
}

// Handle department deletion
if (isset($_GET['delete_id'])) {
    $delete_id = $_GET['delete_id'];
    
    // Check if department is in use
    $check_use_stmt = $conn->prepare("SELECT id FROM users WHERE department = (SELECT name FROM departments WHERE id = ?) LIMIT 1");
    $check_use_stmt->bind_param("i", $delete_id);
    $check_use_stmt->execute();
    $check_use_stmt->store_result();
    
    if ($check_use_stmt->num_rows > 0) {
        $message = '<div class="alert alert-danger">Cannot delete department - it is currently assigned to users!</div>';
    } else {
        $delete_stmt = $conn->prepare("DELETE FROM departments WHERE id = ?");
        $delete_stmt->bind_param("i", $delete_id);
        
        if ($delete_stmt->execute()) {
            $message = '<div class="alert alert-success">Department deleted successfully!</div>';
        } else {
            $message = '<div class="alert alert-danger">Error deleting department: ' . $conn->error . '</div>';
        }
    }
}

// Handle department edit
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_department'])) {
    $department_id = $_POST['department_id'];
    $new_name = trim($_POST['new_name']);
    
    if (!empty($new_name)) {
        // Check if new name already exists
        $check_stmt = $conn->prepare("SELECT id FROM departments WHERE name = ? AND id != ?");
        $check_stmt->bind_param("si", $new_name, $department_id);
        $check_stmt->execute();
        $check_stmt->store_result();
        
        if ($check_stmt->num_rows > 0) {
            $message = '<div class="alert alert-warning">Department name already exists!</div>';
        } else {
            // Update department name
            $update_stmt = $conn->prepare("UPDATE departments SET name = ? WHERE id = ?");
            $update_stmt->bind_param("si", $new_name, $department_id);
            
            if ($update_stmt->execute()) {
                // Update all users with this department
                $update_users_stmt = $conn->prepare("UPDATE users SET department = ? WHERE department = (SELECT name FROM departments WHERE id = ?)");
                $update_users_stmt->bind_param("si", $new_name, $department_id);
                $update_users_stmt->execute();
                
                $message = '<div class="alert alert-success">Department updated successfully!</div>';
            } else {
                $message = '<div class="alert alert-danger">Error updating department: ' . $conn->error . '</div>';
            }
        }
    } else {
        $message = '<div class="alert alert-danger">Department name cannot be empty!</div>';
    }
}

// Fetch all departments
$departments_result = $conn->query("SELECT * FROM departments ORDER BY name ASC");
?>

<head>
    <meta charset="UTF-8">
    <title>Departments</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body {
            background: #f8f9fa;
            font-family: 'Segoe UI', sans-serif;
        }

        .page-wrapper {
            padding: 40px 20px;
            margin-left: 250px;
        }

        .card-custom {
            background: #fff;
            border: none;
            border-radius: 16px;
            box-shadow: 0 0 10px rgba(0,0,0,0.05);
        }

        .card-header-custom {
            background-color: #0d6efd;
            color: white;
            border-radius: 16px 16px 0 0;
            padding: 20px;
        }

        .form-label {
            font-weight: 500;
        }

        .btn {
            border-radius: 8px;
        }

        .table th, .table td {
            vertical-align: middle;
        }

        .modal-content {
            border-radius: 14px;
        }

        .modal-header {
            background: #0d6efd;
            color: white;
        }

        @media (max-width: 768px) {
            .page-wrapper {
                margin-left: 0;
                padding: 20px 10px;
            }
        }
    </style>
</head>
<body>

<?php include 'sidebar.php'; ?>

<div class="page-wrapper">
    <div class="container-fluid">
        <h3 class="fw-bold mb-4">Department Control Panel</h3>

        <?php if (!empty($message)): ?>
            <div class="mb-3"><?php echo $message; ?></div>
        <?php endif; ?>

        <!-- Add Department Form -->
        <div class="card card-custom mb-4">
            <div class="card-header card-header-custom">
                <h5 class="mb-0"><i class="bi bi-plus-circle me-2"></i>Add New Department</h5>
            </div>
            <div class="card-body">
                <form method="POST">
                    <div class="mb-3">
                        <label for="department_name" class="form-label">Department Name</label>
                        <input type="text" name="department_name" id="department_name" class="form-control" required>
                    </div>
                    <button type="submit" name="add_department" class="btn btn-primary w-100">
                        <i class="bi bi-check2-circle me-1"></i> Add Department
                    </button>
                </form>
            </div>
        </div>

        <!-- Department Table -->
        <div class="card card-custom">
            <div class="card-header card-header-custom">
                <h5 class="mb-0"><i class="bi bi-list-columns-reverse me-2"></i>Existing Departments</h5>
            </div>
            <div class="card-body">
                <?php if ($departments_result->num_rows > 0): ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th>#</th>
                                    <th>Department Name</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $row_number = 1; ?>
                                <?php while ($department = $departments_result->fetch_assoc()): ?>
                                    <tr>
                                        <td><?php echo $row_number++; ?></td>
                                        <td><?php echo htmlspecialchars($department['name']); ?></td>
                                        <td class="text-end">
                                            <button class="btn btn-sm btn-outline-primary me-2"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#editModal"
                                                    data-id="<?php echo $department['id']; ?>"
                                                    data-name="<?php echo htmlspecialchars($department['name']); ?>">
                                                <i class="bi bi-pencil-square"></i>
                                            </button>
                                            <a href="department.php?delete_id=<?php echo $department['id']; ?>"
                                               class="btn btn-sm btn-outline-danger"
                                               onclick="return confirm('Delete this department?');">
                                                <i class="bi bi-trash3"></i>
                                            </a>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="text-muted">No departments found. Please add one above.</div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Edit Modal -->
<div class="modal fade" id="editModal" tabindex="-1" aria-labelledby="editModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <form method="POST" class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="editModalLabel">Edit Department</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="department_id" id="edit_department_id">
        <div class="mb-3">
          <label for="edit_department_name" class="form-label">New Name</label>
          <input type="text" class="form-control" id="edit_department_name" name="new_name" required>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" name="edit_department" class="btn btn-primary">Update</button>
      </div>
    </form>
  </div>
</div>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    const editModal = document.getElementById('editModal');
    editModal.addEventListener('show.bs.modal', function (event) {
        const button = event.relatedTarget;
        const id = button.getAttribute('data-id');
        const name = button.getAttribute('data-name');

        document.getElementById('edit_department_id').value = id;
        document.getElementById('edit_department_name').value = name;
        document.getElementById('editModalLabel').textContent = 'Edit Department: ' + name;
    });
</script>

</body>
