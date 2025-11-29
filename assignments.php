<?php
require_once 'includes/auth.php';
redirectIfNotLoggedIn();

$pdo = getDB();
$user_id = $_SESSION['user_id'];
$role = $_SESSION['role'];
$full_name = $_SESSION['full_name'] ?? 'User';

$assignments = [];
$student_assignments = [];
$courses = [];
$error = '';
$success = '';

// Get courses based on user role
try {
    if ($role === 'lecturer') {
        // Lecturers see courses they teach
        $courses_query = "
            SELECT c.*, p.program_name 
            FROM courses c 
            LEFT JOIN programs p ON c.program_id = p.id 
            WHERE c.lecturer_id = ? 
            ORDER BY c.course_code
        ";
        $stmt = $pdo->prepare($courses_query);
        $stmt->execute([$user_id]);
        $courses = $stmt->fetchAll();
    } elseif ($role === 'student') {
        // Students see courses they're registered for
        $courses_query = "
            SELECT c.*, p.program_name 
            FROM student_courses sc 
            JOIN courses c ON sc.course_id = c.id 
            LEFT JOIN programs p ON c.program_id = p.id 
            WHERE sc.student_id = ? AND sc.status = 'registered' 
            ORDER BY c.course_code
        ";
        $stmt = $pdo->prepare($courses_query);
        $stmt->execute([$user_id]);
        $courses = $stmt->fetchAll();
    } else {
        // Admin sees all courses
        $courses_query = "
            SELECT c.*, p.program_name 
            FROM courses c 
            LEFT JOIN programs p ON c.program_id = p.id 
            ORDER BY c.course_code
        ";
        $stmt = $pdo->query($courses_query);
        $courses = $stmt->fetchAll();
    }
} catch (Exception $e) {
    $error = "Failed to load courses: " . $e->getMessage();
}

// Get assignments based on user role and selected course
$selected_course_id = $_GET['course_id'] ?? 0;
try {
    if ($selected_course_id > 0) {
        // Check if user has access to this course
        $access_check = true;
        if ($role === 'lecturer') {
            $check_stmt = $pdo->prepare("SELECT id FROM courses WHERE id = ? AND lecturer_id = ?");
            $check_stmt->execute([$selected_course_id, $user_id]);
            $access_check = (bool)$check_stmt->fetch();
        } elseif ($role === 'student') {
            $check_stmt = $pdo->prepare("SELECT id FROM student_courses WHERE course_id = ? AND student_id = ? AND status = 'registered'");
            $check_stmt->execute([$selected_course_id, $user_id]);
            $access_check = (bool)$check_stmt->fetch();
        }
        
        if ($access_check) {
            // Get assignments for the selected course
            if ($role === 'student') {
                $assignments_query = "
                    SELECT a.*, c.course_code, c.course_name, u.full_name as teacher_name,
                    sa.id as submission_id, sa.submission_date, sa.file_path as submission_file,
                    sa.marks_obtained, sa.feedback, sa.status as submission_status
                    FROM assignments a
                    JOIN courses c ON a.course_id = c.id
                    JOIN users u ON a.teacher_id = u.id
                    LEFT JOIN student_assignments sa ON a.id = sa.assignment_id AND sa.student_id = ?
                    WHERE a.course_id = ?
                    ORDER BY a.due_date DESC
                ";
                $stmt = $pdo->prepare($assignments_query);
                $stmt->execute([$user_id, $selected_course_id]);
                $assignments = $stmt->fetchAll();
            } else {
                $assignments_query = "
                    SELECT a.*, c.course_code, c.course_name, u.full_name as teacher_name,
                    COUNT(sa.id) as submission_count,
                    COUNT(CASE WHEN sa.status = 'graded' THEN 1 END) as graded_count
                    FROM assignments a
                    JOIN courses c ON a.course_id = c.id
                    JOIN users u ON a.teacher_id = u.id
                    LEFT JOIN student_assignments sa ON a.id = sa.assignment_id
                    WHERE a.course_id = ?
                    GROUP BY a.id
                    ORDER BY a.due_date DESC
                ";
                $stmt = $pdo->prepare($assignments_query);
                $stmt->execute([$selected_course_id]);
                $assignments = $stmt->fetchAll();
            }
        } else {
            $error = "You don't have access to assignments for this course.";
        }
    } else {
        // Show assignments from all accessible courses
        if ($role === 'student') {
            $assignments_query = "
                SELECT a.*, c.course_code, c.course_name, u.full_name as teacher_name,
                sa.id as submission_id, sa.submission_date, sa.file_path as submission_file,
                sa.marks_obtained, sa.feedback, sa.status as submission_status
                FROM assignments a
                JOIN courses c ON a.course_id = c.id
                JOIN student_courses sc ON c.id = sc.course_id
                JOIN users u ON a.teacher_id = u.id
                LEFT JOIN student_assignments sa ON a.id = sa.assignment_id AND sa.student_id = ?
                WHERE sc.student_id = ? AND sc.status = 'registered'
                ORDER BY a.due_date DESC
                LIMIT 20
            ";
            $stmt = $pdo->prepare($assignments_query);
            $stmt->execute([$user_id, $user_id]);
            $assignments = $stmt->fetchAll();
        } elseif ($role === 'lecturer') {
            $assignments_query = "
                SELECT a.*, c.course_code, c.course_name, u.full_name as teacher_name,
                COUNT(sa.id) as submission_count,
                COUNT(CASE WHEN sa.status = 'graded' THEN 1 END) as graded_count
                FROM assignments a
                JOIN courses c ON a.course_id = c.id
                JOIN users u ON a.teacher_id = u.id
                LEFT JOIN student_assignments sa ON a.id = sa.assignment_id
                WHERE c.lecturer_id = ?
                GROUP BY a.id
                ORDER BY a.due_date DESC
                LIMIT 20
            ";
            $stmt = $pdo->prepare($assignments_query);
            $stmt->execute([$user_id]);
            $assignments = $stmt->fetchAll();
        } else {
            $assignments_query = "
                SELECT a.*, c.course_code, c.course_name, u.full_name as teacher_name,
                COUNT(sa.id) as submission_count,
                COUNT(CASE WHEN sa.status = 'graded' THEN 1 END) as graded_count
                FROM assignments a
                JOIN courses c ON a.course_id = c.id
                JOIN users u ON a.teacher_id = u.id
                LEFT JOIN student_assignments sa ON a.id = sa.assignment_id
                GROUP BY a.id
                ORDER BY a.due_date DESC
                LIMIT 20
            ";
            $stmt = $pdo->query($assignments_query);
            $assignments = $stmt->fetchAll();
        }
    }
} catch (Exception $e) {
    $error = "Failed to load assignments: " . $e->getMessage();
}

// Handle assignment creation (lecturers and admin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_assignment']) && in_array($role, ['lecturer', 'admin'])) {
    $course_id = intval($_POST['course_id'] ?? 0);
    $assignment_name = trim($_POST['assignment_name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $max_grade = floatval($_POST['max_grade'] ?? 100);
    $due_date = $_POST['due_date'] ?? '';
    
    if (empty($course_id) || empty($assignment_name) || empty($due_date)) {
        $error = "Course, assignment name, and due date are required.";
    } else {
        // Check if user has permission to create assignment for this course
        $can_create = false;
        if ($role === 'admin') {
            $can_create = true;
        } elseif ($role === 'lecturer') {
            $check_stmt = $pdo->prepare("SELECT id FROM courses WHERE id = ? AND lecturer_id = ?");
            $check_stmt->execute([$course_id, $user_id]);
            $can_create = (bool)$check_stmt->fetch();
        }
        
        if (!$can_create) {
            $error = "You don't have permission to create assignments for this course.";
        } else {
            try {
                // Get all students in the course
                $students_stmt = $pdo->prepare("
                    SELECT student_id FROM student_courses 
                    WHERE course_id = ? AND status = 'registered'
                ");
                $students_stmt->execute([$course_id]);
                $students = $students_stmt->fetchAll();
                
                // Insert assignment
                $insert_stmt = $pdo->prepare("
                    INSERT INTO assignments (assignment_name, course_id, teacher_id, max_grade, due_date, description)
                    VALUES (?, ?, ?, ?, ?, ?)
                ");
                $insert_stmt->execute([$assignment_name, $course_id, $user_id, $max_grade, $due_date, $description]);
                $assignment_id = $pdo->lastInsertId();
                
                // Create student assignment records for all enrolled students
                foreach ($students as $student) {
                    $student_assignment_stmt = $pdo->prepare("
                        INSERT INTO student_assignments (assignment_id, student_id, status)
                        VALUES (?, ?, 'not_submitted')
                    ");
                    $student_assignment_stmt->execute([$assignment_id, $student['student_id']]);
                }
                
                // Log activity
                $course_info = $pdo->prepare("SELECT course_code FROM courses WHERE id = ?");
                $course_info->execute([$course_id]);
                $course = $course_info->fetch();
                
                $activity_stmt = $pdo->prepare("
                    INSERT INTO activities (description, user_id, activity_type) 
                    VALUES (?, ?, 'assignment')
                ");
                $activity_stmt->execute(["New assignment created: $assignment_name for {$course['course_code']}", $user_id]);
                
                $success = "Assignment created successfully!";
                
                // Refresh assignments list
                if ($selected_course_id > 0) {
                    if ($role === 'student') {
                        $stmt = $pdo->prepare($assignments_query);
                        $stmt->execute([$user_id, $selected_course_id]);
                    } else {
                        $stmt = $pdo->prepare($assignments_query);
                        $stmt->execute([$selected_course_id]);
                    }
                    $assignments = $stmt->fetchAll();
                }
                
            } catch (Exception $e) {
                $error = "Failed to create assignment: " . $e->getMessage();
            }
        }
    }
}

// Handle assignment submission (students only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_assignment']) && $role === 'student') {
    $assignment_id = intval($_POST['assignment_id'] ?? 0);
    
    if ($assignment_id <= 0) {
        $error = "Invalid assignment selection.";
    } else {
        // Check if student has access to this assignment
        $check_stmt = $pdo->prepare("
            SELECT a.id FROM assignments a
            JOIN student_courses sc ON a.course_id = sc.course_id
            WHERE a.id = ? AND sc.student_id = ? AND sc.status = 'registered'
        ");
        $check_stmt->execute([$assignment_id, $user_id]);
        
        if (!$check_stmt->fetch()) {
            $error = "You don't have access to this assignment.";
        } elseif (!isset($_FILES['submission_file']) || $_FILES['submission_file']['error'] !== UPLOAD_ERR_OK) {
            $error = "Please select a valid file to submit.";
        } else {
            $file = $_FILES['submission_file'];
            $allowed_types = ['pdf', 'doc', 'docx', 'txt', 'zip'];
            $file_extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            
            if (!in_array($file_extension, $allowed_types)) {
                $error = "File type not allowed. Allowed types: " . implode(', ', $allowed_types);
            } elseif ($file['size'] > 5 * 1024 * 1024) { // 5MB limit
                $error = "File size too large. Maximum size is 5MB.";
            } else {
                try {
                    // Create uploads directory if it doesn't exist
                    $upload_dir = 'uploads/assignments/';
                    if (!is_dir($upload_dir)) {
                        mkdir($upload_dir, 0755, true);
                    }
                    
                    // Generate unique filename
                    $filename = uniqid() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $file['name']);
                    $file_path = $upload_dir . $filename;
                    
                    if (move_uploaded_file($file['tmp_name'], $file_path)) {
                        // Update student assignment record
                        $update_stmt = $pdo->prepare("
                            UPDATE student_assignments 
                            SET submission_date = NOW(), file_path = ?, status = 'submitted'
                            WHERE assignment_id = ? AND student_id = ?
                        ");
                        $update_stmt->execute([$file_path, $assignment_id, $user_id]);
                        
                        // Log activity
                        $assignment_info = $pdo->prepare("SELECT assignment_name FROM assignments WHERE id = ?");
                        $assignment_info->execute([$assignment_id]);
                        $assignment = $assignment_info->fetch();
                        
                        $activity_stmt = $pdo->prepare("
                            INSERT INTO activities (description, user_id, activity_type) 
                            VALUES (?, ?, 'assignment')
                        ");
                        $activity_stmt->execute(["Assignment submitted: {$assignment['assignment_name']}", $user_id]);
                        
                        $success = "Assignment submitted successfully!";
                        
                        // Refresh assignments list
                        if ($selected_course_id > 0) {
                            $stmt = $pdo->prepare($assignments_query);
                            $stmt->execute([$user_id, $selected_course_id]);
                            $assignments = $stmt->fetchAll();
                        }
                    } else {
                        $error = "Failed to upload file. Please try again.";
                    }
                } catch (Exception $e) {
                    $error = "Failed to submit assignment: " . $e->getMessage();
                }
            }
        }
    }
}

// Handle assignment grading (lecturers and admin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['grade_assignment']) && in_array($role, ['lecturer', 'admin'])) {
    $submission_id = intval($_POST['submission_id'] ?? 0);
    $marks_obtained = floatval($_POST['marks_obtained'] ?? 0);
    $feedback = trim($_POST['feedback'] ?? '');
    
    if ($submission_id <= 0) {
        $error = "Invalid submission selection.";
    } else {
        try {
            // Check if user has permission to grade this submission
            $can_grade = false;
            if ($role === 'admin') {
                $can_grade = true;
            } elseif ($role === 'lecturer') {
                $check_stmt = $pdo->prepare("
                    SELECT sa.id FROM student_assignments sa
                    JOIN assignments a ON sa.assignment_id = a.id
                    JOIN courses c ON a.course_id = c.id
                    WHERE sa.id = ? AND c.lecturer_id = ?
                ");
                $check_stmt->execute([$submission_id, $user_id]);
                $can_grade = (bool)$check_stmt->fetch();
            }
            
            if (!$can_grade) {
                $error = "You don't have permission to grade this submission.";
            } else {
                // Update grade and feedback
                $update_stmt = $pdo->prepare("
                    UPDATE student_assignments 
                    SET marks_obtained = ?, feedback = ?, status = 'graded', graded_at = NOW()
                    WHERE id = ?
                ");
                $update_stmt->execute([$marks_obtained, $feedback, $submission_id]);
                
                // Log activity
                $submission_info = $pdo->prepare("
                    SELECT a.assignment_name, u.full_name as student_name 
                    FROM student_assignments sa
                    JOIN assignments a ON sa.assignment_id = a.id
                    JOIN users u ON sa.student_id = u.id
                    WHERE sa.id = ?
                ");
                $submission_info->execute([$submission_id]);
                $submission = $submission_info->fetch();
                
                $activity_stmt = $pdo->prepare("
                    INSERT INTO activities (description, user_id, activity_type) 
                    VALUES (?, ?, 'assignment')
                ");
                $activity_stmt->execute(["Assignment graded: {$submission['assignment_name']} for {$submission['student_name']}", $user_id]);
                
                $success = "Assignment graded successfully!";
            }
        } catch (Exception $e) {
            $error = "Failed to grade assignment: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Assignments - HackBridge School</title>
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
        
        .assignments-container {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            margin: 20px;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }
        
        .assignments-header {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
            padding: 2rem 0;
            margin-bottom: 2rem;
        }
        
        .assignment-card {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
            border: none;
            transition: transform 0.3s;
        }
        
        .assignment-card:hover {
            transform: translateY(-5px);
        }
        
        .assignment-status {
            padding: 0.3rem 0.8rem;
            border-radius: 20px;
            font-size: 0.9rem;
            font-weight: 600;
        }
        
        .status-not-submitted { background: #e74c3c; color: white; }
        .status-submitted { background: #f39c12; color: white; }
        .status-graded { background: #27ae60; color: white; }
        
        .due-date {
            font-weight: 600;
        }
        
        .due-date.overdue {
            color: #e74c3c;
        }
        
        .due-date.upcoming {
            color: #f39c12;
        }
        
        .due-date.future {
            color: #27ae60;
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
        
        .user-welcome {
            background: rgba(255, 255, 255, 0.1);
            padding: 0.5rem 1rem;
            border-radius: 10px;
            margin-left: 1rem;
        }
        
        .empty-state {
            text-align: center;
            padding: 3rem 1rem;
            color: #6c757d;
        }
        
        .grade-badge {
            background: var(--primary);
            color: white;
            padding: 0.3rem 0.8rem;
            border-radius: 20px;
            font-size: 0.9rem;
            font-weight: 600;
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
                <?php if (in_array($role, ['admin', 'lecturer'])): ?>
                    <a class="nav-link" href="courses.php">
                        <i class="fas fa-book me-1"></i>Courses
                    </a>
                <?php endif; ?>
                <?php if ($role === 'student'): ?>
                    <a class="nav-link" href="course_registration.php">
                        <i class="fas fa-clipboard-list me-1"></i>Registration
                    </a>
                <?php endif; ?>
                <a class="nav-link" href="materials.php">
                    <i class="fas fa-file-alt me-1"></i>Materials
                </a>
                <a class="nav-link active" href="assignments.php">
                    <i class="fas fa-tasks me-1"></i>Assignments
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
    
    <div class="assignments-container">
        <div class="assignments-header">
            <div class="container">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h1 class="h2 mb-2">
                            <i class="fas fa-tasks me-2"></i>
                            Assignments
                        </h1>
                        <p class="mb-0">
                            <?php echo $role === 'student' ? 'View and submit your assignments' : 'Create and manage assignments'; ?>
                        </p>
                    </div>
                    <div class="col-md-4 text-md-end">
                        <span class="badge bg-light text-dark">
                            <i class="fas fa-clipboard-list me-1"></i>
                            <?php echo count($assignments); ?> Assignments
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

            <!-- Course Filter -->
            <div class="card mb-4">
                <div class="card-body">
                    <h5 class="card-title">
                        <i class="fas fa-filter me-2"></i>Filter by Course
                    </h5>
                    <form method="GET" action="" class="row g-3 align-items-end">
                        <div class="col-md-6">
                            <label class="form-label">Select Course</label>
                            <select class="form-select" name="course_id" onchange="this.form.submit()">
                                <option value="0">All Accessible Courses</option>
                                <?php foreach ($courses as $course): ?>
                                    <option value="<?php echo $course['id']; ?>" 
                                        <?php echo $selected_course_id == $course['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($course['course_code'] . ' - ' . $course['course_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <?php if ($selected_course_id > 0): ?>
                                <a href="assignments.php" class="btn btn-outline-secondary">
                                    <i class="fas fa-times me-2"></i>Clear Filter
                                </a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Quick Stats -->
            <div class="row mb-4">
                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="stats-card">
                        <i class="fas fa-tasks fa-2x text-primary mb-2"></i>
                        <h4><?php echo count($assignments); ?></h4>
                        <p class="mb-0">Total Assignments</p>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="stats-card">
                        <i class="fas fa-book fa-2x text-success mb-2"></i>
                        <h4><?php echo count($courses); ?></h4>
                        <p class="mb-0">Accessible Courses</p>
                    </div>
                </div>
                <?php if ($role === 'student'): ?>
                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="stats-card">
                        <i class="fas fa-check-circle fa-2x text-info mb-2"></i>
                        <h4><?php echo count(array_filter($assignments, fn($a) => $a['submission_status'] === 'submitted' || $a['submission_status'] === 'graded')); ?></h4>
                        <p class="mb-0">Submitted</p>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="stats-card">
                        <i class="fas fa-graduation-cap fa-2x text-warning mb-2"></i>
                        <h4><?php echo count(array_filter($assignments, fn($a) => $a['submission_status'] === 'graded')); ?></h4>
                        <p class="mb-0">Graded</p>
                    </div>
                </div>
                <?php elseif (in_array($role, ['lecturer', 'admin'])): ?>
                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="stats-card">
                        <i class="fas fa-paper-plane fa-2x text-info mb-2"></i>
                        <h4><?php echo array_sum(array_column($assignments, 'submission_count')); ?></h4>
                        <p class="mb-0">Total Submissions</p>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="stats-card">
                        <i class="fas fa-check-double fa-2x text-warning mb-2"></i>
                        <h4><?php echo array_sum(array_column($assignments, 'graded_count')); ?></h4>
                        <p class="mb-0">Graded</p>
                    </div>
                </div>
                <?php endif; ?>
            </div>

            <ul class="nav nav-tabs mb-4" id="assignmentsTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="browse-tab" data-bs-toggle="tab" data-bs-target="#browse" type="button" role="tab">
                        <i class="fas fa-list me-2"></i>Browse Assignments
                    </button>
                </li>
                <?php if (in_array($role, ['lecturer', 'admin'])): ?>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="create-tab" data-bs-toggle="tab" data-bs-target="#create" type="button" role="tab">
                        <i class="fas fa-plus me-2"></i>Create Assignment
                    </button>
                </li>
                <?php endif; ?>
            </ul>

            <div class="tab-content" id="assignmentsTabsContent">
                <!-- Browse Assignments Tab -->
                <div class="tab-pane fade show active" id="browse" role="tabpanel">
                    <?php if (empty($assignments)): ?>
                        <div class="empty-state">
                            <i class="fas fa-tasks fa-4x text-muted mb-3"></i>
                            <h4 class="text-muted">No Assignments Found</h4>
                            <p class="text-muted">
                                <?php if ($selected_course_id > 0): ?>
                                    No assignments available for this course yet.
                                <?php else: ?>
                                    No assignments available in your accessible courses.
                                <?php endif; ?>
                            </p>
                            <?php if (in_array($role, ['lecturer', 'admin'])): ?>
                                <a href="#create" class="btn btn-primary" data-bs-toggle="tab">
                                    <i class="fas fa-plus me-2"></i>Create First Assignment
                                </a>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="row">
                            <?php foreach ($assignments as $assignment): ?>
                                <div class="col-lg-6 mb-4">
                                    <div class="assignment-card">
                                        <div class="d-flex justify-content-between align-items-start mb-3">
                                            <div>
                                                <h5 class="mb-1"><?php echo htmlspecialchars($assignment['assignment_name']); ?></h5>
                                                <span class="badge bg-primary"><?php echo htmlspecialchars($assignment['course_code']); ?></span>
                                            </div>
                                            <div class="text-end">
                                                <?php if ($role === 'student'): ?>
                                                    <span class="assignment-status status-<?php echo str_replace('_', '-', $assignment['submission_status']); ?>">
                                                        <?php echo ucfirst(str_replace('_', ' ', $assignment['submission_status'])); ?>
                                                    </span>
                                                <?php else: ?>
                                                    <span class="badge bg-info">
                                                        <?php echo $assignment['submission_count']; ?> Submissions
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        
                                        <?php if (!empty($assignment['description'])): ?>
                                            <p class="text-muted mb-3"><?php echo htmlspecialchars($assignment['description']); ?></p>
                                        <?php endif; ?>
                                        
                                        <div class="mb-3">
                                            <div class="row">
                                                <div class="col-md-6">
                                                    <small class="text-muted">
                                                        <i class="fas fa-chalkboard-teacher me-1"></i>
                                                        <?php echo htmlspecialchars($assignment['teacher_name']); ?>
                                                    </small>
                                                </div>
                                                <div class="col-md-6">
                                                    <small class="text-muted">
                                                        <i class="fas fa-weight-hanging me-1"></i>
                                                        Max Grade: <?php echo $assignment['max_grade']; ?>
                                                    </small>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <div class="d-flex justify-content-between align-items-center mb-3">
                                            <div>
                                                <?php
                                                $due_date = new DateTime($assignment['due_date']);
                                                $now = new DateTime();
                                                $interval = $now->diff($due_date);
                                                $days = $interval->days;
                                                $due_class = 'future';
                                                
                                                if ($due_date < $now) {
                                                    $due_class = 'overdue';
                                                    $due_text = 'Overdue';
                                                } elseif ($days <= 3) {
                                                    $due_class = 'upcoming';
                                                    $due_text = "Due in $days day" . ($days > 1 ? 's' : '');
                                                } else {
                                                    $due_text = "Due in $days days";
                                                }
                                                ?>
                                                <span class="due-date <?php echo $due_class; ?>">
                                                    <i class="fas fa-calendar-alt me-1"></i>
                                                    <?php echo $due_text; ?> (<?php echo $due_date->format('M j, Y'); ?>)
                                                </span>
                                            </div>
                                            <?php if ($role === 'student' && $assignment['submission_status'] === 'graded'): ?>
                                                <span class="grade-badge">
                                                    Grade: <?php echo $assignment['marks_obtained']; ?>/<?php echo $assignment['max_grade']; ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                        
                                        <div class="d-flex justify-content-between align-items-center">
                                            <div>
                                                <?php if ($role === 'student' && $assignment['submission_status'] === 'not_submitted'): ?>
                                                    <small class="text-danger">
                                                        <i class="fas fa-exclamation-triangle me-1"></i>
                                                        Not submitted
                                                    </small>
                                                <?php elseif ($role === 'student' && $assignment['submission_status'] === 'submitted'): ?>
                                                    <small class="text-success">
                                                        <i class="fas fa-check me-1"></i>
                                                        Submitted on <?php echo date('M j, Y', strtotime($assignment['submission_date'])); ?>
                                                    </small>
                                                <?php elseif ($role === 'student' && $assignment['submission_status'] === 'graded'): ?>
                                                    <small class="text-info">
                                                        <i class="fas fa-star me-1"></i>
                                                        Graded on <?php echo date('M j, Y', strtotime($assignment['submission_date'])); ?>
                                                    </small>
                                                <?php endif; ?>
                                            </div>
                                            <div>
                                                <?php if ($role === 'student' && $assignment['submission_status'] === 'not_submitted'): ?>
                                                    <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#submitAssignmentModal"
                                                            data-assignment-id="<?php echo $assignment['id']; ?>"
                                                            data-assignment-name="<?php echo htmlspecialchars($assignment['assignment_name']); ?>">
                                                        <i class="fas fa-paper-plane me-1"></i>Submit
                                                    </button>
                                                <?php elseif ($role === 'student' && $assignment['submission_status'] === 'submitted'): ?>
                                                    <a href="<?php echo htmlspecialchars($assignment['submission_file']); ?>" 
                                                       class="btn btn-outline-primary btn-sm" target="_blank" download>
                                                        <i class="fas fa-download me-1"></i>Download
                                                    </a>
                                                <?php elseif ($role === 'student' && $assignment['submission_status'] === 'graded'): ?>
                                                    <button class="btn btn-outline-info btn-sm" data-bs-toggle="modal" data-bs-target="#viewFeedbackModal"
                                                            data-assignment-name="<?php echo htmlspecialchars($assignment['assignment_name']); ?>"
                                                            data-marks-obtained="<?php echo $assignment['marks_obtained']; ?>"
                                                            data-max-grade="<?php echo $assignment['max_grade']; ?>"
                                                            data-feedback="<?php echo htmlspecialchars($assignment['feedback'] ?? 'No feedback provided.'); ?>">
                                                        <i class="fas fa-comment me-1"></i>Feedback
                                                    </button>
                                                <?php endif; ?>
                                                
                                                <?php if (in_array($role, ['lecturer', 'admin'])): ?>
                                                    <button class="btn btn-outline-secondary btn-sm">
                                                        <i class="fas fa-eye me-1"></i>View Submissions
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

                <!-- Create Assignment Tab (Lecturers and Admin Only) -->
                <?php if (in_array($role, ['lecturer', 'admin'])): ?>
                <div class="tab-pane fade" id="create" role="tabpanel">
                    <div class="card">
                        <div class="card-body">
                            <h4 class="mb-4"><i class="fas fa-plus-circle me-2"></i>Create New Assignment</h4>
                            <form method="POST" action="">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Select Course</label>
                                        <select class="form-select" name="course_id" required>
                                            <option value="">Choose a course...</option>
                                            <?php foreach ($courses as $course): ?>
                                                <option value="<?php echo $course['id']; ?>">
                                                    <?php echo htmlspecialchars($course['course_code'] . ' - ' . $course['course_name']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Assignment Name</label>
                                        <input type="text" class="form-control" name="assignment_name" 
                                               placeholder="e.g., Programming Assignment 1" required>
                                    </div>
                                    <div class="col-12 mb-3">
                                        <label class="form-label">Description</label>
                                        <textarea class="form-control" name="description" rows="4" 
                                                  placeholder="Provide detailed instructions for the assignment..."></textarea>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Maximum Grade</label>
                                        <input type="number" class="form-control" name="max_grade" 
                                               value="100" min="1" max="1000" step="0.5" required>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Due Date</label>
                                        <input type="date" class="form-control" name="due_date" 
                                               min="<?php echo date('Y-m-d'); ?>" required>
                                    </div>
                                </div>
                                <button type="submit" name="create_assignment" class="btn btn-primary">
                                    <i class="fas fa-save me-2"></i>Create Assignment
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Submit Assignment Modal (Students Only) -->
    <?php if ($role === 'student'): ?>
    <div class="modal fade" id="submitAssignmentModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Submit Assignment</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="" enctype="multipart/form-data">
                    <div class="modal-body">
                        <input type="hidden" name="assignment_id" id="submit_assignment_id">
                        <div class="mb-3">
                            <label class="form-label">Assignment</label>
                            <p class="form-control-plaintext" id="submit_assignment_name"></p>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Upload File</label>
                            <input type="file" class="form-control" name="submission_file" 
                                   accept=".pdf,.doc,.docx,.txt,.zip" required>
                            <small class="text-muted">
                                Allowed file types: PDF, DOC, DOCX, TXT, ZIP (Max: 5MB)
                            </small>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="submit_assignment" class="btn btn-primary">Submit Assignment</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- View Feedback Modal (Students Only) -->
    <?php if ($role === 'student'): ?>
    <div class="modal fade" id="viewFeedbackModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Assignment Feedback</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Assignment</label>
                        <p class="form-control-plaintext fw-bold" id="feedback_assignment_name"></p>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Grade</label>
                        <p class="form-control-plaintext">
                            <span class="grade-badge" id="feedback_grade"></span>
                        </p>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Instructor Feedback</label>
                        <div class="border rounded p-3 bg-light" id="feedback_content"></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Submit Assignment Modal
            const submitModal = document.getElementById('submitAssignmentModal');
            if (submitModal) {
                submitModal.addEventListener('show.bs.modal', function(event) {
                    const button = event.relatedTarget;
                    const assignmentId = button.getAttribute('data-assignment-id');
                    const assignmentName = button.getAttribute('data-assignment-name');
                    
                    document.getElementById('submit_assignment_id').value = assignmentId;
                    document.getElementById('submit_assignment_name').textContent = assignmentName;
                });
            }

            // View Feedback Modal
            const feedbackModal = document.getElementById('viewFeedbackModal');
            if (feedbackModal) {
                feedbackModal.addEventListener('show.bs.modal', function(event) {
                    const button = event.relatedTarget;
                    const assignmentName = button.getAttribute('data-assignment-name');
                    const marksObtained = button.getAttribute('data-marks-obtained');
                    const maxGrade = button.getAttribute('data-max-grade');
                    const feedback = button.getAttribute('data-feedback');
                    
                    document.getElementById('feedback_assignment_name').textContent = assignmentName;
                    document.getElementById('feedback_grade').textContent = `${marksObtained}/${maxGrade}`;
                    document.getElementById('feedback_content').textContent = feedback;
                });
            }
            
            // Tab persistence
            const triggerTabList = [].slice.call(document.querySelectorAll('#assignmentsTabs button'));
            triggerTabList.forEach(function (triggerEl) {
                const tabTrigger = new bootstrap.Tab(triggerEl);
                triggerEl.addEventListener('click', function (event) {
                    event.preventDefault();
                    tabTrigger.show();
                });
            });

            // File input validation
            const fileInput = document.querySelector('input[name="submission_file"]');
            if (fileInput) {
                fileInput.addEventListener('change', function() {
                    const file = this.files[0];
                    if (file) {
                        const fileSize = (file.size / (1024 * 1024)).toFixed(2);
                        if (fileSize > 5) {
                            alert('File size exceeds 5MB limit. Please choose a smaller file.');
                            this.value = '';
                        }
                    }
                });
            }

            // Due date validation
            const dueDateInput = document.querySelector('input[name="due_date"]');
            if (dueDateInput) {
                // Set min date to today
                const today = new Date().toISOString().split('T')[0];
                dueDateInput.min = today;
            }
        });
    </script>
</body>
</html>