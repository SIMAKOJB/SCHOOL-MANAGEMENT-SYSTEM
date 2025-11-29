<?php
require_once 'includes/auth.php';

$pdo = getDB();

$department_filter = $_GET['department'] ?? '';
$search = $_GET['search'] ?? '';

$query = "SELECT c.*, d.department_name, p.program_name, u.full_name as lecturer_name 
          FROM courses c 
          LEFT JOIN departments d ON c.program_id = d.id 
          LEFT JOIN programs p ON c.program_id = p.id 
          LEFT JOIN users u ON c.lecturer_id = u.id 
          WHERE 1=1";
$params = [];

if ($department_filter) {
    $query .= " AND c.program_id = ?";
    $params[] = $department_filter;
}

if ($search) {
    $query .= " AND (c.course_code LIKE ? OR c.course_name LIKE ? OR p.program_name LIKE ?)";
    $search_term = "%$search%";
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
}

$query .= " ORDER BY c.course_code ASC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$courses = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (isset($_POST['add_course'])) {
    $course_code = $_POST['course_code'];
    $course_name = $_POST['course_name'];
    $credits = $_POST['credits'];
    $program_id = $_POST['program_id'];
    $semester = $_POST['semester'];
    $lecturer_id = $_POST['lecturer_id'] ?? null;

    $stmt = $pdo->prepare("INSERT INTO courses (course_code, course_name, credits, program_id, semester, lecturer_id) VALUES (?, ?, ?, ?, ?, ?)");
    if ($stmt->execute([$course_code, $course_name, $credits, $program_id, $semester, $lecturer_id])) {
        $success = "Course added successfully!";
        $pdo->prepare("INSERT INTO activities (description, activity_type) VALUES (?, 'course')")->execute(["New course created: $course_code - $course_name"]);
    } else {
        $error = "Failed to add course!";
    }
}

if (isset($_GET['delete'])) {
    $course_id = $_GET['delete'];
    $stmt = $pdo->prepare("DELETE FROM courses WHERE id = ?");
    if ($stmt->execute([$course_id])) {
        $success = "Course deleted successfully!";
    } else {
        $error = "Failed to delete course!";
    }
}

$total_courses = $pdo->query("SELECT COUNT(*) FROM courses")->fetchColumn();
$departments = $pdo->query("SELECT * FROM departments WHERE status = 'active' ORDER BY department_name")->fetchAll();
$programs = $pdo->query("SELECT * FROM programs WHERE status = 'active' ORDER BY program_name")->fetchAll();
$lecturers = $pdo->query("SELECT id, full_name FROM users WHERE role = 'lecturer' ORDER BY full_name")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Course Management - HackBridge School</title>
    <link rel="stylesheet" href="assets/css/admin_users.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <div class="dashboard-container">
        <div class="dashboard-content">
            <div class="dashboard-header">
                <div class="header-main">
                    <div class="header-icon">
                        <i class="fas fa-book-open"></i>
                    </div>
                    <div class="header-text">
                        <h1>Course Management</h1>
                        <p>Manage academic courses and curriculum</p>
                    </div>
                </div>
                <button class="btn-primary-lg" onclick="openAddModal()">
                    <i class="fas fa-plus"></i>
                    <span>Add Course</span>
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
                                <label>Department Filter</label>
                                <select name="department" class="form-select" onchange="this.form.submit()">
                                    <option value="">All Departments</option>
                                    <?php foreach ($departments as $dept): ?>
                                        <option value="<?php echo $dept['id']; ?>" <?php echo $department_filter == $dept['id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($dept['department_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Search Courses</label>
                                <div class="search-input">
                                    <i class="fas fa-search"></i>
                                    <input type="text" name="search" placeholder="Search by course code, name or program..." value="<?php echo htmlspecialchars($search); ?>">
                                </div>
                            </div>
                            <div class="form-actions">
                                <button type="submit" class="btn-primary">
                                    <i class="fas fa-search"></i>
                                    Search
                                </button>
                                <a href="admin_courses.php" class="btn-secondary">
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
                            <h3><?php echo $total_courses; ?></h3>
                            <p>Total Courses</p>
                            <span class="stat-trend">
                                <i class="fas fa-graduation-cap"></i>
                                Active courses
                            </span>
                        </div>
                        <div class="stat-icon">
                            <i class="fas fa-book"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="table-section">
                <div class="section-header">
                    <div class="header-left">
                        <i class="fas fa-list"></i>
                        <h3>Course Directory</h3>
                        <span class="badge-count"><?php echo count($courses); ?> courses</span>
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
                    <table class="data-table" id="coursesTable">
                        <thead>
                            <tr>
                                <th>Course Details</th>
                                <th>Program & Department</th>
                                <th>Academic Info</th>
                                <th>Lecturer</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($courses)): ?>
                                <tr>
                                    <td colspan="5">
                                        <div class="empty-state">
                                            <i class="fas fa-book-open"></i>
                                            <h4>No courses found</h4>
                                            <p>Try adjusting your search criteria</p>
                                            <button class="btn-primary" onclick="openAddModal()">
                                                Add First Course
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($courses as $course): ?>
                                <tr class="data-row">
                                    <td>
                                        <div class="course-info">
                                            <div class="course-code">
                                                <strong><?php echo htmlspecialchars($course['course_code']); ?></strong>
                                            </div>
                                            <div class="course-name">
                                                <?php echo htmlspecialchars($course['course_name']); ?>
                                            </div>
                                            <div class="credits">
                                                <span class="credit-badge"><?php echo $course['credits']; ?> credits</span>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="program-info">
                                            <?php if ($course['program_name']): ?>
                                                <strong><?php echo htmlspecialchars($course['program_name']); ?></strong>
                                            <?php endif; ?>
                                            <?php if ($course['department_name']): ?>
                                                <span class="department"><?php echo htmlspecialchars($course['department_name']); ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="academic-info">
                                            <div class="semester">
                                                <strong>Semester <?php echo $course['semester']; ?></strong>
                                            </div>
                                            <div class="course-id">
                                                ID: <?php echo $course['id']; ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="lecturer-info">
                                            <?php if ($course['lecturer_name']): ?>
                                                <div class="lecturer-name">
                                                    <i class="fas fa-chalkboard-teacher"></i>
                                                    <?php echo htmlspecialchars($course['lecturer_name']); ?>
                                                </div>
                                            <?php else: ?>
                                                <span class="no-lecturer">Not assigned</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="action-buttons">
                                            <div class="btn-group">
                                                <button class="btn-edit" onclick="openEditModal(<?php echo htmlspecialchars(json_encode($course)); ?>)">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <a href="?delete=<?php echo $course['id']; ?>" class="btn-delete" onclick="return confirm('Delete course <?php echo htmlspecialchars($course['course_code']); ?>?')">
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

                <?php if (!empty($courses)): ?>
                <div class="table-footer">
                    <div class="footer-info">
                        <i class="fas fa-info-circle"></i>
                        Showing <?php echo count($courses); ?> courses
                        <?php if ($department_filter): ?>
                            in department: <strong><?php 
                                $dept_name = '';
                                foreach ($departments as $dept) {
                                    if ($dept['id'] == $department_filter) {
                                        $dept_name = $dept['department_name'];
                                        break;
                                    }
                                }
                                echo htmlspecialchars($dept_name);
                            ?></strong>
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

    <div class="modal" id="addCourseModal">
        <div class="modal-content">
            <div class="modal-header">
                <div class="modal-title">
                    <i class="fas fa-plus"></i>
                    <div>
                        <h3>Add New Course</h3>
                        <p>Create a new academic course</p>
                    </div>
                </div>
                <button class="modal-close" onclick="closeModal('addCourseModal')">&times;</button>
            </div>
            <form method="POST" id="addCourseForm">
                <div class="modal-body">
                    <div class="form-grid">
                        <div class="form-group">
                            <label>Course Code</label>
                            <input type="text" name="course_code" placeholder="e.g., CS101" required>
                        </div>
                        <div class="form-group">
                            <label>Course Name</label>
                            <input type="text" name="course_name" placeholder="Enter course name" required>
                        </div>
                        <div class="form-group">
                            <label>Credits</label>
                            <input type="number" name="credits" min="1" max="10" value="3" required>
                        </div>
                        <div class="form-group">
                            <label>Program</label>
                            <select name="program_id" required>
                                <option value="">Select Program</option>
                                <?php foreach ($programs as $program): ?>
                                    <option value="<?php echo $program['id']; ?>">
                                        <?php echo htmlspecialchars($program['program_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Semester</label>
                            <select name="semester" required>
                                <option value="1">Semester 1</option>
                                <option value="2">Semester 2</option>
                                <option value="3">Semester 3</option>
                                <option value="4">Semester 4</option>
                                <option value="5">Semester 5</option>
                                <option value="6">Semester 6</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Lecturer (Optional)</label>
                            <select name="lecturer_id">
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
                    <button type="button" class="btn-secondary" onclick="closeModal('addCourseModal')">
                        Cancel
                    </button>
                    <button type="submit" name="add_course" class="btn-primary">
                        Add Course
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal" id="editCourseModal">
        <div class="modal-content">
            <div class="modal-header">
                <div class="modal-title">
                    <i class="fas fa-edit"></i>
                    <div>
                        <h3>Edit Course</h3>
                        <p>Update course information</p>
                    </div>
                </div>
                <button class="modal-close" onclick="closeModal('editCourseModal')">&times;</button>
            </div>
            <form method="POST" id="editCourseForm">
                <input type="hidden" name="edit_course_id" id="edit_course_id">
                <div class="modal-body">
                    <div class="form-grid">
                        <div class="form-group">
                            <label>Course Code</label>
                            <input type="text" name="course_code" id="edit_course_code" required>
                        </div>
                        <div class="form-group">
                            <label>Course Name</label>
                            <input type="text" name="course_name" id="edit_course_name" required>
                        </div>
                        <div class="form-group">
                            <label>Credits</label>
                            <input type="number" name="credits" id="edit_credits" min="1" max="10" required>
                        </div>
                        <div class="form-group">
                            <label>Program</label>
                            <select name="program_id" id="edit_program_id" required>
                                <option value="">Select Program</option>
                                <?php foreach ($programs as $program): ?>
                                    <option value="<?php echo $program['id']; ?>">
                                        <?php echo htmlspecialchars($program['program_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Semester</label>
                            <select name="semester" id="edit_semester" required>
                                <option value="1">Semester 1</option>
                                <option value="2">Semester 2</option>
                                <option value="3">Semester 3</option>
                                <option value="4">Semester 4</option>
                                <option value="5">Semester 5</option>
                                <option value="6">Semester 6</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Lecturer</label>
                            <select name="lecturer_id" id="edit_lecturer_id">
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
                    <button type="button" class="btn-secondary" onclick="closeModal('editCourseModal')">
                        Cancel
                    </button>
                    <button type="submit" name="edit_course" class="btn-primary">
                        Update Course
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script src="assets/js/admin_users.js"></script>
    <script>
        function openAddModal() {
            document.getElementById('addCourseModal').style.display = 'flex';
            document.getElementById('addCourseForm').reset();
            document.body.style.overflow = 'hidden';
        }

        function openEditModal(course) {
            document.getElementById('editCourseModal').style.display = 'flex';
            document.getElementById('edit_course_id').value = course.id;
            document.getElementById('edit_course_code').value = course.course_code;
            document.getElementById('edit_course_name').value = course.course_name;
            document.getElementById('edit_credits').value = course.credits;
            document.getElementById('edit_program_id').value = course.program_id;
            document.getElementById('edit_semester').value = course.semester;
            document.getElementById('edit_lecturer_id').value = course.lecturer_id || '';
            document.body.style.overflow = 'hidden';
        }

        function printTable() {
            const table = document.getElementById('coursesTable');
            const printWindow = window.open('', '_blank');
            
            printWindow.document.write(`
                <html>
                    <head>
                        <title>Course Directory - HackBridge School</title>
                        <style>
                            body { font-family: Arial, sans-serif; margin: 20px; }
                            table { width: 100%; border-collapse: collapse; margin: 20px 0; }
                            th, td { border: 1px solid #ddd; padding: 12px; text-align: left; }
                            th { background-color: #2c3e50; color: white; font-weight: bold; }
                            .course-code { font-weight: bold; color: #1a472a; }
                            .credit-badge { background: #d4ac0d; color: #1a472a; padding: 4px 8px; border-radius: 12px; font-size: 12px; font-weight: bold; }
                        </style>
                    </head>
                    <body>
                        <h1>Course Directory - HackBridge School</h1>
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
            const headers = ['Course Code', 'Course Name', 'Credits', 'Program', 'Department', 'Semester', 'Lecturer'];
            rows.push(headers.join(','));
            
            document.querySelectorAll('#coursesTable .data-row').forEach(row => {
                const cells = row.querySelectorAll('td');
                const courseCode = cells[0].querySelector('.course-code strong').textContent;
                const courseName = cells[0].querySelector('.course-name').textContent;
                const credits = cells[0].querySelector('.credit-badge').textContent.replace(' credits', '');
                const program = cells[1].querySelector('strong') ? cells[1].querySelector('strong').textContent : '';
                const department = cells[1].querySelector('.department') ? cells[1].querySelector('.department').textContent : '';
                const semester = cells[2].querySelector('.semester strong').textContent.replace('Semester ', '');
                const lecturer = cells[3].querySelector('.lecturer-name') ? cells[3].querySelector('.lecturer-name').textContent.trim() : 'Not assigned';
                
                const rowData = [
                    `"${courseCode.replace(/"/g, '""')}"`,
                    `"${courseName.replace(/"/g, '""')}"`,
                    `"${credits.replace(/"/g, '""')}"`,
                    `"${program.replace(/"/g, '""')}"`,
                    `"${department.replace(/"/g, '""')}"`,
                    `"${semester.replace(/"/g, '""')}"`,
                    `"${lecturer.replace(/"/g, '""')}"`
                ];
                
                rows.push(rowData.join(','));
            });
            
            const csvContent = rows.join('\n');
            const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `courses_directory_${new Date().toISOString().split('T')[0]}.csv`;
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