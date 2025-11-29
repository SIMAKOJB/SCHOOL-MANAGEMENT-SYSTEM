<?php
require_once 'includes/auth.php';
redirectIfNotLoggedIn();

$pdo = getDB();
$user_id = $_SESSION['user_id'];
$role = $_SESSION['role'];
$full_name = $_SESSION['full_name'] ?? 'User';

$timetable = [];
$courses = [];
$error = '';
$success = '';

// Define days of the week
$days_of_week = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
$time_slots = [
    '08:00-09:00', '09:00-10:00', '10:00-11:00', '11:00-12:00',
    '12:00-13:00', '13:00-14:00', '14:00-15:00', '15:00-16:00',
    '16:00-17:00', '17:00-18:00'
];

// Get timetable data based on user role
try {
    if ($role === 'student') {
        // Get student's timetable based on registered courses
        $timetable_query = "
            SELECT ss.*, c.course_code, c.course_name, u.full_name as lecturer_name, 
                   cl.class_name, cl.room_number
            FROM staff_schedule ss
            JOIN courses c ON ss.course_id = c.id
            JOIN users u ON ss.staff_id = u.id
            JOIN classes cl ON ss.class_id = cl.id
            JOIN student_courses sc ON c.id = sc.course_id
            WHERE sc.student_id = ? AND sc.status = 'registered'
            ORDER BY 
                FIELD(ss.day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'),
                ss.start_time
        ";
        $stmt = $pdo->prepare($timetable_query);
        $stmt->execute([$user_id]);
        $timetable = $stmt->fetchAll();
        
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
        // Get lecturer's timetable
        $timetable_query = "
            SELECT ss.*, c.course_code, c.course_name, u.full_name as lecturer_name, 
                   cl.class_name, cl.room_number
            FROM staff_schedule ss
            JOIN courses c ON ss.course_id = c.id
            JOIN users u ON ss.staff_id = u.id
            JOIN classes cl ON ss.class_id = cl.id
            WHERE ss.staff_id = ?
            ORDER BY 
                FIELD(ss.day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'),
                ss.start_time
        ";
        $stmt = $pdo->prepare($timetable_query);
        $stmt->execute([$user_id]);
        $timetable = $stmt->fetchAll();
        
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
        
    } else {
        // Admin sees all timetable data
        $timetable_query = "
            SELECT ss.*, c.course_code, c.course_name, u.full_name as lecturer_name, 
                   cl.class_name, cl.room_number
            FROM staff_schedule ss
            JOIN courses c ON ss.course_id = c.id
            JOIN users u ON ss.staff_id = u.id
            JOIN classes cl ON ss.class_id = cl.id
            ORDER BY 
                FIELD(ss.day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'),
                ss.start_time
        ";
        $stmt = $pdo->query($timetable_query);
        $timetable = $stmt->fetchAll();
        
        // Get all courses for filter
        $courses_query = "SELECT * FROM courses ORDER BY course_code";
        $stmt = $pdo->query($courses_query);
        $courses = $stmt->fetchAll();
    }
} catch (Exception $e) {
    $error = "Failed to load timetable data: " . $e->getMessage();
}

// Filter by course if selected
$selected_course_id = $_GET['course_id'] ?? 0;
if ($selected_course_id > 0) {
    $timetable = array_filter($timetable, function($slot) use ($selected_course_id) {
        return $slot['course_id'] == $selected_course_id;
    });
}

// Organize timetable data by day and time
$organized_timetable = [];
foreach ($timetable as $slot) {
    $day = $slot['day_of_week'];
    $time_key = $slot['start_time'] . '-' . $slot['end_time'];
    
    if (!isset($organized_timetable[$day])) {
        $organized_timetable[$day] = [];
    }
    
    $organized_timetable[$day][$time_key] = $slot;
}

// Get current week information
$current_week = date('W');
$current_year = date('Y');
$week_start = date('Y-m-d', strtotime('monday this week'));
$week_end = date('Y-m-d', strtotime('sunday this week'));

// Handle timetable management (admin and lecturers only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_schedule']) && in_array($role, ['admin', 'lecturer'])) {
    $course_id = intval($_POST['course_id'] ?? 0);
    $class_id = intval($_POST['class_id'] ?? 0);
    $day_of_week = $_POST['day_of_week'] ?? '';
    $start_time = $_POST['start_time'] ?? '';
    $end_time = $_POST['end_time'] ?? '';
    $subject = trim($_POST['subject'] ?? '');
    
    if (empty($course_id) || empty($class_id) || empty($day_of_week) || empty($start_time) || empty($end_time)) {
        $error = "All fields are required except subject.";
    } else {
        // Check if user has permission to add schedule
        $can_add = false;
        if ($role === 'admin') {
            $can_add = true;
        } elseif ($role === 'lecturer') {
            $check_stmt = $pdo->prepare("SELECT id FROM courses WHERE id = ? AND lecturer_id = ?");
            $check_stmt->execute([$course_id, $user_id]);
            $can_add = (bool)$check_stmt->fetch();
        }
        
        if (!$can_add) {
            $error = "You don't have permission to add schedule for this course.";
        } else {
            try {
                // Check for schedule conflicts
                $conflict_stmt = $pdo->prepare("
                    SELECT id FROM staff_schedule 
                    WHERE staff_id = ? AND day_of_week = ? AND (
                        (start_time <= ? AND end_time > ?) OR 
                        (start_time < ? AND end_time >= ?) OR
                        (start_time >= ? AND end_time <= ?)
                    )
                ");
                $conflict_stmt->execute([$user_id, $day_of_week, $start_time, $start_time, $end_time, $end_time, $start_time, $end_time]);
                
                if ($conflict_stmt->fetch()) {
                    $error = "Schedule conflict detected. You already have a class scheduled at this time.";
                } else {
                    $insert_stmt = $pdo->prepare("
                        INSERT INTO staff_schedule (staff_id, course_id, class_id, day_of_week, start_time, end_time, subject)
                        VALUES (?, ?, ?, ?, ?, ?, ?)
                    ");
                    $insert_stmt->execute([$user_id, $course_id, $class_id, $day_of_week, $start_time, $end_time, $subject]);
                    
                    // Log activity
                    $course_info = $pdo->prepare("SELECT course_code FROM courses WHERE id = ?");
                    $course_info->execute([$course_id]);
                    $course = $course_info->fetch();
                    
                    $activity_stmt = $pdo->prepare("
                        INSERT INTO activities (description, user_id, activity_type) 
                        VALUES (?, ?, 'timetable')
                    ");
                    $activity_stmt->execute(["New schedule added: {$course['course_code']} on $day_ofweek $start_time-$end_time", $user_id]);
                    
                    $success = "Schedule added successfully!";
                    
                    // Refresh timetable data
                    header("Location: timetable.php");
                    exit();
                }
            } catch (Exception $e) {
                $error = "Failed to add schedule: " . $e->getMessage();
            }
        }
    }
}

// Get classes for schedule management
$classes = [];
try {
    $classes_stmt = $pdo->query("SELECT * FROM classes ORDER BY class_name");
    $classes = $classes_stmt->fetchAll();
} catch (Exception $e) {
    // Continue without classes data
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Timetable - HackBridge School</title>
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
        
        .timetable-container {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            margin: 20px;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }
        
        .timetable-header {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
            padding: 2rem 0;
            margin-bottom: 2rem;
        }
        
        .timetable-table {
            background: white;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
        }
        
        .timetable-table th {
            background: var(--primary);
            color: white;
            font-weight: 600;
            text-align: center;
            padding: 1rem;
        }
        
        .timetable-table td {
            padding: 0.75rem;
            vertical-align: top;
            border: 1px solid #dee2e6;
        }
        
        .time-slot-header {
            background: #f8f9fa;
            font-weight: 600;
            text-align: center;
        }
        
        .class-slot {
            background: #e8f4fd;
            border-radius: 8px;
            padding: 0.5rem;
            margin-bottom: 0.25rem;
            border-left: 4px solid var(--secondary);
            font-size: 0.85rem;
        }
        
        .class-slot:hover {
            background: #d1ecf1;
            transform: translateX(2px);
            transition: all 0.2s ease;
        }
        
        .course-code {
            font-weight: 600;
            color: var(--primary);
        }
        
        .room-number {
            background: var(--success);
            color: white;
            padding: 0.2rem 0.5rem;
            border-radius: 12px;
            font-size: 0.75rem;
            margin-left: 0.5rem;
        }
        
        .lecturer-name {
            color: #6c757d;
            font-size: 0.8rem;
            margin-top: 0.25rem;
        }
        
        .empty-slot {
            color: #6c757d;
            font-style: italic;
            text-align: center;
            padding: 1rem;
        }
        
        .current-slot {
            background: #fff3cd !important;
            border-left: 4px solid var(--warning) !important;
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
        
        .week-navigation {
            background: white;
            border-radius: 10px;
            padding: 1rem;
            margin-bottom: 1rem;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        @media (max-width: 768px) {
            .timetable-table {
                font-size: 0.8rem;
            }
            
            .class-slot {
                font-size: 0.75rem;
                padding: 0.25rem;
            }
            
            .timetable-table th,
            .timetable-table td {
                padding: 0.5rem 0.25rem;
            }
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
                <a class="nav-link" href="assignments.php">
                    <i class="fas fa-tasks me-1"></i>Assignments
                </a>
                <a class="nav-link active" href="timetable.php">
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
    
    <div class="timetable-container">
        <div class="timetable-header">
            <div class="container">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h1 class="h2 mb-2">
                            <i class="fas fa-calendar-alt me-2"></i>
                            Class Timetable
                        </h1>
                        <p class="mb-0">
                            <?php echo $role === 'student' ? 'Your weekly class schedule' : ($role === 'lecturer' ? 'Your teaching schedule' : 'School timetable management'); ?>
                        </p>
                    </div>
                    <div class="col-md-4 text-md-end">
                        <span class="badge bg-light text-dark">
                            <i class="fas fa-clock me-1"></i>
                            Week <?php echo $current_week; ?>, <?php echo $current_year; ?>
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

            <!-- Week Navigation and Filters -->
            <div class="week-navigation">
                <div class="row align-items-center">
                    <div class="col-md-4">
                        <h5 class="mb-0">
                            <i class="fas fa-calendar-week me-2"></i>
                            <?php echo date('F j', strtotime($week_start)); ?> - <?php echo date('F j, Y', strtotime($week_end)); ?>
                        </h5>
                    </div>
                    <div class="col-md-4">
                        <?php if (!empty($courses)): ?>
                        <form method="GET" action="" class="d-flex">
                            <select class="form-select me-2" name="course_id" onchange="this.form.submit()">
                                <option value="0">All Courses</option>
                                <?php foreach ($courses as $course): ?>
                                    <option value="<?php echo $course['id']; ?>" 
                                        <?php echo $selected_course_id == $course['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($course['course_code']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if ($selected_course_id > 0): ?>
                                <a href="timetable.php" class="btn btn-outline-secondary">
                                    <i class="fas fa-times"></i>
                                </a>
                            <?php endif; ?>
                        </form>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-4 text-md-end">
                        <?php if (in_array($role, ['admin', 'lecturer'])): ?>
                            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addScheduleModal">
                                <i class="fas fa-plus me-2"></i>Add Schedule
                            </button>
                        <?php endif; ?>
                        <button class="btn btn-outline-secondary" onclick="window.print()">
                            <i class="fas fa-print me-2"></i>Print
                        </button>
                    </div>
                </div>
            </div>

            <!-- Quick Stats -->
            <div class="row mb-4">
                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="stats-card">
                        <i class="fas fa-calendar-day fa-2x text-primary mb-2"></i>
                        <h4><?php echo count($timetable); ?></h4>
                        <p class="mb-0">Total Classes</p>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="stats-card">
                        <i class="fas fa-book fa-2x text-success mb-2"></i>
                        <h4><?php echo count(array_unique(array_column($timetable, 'course_id'))); ?></h4>
                        <p class="mb-0">Courses</p>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="stats-card">
                        <i class="fas fa-chalkboard-teacher fa-2x text-info mb-2"></i>
                        <h4><?php echo count(array_unique(array_column($timetable, 'staff_id'))); ?></h4>
                        <p class="mb-0">Lecturers</p>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="stats-card">
                        <i class="fas fa-door-open fa-2x text-warning mb-2"></i>
                        <h4><?php echo count(array_unique(array_column($timetable, 'class_id'))); ?></h4>
                        <p class="mb-0">Classrooms</p>
                    </div>
                </div>
            </div>

            <!-- Timetable -->
            <div class="table-responsive">
                <table class="table table-bordered timetable-table">
                    <thead>
                        <tr>
                            <th class="time-slot-header">Time</th>
                            <?php foreach ($days_of_week as $day): ?>
                                <th><?php echo $day; ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($time_slots as $time_slot): 
                            list($start_time, $end_time) = explode('-', $time_slot);
                            $current_time = date('H:i');
                            $is_current_time = ($current_time >= $start_time && $current_time < $end_time);
                        ?>
                            <tr>
                                <td class="time-slot-header <?php echo $is_current_time ? 'table-warning' : ''; ?>">
                                    <?php echo $time_slot; ?>
                                    <?php if ($is_current_time): ?>
                                        <br><small class="text-warning">Now</small>
                                    <?php endif; ?>
                                </td>
                                <?php foreach ($days_of_week as $day): 
                                    $slot_data = $organized_timetable[$day][$time_slot] ?? null;
                                    $is_current_day = (date('l') === $day && $is_current_time);
                                ?>
                                    <td class="<?php echo $is_current_day ? 'current-slot' : ''; ?>">
                                        <?php if ($slot_data): ?>
                                            <div class="class-slot">
                                                <div>
                                                    <span class="course-code"><?php echo htmlspecialchars($slot_data['course_code']); ?></span>
                                                    <span class="room-number"><?php echo htmlspecialchars($slot_data['room_number']); ?></span>
                                                </div>
                                                <div class="lecturer-name">
                                                    <i class="fas fa-user me-1"></i>
                                                    <?php echo htmlspecialchars($slot_data['lecturer_name']); ?>
                                                </div>
                                                <?php if (!empty($slot_data['subject'])): ?>
                                                    <div class="text-muted small">
                                                        <?php echo htmlspecialchars($slot_data['subject']); ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        <?php else: ?>
                                            <div class="empty-slot">-</div>
                                        <?php endif; ?>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Legend -->
            <div class="row mt-4">
                <div class="col-12">
                    <div class="card">
                        <div class="card-body">
                            <h6 class="card-title"><i class="fas fa-info-circle me-2"></i>Timetable Legend</h6>
                            <div class="row">
                                <div class="col-md-3">
                                    <span class="class-slot d-inline-block me-2"></span>
                                    <small>Regular Class</small>
                                </div>
                                <div class="col-md-3">
                                    <span class="class-slot current-slot d-inline-block me-2"></span>
                                    <small>Current Class</small>
                                </div>
                                <div class="col-md-3">
                                    <span class="room-number d-inline-block me-2">R101</span>
                                    <small>Room Number</small>
                                </div>
                                <div class="col-md-3">
                                    <span class="time-slot-header table-warning d-inline-block me-2 p-1">Time</span>
                                    <small>Current Time Slot</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Add Schedule Modal (Lecturers and Admin Only) -->
    <?php if (in_array($role, ['lecturer', 'admin'])): ?>
    <div class="modal fade" id="addScheduleModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Add Schedule</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="">
                    <div class="modal-body">
                        <div class="row">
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
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Classroom</label>
                                <select class="form-select" name="class_id" required>
                                    <option value="">Select Classroom</option>
                                    <?php foreach ($classes as $class): ?>
                                        <option value="<?php echo $class['id']; ?>">
                                            <?php echo htmlspecialchars($class['class_name'] . ' (' . $class['room_number'] . ')'); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Day of Week</label>
                                <select class="form-select" name="day_of_week" required>
                                    <option value="">Select Day</option>
                                    <?php foreach ($days_of_week as $day): ?>
                                        <option value="<?php echo $day; ?>"><?php echo $day; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Start Time</label>
                                <select class="form-select" name="start_time" required>
                                    <option value="">Select Start Time</option>
                                    <?php for ($hour = 8; $hour <= 17; $hour++): ?>
                                        <?php for ($minute = 0; $minute < 60; $minute += 30): ?>
                                            <?php $time = sprintf('%02d:%02d', $hour, $minute); ?>
                                            <option value="<?php echo $time; ?>"><?php echo $time; ?></option>
                                        <?php endfor; ?>
                                    <?php endfor; ?>
                                </select>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">End Time</label>
                                <select class="form-select" name="end_time" required>
                                    <option value="">Select End Time</option>
                                    <?php for ($hour = 9; $hour <= 18; $hour++): ?>
                                        <?php for ($minute = 0; $minute < 60; $minute += 30): ?>
                                            <?php $time = sprintf('%02d:%02d', $hour, $minute); ?>
                                            <option value="<?php echo $time; ?>"><?php echo $time; ?></option>
                                        <?php endfor; ?>
                                    <?php endfor; ?>
                                </select>
                            </div>
                            <div class="col-12 mb-3">
                                <label class="form-label">Subject/Topic (Optional)</label>
                                <input type="text" class="form-control" name="subject" 
                                       placeholder="e.g., Introduction to Programming, Chapter 1">
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="add_schedule" class="btn btn-primary">Add Schedule</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Auto-update current time highlighting
            function updateCurrentTime() {
                const now = new Date();
                const currentHour = now.getHours();
                const currentMinute = now.getMinutes();
                const currentTime = currentHour + ':' + (currentMinute < 10 ? '0' : '') + currentMinute;
                
                // Remove all current highlights
                document.querySelectorAll('.current-slot, .table-warning').forEach(el => {
                    el.classList.remove('current-slot', 'table-warning');
                });
                
                // Add highlights to current time slot
                document.querySelectorAll('.time-slot-header').forEach(header => {
                    const timeRange = header.textContent.split('Now')[0].trim();
                    const [start, end] = timeRange.split('-');
                    
                    if (currentTime >= start && currentTime < end) {
                        header.classList.add('table-warning');
                        
                        // Find corresponding day cell
                        const row = header.parentElement;
                        const dayIndex = now.getDay(); // 0 = Sunday, 1 = Monday, etc.
                        // Adjust for our timetable (Monday = 0 in our array)
                        const adjustedDayIndex = dayIndex === 0 ? 6 : dayIndex - 1;
                        
                        if (row.cells[adjustedDayIndex + 1]) { // +1 because first cell is time
                            row.cells[adjustedDayIndex + 1].classList.add('current-slot');
                        }
                    }
                });
            }
            
            // Update every minute
            updateCurrentTime();
            setInterval(updateCurrentTime, 60000);
            
            // Time validation for schedule form
            const startTimeSelect = document.querySelector('select[name="start_time"]');
            const endTimeSelect = document.querySelector('select[name="end_time"]');
            
            if (startTimeSelect && endTimeSelect) {
                startTimeSelect.addEventListener('change', function() {
                    const startTime = this.value;
                    if (startTime) {
                        // Enable only end times after start time
                        Array.from(endTimeSelect.options).forEach(option => {
                            if (option.value && option.value <= startTime) {
                                option.disabled = true;
                            } else {
                                option.disabled = false;
                            }
                        });
                        
                        // Reset end time if it's now invalid
                        if (endTimeSelect.value && endTimeSelect.value <= startTime) {
                            endTimeSelect.value = '';
                        }
                    }
                });
            }
            
            // Print styles
            const style = document.createElement('style');
            style.innerHTML = `
                @media print {
                    .navbar, .week-navigation, .btn, .modal, .alert {
                        display: none !important;
                    }
                    .timetable-container {
                        margin: 0 !important;
                        box-shadow: none !important;
                    }
                    body {
                        background: white !important;
                    }
                    .timetable-table {
                        box-shadow: none !important;
                    }
                }
            `;
            document.head.appendChild(style);
        });
    </script>
</body>
</html>