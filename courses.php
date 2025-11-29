<?php
require_once 'includes/auth.php';
redirectIfNotLoggedIn();

$pdo = getDB();
$user_id = $_SESSION['user_id'];
$role = $_SESSION['role'];
$full_name = $_SESSION['full_name'] ?? 'User';

// Enhanced session validation
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    header("Location: login.php");
    exit();
}

// Check if user has access to courses
if (!in_array($role, ['admin', 'lecturer'])) {
    header("Location: unauthorized.php");
    exit();
}

$courses = [];
$departments = [];
$programs = [];
$error = '';
$success = '';

// Get all courses with related data
try {
    $courses_query = "
        SELECT c.*, p.program_name, d.department_name, u.full_name as lecturer_name
        FROM courses c
        LEFT JOIN programs p ON c.program_id = p.id
        LEFT JOIN departments d ON p.department_id = d.id
        LEFT JOIN users u ON c.lecturer_id = u.id
        ORDER BY c.course_code
    ";
    
    if ($role === 'lecturer') {
        $courses_query = "
            SELECT c.*, p.program_name, d.department_name, u.full_name as lecturer_name
            FROM courses c
            LEFT JOIN programs p ON c.program_id = p.id
            LEFT JOIN departments d ON p.department_id = d.id
            LEFT JOIN users u ON c.lecturer_id = u.id
            WHERE c.lecturer_id = ?
            ORDER BY c.course_code
        ";
        $stmt = $pdo->prepare($courses_query);
        $stmt->execute([$user_id]);
    } else {
        $stmt = $pdo->query($courses_query);
    }
    
    $courses = $stmt->fetchAll();
} catch (Exception $e) {
    $error = "Failed to load courses: " . $e->getMessage();
}

// Get departments and programs for filters and forms
try {
    $dept_stmt = $pdo->query("SELECT * FROM departments WHERE status = 'active' ORDER BY department_name");
    $departments = $dept_stmt->fetchAll();
    
    $prog_stmt = $pdo->query("SELECT * FROM programs WHERE status = 'active' ORDER BY program_name");
    $programs = $prog_stmt->fetchAll();
    
    $lecturer_stmt = $pdo->query("SELECT * FROM users WHERE role = 'lecturer' ORDER BY full_name");
    $lecturers = $lecturer_stmt->fetchAll();
} catch (Exception $e) {
    // Continue without filter data
}

// Handle course creation (admin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_course']) && $role === 'admin') {
    $course_code = trim($_POST['course_code'] ?? '');
    $course_name = trim($_POST['course_name'] ?? '');
    $credits = intval($_POST['credits'] ?? 3);
    $program_id = intval($_POST['program_id'] ?? 0);
    $semester = intval($_POST['semester'] ?? 1);
    $lecturer_id = intval($_POST['lecturer_id'] ?? 0);
    
    if (empty($course_code) || empty($course_name)) {
        $error = "Course code and name are required.";
    } else {
        try {
            $insert_stmt = $pdo->prepare("
                INSERT INTO courses (course_code, course_name, credits, program_id, semester, lecturer_id)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $insert_stmt->execute([$course_code, $course_name, $credits, $program_id, $semester, $lecturer_id]);
            
            // Log activity
            $activity_stmt = $pdo->prepare("
                INSERT INTO activities (description, user_id, activity_type) 
                VALUES (?, ?, 'course')
            ");
            $activity_stmt->execute(["New course created: $course_code - $course_name", $user_id]);
            
            $success = "Course created successfully!";
            
            // Refresh courses list
            $stmt = $pdo->query($courses_query);
            $courses = $stmt->fetchAll();
            
        } catch (Exception $e) {
            if (strpos($e->getMessage(), 'Duplicate entry') !== false) {
                $error = "Course code already exists. Please use a different code.";
            } else {
                $error = "Failed to create course: " . $e->getMessage();
            }
        }
    }
}

// Handle course update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_course'])) {
    $course_id = intval($_POST['course_id'] ?? 0);
    $course_code = trim($_POST['course_code'] ?? '');
    $course_name = trim($_POST['course_name'] ?? '');
    $credits = intval($_POST['credits'] ?? 3);
    $program_id = intval($_POST['program_id'] ?? 0);
    $semester = intval($_POST['semester'] ?? 1);
    $lecturer_id = intval($_POST['lecturer_id'] ?? 0);
    
    // Check if user has permission to update this course
    if ($role === 'lecturer') {
        $check_stmt = $pdo->prepare("SELECT id FROM courses WHERE id = ? AND lecturer_id = ?");
        $check_stmt->execute([$course_id, $user_id]);
        if (!$check_stmt->fetch()) {
            $error = "You don't have permission to update this course.";
            header("Location: unauthorized.php");
            exit();
        }
    }
    
    if (empty($error) && (empty($course_code) || empty($course_name))) {
        $error = "Course code and name are required.";
    } elseif (empty($error)) {
        try {
            $update_stmt = $pdo->prepare("
                UPDATE courses SET 
                course_code = ?, course_name = ?, credits = ?, program_id = ?, semester = ?, lecturer_id = ?
                WHERE id = ?
            ");
            $update_stmt->execute([$course_code, $course_name, $credits, $program_id, $semester, $lecturer_id, $course_id]);
            
            // Log activity
            $activity_stmt = $pdo->prepare("
                INSERT INTO activities (description, user_id, activity_type) 
                VALUES (?, ?, 'course')
            ");
            $activity_stmt->execute(["Course updated: $course_code - $course_name", $user_id]);
            
            $success = "Course updated successfully!";
            
            // Refresh courses list
            if ($role === 'lecturer') {
                $stmt = $pdo->prepare($courses_query);
                $stmt->execute([$user_id]);
            } else {
                $stmt = $pdo->query($courses_query);
            }
            $courses = $stmt->fetchAll();
            
        } catch (Exception $e) {
            $error = "Failed to update course: " . $e->getMessage();
        }
    }
}

// Handle course deletion (admin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_course']) && $role === 'admin') {
    $course_id = intval($_POST['course_id'] ?? 0);
    
    try {
        // Get course info for logging
        $course_info = $pdo->prepare("SELECT course_code, course_name FROM courses WHERE id = ?");
        $course_info->execute([$course_id]);
        $course = $course_info->fetch();
        
        if ($course) {
            $delete_stmt = $pdo->prepare("DELETE FROM courses WHERE id = ?");
            $delete_stmt->execute([$course_id]);
            
            // Log activity
            $activity_stmt = $pdo->prepare("
                INSERT INTO activities (description, user_id, activity_type) 
                VALUES (?, ?, 'course')
            ");
            $activity_stmt->execute(["Course deleted: {$course['course_code']} - {$course['course_name']}", $user_id]);
            
            $success = "Course deleted successfully!";
            
            // Refresh courses list
            $stmt = $pdo->query($courses_query);
            $courses = $stmt->fetchAll();
        }
    } catch (Exception $e) {
        $error = "Failed to delete course: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Course Management - HackBridge School</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary: #2c3e50;
            --secondary: #3498db;
            --success: #27ae60;
            --warning: #f39c12;
            --danger: #e74c3c;
        }
        
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            padding-top: 20px;
        }
        
        .courses-container {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            margin: 20px;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }
        
        .courses-header {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
            padding: 2rem 0;
            margin-bottom: 2rem;
        }
        
        .course-card {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
            border: none;
            transition: transform 0.3s;
        }
        
        .course-card:hover {
            transform: translateY(-5px);
        }
        
        .course-code {
            font-weight: bold;
            color: var(--primary);
            font-size: 1.1rem;
        }
        
        .course-credits {
            background: var(--success);
            color: white;
            padding: 0.3rem 0.8rem;
            border-radius: 20px;
            font-size: 0.9rem;
        }
        
        .nav-tabs .nav-link {
            color: var(--primary);
            font-weight: 500;
            border: none;
            padding: 1rem 1.5rem;
        }
        
        .nav-tabs .nav-link.active {
            color: var(--secondary);
            border-bottom: 3px solid var(--secondary);
            background: transparent;
        }
        
        .navbar-custom {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
        }
        
        .stats-card {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            text-align: center;
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
            border: none;
        }
        
        .action-buttons .btn {
            margin-right: 0.5rem;
            margin-bottom: 0.5rem;
        }
        
        .user-welcome {
            background: rgba(255, 255, 255, 0.1);
            padding: 0.5rem 1rem;
            border-radius: 10px;
            margin-left: 1rem;
        }
    </style>
</head>
<body>
    <!-- Navigation Header -->
    <nav class="navbar navbar-expand-lg navbar-dark navbar-custom">
        <div class="container">
            <a class="navbar-brand" href="dashboard.php">
                <i class="fas fa-graduation-cap me-2"></i>
                HackBridge School
            </a>
            <div class="navbar-nav ms-auto">
                <span class="user-welcome text-light">
                    <i class="fas fa-user me-1"></i>
                    <?php echo htmlspecialchars($full_name); ?> (<?php echo ucfirst($role); ?>)
                </span>
                <a class="nav-link" href="dashboard.php">
                    <i class="fas fa-tachometer-alt me-1"></i>Dashboard
                </a>
                <?php if ($role === 'admin'): ?>
                    <a class="nav-link" href="admin_dashboard.php">
                        <i class="fas fa-cog me-1"></i>Admin
                    </a>
                <?php endif; ?>
                <a class="nav-link active" href="courses.php">
                    <i class="fas fa-book me-1"></i>Courses
                </a>
                <a class="nav-link" href="settings.php">
                    <i class="fas fa-sliders-h me-1"></i>Settings
                </a>
                <a class="nav-link" href="logout.php">
                    <i class="fas fa-sign-out-alt me-1"></i>Logout
                </a>
            </div>
        </div>
    </nav>
    
    <div class="courses-container">
        <div class="courses-header">
            <div class="container">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h1 class="h2 mb-2">
                            <i class="fas fa-book me-2"></i>
                            <?php echo $role === 'admin' ? 'Course Management' : 'My Courses'; ?>
                        </h1>
                        <p class="mb-0">
                            <?php echo $role === 'admin' ? 'Manage all courses and assignments' : 'View and manage your assigned courses'; ?>
                        </p>
                    </div>
                    <div class="col-md-4 text-md-end">
                        <span class="badge bg-light text-dark">
                            <i class="fas fa-book-open me-1"></i>
                            <?php echo count($courses); ?> Courses
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <div class="container">
            <!-- Alert Messages -->
            <?php if ($success): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle me-2"></i>
                    <?php echo htmlspecialchars($success); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-circle me-2"></i>
                    <?php echo htmlspecialchars($error); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <!-- Quick Stats -->
            <div class="row mb-4">
                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="stats-card">
                        <i class="fas fa-book fa-2x text-primary mb-2"></i>
                        <h4><?php echo count($courses); ?></h4>
                        <p class="mb-0">Total Courses</p>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="stats-card">
                        <i class="fas fa-user-graduate fa-2x text-success mb-2"></i>
                        <h4><?php echo count(array_unique(array_column($courses, 'program_name'))); ?></h4>
                        <p class="mb-0">Programs</p>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="stats-card">
                        <i class="fas fa-building fa-2x text-info mb-2"></i>
                        <h4><?php echo count(array_unique(array_column($courses, 'department_name'))); ?></h4>
                        <p class="mb-0">Departments</p>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="stats-card">
                        <i class="fas fa-chalkboard-teacher fa-2x text-warning mb-2"></i>
                        <h4><?php echo count(array_unique(array_column($courses, 'lecturer_name'))); ?></h4>
                        <p class="mb-0">Lecturers</p>
                    </div>
                </div>
            </div>

            <ul class="nav nav-tabs mb-4" id="coursesTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="view-tab" data-bs-toggle="tab" data-bs-target="#view" type="button" role="tab">
                        <i class="fas fa-list me-2"></i>View Courses
                    </button>
                </li>
                <?php if ($role === 'admin'): ?>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="create-tab" data-bs-toggle="tab" data-bs-target="#create" type="button" role="tab">
                        <i class="fas fa-plus me-2"></i>Create Course
                    </button>
                </li>
                <?php endif; ?>
            </ul>

            <div class="tab-content" id="coursesTabsContent">
                <!-- View Courses Tab -->
                <div class="tab-pane fade show active" id="view" role="tabpanel">
                    <?php if (empty($courses)): ?>
                        <div class="text-center py-5">
                            <i class="fas fa-book fa-4x text-muted mb-3"></i>
                            <h4 class="text-muted">No Courses Found</h4>
                            <p class="text-muted">
                                <?php echo $role === 'admin' ? 'No courses have been created yet.' : 'You are not assigned to any courses yet.'; ?>
                            </p>
                            <?php if ($role === 'admin'): ?>
                                <a href="#create" class="btn btn-primary" data-bs-toggle="tab">
                                    <i class="fas fa-plus me-2"></i>Create First Course
                                </a>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="row">
                            <?php foreach ($courses as $course): ?>
                                <div class="col-lg-6 mb-4">
                                    <div class="course-card">
                                        <div class="d-flex justify-content-between align-items-start mb-3">
                                            <div>
                                                <span class="course-code"><?php echo htmlspecialchars($course['course_code']); ?></span>
                                                <span class="course-credits"><?php echo htmlspecialchars($course['credits']); ?> Credits</span>
                                            </div>
                                            <div class="dropdown">
                                                <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                                    <i class="fas fa-ellipsis-v"></i>
                                                </button>
                                                <ul class="dropdown-menu">
                                                    <li>
                                                        <button class="dropdown-item" data-bs-toggle="modal" data-bs-target="#editCourseModal" 
                                                                data-course-id="<?php echo $course['id']; ?>"
                                                                data-course-code="<?php echo htmlspecialchars($course['course_code']); ?>"
                                                                data-course-name="<?php echo htmlspecialchars($course['course_name']); ?>"
                                                                data-credits="<?php echo $course['credits']; ?>"
                                                                data-program-id="<?php echo $course['program_id']; ?>"
                                                                data-semester="<?php echo $course['semester']; ?>"
                                                                data-lecturer-id="<?php echo $course['lecturer_id']; ?>">
                                                            <i class="fas fa-edit me-2"></i>Edit
                                                        </button>
                                                    </li>
                                                    <?php if ($role === 'admin'): ?>
                                                    <li><hr class="dropdown-divider"></li>
                                                    <li>
                                                        <button class="dropdown-item text-danger" data-bs-toggle="modal" data-bs-target="#deleteCourseModal"
                                                                data-course-id="<?php echo $course['id']; ?>"
                                                                data-course-code="<?php echo htmlspecialchars($course['course_code']); ?>"
                                                                data-course-name="<?php echo htmlspecialchars($course['course_name']); ?>">
                                                            <i class="fas fa-trash me-2"></i>Delete
                                                        </button>
                                                    </li>
                                                    <?php endif; ?>
                                                </ul>
                                            </div>
                                        </div>
                                        
                                        <h5 class="mb-2"><?php echo htmlspecialchars($course['course_name']); ?></h5>
                                        
                                        <div class="mb-3">
                                            <?php if (!empty($course['program_name'])): ?>
                                                <span class="badge bg-primary me-2"><?php echo htmlspecialchars($course['program_name']); ?></span>
                                            <?php endif; ?>
                                            <?php if (!empty($course['department_name'])): ?>
                                                <span class="badge bg-info me-2"><?php echo htmlspecialchars($course['department_name']); ?></span>
                                            <?php endif; ?>
                                            <span class="badge bg-secondary">Semester <?php echo htmlspecialchars($course['semester']); ?></span>
                                        </div>
                                        
                                        <div class="d-flex justify-content-between align-items-center">
                                            <div>
                                                <small class="text-muted">
                                                    <i class="fas fa-chalkboard-teacher me-1"></i>
                                                    <?php echo !empty($course['lecturer_name']) ? htmlspecialchars($course['lecturer_name']) : 'Not assigned'; ?>
                                                </small>
                                            </div>
                                            <div class="action-buttons">
                                                <button class="btn btn-sm btn-outline-primary">
                                                    <i class="fas fa-eye me-1"></i>View
                                                </button>
                                                <?php if ($role === 'lecturer' || $role === 'admin'): ?>
                                                    <button class="btn btn-sm btn-outline-success">
                                                        <i class="fas fa-tasks me-1"></i>Materials
                                                    </button>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Create Course Tab (Admin Only) -->
                <?php if ($role === 'admin'): ?>
                <div class="tab-pane fade" id="create" role="tabpanel">
                    <div class="course-card">
                        <h4 class="mb-4"><i class="fas fa-plus-circle me-2"></i>Create New Course</h4>
                        <form method="POST" action="">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Course Code</label>
                                    <input type="text" class="form-control" name="course_code" 
                                           placeholder="e.g., CS101" required>
                                    <small class="text-muted">Unique identifier for the course</small>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Course Name</label>
                                    <input type="text" class="form-control" name="course_name" 
                                           placeholder="e.g., Introduction to Programming" required>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <label class="form-label">Credits</label>
                                    <input type="number" class="form-control" name="credits" 
                                           value="3" min="1" max="10" required>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <label class="form-label">Semester</label>
                                    <select class="form-select" name="semester" required>
                                        <option value="1">Semester 1</option>
                                        <option value="2">Semester 2</option>
                                        <option value="3">Semester 3</option>
                                        <option value="4">Semester 4</option>
                                    </select>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Program</label>
                                    <select class="form-select" name="program_id">
                                        <option value="">Select Program</option>
                                        <?php foreach ($programs as $program): ?>
                                            <option value="<?php echo $program['id']; ?>">
                                                <?php echo htmlspecialchars($program['program_name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Lecturer</label>
                                    <select class="form-select" name="lecturer_id">
                                        <option value="">Assign Lecturer</option>
                                        <?php foreach ($lecturers as $lecturer): ?>
                                            <option value="<?php echo $lecturer['id']; ?>">
                                                <?php echo htmlspecialchars($lecturer['full_name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <button type="submit" name="create_course" class="btn btn-primary">
                                <i class="fas fa-save me-2"></i>Create Course
                            </button>
                        </form>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Edit Course Modal -->
    <div class="modal fade" id="editCourseModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Course</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="">
                    <div class="modal-body">
                        <input type="hidden" name="course_id" id="edit_course_id">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Course Code</label>
                                <input type="text" class="form-control" name="course_code" id="edit_course_code" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Course Name</label>
                                <input type="text" class="form-control" name="course_name" id="edit_course_name" required>
                            </div>
                            <div class="col-md-3 mb-3">
                                <label class="form-label">Credits</label>
                                <input type="number" class="form-control" name="credits" id="edit_credits" min="1" max="10" required>
                            </div>
                            <div class="col-md-3 mb-3">
                                <label class="form-label">Semester</label>
                                <select class="form-select" name="semester" id="edit_semester" required>
                                    <option value="1">Semester 1</option>
                                    <option value="2">Semester 2</option>
                                    <option value="3">Semester 3</option>
                                    <option value="4">Semester 4</option>
                                </select>
                            </div>
                            <?php if ($role === 'admin'): ?>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Program</label>
                                <select class="form-select" name="program_id" id="edit_program_id">
                                    <option value="">Select Program</option>
                                    <?php foreach ($programs as $program): ?>
                                        <option value="<?php echo $program['id']; ?>">
                                            <?php echo htmlspecialchars($program['program_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Lecturer</label>
                                <select class="form-select" name="lecturer_id" id="edit_lecturer_id">
                                    <option value="">Assign Lecturer</option>
                                    <?php foreach ($lecturers as $lecturer): ?>
                                        <option value="<?php echo $lecturer['id']; ?>">
                                            <?php echo htmlspecialchars($lecturer['full_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="update_course" class="btn btn-primary">Update Course</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Delete Course Modal (Admin Only) -->
    <?php if ($role === 'admin'): ?>
    <div class="modal fade" id="deleteCourseModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title text-danger">Delete Course</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="">
                    <div class="modal-body">
                        <input type="hidden" name="course_id" id="delete_course_id">
                        <div class="text-center">
                            <i class="fas fa-exclamation-triangle fa-3x text-warning mb-3"></i>
                            <h5>Are you sure you want to delete this course?</h5>
                            <p class="mb-2"><strong id="delete_course_code"></strong></p>
                            <p class="text-muted" id="delete_course_name"></p>
                            <p class="text-danger"><small>This action cannot be undone.</small></p>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="delete_course" class="btn btn-danger">Delete Course</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Edit Course Modal
            const editModal = document.getElementById('editCourseModal');
            if (editModal) {
                editModal.addEventListener('show.bs.modal', function(event) {
                    const button = event.relatedTarget;
                    const courseId = button.getAttribute('data-course-id');
                    const courseCode = button.getAttribute('data-course-code');
                    const courseName = button.getAttribute('data-course-name');
                    const credits = button.getAttribute('data-credits');
                    const programId = button.getAttribute('data-program-id');
                    const semester = button.getAttribute('data-semester');
                    const lecturerId = button.getAttribute('data-lecturer-id');
                    
                    document.getElementById('edit_course_id').value = courseId;
                    document.getElementById('edit_course_code').value = courseCode;
                    document.getElementById('edit_course_name').value = courseName;
                    document.getElementById('edit_credits').value = credits;
                    document.getElementById('edit_semester').value = semester;
                    
                    if (programId) {
                        document.getElementById('edit_program_id').value = programId;
                    }
                    if (lecturerId) {
                        document.getElementById('edit_lecturer_id').value = lecturerId;
                    }
                });
            }

            // Delete Course Modal
            const deleteModal = document.getElementById('deleteCourseModal');
            if (deleteModal) {
                deleteModal.addEventListener('show.bs.modal', function(event) {
                    const button = event.relatedTarget;
                    const courseId = button.getAttribute('data-course-id');
                    const courseCode = button.getAttribute('data-course-code');
                    const courseName = button.getAttribute('data-course-name');
                    
                    document.getElementById('delete_course_id').value = courseId;
                    document.getElementById('delete_course_code').textContent = courseCode;
                    document.getElementById('delete_course_name').textContent = courseName;
                });
            }
            
            // Tab persistence
            const triggerTabList = [].slice.call(document.querySelectorAll('#coursesTabs button'));
            triggerTabList.forEach(function (triggerEl) {
                const tabTrigger = new bootstrap.Tab(triggerEl);
                triggerEl.addEventListener('click', function (event) {
                    event.preventDefault();
                    tabTrigger.show();
                });
            });

            // Session check - redirect if session is lost
            setInterval(function() {
                fetch('includes/session_check.php')
                    .then(response => response.json())
                    .then(data => {
                        if (!data.logged_in) {
                            window.location.href = 'login.php';
                        }
                    })
                    .catch(() => {
                        console.log('Session check failed');
                    });
            }, 30000); // Check every 30 seconds
        });
    </script>
</body>
</html>