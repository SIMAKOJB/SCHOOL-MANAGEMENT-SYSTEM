<?php
require_once 'includes/auth.php';
redirectIfNotLoggedIn();

$pdo = getDB();
$user_id = $_SESSION['user_id'];
$role = $_SESSION['role'];
$full_name = $_SESSION['full_name'] ?? 'User';

$results = [];
$courses = [];
$students = [];
$error = '';
$success = '';

// Get data based on user role
try {
    if ($role === 'student') {
        // Students see their own results
        $results_query = "
            SELECT g.*, c.course_code, c.course_name, c.credits, u.full_name as lecturer_name,
                   (g.score / g.maximum_score * 100) as percentage,
                   CASE 
                     WHEN (g.score / g.maximum_score * 100) >= 70 THEN 'A'
                     WHEN (g.score / g.maximum_score * 100) >= 60 THEN 'B'
                     WHEN (g.score / g.maximum_score * 100) >= 50 THEN 'C'
                     WHEN (g.score / g.maximum_score * 100) >= 40 THEN 'D'
                     ELSE 'F'
                   END as grade_letter
            FROM grades g
            JOIN courses c ON g.course_id = c.id
            JOIN users u ON g.lecturer_id = u.id
            WHERE g.student_id = ?
            ORDER BY g.grade_date DESC, c.course_code
        ";
        $stmt = $pdo->prepare($results_query);
        $stmt->execute([$user_id]);
        $results = $stmt->fetchAll();
        
        // Get student's courses for filter
        $courses_query = "
            SELECT c.* 
            FROM student_courses sc 
            JOIN courses c ON sc.course_id = c.id 
            WHERE sc.student_id = ? AND sc.status = 'registered' 
            ORDER BY c.course_code
        ";
        $stmt = $pdo->prepare($courses_query);
        $stmt->execute([$user_id]);
        $courses = $stmt->fetchAll();
        
    } elseif ($role === 'lecturer') {
        // Lecturers see results for courses they teach
        $results_query = "
            SELECT g.*, c.course_code, c.course_name, c.credits, 
                   u.full_name as student_name, u.email as student_email,
                   (g.score / g.maximum_score * 100) as percentage,
                   CASE 
                     WHEN (g.score / g.maximum_score * 100) >= 70 THEN 'A'
                     WHEN (g.score / g.maximum_score * 100) >= 60 THEN 'B'
                     WHEN (g.score / g.maximum_score * 100) >= 50 THEN 'C'
                     WHEN (g.score / g.maximum_score * 100) >= 40 THEN 'D'
                     ELSE 'F'
                   END as grade_letter
            FROM grades g
            JOIN courses c ON g.course_id = c.id
            JOIN users u ON g.student_id = u.id
            WHERE c.lecturer_id = ?
            ORDER BY c.course_code, u.full_name, g.grade_date DESC
        ";
        $stmt = $pdo->prepare($results_query);
        $stmt->execute([$user_id]);
        $results = $stmt->fetchAll();
        
        // Get lecturer's courses for filter
        $courses_query = "
            SELECT c.* 
            FROM courses c 
            WHERE c.lecturer_id = ? 
            ORDER BY c.course_code
        ";
        $stmt = $pdo->prepare($courses_query);
        $stmt->execute([$user_id]);
        $courses = $stmt->fetchAll();
        
        // Get students for the courses they teach
        $students_query = "
            SELECT DISTINCT u.id, u.full_name, u.email
            FROM users u
            JOIN student_courses sc ON u.id = sc.student_id
            JOIN courses c ON sc.course_id = c.id
            WHERE c.lecturer_id = ? AND u.role = 'student'
            ORDER BY u.full_name
        ";
        $stmt = $pdo->prepare($students_query);
        $stmt->execute([$user_id]);
        $students = $stmt->fetchAll();
        
    } else {
        // Admin sees all results
        $results_query = "
            SELECT g.*, c.course_code, c.course_name, c.credits, 
                   u_student.full_name as student_name, u_student.email as student_email,
                   u_lecturer.full_name as lecturer_name,
                   (g.score / g.maximum_score * 100) as percentage,
                   CASE 
                     WHEN (g.score / g.maximum_score * 100) >= 70 THEN 'A'
                     WHEN (g.score / g.maximum_score * 100) >= 60 THEN 'B'
                     WHEN (g.score / g.maximum_score * 100) >= 50 THEN 'C'
                     WHEN (g.score / g.maximum_score * 100) >= 40 THEN 'D'
                     ELSE 'F'
                   END as grade_letter
            FROM grades g
            JOIN courses c ON g.course_id = c.id
            JOIN users u_student ON g.student_id = u_student.id
            LEFT JOIN users u_lecturer ON g.lecturer_id = u_lecturer.id
            ORDER BY c.course_code, u_student.full_name, g.grade_date DESC
        ";
        $stmt = $pdo->query($results_query);
        $results = $stmt->fetchAll();
        
        // Get all courses for filter
        $courses_query = "SELECT * FROM courses ORDER BY course_code";
        $stmt = $pdo->query($courses_query);
        $courses = $stmt->fetchAll();
        
        // Get all students for filter
        $students_query = "SELECT id, full_name, email FROM users WHERE role = 'student' ORDER BY full_name";
        $stmt = $pdo->query($students_query);
        $students = $stmt->fetchAll();
    }
} catch (Exception $e) {
    $error = "Failed to load results: " . $e->getMessage();
}

// Apply filters if selected
$selected_course_id = $_GET['course_id'] ?? 0;
$selected_student_id = $_GET['student_id'] ?? 0;
$selected_grade_type = $_GET['grade_type'] ?? '';

if ($selected_course_id > 0) {
    $results = array_filter($results, function($result) use ($selected_course_id) {
        return $result['course_id'] == $selected_course_id;
    });
}

if ($selected_student_id > 0) {
    $results = array_filter($results, function($result) use ($selected_student_id) {
        return $result['student_id'] == $selected_student_id;
    });
}

if ($selected_grade_type) {
    $results = array_filter($results, function($result) use ($selected_grade_type) {
        return $result['grade_type'] == $selected_grade_type;
    });
}

// Handle grade entry (lecturers and admin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_grade']) && in_array($role, ['lecturer', 'admin'])) {
    $student_id = intval($_POST['student_id'] ?? 0);
    $course_id = intval($_POST['course_id'] ?? 0);
    $grade_type = $_POST['grade_type'] ?? '';
    $score = floatval($_POST['score'] ?? 0);
    $maximum_score = floatval($_POST['maximum_score'] ?? 100);
    
    if (empty($student_id) || empty($course_id) || empty($grade_type) || $score < 0) {
        $error = "All fields are required and score must be non-negative.";
    } else {
        // Check if user has permission to add grade
        $can_add = false;
        if ($role === 'admin') {
            $can_add = true;
        } elseif ($role === 'lecturer') {
            $check_stmt = $pdo->prepare("SELECT id FROM courses WHERE id = ? AND lecturer_id = ?");
            $check_stmt->execute([$course_id, $user_id]);
            $can_add = (bool)$check_stmt->fetch();
        }
        
        if (!$can_add) {
            $error = "You don't have permission to add grades for this course.";
        } else {
            try {
                // Check if grade already exists for this student, course, and type
                $check_grade_stmt = $pdo->prepare("
                    SELECT id FROM grades 
                    WHERE student_id = ? AND course_id = ? AND grade_type = ?
                ");
                $check_grade_stmt->execute([$student_id, $course_id, $grade_type]);
                
                if ($check_grade_stmt->fetch()) {
                    $error = "A grade of this type already exists for this student in this course.";
                } else {
                    $insert_stmt = $pdo->prepare("
                        INSERT INTO grades (student_id, course_id, grade_type, score, maximum_score, lecturer_id)
                        VALUES (?, ?, ?, ?, ?, ?)
                    ");
                    $insert_stmt->execute([$student_id, $course_id, $grade_type, $score, $maximum_score, $user_id]);
                    
                    // Log activity
                    $student_info = $pdo->prepare("SELECT full_name FROM users WHERE id = ?");
                    $student_info->execute([$student_id]);
                    $student = $student_info->fetch();
                    
                    $course_info = $pdo->prepare("SELECT course_code FROM courses WHERE id = ?");
                    $course_info->execute([$course_id]);
                    $course = $course_info->fetch();
                    
                    $activity_stmt = $pdo->prepare("
                        INSERT INTO activities (description, user_id, activity_type) 
                        VALUES (?, ?, 'grade')
                    ");
                    $activity_stmt->execute(["Grade added: {$course['course_code']} - {$grade_type} for {$student['full_name']}", $user_id]);
                    
                    $success = "Grade added successfully!";
                    
                    // Refresh results
                    header("Location: results.php");
                    exit();
                }
            } catch (Exception $e) {
                $error = "Failed to add grade: " . $e->getMessage();
            }
        }
    }
}

// Handle grade update (lecturers and admin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_grade']) && in_array($role, ['lecturer', 'admin'])) {
    $grade_id = intval($_POST['grade_id'] ?? 0);
    $score = floatval($_POST['score'] ?? 0);
    $maximum_score = floatval($_POST['maximum_score'] ?? 100);
    
    if ($grade_id <= 0 || $score < 0) {
        $error = "Invalid grade data.";
    } else {
        try {
            // Check if user has permission to update this grade
            $can_update = false;
            if ($role === 'admin') {
                $can_update = true;
            } elseif ($role === 'lecturer') {
                $check_stmt = $pdo->prepare("
                    SELECT g.id FROM grades g
                    JOIN courses c ON g.course_id = c.id
                    WHERE g.id = ? AND c.lecturer_id = ?
                ");
                $check_stmt->execute([$grade_id, $user_id]);
                $can_update = (bool)$check_stmt->fetch();
            }
            
            if (!$can_update) {
                $error = "You don't have permission to update this grade.";
            } else {
                $update_stmt = $pdo->prepare("
                    UPDATE grades 
                    SET score = ?, maximum_score = ?, grade_date = NOW()
                    WHERE id = ?
                ");
                $update_stmt->execute([$score, $maximum_score, $grade_id]);
                
                // Log activity
                $grade_info = $pdo->prepare("
                    SELECT c.course_code, u.full_name as student_name 
                    FROM grades g
                    JOIN courses c ON g.course_id = c.id
                    JOIN users u ON g.student_id = u.id
                    WHERE g.id = ?
                ");
                $grade_info->execute([$grade_id]);
                $grade = $grade_info->fetch();
                
                $activity_stmt = $pdo->prepare("
                    INSERT INTO activities (description, user_id, activity_type) 
                    VALUES (?, ?, 'grade')
                ");
                $activity_stmt->execute(["Grade updated: {$grade['course_code']} for {$grade['student_name']}", $user_id]);
                
                $success = "Grade updated successfully!";
                
                // Refresh results
                header("Location: results.php");
                exit();
            }
        } catch (Exception $e) {
            $error = "Failed to update grade: " . $e->getMessage();
        }
    }
}

// Calculate statistics
$total_grades = count($results);
$average_percentage = $total_grades > 0 ? array_sum(array_column($results, 'percentage')) / $total_grades : 0;
$passing_grades = array_filter($results, function($result) {
    return $result['percentage'] >= 40;
});
$pass_rate = $total_grades > 0 ? (count($passing_grades) / $total_grades) * 100 : 0;

// Grade distribution
$grade_distribution = [
    'A' => count(array_filter($results, fn($r) => $r['percentage'] >= 70)),
    'B' => count(array_filter($results, fn($r) => $r['percentage'] >= 60 && $r['percentage'] < 70)),
    'C' => count(array_filter($results, fn($r) => $r['percentage'] >= 50 && $r['percentage'] < 60)),
    'D' => count(array_filter($results, fn($r) => $r['percentage'] >= 40 && $r['percentage'] < 50)),
    'F' => count(array_filter($results, fn($r) => $r['percentage'] < 40))
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Academic Results - HackBridge School</title>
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
        
        .results-container {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            margin: 20px;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }
        
        .results-header {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
            padding: 2rem 0;
            margin-bottom: 2rem;
        }
        
        .grade-card {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
            border: none;
            transition: transform 0.3s;
        }
        
        .grade-card:hover {
            transform: translateY(-5px);
        }
        
        .grade-badge {
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-weight: 600;
            font-size: 0.9rem;
        }
        
        .grade-A { background: #27ae60; color: white; }
        .grade-B { background: #3498db; color: white; }
        .grade-C { background: #f39c12; color: white; }
        .grade-D { background: #e67e22; color: white; }
        .grade-F { background: #e74c3c; color: white; }
        
        .percentage-circle {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 1.2rem;
            margin: 0 auto;
        }
        
        .percentage-high { background: #d4edda; color: #155724; border: 3px solid #27ae60; }
        .percentage-medium { background: #fff3cd; color: #856404; border: 3px solid #f39c12; }
        .percentage-low { background: #f8d7da; color: #721c24; border: 3px solid #e74c3c; }
        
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
        
        .progress-grade {
            height: 10px;
            border-radius: 5px;
        }
        
        .grade-type-badge {
            background: #6c757d;
            color: white;
            padding: 0.3rem 0.8rem;
            border-radius: 15px;
            font-size: 0.8rem;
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
                <a class="nav-link" href="assignments.php">
                    <i class="fas fa-tasks me-1"></i>Assignments
                </a>
                <a class="nav-link active" href="results.php">
                    <i class="fas fa-chart-bar me-1"></i>Results
                </a>
                <a class="nav-link" href="timetable.php">
                    <i class="fas fa-calendar-alt me-1"></i>Timetable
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
    
    <div class="results-container">
        <div class="results-header">
            <div class="container">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h1 class="h2 mb-2">
                            <i class="fas fa-chart-bar me-2"></i>
                            Academic Results
                        </h1>
                        <p class="mb-0">
                            <?php echo $role === 'student' ? 'Your academic performance and grades' : 'View and manage student grades and results'; ?>
                        </p>
                    </div>
                    <div class="col-md-4 text-md-end">
                        <span class="badge bg-light text-dark">
                            <i class="fas fa-graduation-cap me-1"></i>
                            <?php echo count($results); ?> Grades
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

            <!-- Filters -->
            <div class="card mb-4">
                <div class="card-body">
                    <h5 class="card-title">
                        <i class="fas fa-filter me-2"></i>Filter Results
                    </h5>
                    <form method="GET" action="" class="row g-3">
                        <?php if ($role !== 'student'): ?>
                        <div class="col-md-4">
                            <label class="form-label">Student</label>
                            <select class="form-select" name="student_id">
                                <option value="0">All Students</option>
                                <?php foreach ($students as $student): ?>
                                    <option value="<?php echo $student['id']; ?>" 
                                        <?php echo $selected_student_id == $student['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($student['full_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php endif; ?>
                        <div class="col-md-4">
                            <label class="form-label">Course</label>
                            <select class="form-select" name="course_id">
                                <option value="0">All Courses</option>
                                <?php foreach ($courses as $course): ?>
                                    <option value="<?php echo $course['id']; ?>" 
                                        <?php echo $selected_course_id == $course['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($course['course_code']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Grade Type</label>
                            <select class="form-select" name="grade_type">
                                <option value="">All Types</option>
                                <option value="assignment" <?php echo $selected_grade_type == 'assignment' ? 'selected' : ''; ?>>Assignment</option>
                                <option value="cat" <?php echo $selected_grade_type == 'cat' ? 'selected' : ''; ?>>CAT</option>
                                <option value="midterm" <?php echo $selected_grade_type == 'midterm' ? 'selected' : ''; ?>>Midterm</option>
                                <option value="final" <?php echo $selected_grade_type == 'final' ? 'selected' : ''; ?>>Final</option>
                                <option value="practical" <?php echo $selected_grade_type == 'practical' ? 'selected' : ''; ?>>Practical</option>
                            </select>
                        </div>
                        <div class="col-md-1 d-flex align-items-end">
                            <button type="submit" class="btn btn-primary w-100">Apply</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Statistics -->
            <div class="row mb-4">
                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="stats-card">
                        <i class="fas fa-chart-line fa-2x text-primary mb-2"></i>
                        <h4><?php echo $total_grades; ?></h4>
                        <p class="mb-0">Total Grades</p>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="stats-card">
                        <i class="fas fa-percentage fa-2x text-success mb-2"></i>
                        <h4><?php echo round($average_percentage, 1); ?>%</h4>
                        <p class="mb-0">Average Score</p>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="stats-card">
                        <i class="fas fa-check-circle fa-2x text-info mb-2"></i>
                        <h4><?php echo round($pass_rate, 1); ?>%</h4>
                        <p class="mb-0">Pass Rate</p>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="stats-card">
                        <i class="fas fa-users fa-2x text-warning mb-2"></i>
                        <h4><?php echo count(array_unique(array_column($results, 'student_id'))); ?></h4>
                        <p class="mb-0">Students</p>
                    </div>
                </div>
            </div>

            <!-- Grade Distribution -->
            <div class="row mb-4">
                <div class="col-12">
                    <div class="card">
                        <div class="card-body">
                            <h5 class="card-title">
                                <i class="fas fa-chart-pie me-2"></i>Grade Distribution
                            </h5>
                            <div class="row">
                                <?php foreach ($grade_distribution as $grade => $count): ?>
                                    <div class="col-md-2 col-4 mb-3 text-center">
                                        <div class="grade-badge grade-<?php echo $grade; ?> mb-2">
                                            <?php echo $grade; ?>
                                        </div>
                                        <h5 class="mb-1"><?php echo $count; ?></h5>
                                        <small class="text-muted">
                                            <?php echo $total_grades > 0 ? round(($count / $total_grades) * 100, 1) : 0; ?>%
                                        </small>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <ul class="nav nav-tabs mb-4" id="resultsTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="view-tab" data-bs-toggle="tab" data-bs-target="#view" type="button" role="tab">
                        <i class="fas fa-list me-2"></i>View Results
                    </button>
                </li>
                <?php if (in_array($role, ['lecturer', 'admin'])): ?>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="add-tab" data-bs-toggle="tab" data-bs-target="#add" type="button" role="tab">
                        <i class="fas fa-plus me-2"></i>Add Grade
                    </button>
                </li>
                <?php endif; ?>
            </ul>

            <div class="tab-content" id="resultsTabsContent">
                <!-- View Results Tab -->
                <div class="tab-pane fade show active" id="view" role="tabpanel">
                    <?php if (empty($results)): ?>
                        <div class="empty-state">
                            <i class="fas fa-chart-bar fa-4x text-muted mb-3"></i>
                            <h4 class="text-muted">No Results Found</h4>
                            <p class="text-muted">
                                <?php echo $role === 'student' ? 'You don\'t have any grades recorded yet.' : 'No grades found for the selected filters.'; ?>
                            </p>
                            <?php if (in_array($role, ['lecturer', 'admin'])): ?>
                                <a href="#add" class="btn btn-primary" data-bs-toggle="tab">
                                    <i class="fas fa-plus me-2"></i>Add First Grade
                                </a>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-striped table-hover">
                                <thead class="table-dark">
                                    <tr>
                                        <?php if ($role !== 'student'): ?>
                                            <th>Student</th>
                                        <?php endif; ?>
                                        <th>Course</th>
                                        <th>Grade Type</th>
                                        <th>Score</th>
                                        <th>Percentage</th>
                                        <th>Grade</th>
                                        <th>Date</th>
                                        <?php if ($role === 'student'): ?>
                                            <th>Lecturer</th>
                                        <?php endif; ?>
                                        <?php if (in_array($role, ['lecturer', 'admin'])): ?>
                                            <th>Actions</th>
                                        <?php endif; ?>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($results as $result): 
                                        $percentage = $result['percentage'];
                                        $percentage_class = $percentage >= 70 ? 'percentage-high' : ($percentage >= 50 ? 'percentage-medium' : 'percentage-low');
                                    ?>
                                        <tr>
                                            <?php if ($role !== 'student'): ?>
                                                <td>
                                                    <strong><?php echo htmlspecialchars($result['student_name']); ?></strong>
                                                    <br><small class="text-muted"><?php echo htmlspecialchars($result['student_email']); ?></small>
                                                </td>
                                            <?php endif; ?>
                                            <td>
                                                <strong><?php echo htmlspecialchars($result['course_code']); ?></strong>
                                                <br><small class="text-muted"><?php echo htmlspecialchars($result['course_name']); ?></small>
                                            </td>
                                            <td>
                                                <span class="grade-type-badge">
                                                    <?php echo ucfirst($result['grade_type']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <strong><?php echo $result['score']; ?></strong>
                                                <small class="text-muted">/ <?php echo $result['maximum_score']; ?></small>
                                            </td>
                                            <td>
                                                <div class="d-flex align-items-center">
                                                    <div class="percentage-circle <?php echo $percentage_class; ?> me-3">
                                                        <?php echo round($percentage, 1); ?>%
                                                    </div>
                                                    <div class="progress w-50" style="height: 10px;">
                                                        <div class="progress-bar 
                                                            <?php echo $percentage >= 70 ? 'bg-success' : ($percentage >= 50 ? 'bg-warning' : 'bg-danger'); ?>" 
                                                            style="width: <?php echo $percentage; ?>%">
                                                        </div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                <span class="grade-badge grade-<?php echo $result['grade_letter']; ?>">
                                                    <?php echo $result['grade_letter']; ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php echo date('M j, Y', strtotime($result['grade_date'])); ?>
                                                <br><small class="text-muted"><?php echo date('g:i A', strtotime($result['grade_date'])); ?></small>
                                            </td>
                                            <?php if ($role === 'student'): ?>
                                                <td><?php echo htmlspecialchars($result['lecturer_name']); ?></td>
                                            <?php endif; ?>
                                            <?php if (in_array($role, ['lecturer', 'admin'])): ?>
                                                <td>
                                                    <button class="btn btn-sm btn-outline-primary" 
                                                            data-bs-toggle="modal" 
                                                            data-bs-target="#editGradeModal"
                                                            data-grade-id="<?php echo $result['id']; ?>"
                                                            data-score="<?php echo $result['score']; ?>"
                                                            data-maximum-score="<?php echo $result['maximum_score']; ?>">
                                                        <i class="fas fa-edit"></i>
                                                    </button>
                                                </td>
                                            <?php endif; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Add Grade Tab (Lecturers and Admin Only) -->
                <?php if (in_array($role, ['lecturer', 'admin'])): ?>
                <div class="tab-pane fade" id="add" role="tabpanel">
                    <div class="card">
                        <div class="card-body">
                            <h4 class="mb-4"><i class="fas fa-plus-circle me-2"></i>Add New Grade</h4>
                            <form method="POST" action="">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Student</label>
                                        <select class="form-select" name="student_id" required>
                                            <option value="">Select Student</option>
                                            <?php foreach ($students as $student): ?>
                                                <option value="<?php echo $student['id']; ?>">
                                                    <?php echo htmlspecialchars($student['full_name'] . ' (' . $student['email'] . ')'); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Course</label>
                                        <select class="form-select" name="course_id" required>
                                            <option value="">Select Course</option>
                                            <?php foreach ($courses as $course): ?>
                                                <option value="<?php echo $course['id']; ?>">
                                                    <?php echo htmlspecialchars($course['course_code'] . ' - ' . $course['course_name']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">Grade Type</label>
                                        <select class="form-select" name="grade_type" required>
                                            <option value="">Select Type</option>
                                            <option value="assignment">Assignment</option>
                                            <option value="cat">CAT</option>
                                            <option value="midterm">Midterm</option>
                                            <option value="final">Final</option>
                                            <option value="practical">Practical</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">Score</label>
                                        <input type="number" class="form-control" name="score" 
                                               step="0.1" min="0" required>
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">Maximum Score</label>
                                        <input type="number" class="form-control" name="maximum_score" 
                                               value="100" step="0.1" min="1" required>
                                    </div>
                                </div>
                                <button type="submit" name="add_grade" class="btn btn-primary">
                                    <i class="fas fa-save me-2"></i>Add Grade
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Edit Grade Modal (Lecturers and Admin Only) -->
    <?php if (in_array($role, ['lecturer', 'admin'])): ?>
    <div class="modal fade" id="editGradeModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Grade</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="">
                    <div class="modal-body">
                        <input type="hidden" name="grade_id" id="edit_grade_id">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Score</label>
                                <input type="number" class="form-control" name="score" 
                                       id="edit_score" step="0.1" min="0" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Maximum Score</label>
                                <input type="number" class="form-control" name="maximum_score" 
                                       id="edit_maximum_score" step="0.1" min="1" required>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="update_grade" class="btn btn-primary">Update Grade</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Edit Grade Modal
            const editModal = document.getElementById('editGradeModal');
            if (editModal) {
                editModal.addEventListener('show.bs.modal', function(event) {
                    const button = event.relatedTarget;
                    const gradeId = button.getAttribute('data-grade-id');
                    const score = button.getAttribute('data-score');
                    const maximumScore = button.getAttribute('data-maximum-score');
                    
                    document.getElementById('edit_grade_id').value = gradeId;
                    document.getElementById('edit_score').value = score;
                    document.getElementById('edit_maximum_score').value = maximumScore;
                });
            }
            
            // Tab persistence
            const triggerTabList = [].slice.call(document.querySelectorAll('#resultsTabs button'));
            triggerTabList.forEach(function (triggerEl) {
                const tabTrigger = new bootstrap.Tab(triggerEl);
                triggerEl.addEventListener('click', function (event) {
                    event.preventDefault();
                    tabTrigger.show();
                });
            });

            // Auto-calculate percentage in add form
            const scoreInput = document.querySelector('input[name="score"]');
            const maxScoreInput = document.querySelector('input[name="maximum_score"]');
            
            if (scoreInput && maxScoreInput) {
                function calculatePercentage() {
                    const score = parseFloat(scoreInput.value) || 0;
                    const maxScore = parseFloat(maxScoreInput.value) || 100;
                    
                    if (maxScore > 0) {
                        const percentage = (score / maxScore) * 100;
                        // You can display this somewhere if needed
                        console.log('Percentage:', percentage.toFixed(1) + '%');
                    }
                }
                
                scoreInput.addEventListener('input', calculatePercentage);
                maxScoreInput.addEventListener('input', calculatePercentage);
            }
        });
    </script>
</body>
</html>