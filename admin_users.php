<?php
require_once 'includes/auth.php';

$pdo = getDB();

$role_filter = $_GET['role'] ?? '';
$search = $_GET['search'] ?? '';

$query = "SELECT * FROM users WHERE 1=1";
$params = [];

if ($role_filter) {
    $query .= " AND role = ?";
    $params[] = $role_filter;
}

if ($search) {
    $query .= " AND (username LIKE ? OR full_name LIKE ? OR email LIKE ?)";
    $search_term = "%$search%";
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
}

$query .= " ORDER BY created_at DESC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (isset($_POST['add_user'])) {
    $username = $_POST['username'];
    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
    $email = $_POST['email'];
    $phone = $_POST['phone'];
    $role = $_POST['role'];
    $full_name = $_POST['full_name'];

    $stmt = $pdo->prepare("INSERT INTO users (username, password, email, phone, role, full_name) VALUES (?, ?, ?, ?, ?, ?)");
    if ($stmt->execute([$username, $password, $email, $phone, $role, $full_name])) {
        $success = "User added successfully!";
        $pdo->prepare("INSERT INTO activities (description, activity_type) VALUES (?, 'user')")->execute(["New user created: $full_name"]);
    } else {
        $error = "Failed to add user!";
    }
}

if (isset($_GET['delete'])) {
    $user_id = $_GET['delete'];
    if ($user_id != 1) {
        $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
        if ($stmt->execute([$user_id])) {
            $success = "User deleted successfully!";
        }
    } else {
        $error = "Cannot delete main administrator!";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Management</title>
    <link rel="stylesheet" href="assets/css/admin_users.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <div class="dashboard-container">
        <div class="dashboard-content">
            <div class="dashboard-header">
                <div class="header-main">
                    <div class="header-icon">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="header-text">
                        <h1>User Management</h1>
                        <p>Manage system users and access permissions</p>
                    </div>
                </div>
                <button class="btn-primary-lg" onclick="openAddModal()">
                    <i class="fas fa-user-plus"></i>
                    <span>Add User</span>
                </button>
            </div>

            <?php if (isset($success)): ?>
                <div class="alert-success">
                    <i class="fas fa-check-circle"></i>
                    <div>
                        <strong>Success</strong>
                        <p><?php echo $success; ?></p>
                    </div>
                    <button class="alert-close">&times;</button>
                </div>
            <?php endif; ?>
            
            <?php if (isset($error)): ?>
                <div class="alert-error">
                    <i class="fas fa-exclamation-triangle"></i>
                    <div>
                        <strong>Error</strong>
                        <p><?php echo $error; ?></p>
                    </div>
                    <button class="alert-close">&times;</button>
                </div>
            <?php endif; ?>

            <div class="dashboard-grid">
                <div class="filter-section">
                    <div class="section-header">
                        <i class="fas fa-filter"></i>
                        <h3>Filter & Search</h3>
                    </div>
                    <form method="GET" class="filter-form">
                        <div class="form-row">
                            <div class="form-group">
                                <label>Role Filter</label>
                                <select name="role" class="form-select" onchange="this.form.submit()">
                                    <option value="">All Roles</option>
                                    <option value="admin" <?php echo $role_filter == 'admin' ? 'selected' : ''; ?>>Administrators</option>
                                    <option value="lecturer" <?php echo $role_filter == 'lecturer' ? 'selected' : ''; ?>>Lecturers</option>
                                    <option value="student" <?php echo $role_filter == 'student' ? 'selected' : ''; ?>>Students</option>
                                    <option value="parent" <?php echo $role_filter == 'parent' ? 'selected' : ''; ?>>Parents</option>
                                    <option value="bursar" <?php echo $role_filter == 'bursar' ? 'selected' : ''; ?>>Bursar</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Search Users</label>
                                <div class="search-input">
                                    <i class="fas fa-search"></i>
                                    <input type="text" name="search" placeholder="Search by name, username or email..." value="<?php echo htmlspecialchars($search); ?>">
                                </div>
                            </div>
                            <div class="form-actions">
                                <button type="submit" class="btn-primary">
                                    <i class="fas fa-search"></i>
                                    Search
                                </button>
                                <a href="admin_users.php" class="btn-secondary">
                                    <i class="fas fa-refresh"></i>
                                    Reset
                                </a>
                            </div>
                        </div>
                    </form>
                </div>

                <div class="stats-section">
                    <div class="stat-card">
                        <div class="stat-content">
                            <h3><?php echo count($users); ?></h3>
                            <p>Total Users</p>
                            <span class="stat-trend">
                                <i class="fas fa-users"></i>
                                Active accounts
                            </span>
                        </div>
                        <div class="stat-icon">
                            <i class="fas fa-user-friends"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="table-section">
                <div class="section-header">
                    <div class="header-left">
                        <i class="fas fa-list"></i>
                        <h3>User Directory</h3>
                        <span class="badge-count"><?php echo count($users); ?> users</span>
                    </div>
                    <div class="header-actions">
                        <button class="btn-outline" onclick="printTable()">
                            <i class="fas fa-print"></i>
                            Print
                        </button>
                        <button class="btn-outline" onclick="exportToCSV()">
                            <i class="fas fa-download"></i>
                            Export
                        </button>
                    </div>
                </div>

                <div class="table-container">
                    <table class="data-table" id="usersTable">
                        <thead>
                            <tr>
                                <th>User Profile</th>
                                <th>Username</th>
                                <th>Contact</th>
                                <th>Role</th>
                                <th>Created</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($users)): ?>
                                <tr>
                                    <td colspan="6">
                                        <div class="empty-state">
                                            <i class="fas fa-users"></i>
                                            <h4>No users found</h4>
                                            <p>Try adjusting your search criteria</p>
                                            <button class="btn-primary" onclick="openAddModal()">
                                                Add First User
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($users as $user): ?>
                                <tr class="data-row">
                                    <td>
                                        <div class="user-profile">
                                            <div class="user-avatar">
                                                <i class="fas fa-user"></i>
                                            </div>
                                            <div class="user-info">
                                                <strong><?php echo htmlspecialchars($user['full_name']); ?></strong>
                                                <span>ID: <?php echo $user['id']; ?></span>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <code class="username"><?php echo htmlspecialchars($user['username']); ?></code>
                                    </td>
                                    <td>
                                        <div class="contact-info">
                                            <a href="mailto:<?php echo htmlspecialchars($user['email']); ?>" class="email">
                                                <i class="fas fa-envelope"></i>
                                                <?php echo htmlspecialchars($user['email']); ?>
                                            </a>
                                            <?php if ($user['phone']): ?>
                                                <div class="phone">
                                                    <i class="fas fa-phone"></i>
                                                    <?php echo htmlspecialchars($user['phone']); ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="role-badge role-<?php echo $user['role']; ?>">
                                            <i class="fas fa-<?php 
                                                switch($user['role']) {
                                                    case 'admin': echo 'crown'; break;
                                                    case 'lecturer': echo 'chalkboard-teacher'; break;
                                                    case 'student': echo 'user-graduate'; break;
                                                    case 'parent': echo 'user-friends'; break;
                                                    case 'bursar': echo 'calculator'; break;
                                                    default: echo 'user';
                                                }
                                            ?>"></i>
                                            <?php echo ucfirst($user['role']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="date-info">
                                            <strong><?php echo date('M j, Y', strtotime($user['created_at'])); ?></strong>
                                            <span><?php echo date('g:i A', strtotime($user['created_at'])); ?></span>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="action-buttons">
                                            <?php if ($user['id'] == 1): ?>
                                                <span class="btn-protected">
                                                    <i class="fas fa-shield-alt"></i>
                                                    Protected
                                                </span>
                                            <?php else: ?>
                                                <div class="btn-group">
                                                    <button class="btn-edit" onclick="openEditModal(<?php echo htmlspecialchars(json_encode($user)); ?>)">
                                                        <i class="fas fa-edit"></i>
                                                    </button>
                                                    <a href="?delete=<?php echo $user['id']; ?>" class="btn-delete" onclick="return confirm('Delete <?php echo htmlspecialchars($user['full_name']); ?>?')">
                                                        <i class="fas fa-trash"></i>
                                                    </a>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <?php if (!empty($users)): ?>
                <div class="table-footer">
                    <div class="footer-info">
                        <i class="fas fa-info-circle"></i>
                        Showing <?php echo count($users); ?> users
                        <?php if ($role_filter): ?>
                            with role: <strong><?php echo $role_filter; ?></strong>
                        <?php endif; ?>
                        <?php if ($search): ?>
                            matching: "<strong><?php echo htmlspecialchars($search); ?></strong>"
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="modal" id="addUserModal">
        <div class="modal-content">
            <div class="modal-header">
                <div class="modal-title">
                    <i class="fas fa-user-plus"></i>
                    <div>
                        <h3>Add New User</h3>
                        <p>Create a new user account</p>
                    </div>
                </div>
                <button class="modal-close" onclick="closeModal('addUserModal')">&times;</button>
            </div>
            <form method="POST" id="addUserForm">
                <div class="modal-body">
                    <div class="form-grid">
                        <div class="form-group">
                            <label>Full Name</label>
                            <input type="text" name="full_name" required>
                        </div>
                        <div class="form-group">
                            <label>Username</label>
                            <input type="text" name="username" required>
                        </div>
                        <div class="form-group">
                            <label>Email Address</label>
                            <input type="email" name="email" required>
                        </div>
                        <div class="form-group">
                            <label>Phone Number</label>
                            <input type="text" name="phone">
                        </div>
                        <div class="form-group">
                            <label>Role</label>
                            <select name="role" required>
                                <option value="">Select User Role</option>
                                <option value="admin">Administrator</option>
                                <option value="lecturer">Lecturer</option>
                                <option value="student">Student</option>
                                <option value="parent">Parent</option>
                                <option value="bursar">Bursar</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Password</label>
                            <input type="password" name="password" required>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-secondary" onclick="closeModal('addUserModal')">
                        Cancel
                    </button>
                    <button type="submit" name="add_user" class="btn-primary">
                        Add User
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal" id="editUserModal">
        <div class="modal-content">
            <div class="modal-header">
                <div class="modal-title">
                    <i class="fas fa-user-edit"></i>
                    <div>
                        <h3>Edit User</h3>
                        <p>Update user information</p>
                    </div>
                </div>
                <button class="modal-close" onclick="closeModal('editUserModal')">&times;</button>
            </div>
            <form method="POST" id="editUserForm">
                <input type="hidden" name="edit_user_id" id="edit_user_id">
                <div class="modal-body">
                    <div class="form-grid">
                        <div class="form-group">
                            <label>Full Name</label>
                            <input type="text" name="full_name" id="edit_full_name" required>
                        </div>
                        <div class="form-group">
                            <label>Username</label>
                            <input type="text" name="username" id="edit_username" required>
                        </div>
                        <div class="form-group">
                            <label>Email Address</label>
                            <input type="email" name="email" id="edit_email" required>
                        </div>
                        <div class="form-group">
                            <label>Phone Number</label>
                            <input type="text" name="phone" id="edit_phone">
                        </div>
                        <div class="form-group">
                            <label>Role</label>
                            <select name="role" id="edit_role" required>
                                <option value="">Select User Role</option>
                                <option value="admin">Administrator</option>
                                <option value="lecturer">Lecturer</option>
                                <option value="student">Student</option>
                                <option value="parent">Parent</option>
                                <option value="bursar">Bursar</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Password</label>
                            <input type="password" name="password">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-secondary" onclick="closeModal('editUserModal')">
                        Cancel
                    </button>
                    <button type="submit" name="edit_user" class="btn-primary">
                        Update User
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script src="assets/js/admin_users.js"></script>
</body>
</html>