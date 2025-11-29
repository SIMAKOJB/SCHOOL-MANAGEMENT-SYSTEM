<?php
require_once 'includes/auth.php';
redirectIfNotLoggedIn();

$pdo = getDB();
$user_id = $_SESSION['user_id'];
$role = $_SESSION['role'];
$full_name = $_SESSION['full_name'] ?? 'Student';

// Only students should access this page
if ($role !== 'student') {
    header("Location: unauthorized.php");
    exit();
}

$available_courses = [];
$registered_courses = [];
$error = '';
$success = '';

// Get available courses for registration
try {
    $available_courses_query = "
        SELECT c.*, p.program_name, d.department_name, u.full_name as lecturer_name
        FROM courses c
        LEFT JOIN programs p ON c.program_id = p.id
        LEFT JOIN departments d ON p.department_id = d.id
        LEFT JOIN users u ON c.lecturer_id = u.id
        WHERE c.id NOT IN (
            SELECT course_id FROM student_courses WHERE student_id = ? AND status != 'dropped'
        )
        ORDER BY c.course_code
    ";
    
    $stmt = $pdo->prepare($available_courses_query);
    $stmt->execute([$user_id]);
    $available_courses = $stmt->fetchAll();
} catch (Exception $e) {
    $error = "Failed to load available courses: " . $e->getMessage();
}

// Get already registered courses
try {
    $registered_courses_query = "
        SELECT sc.*, c.course_code, c.course_name, c.credits, p.program_name, u.full_name as lecturer_name
        FROM student_courses sc
        JOIN courses c ON sc.course_id = c.id
        LEFT JOIN programs p ON c.program_id = p.id
        LEFT JOIN users u ON c.lecturer_id = u.id
        WHERE sc.student_id = ? AND sc.status = 'registered'
        ORDER BY c.course_code
    ";
    
    $stmt = $pdo->prepare($registered_courses_query);
    $stmt->execute([$user_id]);
    $registered_courses = $stmt->fetchAll();
} catch (Exception $e) {
    // Continue if no registered courses yet
}

// Handle course registration
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register_course'])) {
    $course_id = intval($_POST['course_id'] ?? 0);
    
    if ($course_id <= 0) {
        $error = "Please select a valid course.";
    } else {
        try {
            // Check if already registered
            $check_stmt = $pdo->prepare("SELECT id FROM student_courses WHERE student_id = ? AND course_id = ? AND status = 'registered'");
            $check_stmt->execute([$user_id, $course_id]);
            
            if ($check_stmt->fetch()) {
                $error = "You are already registered for this course.";
            } else {
                // Register for course
                $insert_stmt = $pdo->prepare("
                    INSERT INTO student_courses (student_id, course_id, academic_year, semester, status)
                    VALUES (?, ?, YEAR(CURDATE()), 1, 'registered')
                ");
                $insert_stmt->execute([$user_id, $course_id]);
                
                // Log activity
                $course_info = $pdo->prepare("SELECT course_code, course_name FROM courses WHERE id = ?");
                $course_info->execute([$course_id]);
                $course = $course_info->fetch();
                
                $activity_stmt = $pdo->prepare("
                    INSERT INTO activities (description, user_id, activity_type) 
                    VALUES (?, ?, 'registration')
                ");
                $activity_stmt->execute(["Student registered for course: {$course['course_code']} - {$course['course_name']}", $user_id]);
                
                $success = "Successfully registered for course!";
                
                // Refresh course lists
                $stmt = $pdo->prepare($available_courses_query);
                $stmt->execute([$user_id]);
                $available_courses = $stmt->fetchAll();
                
                $stmt = $pdo->prepare($registered_courses_query);
                $stmt->execute([$user_id]);
                $registered_courses = $stmt->fetchAll();
            }
            
        } catch (Exception $e) {
            $error = "Failed to register for course: " . $e->getMessage();
        }
    }
}

// Handle course drop
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['drop_course'])) {
    $registration_id = intval($_POST['registration_id'] ?? 0);
    
    if ($registration_id <= 0) {
        $error = "Invalid course selection.";
    } else {
        try {
            // Update status to dropped
            $update_stmt = $pdo->prepare("UPDATE student_courses SET status = 'dropped' WHERE id = ? AND student_id = ?");
            $update_stmt->execute([$registration_id, $user_id]);
            
            if ($update_stmt->rowCount() > 0) {
                // Log activity
                $reg_info = $pdo->prepare("
                    SELECT c.course_code, c.course_name 
                    FROM student_courses sc 
                    JOIN courses c ON sc.course_id = c.id 
                    WHERE sc.id = ?
                ");
                $reg_info->execute([$registration_id]);
                $course = $reg_info->fetch();
                
                $activity_stmt = $pdo->prepare("
                    INSERT INTO activities (description, user_id, activity_type) 
                    VALUES (?, ?, 'registration')
                ");
                $activity_stmt->execute(["Student dropped course: {$course['course_code']} - {$course['course_name']}", $user_id]);
                
                $success = "Successfully dropped the course!";
                
                // Refresh course lists
                $stmt = $pdo->prepare($available_courses_query);
                $stmt->execute([$user_id]);
                $available_courses = $stmt->fetchAll();
                
                $stmt = $pdo->prepare($registered_courses_query);
                $stmt->execute([$user_id]);
                $registered_courses = $stmt->fetchAll();
            } else {
                $error = "Failed to drop course. You may not be registered for this course.";
            }
            
        } catch (Exception $e) {
            $error = "Failed to drop course: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Course Registration - HackBridge School</title>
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
        
        .registration-container {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            margin: 20px;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }
        
        .registration-header {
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
                    <?php echo htmlspecialchars($full_name); ?> (Student)
                </span>
                <a class="nav-link" href="dashboard.php">
                    <i class="fas fa-tachometer-alt me-1"></i>Dashboard
                </a>
                <a class="nav-link active" href="course_registration.php">
                    <i class="fas fa-book me-1"></i>Course Registration
                </a>
                <a class="nav-link" href="profile.php">
                    <i class="fas fa-user me-1"></i>Profile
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
    
    <div class="registration-container">
        <div class="registration-header">
            <div class="container">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h1 class="h2 mb-2">
                            <i class="fas fa-book me-2"></i>
                            Course Registration
                        </h1>
                        <p class="mb-0">
                            Register for available courses and manage your current course load
                        </p>
                    </div>
                    <div class="col-md-4 text-md-end">
                        <span class="badge bg-light text-dark">
                            <i class="fas fa-book-open me-1"></i>
                            <?php echo count($registered_courses); ?> Registered Courses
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
                        <h4><?php echo count($available_courses); ?></h4>
                        <p class="mb-0">Available Courses</p>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="stats-card">
                        <i class="fas fa-check-circle fa-2x text-success mb-2"></i>
                        <h4><?php echo count($registered_courses); ?></h4>
                        <p class="mb-0">Registered Courses</p>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="stats-card">
                        <i class="fas fa-graduation-cap fa-2x text-info mb-2"></i>
                        <h4><?php echo array_sum(array_column($registered_courses, 'credits')); ?></h4>
                        <p class="mb-0">Total Credits</p>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="stats-card">
                        <i class="fas fa-calendar fa-2x text-warning mb-2"></i>
                        <h4><?php echo date('Y'); ?></h4>
                        <p class="mb-0">Academic Year</p>
                    </div>
                </div>
            </div>

            <ul class="nav nav-tabs mb-4" id="registrationTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="available-tab" data-bs-toggle="tab" data-bs-target="#available" type="button" role="tab">
                        <i class="fas fa-list me-2"></i>Available Courses
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="registered-tab" data-bs-toggle="tab" data-bs-target="#registered" type="button" role="tab">
                        <i class="fas fa-check-circle me-2"></i>My Courses
                    </button>
                </li>
            </ul>

            <div class="tab-content" id="registrationTabsContent">
                <!-- Available Courses Tab -->
                <div class="tab-pane fade show active" id="available" role="tabpanel">
                    <?php if (empty($available_courses)): ?>
                        <div class="empty-state">
                            <i class="fas fa-book fa-4x text-muted mb-3"></i>
                            <h4 class="text-muted">No Available Courses</h4>
                            <p class="text-muted">You have registered for all available courses or there are no courses available for registration.</p>
                        </div>
                    <?php else: ?>
                        <div class="row">
                            <?php foreach ($available_courses as $course): ?>
                                <div class="col-lg-6 mb-4">
                                    <div class="course-card">
                                        <div class="d-flex justify-content-between align-items-start mb-3">
                                            <div>
                                                <span class="course-code"><?php echo htmlspecialchars($course['course_code']); ?></span>
                                                <span class="course-credits"><?php echo htmlspecialchars($course['credits']); ?> Credits</span>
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
                                            <div>
                                                <form method="POST" action="" class="d-inline">
                                                    <input type="hidden" name="course_id" value="<?php echo $course['id']; ?>">
                                                    <button type="submit" name="register_course" class="btn btn-success btn-sm">
                                                        <i class="fas fa-plus me-1"></i>Register
                                                    </button>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Registered Courses Tab -->
                <div class="tab-pane fade" id="registered" role="tabpanel">
                    <?php if (empty($registered_courses)): ?>
                        <div class="empty-state">
                            <i class="fas fa-clipboard-list fa-4x text-muted mb-3"></i>
                            <h4 class="text-muted">No Registered Courses</h4>
                            <p class="text-muted">You haven't registered for any courses yet. Browse available courses to get started.</p>
                            <a href="#available" class="btn btn-primary" data-bs-toggle="tab">
                                <i class="fas fa-book me-2"></i>Browse Courses
                            </a>
                        </div>
                    <?php else: ?>
                        <div class="row">
                            <?php foreach ($registered_courses as $registration): ?>
                                <div class="col-lg-6 mb-4">
                                    <div class="course-card">
                                        <div class="d-flex justify-content-between align-items-start mb-3">
                                            <div>
                                                <span class="course-code"><?php echo htmlspecialchars($registration['course_code']); ?></span>
                                                <span class="course-credits"><?php echo htmlspecialchars($registration['credits']); ?> Credits</span>
                                            </div>
                                            <span class="badge bg-success">Registered</span>
                                        </div>
                                        
                                        <h5 class="mb-2"><?php echo htmlspecialchars($registration['course_name']); ?></h5>
                                        
                                        <div class="mb-3">
                                            <?php if (!empty($registration['program_name'])): ?>
                                                <span class="badge bg-primary me-2"><?php echo htmlspecialchars($registration['program_name']); ?></span>
                                            <?php endif; ?>
                                            <span class="badge bg-info">Academic Year: <?php echo htmlspecialchars($registration['academic_year']); ?></span>
                                        </div>
                                        
                                        <div class="d-flex justify-content-between align-items-center">
                                            <div>
                                                <small class="text-muted">
                                                    <i class="fas fa-chalkboard-teacher me-1"></i>
                                                    <?php echo !empty($registration['lecturer_name']) ? htmlspecialchars($registration['lecturer_name']) : 'Not assigned'; ?>
                                                </small>
                                            </div>
                                            <div>
                                                <form method="POST" action="" class="d-inline" onsubmit="return confirm('Are you sure you want to drop this course?');">
                                                    <input type="hidden" name="registration_id" value="<?php echo $registration['id']; ?>">
                                                    <button type="submit" name="drop_course" class="btn btn-danger btn-sm">
                                                        <i class="fas fa-times me-1"></i>Drop
                                                    </button>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Tab persistence
            const triggerTabList = [].slice.call(document.querySelectorAll('#registrationTabs button'));
            triggerTabList.forEach(function (triggerEl) {
                const tabTrigger = new bootstrap.Tab(triggerEl);
                triggerEl.addEventListener('click', function (event) {
                    event.preventDefault();
                    tabTrigger.show();
                });
            });
        });
    </script>
</body>
</html>