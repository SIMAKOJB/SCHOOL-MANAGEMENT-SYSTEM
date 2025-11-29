<?php
require_once 'includes/auth.php';

$pdo = getDB();

$search = $_GET['search'] ?? '';

$query = "SELECT d.*, u.full_name as hod_name, 
          (SELECT COUNT(*) FROM programs WHERE department_id = d.id) as program_count,
          (SELECT COUNT(*) FROM users WHERE role = 'lecturer' AND id IN (
               SELECT lecturer_id FROM courses WHERE program_id IN (
                   SELECT id FROM programs WHERE department_id = d.id
               )
          )) as lecturer_count
          FROM departments d 
          LEFT JOIN users u ON d.head_of_department = u.id 
          WHERE 1=1";
$params = [];

if ($search) {
    $query .= " AND (d.department_code LIKE ? OR d.department_name LIKE ? OR u.full_name LIKE ?)";
    $search_term = "%$search%";
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
}

$query .= " ORDER BY d.department_name ASC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$departments = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (isset($_POST['add_department'])) {
    $department_code = $_POST['department_code'];
    $department_name = $_POST['department_name'];
    $head_of_department = $_POST['head_of_department'] ?? null;

    $stmt = $pdo->prepare("INSERT INTO departments (department_code, department_name, head_of_department) VALUES (?, ?, ?)");
    if ($stmt->execute([$department_code, $department_name, $head_of_department])) {
        $success = "Department added successfully!";
        $pdo->prepare("INSERT INTO activities (description, activity_type) VALUES (?, 'department')")->execute(["New department created: $department_name"]);
    } else {
        $error = "Failed to add department!";
    }
}

if (isset($_POST['edit_department'])) {
    $department_id = $_POST['edit_department_id'];
    $department_code = $_POST['department_code'];
    $department_name = $_POST['department_name'];
    $head_of_department = $_POST['head_of_department'] ?? null;
    $status = $_POST['status'];

    $stmt = $pdo->prepare("UPDATE departments SET department_code = ?, department_name = ?, head_of_department = ?, status = ? WHERE id = ?");
    if ($stmt->execute([$department_code, $department_name, $head_of_department, $status, $department_id])) {
        $success = "Department updated successfully!";
        $pdo->prepare("INSERT INTO activities (description, activity_type) VALUES (?, 'department')")->execute(["Department updated: $department_name"]);
    } else {
        $error = "Failed to update department!";
    }
}

if (isset($_GET['delete'])) {
    $department_id = $_GET['delete'];
    
    $program_count = $pdo->query("SELECT COUNT(*) FROM programs WHERE department_id = $department_id")->fetchColumn();
    
    if ($program_count > 0) {
        $error = "Cannot delete department. There are programs associated with this department.";
    } else {
        $stmt = $pdo->prepare("DELETE FROM departments WHERE id = ?");
        if ($stmt->execute([$department_id])) {
            $success = "Department deleted successfully!";
        } else {
            $error = "Failed to delete department!";
        }
    }
}

$total_departments = $pdo->query("SELECT COUNT(*) FROM departments")->fetchColumn();
$active_departments = $pdo->query("SELECT COUNT(*) FROM departments WHERE status = 'active'")->fetchColumn();
$lecturers = $pdo->query("SELECT id, full_name FROM users WHERE role = 'lecturer' ORDER BY full_name")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Department Management - HackBridge School</title>
    <link rel="stylesheet" href="assets/css/admin_users.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <div class="dashboard-container">
        <div class="dashboard-content">
            <div class="dashboard-header">
                <div class="header-main">
                    <div class="header-icon">
                        <i class="fas fa-building"></i>
                    </div>
                    <div class="header-text">
                        <h1>Department Management</h1>
                        <p>Manage academic departments and leadership</p>
                    </div>
                </div>
                <button class="btn-primary-lg" onclick="openAddModal()">
                    <i class="fas fa-plus"></i>
                    <span>Add Department</span>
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
                        <h3>Search Departments</h3>
                    </div>
                    <form method="GET" class="filter-form">
                        <div class="form-row">
                            <div class="form-group full-width">
                                <div class="search-input">
                                    <i class="fas fa-search"></i>
                                    <input type="text" name="search" placeholder="Search by department code, name or head of department..." value="<?php echo htmlspecialchars($search); ?>">
                                </div>
                            </div>
                            <div class="form-actions">
                                <button type="submit" class="btn-primary">
                                    <i class="fas fa-search"></i>
                                    Search
                                </button>
                                <a href="admin_departments.php" class="btn-secondary">
                                    <i class="fas fa-refresh"></i>
                                    Reset
                                </a>
                            </div>
                        </div>
                    </form>
                </div>

                <div class="stats-section">
                    <div class="stat-grid">
                        <div class="stat-card mini">
                            <div class="stat-content">
                                <h3><?php echo $total_departments; ?></h3>
                                <p>Total Departments</p>
                                <span class="stat-trend">
                                    <i class="fas fa-building"></i>
                                    All departments
                                </span>
                            </div>
                        </div>
                        <div class="stat-card mini">
                            <div class="stat-content">
                                <h3><?php echo $active_departments; ?></h3>
                                <p>Active Departments</p>
                                <span class="stat-trend">
                                    <i class="fas fa-check-circle"></i>
                                    Currently active
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="table-section">
                <div class="section-header">
                    <div class="header-left">
                        <i class="fas fa-list"></i>
                        <h3>Department Directory</h3>
                        <span class="badge-count"><?php echo count($departments); ?> departments</span>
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
                    <table class="data-table" id="departmentsTable">
                        <thead>
                            <tr>
                                <th>Department Details</th>
                                <th>Head of Department</th>
                                <th>Programs & Staff</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($departments)): ?>
                                <tr>
                                    <td colspan="5">
                                        <div class="empty-state">
                                            <i class="fas fa-building"></i>
                                            <h4>No departments found</h4>
                                            <p>Try adjusting your search criteria</p>
                                            <button class="btn-primary" onclick="openAddModal()">
                                                Add First Department
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($departments as $dept): ?>
                                <tr class="data-row">
                                    <td>
                                        <div class="department-info">
                                            <div class="department-code">
                                                <strong><?php echo htmlspecialchars($dept['department_code']); ?></strong>
                                            </div>
                                            <div class="department-name">
                                                <?php echo htmlspecialchars($dept['department_name']); ?>
                                            </div>
                                            <div class="department-id">
                                                ID: <?php echo $dept['id']; ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="hod-info">
                                            <?php if ($dept['hod_name']): ?>
                                                <div class="hod-name">
                                                    <i class="fas fa-user-tie"></i>
                                                    <?php echo htmlspecialchars($dept['hod_name']); ?>
                                                </div>
                                            <?php else: ?>
                                                <span class="no-hod">Not assigned</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="department-stats">
                                            <div class="stat-item">
                                                <i class="fas fa-graduation-cap"></i>
                                                <span><?php echo $dept['program_count']; ?> programs</span>
                                            </div>
                                            <div class="stat-item">
                                                <i class="fas fa-chalkboard-teacher"></i>
                                                <span><?php echo $dept['lecturer_count']; ?> lecturers</span>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="status-badge status-<?php echo $dept['status']; ?>">
                                            <i class="fas fa-<?php echo $dept['status'] == 'active' ? 'check-circle' : 'pause-circle'; ?>"></i>
                                            <?php echo ucfirst($dept['status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="action-buttons">
                                            <div class="btn-group">
                                                <button class="btn-edit" onclick="openEditModal(<?php echo htmlspecialchars(json_encode($dept)); ?>)">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <a href="?delete=<?php echo $dept['id']; ?>" class="btn-delete" onclick="return confirm('Delete department <?php echo htmlspecialchars($dept['department_name']); ?>? This action cannot be undone.')">
                                                    <i class="fas fa-trash"></i>
                                                </a>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <?php if (!empty($departments)): ?>
                <div class="table-footer">
                    <div class="footer-info">
                        <i class="fas fa-info-circle"></i>
                        Showing <?php echo count($departments); ?> departments
                        <?php if ($search): ?>
                            matching: "<strong><?php echo htmlspecialchars($search); ?></strong>"
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="modal" id="addDepartmentModal">
        <div class="modal-content">
            <div class="modal-header">
                <div class="modal-title">
                    <i class="fas fa-plus"></i>
                    <div>
                        <h3>Add New Department</h3>
                        <p>Create a new academic department</p>
                    </div>
                </div>
                <button class="modal-close" onclick="closeModal('addDepartmentModal')">&times;</button>
            </div>
            <form method="POST" id="addDepartmentForm">
                <div class="modal-body">
                    <div class="form-grid">
                        <div class="form-group">
                            <label>Department Code</label>
                            <input type="text" name="department_code" placeholder="e.g., CS" required>
                        </div>
                        <div class="form-group">
                            <label>Department Name</label>
                            <input type="text" name="department_name" placeholder="Enter department name" required>
                        </div>
                        <div class="form-group full-width">
                            <label>Head of Department (Optional)</label>
                            <select name="head_of_department">
                                <option value="">Not assigned</option>
                                <?php foreach ($lecturers as $lecturer): ?>
                                    <option value="<?php echo $lecturer['id']; ?>">
                                        <?php echo htmlspecialchars($lecturer['full_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-secondary" onclick="closeModal('addDepartmentModal')">
                        Cancel
                    </button>
                    <button type="submit" name="add_department" class="btn-primary">
                        Add Department
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal" id="editDepartmentModal">
        <div class="modal-content">
            <div class="modal-header">
                <div class="modal-title">
                    <i class="fas fa-edit"></i>
                    <div>
                        <h3>Edit Department</h3>
                        <p>Update department information</p>
                    </div>
                </div>
                <button class="modal-close" onclick="closeModal('editDepartmentModal')">&times;</button>
            </div>
            <form method="POST" id="editDepartmentForm">
                <input type="hidden" name="edit_department_id" id="edit_department_id">
                <div class="modal-body">
                    <div class="form-grid">
                        <div class="form-group">
                            <label>Department Code</label>
                            <input type="text" name="department_code" id="edit_department_code" required>
                        </div>
                        <div class="form-group">
                            <label>Department Name</label>
                            <input type="text" name="department_name" id="edit_department_name" required>
                        </div>
                        <div class="form-group full-width">
                            <label>Head of Department</label>
                            <select name="head_of_department" id="edit_head_of_department">
                                <option value="">Not assigned</option>
                                <?php foreach ($lecturers as $lecturer): ?>
                                    <option value="<?php echo $lecturer['id']; ?>">
                                        <?php echo htmlspecialchars($lecturer['full_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group full-width">
                            <label>Status</label>
                            <select name="status" id="edit_status" required>
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-secondary" onclick="closeModal('editDepartmentModal')">
                        Cancel
                    </button>
                    <button type="submit" name="edit_department" class="btn-primary">
                        Update Department
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script src="assets/js/admin_users.js"></script>
    <script>
        function openAddModal() {
            document.getElementById('addDepartmentModal').style.display = 'flex';
            document.getElementById('addDepartmentForm').reset();
            document.body.style.overflow = 'hidden';
        }

        function openEditModal(department) {
            document.getElementById('editDepartmentModal').style.display = 'flex';
            document.getElementById('edit_department_id').value = department.id;
            document.getElementById('edit_department_code').value = department.department_code;
            document.getElementById('edit_department_name').value = department.department_name;
            document.getElementById('edit_head_of_department').value = department.head_of_department || '';
            document.getElementById('edit_status').value = department.status;
            document.body.style.overflow = 'hidden';
        }

        function printTable() {
            const table = document.getElementById('departmentsTable');
            const printWindow = window.open('', '_blank');
            
            printWindow.document.write(`
                <html>
                    <head>
                        <title>Department Directory - HackBridge School</title>
                        <style>
                            body { font-family: Arial, sans-serif; margin: 20px; }
                            table { width: 100%; border-collapse: collapse; margin: 20px 0; }
                            th, td { border: 1px solid #ddd; padding: 12px; text-align: left; }
                            th { background-color: #2c3e50; color: white; font-weight: bold; }
                            .department-code { font-weight: bold; color: #1a472a; }
                            .status-badge { padding: 4px 8px; border-radius: 12px; color: white; font-size: 12px; }
                            .status-active { background-color: #27ae60; }
                            .status-inactive { background-color: #95a5a6; }
                        </style>
                    </head>
                    <body>
                        <h1>Department Directory - HackBridge School</h1>
                        <p>Generated on: ${new Date().toLocaleString()}</p>
                        ${table.outerHTML}
                    </body>
                </html>
            `);
            printWindow.document.close();
            printWindow.print();
        }

        function exportToCSV() {
            const rows = [];
            const headers = ['Department Code', 'Department Name', 'Head of Department', 'Programs Count', 'Lecturers Count', 'Status'];
            rows.push(headers.join(','));
            
            document.querySelectorAll('#departmentsTable .data-row').forEach(row => {
                const cells = row.querySelectorAll('td');
                const deptCode = cells[0].querySelector('.department-code strong').textContent;
                const deptName = cells[0].querySelector('.department-name').textContent;
                const hod = cells[1].querySelector('.hod-name') ? cells[1].querySelector('.hod-name').textContent.trim() : 'Not assigned';
                const programs = cells[2].querySelectorAll('.stat-item span')[0].textContent.replace(' programs', '');
                const lecturers = cells[2].querySelectorAll('.stat-item span')[1].textContent.replace(' lecturers', '');
                const status = cells[3].querySelector('.status-badge').textContent.trim();
                
                const rowData = [
                    `"${deptCode.replace(/"/g, '""')}"`,
                    `"${deptName.replace(/"/g, '""')}"`,
                    `"${hod.replace(/"/g, '""')}"`,
                    `"${programs.replace(/"/g, '""')}"`,
                    `"${lecturers.replace(/"/g, '""')}"`,
                    `"${status.replace(/"/g, '""')}"`
                ];
                
                rows.push(rowData.join(','));
            });
            
            const csvContent = rows.join('\n');
            const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `departments_directory_${new Date().toISOString().split('T')[0]}.csv`;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            window.URL.revokeObjectURL(url);
        }

        document.addEventListener('DOMContentLoaded', function() {
            document.querySelectorAll('.alert-close').forEach(button => {
                button.addEventListener('click', function() {
                    this.closest('.alert-success, .alert-error').style.display = 'none';
                });
            });
        });

        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
            document.body.style.overflow = 'auto';
        }
    </script>
</body>
</html>