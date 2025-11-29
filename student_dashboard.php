<?php
require_once 'includes/auth.php';
redirectIfNotLoggedIn();

if ($_SESSION['role'] !== 'student') {
    header("Location: unauthorized.php");
    exit();
}

$pdo = getDB();
$student_id = $_SESSION['user_id'];

$student_stmt = $pdo->prepare("SELECT * FROM students WHERE id = ?");
$student_stmt->execute([$student_id]);
$student = $student_stmt->fetch();

$current_year = date('Y');
$current_semester = (date('n') >= 8) ? 1 : 2;

$sc_columns = [];
try {
    $check_columns_stmt = $pdo->prepare("SHOW COLUMNS FROM student_courses");
    $check_columns_stmt->execute();
    $sc_columns = $check_columns_stmt->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {
    $sc_columns = [];
}

$score_select = '';
if (in_array('assignment_score', $sc_columns)) $score_select .= ', sc.assignment_score';
if (in_array('midterm_score', $sc_columns)) $score_select .= ', sc.midterm_score';
if (in_array('final_score', $sc_columns)) $score_select .= ', sc.final_score';
if (in_array('total_score', $sc_columns)) $score_select .= ', sc.total_score';
if (in_array('grade', $sc_columns)) $score_select .= ', sc.grade';

$current_courses = [];
try {
    $courses_stmt = $pdo->prepare("
        SELECT c.* $score_select
        FROM courses c 
        JOIN student_courses sc ON c.id = sc.course_id 
        WHERE sc.student_id = ? AND sc.academic_year = ? AND sc.semester = ?
        ORDER BY c.course_code
    ");
    $courses_stmt->execute([$student_id, $current_year, $current_semester]);
    $current_courses = $courses_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $current_courses = [];
}

$total_credits = 0;
$total_grade_points = 0;
$completed_courses = 0;

foreach ($current_courses as $course) {
    $total_credits += $course['credits'];
    if (isset($course['total_score']) && $course['total_score'] !== null) {
        $completed_courses++;
        $score = $course['total_score'];
        if ($score >= 70) $grade_points = 5.0;
        elseif ($score >= 60) $grade_points = 4.0;
        elseif ($score >= 50) $grade_points = 3.0;
        elseif ($score >= 40) $grade_points = 2.0;
        else $grade_points = 0;
        $total_grade_points += ($grade_points * $course['credits']);
    }
}

$gpa = $total_credits > 0 ? round($total_grade_points / $total_credits, 2) : 0;

$fee_info = null;
try {
    $table_check = $pdo->query("SHOW TABLES LIKE 'fee_structures'")->fetch();
    if ($table_check) {
        $fee_stmt = $pdo->prepare("
            SELECT fs.*, 
                   COALESCE(SUM(sp.amount_paid), 0) as paid_amount,
                   (fs.total_fee - COALESCE(SUM(sp.amount_paid), 0)) as balance
            FROM fee_structures fs
            LEFT JOIN student_payments sp ON fs.program_id = ? AND fs.academic_year = ? AND fs.semester = ? AND sp.student_id = ?
            WHERE fs.program_id = ? AND fs.academic_year = ? AND fs.semester = ?
            GROUP BY fs.id
        ");
        $fee_stmt->execute([1, $current_year, $current_semester, $student_id, 1, $current_year, $current_semester]);
        $fee_info = $fee_stmt->fetch();
    }
} catch (Exception $e) {
    $fee_info = null;
}

$recent_materials = [];
try {
    $materials_stmt = $pdo->prepare("
        SELECT lm.*, c.course_name, c.course_code
        FROM learning_materials lm
        JOIN courses c ON lm.course_id = c.id
        JOIN student_courses sc ON c.id = sc.course_id
        WHERE sc.student_id = ? AND lm.is_active = TRUE
        ORDER BY lm.upload_date DESC
        LIMIT 5
    ");
    $materials_stmt->execute([$student_id]);
    $recent_materials = $materials_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $recent_materials = [];
}

$upcoming_assignments = [];
try {
    $assignments_stmt = $pdo->prepare("
        SELECT a.*, c.course_name, c.course_code, sa.status as submission_status
        FROM assignments a
        JOIN courses c ON a.course_id = c.id
        JOIN student_courses sc ON c.id = sc.course_id
        LEFT JOIN student_assignments sa ON a.id = sa.assignment_id AND sa.student_id = ?
        WHERE sc.student_id = ? AND a.due_date >= CURDATE()
        ORDER BY a.due_date ASC
        LIMIT 5
    ");
    $assignments_stmt->execute([$student_id, $student_id]);
    $upcoming_assignments = $assignments_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $upcoming_assignments = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Portal - HackBridge University</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary: #2c3e50;
            --secondary: #3498db;
            --success: #27ae60;
            --warning: #f39c12;
            --danger: #e74c3c;
            --info: #17a2b8;
            --light: #ecf0f1;
            --dark: #34495e;
        }
        
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .dashboard-wrapper {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            margin: 20px;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }
        
        .navbar-brand {
            font-weight: 700;
            font-size: 1.5rem;
        }
        
        .welcome-section {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
            padding: 3rem 0;
            border-radius: 0 0 30px 30px;
        }
        
        .stat-card {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
            border: none;
            transition: transform 0.3s ease;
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
        
        .course-card {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 1rem;
            border-left: 4px solid var(--secondary);
            transition: all 0.3s ease;
        }
        
        .course-card:hover {
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
            transform: translateX(5px);
        }
        
        .material-item, .assignment-item {
            padding: 1rem;
            border-radius: 10px;
            margin-bottom: 0.5rem;
            background: var(--light);
            border-left: 3px solid var(--info);
        }
        
        .assignment-item.urgent {
            border-left-color: var(--danger);
            background: #ffeaea;
        }
        
        .grade-badge {
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-weight: 600;
        }
        
        .grade-A { background: #d4edda; color: #155724; }
        .grade-B { background: #d1ecf1; color: #0c5460; }
        .grade-C { background: #fff3cd; color: #856404; }
        .grade-D { background: #f8d7da; color: #721c24; }
        
        .quick-action {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            text-align: center;
            color: var(--dark);
            text-decoration: none;
            display: block;
            transition: all 0.3s ease;
            border: 2px solid transparent;
        }
        
        .quick-action:hover {
            border-color: var(--secondary);
            transform: translateY(-3px);
            color: var(--dark);
        }
        
        .progress-ring {
            width: 80px;
            height: 80px;
        }
        
        .progress-ring-circle {
            transition: stroke-dashoffset 0.35s;
            transform: rotate(-90deg);
            transform-origin: 50% 50%;
        }
        
        .bg-primary-light { background-color: rgba(52, 152, 219, 0.1); color: var(--secondary); }
        .bg-success-light { background-color: rgba(39, 174, 96, 0.1); color: var(--success); }
        .bg-warning-light { background-color: rgba(243, 156, 18, 0.1); color: var(--warning); }
        .bg-info-light { background-color: rgba(23, 162, 184, 0.1); color: var(--info); }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark" style="background: rgba(44, 62, 80, 0.95);">
        <div class="container">
            <a class="navbar-brand" href="#">
                <i class="fas fa-graduation-cap me-2"></i>
                HackBridge University
            </a>
            <div class="navbar-nav ms-auto">
                <div class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle text-white" href="#" role="button" data-bs-toggle="dropdown">
                        <i class="fas fa-user-circle me-1"></i>
                        <?php echo htmlspecialchars($student['full_name'] ?? 'Student'); ?>
                    </a>
                    <ul class="dropdown-menu">
                        <li><a class="dropdown-item" href="profile.php"><i class="fas fa-user me-2"></i>Profile</a></li>
                        <li><a class="dropdown-item" href="settings.php"><i class="fas fa-cog me-2"></i>Settings</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a></li>
                    </ul>
                </div>
            </div>
        </div>
    </nav>

    <div class="dashboard-wrapper">
        <div class="welcome-section">
            <div class="container">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h1 class="display-5 fw-bold mb-2">Welcome back, <?php echo htmlspecialchars($student['full_name'] ?? 'Student'); ?>!</h1>
                        <p class="lead mb-0">
                            <?php echo htmlspecialchars($student['program_name'] ?? 'General Studies'); ?> • 
                            Student ID: <?php echo htmlspecialchars($student['student_id'] ?? $student_id); ?>
                        </p>
                    </div>
                    <div class="col-md-4 text-end">
                        <div class="bg-white text-dark rounded-pill px-4 py-2 d-inline-block">
                            <i class="fas fa-star me-2 text-warning"></i>
                            Current GPA: <strong class="fs-5"><?php echo $gpa; ?></strong>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="container py-4">
            <div class="row g-4">
                <div class="col-lg-3 col-md-6">
                    <div class="stat-card">
                        <div class="stat-icon bg-primary-light">
                            <i class="fas fa-book-open"></i>
                        </div>
                        <h3 class="fw-bold"><?php echo count($current_courses); ?></h3>
                        <p class="text-muted mb-0">Current Courses</p>
                    </div>
                </div>
                <div class="col-lg-3 col-md-6">
                    <div class="stat-card">
                        <div class="stat-icon bg-success-light">
                            <i class="fas fa-check-circle"></i>
                        </div>
                        <h3 class="fw-bold"><?php echo $completed_courses; ?></h3>
                        <p class="text-muted mb-0">Completed</p>
                    </div>
                </div>
                <div class="col-lg-3 col-md-6">
                    <div class="stat-card">
                        <div class="stat-icon bg-info-light">
                            <i class="fas fa-credit-card"></i>
                        </div>
                        <h3 class="fw-bold">Ksh <?php echo number_format(($fee_info && is_array($fee_info)) ? $fee_info['balance'] : 0); ?></h3>
                        <p class="text-muted mb-0">Fee Balance</p>
                    </div>
                </div>
                <div class="col-lg-3 col-md-6">
                    <div class="stat-card">
                        <div class="stat-icon bg-warning-light">
                            <i class="fas fa-tasks"></i>
                        </div>
                        <h3 class="fw-bold"><?php echo count($upcoming_assignments); ?></h3>
                        <p class="text-muted mb-0">Pending Assignments</p>
                    </div>
                </div>
            </div>

            <div class="row g-4 mt-2">
                <div class="col-lg-8">
                    <div class="stat-card">
                        <div class="d-flex justify-content-between align-items-center mb-4">
                            <h4 class="fw-bold mb-0">Current Semester Courses</h4>
                            <span class="badge bg-primary"><?php echo count($current_courses); ?> Courses</span>
                        </div>
                        <div class="row g-3">
                            <?php if (count($current_courses) > 0): ?>
                                <?php foreach ($current_courses as $course): ?>
                                <div class="col-md-6">
                                    <div class="course-card">
                                        <div class="d-flex justify-content-between align-items-start mb-2">
                                            <h6 class="fw-bold text-dark"><?php echo htmlspecialchars($course['course_code']); ?></h6>
                                            <?php if (isset($course['grade']) && $course['grade']): ?>
                                            <span class="grade-badge grade-<?php echo $course['grade']; ?>">
                                                Grade: <?php echo $course['grade']; ?>
                                            </span>
                                            <?php endif; ?>
                                        </div>
                                        <p class="text-muted small mb-2"><?php echo htmlspecialchars($course['course_name']); ?></p>
                                        <div class="d-flex justify-content-between align-items-center">
                                            <span class="badge bg-light text-dark">
                                                <i class="fas fa-star me-1 text-warning"></i>
                                                <?php echo $course['credits']; ?> Credits
                                            </span>
                                            <?php if (isset($course['total_score'])): ?>
                                            <span class="badge bg-light text-dark">
                                                Score: <?php echo $course['total_score']; ?>
                                            </span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="col-12">
                                    <div class="text-center py-4">
                                        <i class="fas fa-book fa-3x text-muted mb-3"></i>
                                        <p class="text-muted">No courses enrolled for this semester</p>
                                        <a href="course_registration.php" class="btn btn-primary">Register Courses</a>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="row g-4">
                        <div class="col-md-6">
                            <div class="stat-card">
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <h5 class="fw-bold mb-0">E-Learning Materials</h5>
                                    <a href="materials.php" class="btn btn-sm btn-outline-primary">View All</a>
                                </div>
                                <?php if (count($recent_materials) > 0): ?>
                                    <?php foreach ($recent_materials as $material): ?>
                                    <div class="material-item">
                                        <div class="d-flex justify-content-between align-items-start">
                                            <div>
                                                <h6 class="fw-bold mb-1"><?php echo htmlspecialchars($material['title']); ?></h6>
                                                <p class="small text-muted mb-1"><?php echo htmlspecialchars($material['course_code']); ?></p>
                                            </div>
                                            <i class="fas fa-download text-primary"></i>
                                        </div>
                                        <small class="text-muted">
                                            <i class="far fa-clock me-1"></i>
                                            <?php echo date('M j, Y', strtotime($material['upload_date'])); ?>
                                        </small>
                                    </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <p class="text-muted text-center py-3">No recent materials available</p>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="stat-card">
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <h5 class="fw-bold mb-0">Upcoming Assignments</h5>
                                    <a href="assignments.php" class="btn btn-sm btn-outline-primary">View All</a>
                                </div>
                                <?php if (count($upcoming_assignments) > 0): ?>
                                    <?php foreach ($upcoming_assignments as $assignment): 
                                        $days_left = floor((strtotime($assignment['due_date']) - time()) / (60 * 60 * 24));
                                        $is_urgent = $days_left <= 2;
                                    ?>
                                    <div class="assignment-item <?php echo $is_urgent ? 'urgent' : ''; ?>">
                                        <div class="d-flex justify-content-between align-items-start mb-2">
                                            <h6 class="fw-bold mb-1"><?php echo htmlspecialchars($assignment['title']); ?></h6>
                                            <span class="badge <?php echo $is_urgent ? 'bg-danger' : 'bg-warning'; ?>">
                                                <?php echo $days_left; ?>d left
                                            </span>
                                        </div>
                                        <p class="small text-muted mb-2"><?php echo htmlspecialchars($assignment['course_code']); ?></p>
                                        <div class="d-flex justify-content-between align-items-center">
                                            <small class="text-muted">
                                                Due: <?php echo date('M j, Y', strtotime($assignment['due_date'])); ?>
                                            </small>
                                            <span class="badge bg-light text-dark">
                                                <?php echo $assignment['submission_status'] ?? 'Not Started'; ?>
                                            </span>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <p class="text-muted text-center py-3">No upcoming assignments</p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-4">
                    <div class="stat-card">
                        <h5 class="fw-bold mb-4">Quick Actions</h5>
                        <div class="row g-3">
                            <div class="col-6">
                                <a href="course_registration.php" class="quick-action">
                                    <i class="fas fa-book fa-2x mb-3 text-primary"></i>
                                    <h6>Course Registration</h6>
                                </a>
                            </div>
                            <div class="col-6">
                                <a href="elearning.php" class="quick-action">
                                    <i class="fas fa-laptop-code fa-2x mb-3 text-success"></i>
                                    <h6>E-Learning</h6>
                                </a>
                            </div>
                            <div class="col-6">
                                <a href="fees.php" class="quick-action">
                                    <i class="fas fa-money-bill-wave fa-2x mb-3 text-warning"></i>
                                    <h6>Fee Payment</h6>
                                </a>
                            </div>
                            <div class="col-6">
                                <a href="results.php" class="quick-action">
                                    <i class="fas fa-chart-bar fa-2x mb-3 text-info"></i>
                                    <h6>Results</h6>
                                </a>
                            </div>
                            <div class="col-6">
                                <a href="timetable.php" class="quick-action">
                                    <i class="fas fa-calendar-alt fa-2x mb-3 text-secondary"></i>
                                    <h6>Timetable</h6>
                                </a>
                            </div>
                            <div class="col-6">
                                <a href="library.php" class="quick-action">
                                    <i class="fas fa-book-reader fa-2x mb-3 text-dark"></i>
                                    <h6>Library</h6>
                                </a>
                            </div>
                        </div>
                    </div>

                    <div class="stat-card">
                        <h5 class="fw-bold mb-4">Fee Summary</h5>
                        <?php if ($fee_info && is_array($fee_info)): ?>
                        <div class="mb-3">
                            <div class="d-flex justify-content-between mb-2">
                                <span>Tuition Fee:</span>
                                <strong>Ksh <?php echo number_format($fee_info['tuition_fee']); ?></strong>
                            </div>
                            <div class="d-flex justify-content-between mb-2">
                                <span>Other Fees:</span>
                                <strong>Ksh <?php echo number_format(($fee_info['registration_fee'] ?? 0) + ($fee_info['library_fee'] ?? 0) + ($fee_info['technology_fee'] ?? 0)); ?></strong>
                            </div>
                            <hr>
                            <div class="d-flex justify-content-between mb-2">
                                <span>Total Fee:</span>
                                <strong>Ksh <?php echo number_format($fee_info['total_fee']); ?></strong>
                            </div>
                            <div class="d-flex justify-content-between mb-2">
                                <span>Amount Paid:</span>
                                <strong class="text-success">Ksh <?php echo number_format($fee_info['paid_amount']); ?></strong>
                            </div>
                            <div class="d-flex justify-content-between mb-3">
                                <span>Balance:</span>
                                <strong class="text-danger">Ksh <?php echo number_format($fee_info['balance']); ?></strong>
                            </div>
                            <a href="fees.php" class="btn btn-primary w-100">Pay Fees</a>
                        </div>
                        <?php else: ?>
                        <div class="text-center py-3">
                            <i class="fas fa-money-bill-wave fa-2x text-muted mb-2"></i>
                            <p class="text-muted mb-0">Fee information not available</p>
                            <a href="fees.php" class="btn btn-outline-primary btn-sm mt-2">Check Fees</a>
                        </div>
                        <?php endif; ?>
                    </div>

                    <div class="stat-card">
                        <h5 class="fw-bold mb-4">Academic Progress</h5>
                        <div class="text-center">
                            <div class="position-relative d-inline-block mb-3">
                                <svg class="progress-ring" width="120" height="120">
                                    <circle class="progress-ring-circle" stroke="#3498db" stroke-width="8" 
                                            fill="transparent" r="52" cx="60" cy="60"
                                            stroke-dasharray="326.56" 
                                            stroke-dashoffset="<?php echo 326.56 * (1 - ($completed_courses / max(count($current_courses), 1))); ?>">
                                    </circle>
                                </svg>
                                <div class="position-absolute top-50 start-50 translate-middle">
                                    <h3 class="fw-bold mb-0"><?php echo count($current_courses) > 0 ? round(($completed_courses / count($current_courses)) * 100) : 0; ?>%</h3>
                                </div>
                            </div>
                            <p class="text-muted">Course Completion Progress</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const statCards = document.querySelectorAll('.stat-card');
            statCards.forEach((card, index) => {
                setTimeout(() => {
                    card.style.opacity = '0';
                    card.style.transform = 'translateY(20px)';
                    card.style.transition = 'all 0.5s ease';
                    setTimeout(() => {
                        card.style.opacity = '1';
                        card.style.transform = 'translateY(0)';
                    }, 50);
                }, index * 100);
            });
        });
    </script>
</body>
</html>