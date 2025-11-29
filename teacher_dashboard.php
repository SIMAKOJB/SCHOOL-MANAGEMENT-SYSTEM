<?php
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'lecturer') {
    header("Location: login.php");
    exit();
}

$host = 'localhost';
$dbname = 'hackbridge  school _db';
$username = 'root';
$password = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

$lecturer_id = $_SESSION['user_id'];
$full_name = $_SESSION['full_name'];

// Get lecturer info
$lecturer_stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$lecturer_stmt->execute([$lecturer_id]);
$lecturer_info = $lecturer_stmt->fetch();

// Get courses assigned to this lecturer
$courses_stmt = $pdo->prepare("
    SELECT c.*, 
           COUNT(DISTINCT sc.student_id) as student_count,
           COUNT(DISTINCT lm.id) as material_count,
           d.department_name,
           p.program_name
    FROM courses c
    LEFT JOIN student_courses sc ON c.id = sc.course_id AND sc.status = 'registered'
    LEFT JOIN learning_materials lm ON c.id = lm.course_id AND lm.is_active = 1
    LEFT JOIN programs p ON c.program_id = p.id
    LEFT JOIN departments d ON p.department_id = d.id
    WHERE c.lecturer_id = ?
    GROUP BY c.id
    ORDER BY c.course_code
");
$courses_stmt->execute([$lecturer_id]);
$courses = $courses_stmt->fetchAll(PDO::FETCH_ASSOC);

$selected_course = null;
$students = [];
$course_stats = [
    'total_students' => 0,
    'average_score' => 0,
    'passed_count' => 0,
    'failed_count' => 0
];

// Get recent activities
$activities_stmt = $pdo->prepare("
    SELECT * FROM activities 
    WHERE activity_type IN ('course', 'assignment', 'grade', 'material')
    ORDER BY created_at DESC 
    LIMIT 10
");
$activities_stmt->execute();
$recent_activities = $activities_stmt->fetchAll();

// Get upcoming deadlines from assignments
$deadlines_stmt = $pdo->prepare("
    SELECT a.id, a.assignment_name as title, a.due_date, c.course_name, c.course_code
    FROM assignments a
    JOIN courses c ON a.subject_id = c.id
    WHERE a.teacher_id = ? AND a.due_date >= CURDATE()
    ORDER BY a.due_date ASC
    LIMIT 5
");
$deadlines_stmt->execute([$lecturer_id]);
$upcoming_deadlines = $deadlines_stmt->fetchAll();

// Handle course selection
if (isset($_GET['course_id'])) {
    $course_id = $_GET['course_id'];
    
    $course_stmt = $pdo->prepare("
        SELECT c.*, p.program_name, d.department_name
        FROM courses c
        LEFT JOIN programs p ON c.program_id = p.id
        LEFT JOIN departments d ON p.department_id = d.id
        WHERE c.id = ? AND c.lecturer_id = ?
    ");
    $course_stmt->execute([$course_id, $lecturer_id]);
    $selected_course = $course_stmt->fetch();
    
    if ($selected_course) {
        // Get students enrolled in this course with their grades
        $students_stmt = $pdo->prepare("
            SELECT u.id, u.full_name, u.email, sc.id as enrollment_id,
                   COALESCE(SUM(CASE WHEN g.grade_type = 'assignment' THEN g.score ELSE 0 END), 0) as assignment_score,
                   COALESCE(SUM(CASE WHEN g.grade_type = 'midterm' THEN g.score ELSE 0 END), 0) as midterm_score,
                   COALESCE(SUM(CASE WHEN g.grade_type = 'final' THEN g.score ELSE 0 END), 0) as final_score,
                   COALESCE(SUM(g.score), 0) as total_score
            FROM users u
            JOIN student_courses sc ON u.id = sc.student_id
            LEFT JOIN grades g ON u.id = g.student_id AND g.course_id = ?
            WHERE sc.course_id = ? AND sc.status = 'registered' AND u.role = 'student'
            GROUP BY u.id, u.full_name, u.email, sc.id
            ORDER BY u.full_name
        ");
        $students_stmt->execute([$course_id, $course_id]);
        $students = $students_stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Calculate course statistics
        $course_stats['total_students'] = count($students);
        if (!empty($students)) {
            $total_score_sum = array_sum(array_column($students, 'total_score'));
            $course_stats['average_score'] = $total_score_sum / $course_stats['total_students'];
            
            foreach ($students as $student) {
                if ($student['total_score'] >= 50) {
                    $course_stats['passed_count']++;
                } else {
                    $course_stats['failed_count']++;
                }
            }
        }
    }
}

// Handle POST requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // Update individual grades
    if (isset($_POST['update_grades'])) {
        try {
            $pdo->beginTransaction();
            
            $course_id = $_POST['course_id'];
            $student_id = $_POST['student_id'];
            $assignment_score = floatval($_POST['assignment_score']);
            $midterm_score = floatval($_POST['midterm_score']);
            $final_score = floatval($_POST['final_score']);
            
            // Delete existing grades for this student and course
            $delete_stmt = $pdo->prepare("DELETE FROM grades WHERE student_id = ? AND course_id = ?");
            $delete_stmt->execute([$student_id, $course_id]);
            
            // Insert new grades
            $insert_grade = $pdo->prepare("
                INSERT INTO grades (student_id, course_id, grade_type, score, maximum_score, lecturer_id, grade_date)
                VALUES (?, ?, ?, ?, ?, ?, NOW())
            ");
            
            if ($assignment_score > 0) {
                $insert_grade->execute([$student_id, $course_id, 'assignment', $assignment_score, 30, $lecturer_id]);
            }
            if ($midterm_score > 0) {
                $insert_grade->execute([$student_id, $course_id, 'midterm', $midterm_score, 30, $lecturer_id]);
            }
            if ($final_score > 0) {
                $insert_grade->execute([$student_id, $course_id, 'final', $final_score, 40, $lecturer_id]);
            }
            
            // Log activity
            $activity_stmt = $pdo->prepare("
                INSERT INTO activities (description, user_id, activity_type, created_at)
                VALUES (?, ?, 'grade', NOW())
            ");
            $student_name_stmt = $pdo->prepare("SELECT full_name FROM users WHERE id = ?");
            $student_name_stmt->execute([$student_id]);
            $student_name = $student_name_stmt->fetchColumn();
            
            $activity_stmt->execute([
                "Grades updated for {$student_name} in course ID {$course_id}",
                $lecturer_id
            ]);
            
            $pdo->commit();
            $_SESSION['success'] = "Grades updated successfully!";
            
        } catch (Exception $e) {
            $pdo->rollBack();
            $_SESSION['error'] = "Failed to update grades: " . $e->getMessage();
        }
        
        header("Location: teacher_dashboard.php?course_id=" . $course_id);
        exit();
    }
    
    // Bulk grade update
    if (isset($_POST['update_grades_bulk'])) {
        try {
            $pdo->beginTransaction();
            
            $course_id = $_POST['course_id'];
            $grades_data = $_POST['grades'];
            
            foreach ($grades_data as $student_id => $grades) {
                // Delete existing grades
                $delete_stmt = $pdo->prepare("DELETE FROM grades WHERE student_id = ? AND course_id = ?");
                $delete_stmt->execute([$student_id, $course_id]);
                
                // Insert new grades
                $insert_grade = $pdo->prepare("
                    INSERT INTO grades (student_id, course_id, grade_type, score, maximum_score, lecturer_id, grade_date)
                    VALUES (?, ?, ?, ?, ?, ?, NOW())
                ");
                
                if (!empty($grades['assignment_score']) && $grades['assignment_score'] > 0) {
                    $insert_grade->execute([$student_id, $course_id, 'assignment', $grades['assignment_score'], 30, $lecturer_id]);
                }
                if (!empty($grades['midterm_score']) && $grades['midterm_score'] > 0) {
                    $insert_grade->execute([$student_id, $course_id, 'midterm', $grades['midterm_score'], 30, $lecturer_id]);
                }
                if (!empty($grades['final_score']) && $grades['final_score'] > 0) {
                    $insert_grade->execute([$student_id, $course_id, 'final', $grades['final_score'], 40, $lecturer_id]);
                }
            }
            
            // Log activity
            $activity_stmt = $pdo->prepare("
                INSERT INTO activities (description, user_id, activity_type, created_at)
                VALUES (?, ?, 'grade', NOW())
            ");
            $activity_stmt->execute([
                "Bulk grades updated for course ID {$course_id}",
                $lecturer_id
            ]);
            
            $pdo->commit();
            $_SESSION['success'] = "All grades updated successfully!";
            
        } catch (Exception $e) {
            $pdo->rollBack();
            $_SESSION['error'] = "Failed to update bulk grades: " . $e->getMessage();
        }
        
        header("Location: teacher_dashboard.php?course_id=" . $course_id);
        exit();
    }
    
    // Add assignment
    if (isset($_POST['add_assignment'])) {
        try {
            $course_id = $_POST['course_id'];
            $title = $_POST['title'];
            $description = $_POST['description'];
            $due_date = $_POST['due_date'];
            $max_grade = $_POST['max_score'];
            
            // Get all students in this course
            $students_in_course = $pdo->prepare("
                SELECT student_id FROM student_courses 
                WHERE course_id = ? AND status = 'registered'
            ");
            $students_in_course->execute([$course_id]);
            $enrolled_students = $students_in_course->fetchAll(PDO::FETCH_COLUMN);
            
            // Create assignment for each student
            $insert_stmt = $pdo->prepare("
                INSERT INTO assignments (assignment_name, subject_id, class_id, teacher_id, student_id, max_grade, due_date, description, created_at)
                VALUES (?, ?, 1, ?, ?, ?, ?, ?, NOW())
            ");
            
            foreach ($enrolled_students as $student_id) {
                $insert_stmt->execute([
                    $title,
                    $course_id,
                    $lecturer_id,
                    $student_id,
                    $max_grade,
                    $due_date,
                    $description
                ]);
            }
            
            // Log activity
            $activity_stmt = $pdo->prepare("
                INSERT INTO activities (description, user_id, activity_type, created_at)
                VALUES (?, ?, 'assignment', NOW())
            ");
            $activity_stmt->execute([
                "New assignment created: {$title}",
                $lecturer_id
            ]);
            
            $_SESSION['success'] = "Assignment created successfully!";
            
        } catch (Exception $e) {
            $_SESSION['error'] = "Failed to create assignment: " . $e->getMessage();
        }
        
        header("Location: teacher_dashboard.php?course_id=" . $course_id);
        exit();
    }
    
    // Add learning material
    if (isset($_POST['add_material'])) {
        try {
            $course_id = $_POST['course_id'];
            $title = $_POST['title'];
            $description = $_POST['description'];
            
            $file_path = null;
            $file_type = null;
            $file_size = null;
            
            // Handle file upload
            if (isset($_FILES['material_file']) && $_FILES['material_file']['error'] === UPLOAD_ERR_OK) {
                $upload_dir = 'uploads/materials/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }
                
                $file_name = time() . '_' . basename($_FILES['material_file']['name']);
                $file_path = $upload_dir . $file_name;
                $file_type = $_FILES['material_file']['type'];
                $file_size = $_FILES['material_file']['size'];
                
                move_uploaded_file($_FILES['material_file']['tmp_name'], $file_path);
            }
            
            $insert_stmt = $pdo->prepare("
                INSERT INTO learning_materials (course_id, title, description, file_path, file_type, file_size, upload_date, is_active)
                VALUES (?, ?, ?, ?, ?, ?, CURDATE(), 1)
            ");
            $insert_stmt->execute([
                $course_id,
                $title,
                $description,
                $file_path,
                $file_type,
                $file_size
            ]);
            
            // Log activity
            $activity_stmt = $pdo->prepare("
                INSERT INTO activities (description, user_id, activity_type, created_at)
                VALUES (?, ?, 'material', NOW())
            ");
            $activity_stmt->execute([
                "New learning material uploaded: {$title}",
                $lecturer_id
            ]);
            
            $_SESSION['success'] = "Learning material added successfully!";
            
        } catch (Exception $e) {
            $_SESSION['error'] = "Failed to add material: " . $e->getMessage();
        }
        
        header("Location: teacher_dashboard.php?course_id=" . $course_id);
        exit();
    }
}

// Calculate totals
$total_students = $pdo->query("
    SELECT COUNT(DISTINCT sc.student_id) 
    FROM student_courses sc
    JOIN courses c ON sc.course_id = c.id
    WHERE c.lecturer_id = {$lecturer_id} AND sc.status = 'registered'
")->fetchColumn();

$total_courses = count($courses);

$total_assignments = $pdo->prepare("
    SELECT COUNT(*) FROM assignments WHERE teacher_id = ?
");
$total_assignments->execute([$lecturer_id]);
$total_assignments = $total_assignments->fetchColumn();

function calculateGrade($score) {
    if ($score >= 80) return 'A';
    if ($score >= 70) return 'B';
    if ($score >= 60) return 'C';
    if ($score >= 50) return 'D';
    return 'F';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lecturer Dashboard - HackBridge School</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary: #4361ee;
            --secondary: #3f37c9;
            --success: #4cc9f0;
            --info: #4895ef;
            --warning: #f72585;
            --danger: #e63946;
            --dark: #1d3557;
            --light: #f8f9fa;
        }
        
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .dashboard-container {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            margin: 20px;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }
        
        .sidebar {
            background: linear-gradient(180deg, var(--dark), var(--primary));
            color: white;
            min-height: 100vh;
            padding: 0;
        }
        
        .sidebar-header {
            padding: 2rem 1.5rem;
            background: rgba(0,0,0,0.2);
            text-align: center;
        }
        
        .user-avatar {
            width: 80px;
            height: 80px;
            background: rgba(255,255,255,0.1);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 1rem;
            font-size: 2rem;
        }
        
        .nav-link {
            color: rgba(255,255,255,0.8);
            padding: 1rem 1.5rem;
            margin: 0.2rem 1rem;
            border-radius: 10px;
            transition: all 0.3s;
        }
        
        .nav-link:hover, .nav-link.active {
            background: rgba(255,255,255,0.1);
            color: white;
            transform: translateX(5px);
        }
        
        .nav-link i {
            width: 20px;
            margin-right: 10px;
        }
        
        .main-content {
            padding: 2rem;
            background: var(--light);
        }
        
        .welcome-card {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
            border-radius: 15px;
            padding: 2rem;
            margin-bottom: 2rem;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .stat-card {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
            border: none;
            transition: transform 0.3s;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
        }
        
        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            margin-bottom: 1rem;
        }
        
        .icon-primary { background: rgba(67, 97, 238, 0.1); color: var(--primary); }
        .icon-success { background: rgba(76, 201, 240, 0.1); color: var(--success); }
        .icon-warning { background: rgba(247, 37, 133, 0.1); color: var(--warning); }
        .icon-info { background: rgba(72, 149, 239, 0.1); color: var(--info); }
        
        .course-card {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
            border: none;
            transition: all 0.3s;
            cursor: pointer;
        }
        
        .course-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.15);
        }
        
        .course-card.active {
            border-left: 4px solid var(--primary);
        }
        
        .badge {
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-weight: 600;
        }
        
        .table-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
            border: none;
        }
        
        .grade-badge {
            padding: 0.3rem 0.8rem;
            border-radius: 10px;
            font-weight: 600;
            font-size: 0.8rem;
        }
        
        .grade-a { background: #28a745; color: white; }
        .grade-b { background: #17a2b8; color: white; }
        .grade-c { background: #ffc107; color: black; }
        .grade-d { background: #fd7e14; color: white; }
        .grade-f { background: #dc3545; color: white; }
        
        .status-badge {
            padding: 0.3rem 0.8rem;
            border-radius: 10px;
            font-weight: 600;
            font-size: 0.8rem;
        }
        
        .status-pass { background: #28a745; color: white; }
        .status-fail { background: #dc3545; color: white; }
        
        .activity-item {
            padding: 1rem;
            border-left: 3px solid var(--primary);
            background: white;
            margin-bottom: 0.5rem;
            border-radius: 0 10px 10px 0;
        }
        
        .deadline-item {
            padding: 1rem;
            background: white;
            margin-bottom: 0.5rem;
            border-radius: 10px;
            border-left: 3px solid var(--warning);
        }
        
        .modal-content {
            border-radius: 15px;
            border: none;
            box-shadow: 0 20px 60px rgba(0,0,0,0.2);
        }
        
        .btn-primary {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            border: none;
            border-radius: 10px;
            padding: 0.75rem 1.5rem;
        }
        
        .grade-input {
            width: 80px;
            padding: 0.3rem;
            border: 1px solid #dee2e6;
            border-radius: 5px;
            text-align: center;
        }
        
        .alert {
            border-radius: 10px;
            border: none;
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <div class="row g-0">
            <div class="col-lg-2 sidebar">
                <div class="sidebar-header">
                    <div class="user-avatar">
                        <i class="fas fa-chalkboard-teacher"></i>
                    </div>
                    <h6 class="mb-1"><?php echo htmlspecialchars($full_name); ?></h6>
                    <small class="text-light">Lecturer</small>
                </div>
                
                <nav class="nav flex-column">
                    <a class="nav-link active" href="teacher_dashboard.php">
                        <i class="fas fa-tachometer-alt"></i> Dashboard
                    </a>
                    <a class="nav-link" href="courses.php">
                        <i class="fas fa-book"></i> My Courses
                    </a>
                    <a class="nav-link" href="assignments.php">
                        <i class="fas fa-tasks"></i> Assignments
                    </a>
                    <a class="nav-link" href="materials.php">
                        <i class="fas fa-file-alt"></i> Materials
                    </a>
                    <a class="nav-link" href="grades.php">
                        <i class="fas fa-chart-bar"></i> Grades
                    </a>
                    <a class="nav-link" href="settings.php">
                        <i class="fas fa-cog"></i> Settings
                    </a>
                    <a class="nav-link" href="logout.php">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                </nav>
            </div>
            
            <div class="col-lg-10 main-content">
                <div class="welcome-card">
                    <div class="row align-items-center">
                        <div class="col-md-8">
                            <h2 class="mb-2">Welcome back, <?php echo htmlspecialchars(explode(' ', $full_name)[0]); ?>!</h2>
                            <p class="mb-0">Here's what's happening with your courses today.</p>
                        </div>
                        <div class="col-md-4 text-end">
                            <div class="row">
                                <div class="col-4">
                                    <h4><?php echo $total_courses; ?></h4>
                                    <small>Courses</small>
                                </div>
                                <div class="col-4">
                                    <h4><?php echo $total_students; ?></h4>
                                    <small>Students</small>
                                </div>
                                <div class="col-4">
                                    <h4><?php echo $total_assignments; ?></h4>
                                    <small>Assignments</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <?php if (isset($_SESSION['success'])): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <i class="fas fa-check-circle me-2"></i>
                        <?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
                
                <?php if (isset($_SESSION['error'])): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <i class="fas fa-exclamation-circle me-2"></i>
                        <?php echo $_SESSION['error']; unset($_SESSION['error']); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
                
                <div class="row">
                    <div class="col-lg-8">
                        <div class="stats-grid">
                            <div class="stat-card">
                                <div class="stat-icon icon-primary">
                                    <i class="fas fa-book"></i>
                                </div>
                                <h4><?php echo $total_courses; ?></h4>
                                <p class="text-muted mb-0">Active Courses</p>
                            </div>
                            <div class="stat-card">
                                <div class="stat-icon icon-success">
                                    <i class="fas fa-users"></i>
                                </div>
                                <h4><?php echo $total_students; ?></h4>
                                <p class="text-muted mb-0">Total Students</p>
                            </div>
                            <div class="stat-card">
                                <div class="stat-icon icon-warning">
                                    <i class="fas fa-tasks"></i>
                                </div>
                                <h4><?php echo $total_assignments; ?></h4>
                                <p class="text-muted mb-0">Assignments</p>
                            </div>
                            <div class="stat-card">
                                <div class="stat-icon icon-info">
                                    <i class="fas fa-chart-line"></i>
                                </div>
                                <h4><?php echo round($course_stats['average_score'], 1); ?></h4>
                                <p class="text-muted mb-0">Avg. Score</p>
                            </div>
                        </div>
                        
                        <div class="table-card">
                            <div class="card-header bg-transparent">
                                <h5 class="mb-0"><i class="fas fa-book me-2"></i>My Courses</h5>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <?php if (empty($courses)): ?>
                                        <div class="col-12 text-center py-4">
                                            <i class="fas fa-book fa-3x text-muted mb-3"></i>
                                            <h5 class="text-muted">No Courses Assigned</h5>
                                            <p class="text-muted">You haven't been assigned any courses yet.</p>
                                        </div>
                                    <?php else: ?>
                                        <?php foreach ($courses as $course): ?>
                                            <div class="col-md-6 mb-3">
                                                <div class="course-card <?php echo isset($_GET['course_id']) && $_GET['course_id'] == $course['id'] ? 'active' : ''; ?>" 
                                                     onclick="window.location.href='?course_id=<?php echo $course['id']; ?>'">
                                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                                        <h6 class="mb-0"><?php echo htmlspecialchars($course['course_code']); ?></h6>
                                                        <span class="badge bg-primary"><?php echo $course['student_count']; ?> students</span>
                                                    </div>
                                                    <p class="text-muted mb-2"><?php echo htmlspecialchars($course['course_name']); ?></p>
                                                    <div class="d-flex justify-content-between text-muted small">
                                                        <span><i class="fas fa-graduation-cap me-1"></i><?php echo htmlspecialchars($course['program_name'] ?? 'General'); ?></span>
                                                        <span><i class="fas fa-file-alt me-1"></i><?php echo $course['material_count']; ?> materials</span>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        
                        <?php if ($selected_course): ?>
                            <div class="table-card mt-4">
                                <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
                                    <h5 class="mb-0">
                                        <i class="fas fa-chart-bar me-2"></i>
                                        <?php echo htmlspecialchars($selected_course['course_name']); ?> - Student Grades
                                    </h5>
                                    <div>
                                        <button class="btn btn-sm btn-outline-primary me-2" onclick="exportGrades()">
                                            <i class="fas fa-download me-1"></i>Export
                                        </button>
                                        <button class="btn btn-sm btn-primary" onclick="openBulkEdit()">
                                            <i class="fas fa-edit me-1"></i>Bulk Edit
                                        </button>
                                    </div>
                                </div>
                                <div class="card-body">
                                    <?php if (empty($students)): ?>
                                        <div class="text-center py-4">
                                            <i class="fas fa-users fa-3x text-muted mb-3"></i>
                                            <h5 class="text-muted">No Students Enrolled</h5>
                                            <p class="text-muted">No students are currently enrolled in this course.</p>
                                        </div>
                                    <?php else: ?>
                                        <div class="table-responsive">
                                            <table class="table table-hover" id="gradesTable">
                                                <thead>
                                                    <tr>
                                                        <th>Student</th>
                                                        <th>Assignment (30%)</th>
                                                        <th>Midterm (30%)</th>
                                                        <th>Final (40%)</th>
                                                        <th>Total</th>
                                                        <th>Grade</th>
                                                        <th>Status</th>
                                                        <th>Actions</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach ($students as $student): 
                                                        $total = $student['total_score'] ?? 0;
                                                        $grade = calculateGrade($total);
                                                        $status = $total >= 50 ? 'Pass' : 'Fail';
                                                    ?>
                                                    <tr>
                                                        <td>
                                                            <div class="d-flex align-items-center">
                                                                <div class="bg-primary rounded-circle d-flex align-items-center justify-content-center me-3" style="width: 40px; height: 40px;">
                                                                    <i class="fas fa-user text-white"></i>
                                                                </div>
                                                                <div>
                                                                    <strong><?php echo htmlspecialchars($student['full_name']); ?></strong>
                                                                    <br>
                                                                    <small class="text-muted"><?php echo htmlspecialchars($student['email']); ?></small>
                                                                </div>
                                                            </div>
                                                        </td>
                                                        <form method="POST" class="grade-form">
                                                            <td>
                                                                <input type="number" name="assignment_score" class="grade-input" 
                                                                       value="<?php echo $student['assignment_score']; ?>" min="0" max="30" step="0.5" required>
                                                            </td>
                                                            <td>
                                                                <input type="number" name="midterm_score" class="grade-input" 
                                                                       value="<?php echo $student['midterm_score']; ?>" min="0" max="30" step="0.5" required>
                                                            </td>
                                                            <td>
                                                                <input type="number" name="final_score" class="grade-input" 
                                                                       value="<?php echo $student['final_score']; ?>" min="0" max="40" step="0.5" required>
                                                            </td>
                                                            <td>
                                                                <span class="total-score fw-bold"><?php echo number_format($total, 1); ?></span>
                                                            </td>
                                                            <td>
                                                                <span class="grade-badge grade-<?php echo strtolower($grade); ?>"><?php echo $grade; ?></span>
                                                            </td>
                                                            <td>
                                                                <span class="status-badge status-<?php echo strtolower($status); ?>"><?php echo $status; ?></span>
                                                            </td>
                                                            <td>
                                                                <input type="hidden" name="student_id" value="<?php echo $student['id']; ?>">
                                                                <input type="hidden" name="course_id" value="<?php echo $selected_course['id']; ?>">
                                                                <button type="submit" name="update_grades" class="btn btn-success btn-sm">
                                                                    <i class="fas fa-save"></i>
                                                                </button>
                                                            </td>
                                                        </form>
                                                    </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                        
                                        <div class="mt-3 p-3 bg-light rounded">
                                            <div class="row text-center">
                                                <div class="col-md-3">
                                                    <h5><?php echo $course_stats['total_students']; ?></h5>
                                                    <small class="text-muted">Total Students</small>
                                                </div>
                                                <div class="col-md-3">
                                                    <h5><?php echo number_format($course_stats['average_score'], 1); ?>%</h5>
                                                    <small class="text-muted">Average Score</small>
                                                </div>
                                                <div class="col-md-3">
                                                    <h5 class="text-success"><?php echo $course_stats['passed_count']; ?></h5>
                                                    <small class="text-muted">Passed</small>
                                                </div>
                                                <div class="col-md-3">
                                                    <h5 class="text-danger"><?php echo $course_stats['failed_count']; ?></h5>
                                                    <small class="text-muted">Failed</small>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="table-card mt-4">
                                <div class="card-body text-center py-5">
                                    <i class="fas fa-chalkboard-teacher fa-4x text-primary mb-3"></i>
                                    <h3>Welcome to Your Dashboard</h3>
                                    <p class="text-muted">Select a course from the list above to view and manage student grades.</p>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="col-lg-4">
                        <div class="table-card mb-4">
                            <div class="card-header bg-transparent">
                                <h5 class="mb-0"><i class="fas fa-bell me-2"></i>Recent Activities</h5>
                            </div>
                            <div class="card-body" style="max-height: 400px; overflow-y: auto;">
                                <?php if (empty($recent_activities)): ?>
                                    <div class="text-center py-3">
                                        <i class="fas fa-bell-slash fa-2x text-muted mb-2"></i>
                                        <p class="text-muted mb-0">No recent activities</p>
                                    </div>
                                <?php else: ?>
                                    <?php foreach ($recent_activities as $activity): ?>
                                        <div class="activity-item">
                                            <p class="mb-1 small"><?php echo htmlspecialchars($activity['description']); ?></p>
                                            <small class="text-muted">
                                                <i class="fas fa-clock me-1"></i>
                                                <?php echo date('M j, g:i A', strtotime($activity['created_at'])); ?>
                                            </small>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <div class="table-card mb-4">
                            <div class="card-header bg-transparent">
                                <h5 class="mb-0"><i class="fas fa-calendar-alt me-2"></i>Upcoming Deadlines</h5>
                            </div>
                            <div class="card-body">
                                <?php if (empty($upcoming_deadlines)): ?>
                                    <div class="text-center py-3">
                                        <i class="fas fa-calendar-times fa-2x text-muted mb-2"></i>
                                        <p class="text-muted mb-0">No upcoming deadlines</p>
                                    </div>
                                <?php else: ?>
                                    <?php foreach ($upcoming_deadlines as $deadline): ?>
                                        <div class="deadline-item">
                                            <h6 class="mb-1"><?php echo htmlspecialchars($deadline['title']); ?></h6>
                                            <small class="text-muted d-block">
                                                <i class="fas fa-book me-1"></i><?php echo htmlspecialchars($deadline['course_code']); ?>
                                            </small>
                                            <small class="text-muted">
                                                <i class="fas fa-calendar me-1"></i>
                                                <?php echo date('M j, Y', strtotime($deadline['due_date'])); ?>
                                            </small>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <?php if ($selected_course): ?>
                        <div class="table-card">
                            <div class="card-header bg-transparent">
                                <h5 class="mb-0"><i class="fas fa-bolt me-2"></i>Quick Actions</h5>
                            </div>
                            <div class="card-body">
                                <div class="d-grid gap-2">
                                    <button class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#addAssignmentModal">
                                        <i class="fas fa-plus me-2"></i>Create Assignment
                                    </button>
                                    <button class="btn btn-outline-success" data-bs-toggle="modal" data-bs-target="#addMaterialModal">
                                        <i class="fas fa-file-upload me-2"></i>Upload Material
                                    </button>
                                    <button class="btn btn-outline-info" onclick="viewCourseDetails()">
                                        <i class="fas fa-info-circle me-2"></i>Course Details
                                    </button>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Bulk Edit Modal -->
    <?php if ($selected_course && !empty($students)): ?>
    <div class="modal fade" id="bulkEditModal" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-edit me-2"></i>
                        Bulk Edit Grades - <?php echo htmlspecialchars($selected_course['course_name']); ?>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" id="bulkEditForm">
                    <input type="hidden" name="course_id" value="<?php echo $selected_course['id']; ?>">
                    <div class="modal-body">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Student</th>
                                        <th>Assignment (30%)</th>
                                        <th>Midterm (30%)</th>
                                        <th>Final (40%)</th>
                                        <th>Total</th>
                                        <th>Grade</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($students as $student): ?>
                                    <tr class="bulk-row">
                                        <td><?php echo htmlspecialchars($student['full_name']); ?></td>
                                        <td>
                                            <input type="number" name="grades[<?php echo $student['id']; ?>][assignment_score]" 
                                                   value="<?php echo $student['assignment_score']; ?>" min="0" max="30" step="0.5" 
                                                   class="grade-input bulk-assignment">
                                        </td>
                                        <td>
                                            <input type="number" name="grades[<?php echo $student['id']; ?>][midterm_score]" 
                                                   value="<?php echo $student['midterm_score']; ?>" min="0" max="30" step="0.5" 
                                                   class="grade-input bulk-midterm">
                                        </td>
                                        <td>
                                            <input type="number" name="grades[<?php echo $student['id']; ?>][final_score]" 
                                                   value="<?php echo $student['final_score']; ?>" min="0" max="40" step="0.5" 
                                                   class="grade-input bulk-final">
                                        </td>
                                        <td>
                                            <span class="bulk-total fw-bold"><?php echo number_format($student['total_score'], 1); ?></span>
                                        </td>
                                        <td>
                                            <span class="bulk-grade grade-badge grade-<?php echo strtolower(calculateGrade($student['total_score'])); ?>">
                                                <?php echo calculateGrade($student['total_score']); ?>
                                            </span>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="update_grades_bulk" class="btn btn-primary">
                            <i class="fas fa-save me-2"></i>Save All Grades
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Add Assignment Modal -->
    <?php if ($selected_course): ?>
    <div class="modal fade" id="addAssignmentModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-plus me-2"></i>
                        Add New Assignment
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <input type="hidden" name="course_id" value="<?php echo $selected_course['id']; ?>">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Assignment Title *</label>
                            <input type="text" class="form-control" name="title" required placeholder="e.g., Midterm Exam">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Description</label>
                            <textarea class="form-control" name="description" rows="3" placeholder="Assignment instructions and details..."></textarea>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Due Date *</label>
                                <input type="date" class="form-control" name="due_date" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Max Score *</label>
                                <input type="number" class="form-control" name="max_score" min="0" step="0.5" value="100" required>
                            </div>
                        </div>
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle me-2"></i>
                            This assignment will be created for all <?php echo count($students); ?> students enrolled in this course.
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="add_assignment" class="btn btn-primary">
                            <i class="fas fa-plus me-2"></i>Create Assignment
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Add Material Modal -->
    <?php if ($selected_course): ?>
    <div class="modal fade" id="addMaterialModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-plus me-2"></i>
                        Add Course Material
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="course_id" value="<?php echo $selected_course['id']; ?>">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Material Title *</label>
                            <input type="text" class="form-control" name="title" required placeholder="e.g., Lecture Notes - Week 1">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Description</label>
                            <textarea class="form-control" name="description" rows="3" placeholder="Brief description of the material..."></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Upload File</label>
                            <input type="file" class="form-control" name="material_file" 
                                   accept=".pdf,.doc,.docx,.ppt,.pptx,.txt,.jpg,.jpeg,.png,.zip">
                            <small class="text-muted">Supported formats: PDF, Word, PowerPoint, Images, Text, ZIP</small>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="add_material" class="btn btn-primary">
                            <i class="fas fa-upload me-2"></i>Upload Material
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function openBulkEdit() {
            if (<?php echo ($selected_course && !empty($students)) ? 'true' : 'false'; ?>) {
                new bootstrap.Modal(document.getElementById('bulkEditModal')).show();
            } else {
                alert('Please select a course with enrolled students first.');
            }
        }

        function exportGrades() {
            if (!<?php echo $selected_course ? 'true' : 'false'; ?>) {
                alert('Please select a course first.');
                return;
            }
            
            const table = document.getElementById('gradesTable');
            if (!table) {
                alert('No grade data available to export.');
                return;
            }
            
            const rows = [];
            const headers = ['Student Name', 'Email', 'Assignment Score', 'Midterm Score', 'Final Score', 'Total Score', 'Grade', 'Status'];
            rows.push(headers.join(','));
            
            table.querySelectorAll('tbody tr').forEach(row => {
                const cells = row.querySelectorAll('td');
                const studentName = cells[0].querySelector('strong').textContent;
                const studentEmail = cells[0].querySelector('small').textContent;
                const assignment = cells[1].querySelector('input').value;
                const midterm = cells[2].querySelector('input').value;
                const final = cells[3].querySelector('input').value;
                const total = cells[4].querySelector('.total-score').textContent;
                const grade = cells[5].querySelector('.grade-badge').textContent;
                const status = cells[6].querySelector('.status-badge').textContent;
                
                const rowData = [
                    `"${studentName}"`,
                    `"${studentEmail}"`,
                    assignment,
                    midterm,
                    final,
                    total,
                    grade,
                    status
                ];
                
                rows.push(rowData.join(','));
            });
            
            const csvContent = rows.join('\n');
            const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `grades_<?php echo $selected_course['course_code'] ?? 'export'; ?>_${new Date().toISOString().split('T')[0]}.csv`;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            window.URL.revokeObjectURL(url);
        }

        function viewCourseDetails() {
            alert('Course details feature coming soon!');
        }

        // Real-time grade calculation for individual rows
        document.addEventListener('DOMContentLoaded', function() {
            document.querySelectorAll('.grade-form .grade-input').forEach(input => {
                input.addEventListener('input', function() {
                    const form = this.closest('form');
                    if (!form) return;
                    
                    const assignment = parseFloat(form.querySelector('input[name="assignment_score"]').value) || 0;
                    const midterm = parseFloat(form.querySelector('input[name="midterm_score"]').value) || 0;
                    const final = parseFloat(form.querySelector('input[name="final_score"]').value) || 0;
                    const total = assignment + midterm + final;
                    
                    const totalCell = form.closest('tr').querySelector('.total-score');
                    if (totalCell) {
                        totalCell.textContent = total.toFixed(1);
                    }
                    
                    const grade = getGradeFromScore(total);
                    const gradeCell = form.closest('tr').querySelector('.grade-badge');
                    if (gradeCell) {
                        gradeCell.textContent = grade;
                        gradeCell.className = `grade-badge grade-${grade.toLowerCase()}`;
                    }
                    
                    const status = total >= 50 ? 'Pass' : 'Fail';
                    const statusCell = form.closest('tr').querySelector('.status-badge');
                    if (statusCell) {
                        statusCell.textContent = status;
                        statusCell.className = `status-badge status-${status.toLowerCase()}`;
                    }
                });
            });
            
            // Real-time grade calculation for bulk edit
            document.querySelectorAll('.bulk-row input').forEach(input => {
                input.addEventListener('input', function() {
                    const row = this.closest('tr');
                    if (!row) return;
                    
                    const assignment = parseFloat(row.querySelector('.bulk-assignment').value) || 0;
                    const midterm = parseFloat(row.querySelector('.bulk-midterm').value) || 0;
                    const final = parseFloat(row.querySelector('.bulk-final').value) || 0;
                    const total = assignment + midterm + final;
                    
                    const totalCell = row.querySelector('.bulk-total');
                    if (totalCell) {
                        totalCell.textContent = total.toFixed(1);
                    }
                    
                    const grade = getGradeFromScore(total);
                    const gradeCell = row.querySelector('.bulk-grade');
                    if (gradeCell) {
                        gradeCell.textContent = grade;
                        gradeCell.className = `grade-badge grade-${grade.toLowerCase()}`;
                    }
                });
            });
            
            // Set minimum date for assignment due date
            const dueDateInput = document.querySelector('input[name="due_date"]');
            if (dueDateInput) {
                const today = new Date().toISOString().split('T')[0];
                dueDateInput.min = today;
            }
        });

        function getGradeFromScore(score) {
            if (score >= 80) return 'A';
            if (score >= 70) return 'B';
            if (score >= 60) return 'C';
            if (score >= 50) return 'D';
            return 'F';
        }
    </script>
</body>
</html>