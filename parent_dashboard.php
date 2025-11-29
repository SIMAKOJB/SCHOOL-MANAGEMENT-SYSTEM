<?php
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'parent') {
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

$parent_id = $_SESSION['user_id'];
$parent_name = $_SESSION['full_name'];

// Handle logout
if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: login.php");
    exit();
}

// Handle student linking request
if (isset($_POST['link_student'])) {
    $student_code = trim($_POST['student_code']);
    
    // FIXED: Search by student id (primary key) OR email OR phone
    // Since student_id field is NULL, we'll use the primary key 'id' or searchable fields
    $student_stmt = $pdo->prepare("
        SELECT s.id, s.full_name, s.program_id, p.program_name
        FROM students s 
        LEFT JOIN programs p ON s.program_id = p.id
        WHERE (s.id = ? OR s.email = ? OR s.phone = ?) 
        AND s.status = 'Active'
        LIMIT 1
    ");
    $student_stmt->execute([$student_code, $student_code, $student_code]);
    $student = $student_stmt->fetch();
    
    if ($student) {
        // Check if relationship already exists
        $check_stmt = $pdo->prepare("
            SELECT id FROM student_parents 
            WHERE student_id = ? AND parent_id = ?
        ");
        $check_stmt->execute([$student['id'], $parent_id]);
        
        if (!$check_stmt->fetch()) {
            // Create parent-student relationship
            $link_stmt = $pdo->prepare("
                INSERT INTO student_parents (student_id, parent_id, relationship, created_at) 
                VALUES (?, ?, 'parent', NOW())
            ");
            if ($link_stmt->execute([$student['id'], $parent_id])) {
                $link_success = "Successfully linked to student: " . htmlspecialchars($student['full_name']);
            } else {
                $link_error = "Failed to link student. Please try again.";
            }
        } else {
            $link_error = "You are already linked to this student";
        }
    } else {
        $link_error = "Student not found. Please check the Student ID, Email, or Phone Number and try again.";
    }
}

// Get students linked to this parent
$students_stmt = $pdo->prepare("
    SELECT s.*, p.program_name, p.program_level
    FROM students s 
    LEFT JOIN student_parents sp ON s.id = sp.student_id 
    LEFT JOIN programs p ON s.program_id = p.id
    WHERE sp.parent_id = ?
    ORDER BY s.full_name
");
$students_stmt->execute([$parent_id]);
$students = $students_stmt->fetchAll(PDO::FETCH_ASSOC);

$selected_student = null;
$student_grades = [];
$student_courses = [];
$student_attendance = [];
$student_fees = [];
$fee_balance = 0;
$recent_messages = [];
$upcoming_events = [];

if (isset($_GET['student_id']) && !empty($_GET['student_id'])) {
    $student_id = $_GET['student_id'];
    
    // Verify this student belongs to this parent
    $verify_stmt = $pdo->prepare("
        SELECT s.*, p.program_name, p.program_level
        FROM students s 
        LEFT JOIN student_parents sp ON s.id = sp.student_id 
        LEFT JOIN programs p ON s.program_id = p.id
        WHERE s.id = ? AND sp.parent_id = ?
    ");
    $verify_stmt->execute([$student_id, $parent_id]);
    $selected_student = $verify_stmt->fetch();
    
    if ($selected_student) {
        // Get student's courses and grades
        $grades_stmt = $pdo->prepare("
            SELECT c.course_code, c.course_name, c.credits,
                   COALESCE(SUM(CASE WHEN g.grade_type = 'assignment' THEN g.score ELSE 0 END), 0) as assignment_score,
                   COALESCE(SUM(CASE WHEN g.grade_type = 'midterm' THEN g.score ELSE 0 END), 0) as midterm_score,
                   COALESCE(SUM(CASE WHEN g.grade_type = 'final' THEN g.score ELSE 0 END), 0) as final_score,
                   COALESCE(SUM(g.score), 0) as total_score,
                   u.full_name as lecturer_name
            FROM student_courses sc
            JOIN courses c ON sc.course_id = c.id
            LEFT JOIN grades g ON c.id = g.course_id AND g.student_id = ?
            LEFT JOIN users u ON c.lecturer_id = u.id
            WHERE sc.student_id = ? AND sc.status = 'registered'
            GROUP BY c.id, c.course_code, c.course_name, c.credits, u.full_name
            ORDER BY c.course_code
        ");
        $grades_stmt->execute([$student_id, $student_id]);
        $student_grades = $grades_stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Get attendance records for current month
        $attendance_stmt = $pdo->prepare("
            SELECT 
                COUNT(*) as total_days,
                COUNT(CASE WHEN status = 'present' THEN 1 END) as present_days,
                COUNT(CASE WHEN status = 'absent' THEN 1 END) as absent_days,
                COUNT(CASE WHEN status = 'late' THEN 1 END) as late_days,
                COUNT(CASE WHEN status = 'excused' THEN 1 END) as excused_days
            FROM attendance 
            WHERE student_id = ? AND MONTH(date) = MONTH(CURDATE()) AND YEAR(date) = YEAR(CURDATE())
        ");
        $attendance_stmt->execute([$student_id]);
        $student_attendance = $attendance_stmt->fetch();
        
        // Get recent attendance details
        $recent_attendance_stmt = $pdo->prepare("
            SELECT a.date, a.status, a.notes, c.class_name
            FROM attendance a
            LEFT JOIN classes c ON a.class_id = c.id
            WHERE a.student_id = ?
            ORDER BY a.date DESC
            LIMIT 10
        ");
        $recent_attendance_stmt->execute([$student_id]);
        $recent_attendance = $recent_attendance_stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Get fee information
        $fee_stmt = $pdo->prepare("
            SELECT 
                fee_type,
                amount,
                paid_amount,
                (amount - paid_amount) as balance,
                due_date,
                status
            FROM student_fees 
            WHERE student_id = ?
            ORDER BY due_date DESC
        ");
        $fee_stmt->execute([$student_id]);
        $student_fees = $fee_stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Calculate total fee balance
        $balance_stmt = $pdo->prepare("
            SELECT COALESCE(SUM(amount - paid_amount), 0) as total_balance 
            FROM student_fees 
            WHERE student_id = ? AND status IN ('pending', 'partial')
        ");
        $balance_stmt->execute([$student_id]);
        $fee_balance = $balance_stmt->fetchColumn();
        
        // Get assignments for this student
        $assignments_stmt = $pdo->prepare("
            SELECT a.assignment_name, a.due_date, a.grade, a.max_grade, c.course_name
            FROM assignments a
            JOIN courses c ON a.subject_id = c.id
            WHERE a.student_id = ?
            ORDER BY a.due_date DESC
            LIMIT 5
        ");
        $assignments_stmt->execute([$student_id]);
        $recent_assignments = $assignments_stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

// Get recent messages from delivery logs
$messages_stmt = $pdo->prepare("
    SELECT m.title, m.content, m.message_type, m.created_at, dl.read_status
    FROM delivery_logs dl
    JOIN messages m ON dl.message_id = m.id
    WHERE dl.recipient_id = ?
    ORDER BY m.created_at DESC
    LIMIT 5
");
$messages_stmt->execute([$parent_id]);
$recent_messages = $messages_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get upcoming events
$events_stmt = $pdo->prepare("
    SELECT title, description, event_date, event_time, location
    FROM events
    WHERE event_date >= CURDATE()
    ORDER BY event_date ASC
    LIMIT 5
");
$events_stmt->execute();
$upcoming_events = $events_stmt->fetchAll(PDO::FETCH_ASSOC);

$total_students = count($students);

function getGradeLetter($score) {
    if ($score >= 80) return 'A';
    if ($score >= 70) return 'B';
    if ($score >= 60) return 'C';
    if ($score >= 50) return 'D';
    return 'F';
}

function getAttendancePercentage($present, $total) {
    if ($total == 0) return 0;
    return round(($present / $total) * 100, 1);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Parent Dashboard - Bright Future School</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary: #3498db;
            --primary-dark: #2980b9;
            --secondary: #2ecc71;
            --accent: #e74c3c;
            --light: #f8f9fa;
            --dark: #2c3e50;
            --success: #27ae60;
            --warning: #f39c12;
            --danger: #e74c3c;
            --info: #3498db;
            --sidebar-width: 280px;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: #f5f7fa;
            color: var(--dark);
            overflow-x: hidden;
        }
        
        .dashboard-container {
            display: flex;
            min-height: 100vh;
        }
        
        /* Sidebar Styles */
        .sidebar {
            width: var(--sidebar-width);
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: white;
            position: fixed;
            height: 100vh;
            overflow-y: auto;
            transition: all 0.3s;
            z-index: 1000;
            box-shadow: 3px 0 10px rgba(0,0,0,0.1);
        }
        
        .sidebar-header {
            padding: 25px 20px;
            text-align: center;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }
        
        .parent-avatar {
            width: 80px;
            height: 80px;
            background: rgba(255,255,255,0.2);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
            font-size: 2rem;
            border: 3px solid white;
        }
        
        .sidebar-header h5 {
            font-weight: 600;
            margin-bottom: 5px;
        }
        
        .sidebar-header p {
            opacity: 0.8;
            font-size: 0.9rem;
        }
        
        .sidebar-menu {
            padding: 20px 0;
        }
        
        .menu-section {
            margin-bottom: 25px;
        }
        
        .menu-section h6 {
            padding: 0 20px 10px;
            font-size: 0.85rem;
            text-transform: uppercase;
            letter-spacing: 1px;
            opacity: 0.7;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }
        
        .menu-item {
            display: flex;
            align-items: center;
            padding: 12px 20px;
            color: white;
            text-decoration: none;
            transition: all 0.3s;
            border-left: 3px solid transparent;
        }
        
        .menu-item:hover {
            background: rgba(255,255,255,0.1);
            border-left-color: white;
        }
        
        .menu-item.active {
            background: rgba(255,255,255,0.15);
            border-left-color: white;
        }
        
        .menu-item i {
            width: 25px;
            margin-right: 10px;
            font-size: 1.1rem;
        }
        
        .student-card {
            background: rgba(255,255,255,0.1);
            border-radius: 10px;
            padding: 15px;
            margin: 0 15px 10px;
            cursor: pointer;
            transition: all 0.3s;
            border: 1px solid transparent;
        }
        
        .student-card:hover {
            background: rgba(255,255,255,0.15);
            transform: translateY(-2px);
        }
        
        .student-card.active {
            background: rgba(255,255,255,0.2);
            border-color: white;
        }
        
        .student-avatar {
            width: 40px;
            height: 40px;
            background: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--primary);
            font-size: 1.1rem;
            margin-right: 12px;
        }
        
        .student-info h6 {
            font-size: 0.95rem;
            margin-bottom: 3px;
        }
        
        .student-info p {
            font-size: 0.8rem;
            opacity: 0.8;
            margin: 0;
        }
        
        /* Main Content Styles */
        .main-content {
            flex: 1;
            margin-left: var(--sidebar-width);
            padding: 20px;
            transition: all 0.3s;
        }
        
        /* Top Navigation */
        .top-nav {
            background: white;
            border-radius: 10px;
            padding: 15px 25px;
            margin-bottom: 25px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .nav-links {
            display: flex;
            gap: 20px;
        }
        
        .nav-link {
            color: var(--dark);
            text-decoration: none;
            font-weight: 500;
            transition: color 0.3s;
        }
        
        .nav-link:hover {
            color: var(--primary);
        }
        
        .nav-link.logout {
            color: var(--danger);
        }
        
        .nav-link.logout:hover {
            color: #c0392b;
        }
        
        /* Welcome Header */
        .welcome-header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            border-radius: 15px;
            padding: 30px;
            color: white;
            margin-bottom: 25px;
            box-shadow: 0 5px 15px rgba(52, 152, 219, 0.3);
        }
        
        .welcome-header h2 {
            font-weight: 700;
            margin-bottom: 10px;
        }
        
        .welcome-header p {
            opacity: 0.9;
            margin: 0;
        }
        
        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
            transition: all 0.3s;
            border-left: 4px solid transparent;
            position: relative;
            overflow: hidden;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.1);
        }
        
        .stat-card.primary { border-left-color: var(--primary); }
        .stat-card.success { border-left-color: var(--success); }
        .stat-card.warning { border-left-color: var(--warning); }
        .stat-card.danger { border-left-color: var(--danger); }
        .stat-card.info { border-left-color: var(--info); }
        
        .stat-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 15px;
        }
        
        .stat-icon {
            width: 50px;
            height: 50px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.3rem;
        }
        
        .stat-card.primary .stat-icon {
            background: rgba(52, 152, 219, 0.1);
            color: var(--primary);
        }
        
        .stat-card.success .stat-icon {
            background: rgba(39, 174, 96, 0.1);
            color: var(--success);
        }
        
        .stat-card.warning .stat-icon {
            background: rgba(243, 156, 18, 0.1);
            color: var(--warning);
        }
        
        .stat-card.danger .stat-icon {
            background: rgba(231, 76, 60, 0.1);
            color: var(--danger);
        }
        
        .stat-card.info .stat-icon {
            background: rgba(52, 152, 219, 0.1);
            color: var(--info);
        }
        
        .stat-value {
            font-size: 2rem;
            font-weight: 700;
            color: var(--dark);
            margin-bottom: 5px;
        }
        
        .stat-label {
            color: #64748b;
            font-size: 0.9rem;
            font-weight: 500;
        }
        
        /* Tabs */
        .tabs-container {
            margin-bottom: 25px;
        }
        
        .nav-tabs {
            border: none;
            gap: 10px;
            flex-wrap: wrap;
        }
        
        .nav-tabs .nav-link {
            border: 2px solid var(--light);
            border-radius: 10px;
            padding: 12px 24px;
            color: #64748b;
            font-weight: 600;
            transition: all 0.3s;
        }
        
        .nav-tabs .nav-link:hover {
            border-color: var(--primary);
            color: var(--primary);
        }
        
        .nav-tabs .nav-link.active {
            background: var(--primary);
            border-color: var(--primary);
            color: white;
        }
        
        /* Table Styles */
        .table-container {
            background: white;
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
            overflow: hidden;
        }
        
        .table {
            margin: 0;
        }
        
        .table thead {
            background: var(--light);
        }
        
        .table thead th {
            font-weight: 600;
            color: var(--dark);
            border: none;
            padding: 15px;
            font-size: 0.9rem;
        }
        
        .table tbody td {
            padding: 15px;
            vertical-align: middle;
            border-color: var(--light);
        }
        
        .table tbody tr:hover {
            background: rgba(52, 152, 219, 0.05);
        }
        
        /* Badges */
        .grade-badge {
            padding: 6px 12px;
            border-radius: 8px;
            font-weight: 600;
            font-size: 0.85rem;
            display: inline-block;
        }
        
        .grade-a { background: var(--success); color: white; }
        .grade-b { background: var(--info); color: white; }
        .grade-c { background: var(--warning); color: white; }
        .grade-d { background: var(--danger); color: white; }
        .grade-f { background: #c0392b; color: white; }
        
        .status-badge {
            padding: 6px 12px;
            border-radius: 8px;
            font-weight: 600;
            font-size: 0.85rem;
        }
        
        .status-pass { background: rgba(39, 174, 96, 0.1); color: var(--success); }
        .status-fail { background: rgba(231, 76, 60, 0.1); color: var(--danger); }
        .status-pending { background: rgba(243, 156, 18, 0.1); color: var(--warning); }
        .status-paid { background: rgba(39, 174, 96, 0.1); color: var(--success); }
        .status-partial { background: rgba(52, 152, 219, 0.1); color: var(--info); }
        
        /* Attendance Grid */
        .attendance-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 25px;
        }
        
        .attendance-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            text-align: center;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
        }
        
        .attendance-icon {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
            font-size: 1.5rem;
        }
        
        .attendance-icon.present {
            background: rgba(39, 174, 96, 0.1);
            color: var(--success);
        }
        
        .attendance-icon.absent {
            background: rgba(231, 76, 60, 0.1);
            color: var(--danger);
        }
        
        .attendance-icon.late {
            background: rgba(243, 156, 18, 0.1);
            color: var(--warning);
        }
        
        .attendance-icon.excused {
            background: rgba(52, 152, 219, 0.1);
            color: var(--info);
        }
        
        .attendance-value {
            font-size: 2rem;
            font-weight: 700;
            color: var(--dark);
            margin-bottom: 5px;
        }
        
        .attendance-label {
            color: #64748b;
            font-size: 0.9rem;
        }
        
        /* Buttons */
        .btn-primary {
            background: var(--primary);
            border: none;
            padding: 12px 24px;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.3s;
        }
        
        .btn-primary:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(52, 152, 219, 0.3);
        }
        
        .btn-outline {
            background: white;
            border: 2px solid var(--primary);
            color: var(--primary);
            padding: 12px 24px;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.3s;
        }
        
        .btn-outline:hover {
            background: var(--primary);
            color: white;
        }
        
        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 60px 20px;
        }
        
        .empty-state i {
            font-size: 4rem;
            color: var(--primary);
            margin-bottom: 20px;
        }
        
        .empty-state h3 {
            color: var(--dark);
            margin-bottom: 15px;
        }
        
        .empty-state p {
            color: #64748b;
            margin-bottom: 30px;
        }
        
        /* Features Grid */
        .features-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            max-width: 800px;
            margin: 0 auto;
        }
        
        .feature-card {
            background: white;
            padding: 20px;
            border-radius: 12px;
            text-align: center;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
            transition: all 0.3s;
        }
        
        .feature-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.1);
        }
        
        .feature-card i {
            font-size: 2rem;
            color: var(--primary);
            margin-bottom: 10px;
        }
        
        /* Action Buttons */
        .action-buttons {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 25px;
        }
        
        /* Fee Summary */
        .fee-summary {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 25px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
        }
        
        .fee-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px 0;
            border-bottom: 1px solid rgba(0,0,0,0.05);
        }
        
        .fee-item:last-child {
            border-bottom: none;
        }
        
        .fee-label {
            font-weight: 600;
            color: var(--dark);
        }
        
        .fee-amount {
            font-size: 1.2rem;
            font-weight: 700;
        }
        
        .fee-amount.due {
            color: var(--danger);
        }
        
        .fee-amount.paid {
            color: var(--success);
        }
        
        /* Section Header */
        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }
        
        .section-header h4 {
            font-weight: 700;
            color: var(--dark);
            margin: 0;
        }
        
        .badge-count {
            background: var(--light);
            padding: 6px 12px;
            border-radius: 8px;
            font-size: 0.85rem;
            font-weight: 600;
            color: var(--dark);
        }
        
        /* Message Card */
        .message-card {
            background: white;
            border-radius: 12px;
            padding: 15px;
            margin-bottom: 12px;
            border-left: 4px solid var(--primary);
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        
        .message-header {
            display: flex;
            justify-content: space-between;
            margin-bottom: 8px;
        }
        
        .message-title {
            font-weight: 600;
            color: var(--dark);
        }
        
        .message-date {
            font-size: 0.8rem;
            color: #64748b;
        }
        
        .message-type {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 6px;
            font-size: 0.75rem;
            font-weight: 600;
            margin-top: 8px;
        }
        
        .message-type.announcement {
            background: rgba(52, 152, 219, 0.1);
            color: var(--primary);
        }
        
        .message-type.reminder {
            background: rgba(243, 156, 18, 0.1);
            color: var(--warning);
        }
        
        .message-type.event {
            background: rgba(39, 174, 96, 0.1);
            color: var(--success);
        }
        
        /* Link Student Form */
        .link-student-form {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 25px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
        }
        
        /* Responsive */
        @media (max-width: 992px) {
            .sidebar {
                width: 80px;
            }
            
            .sidebar-header h5,
            .sidebar-header p,
            .menu-section h6,
            .menu-item span,
            .student-info {
                display: none;
            }
            
            .menu-item {
                justify-content: center;
                padding: 15px;
            }
            
            .menu-item i {
                margin-right: 0;
            }
            
            .student-card {
                padding: 10px;
                text-align: center;
            }
            
            .student-avatar {
                margin: 0 auto 5px;
            }
            
            .main-content {
                margin-left: 80px;
            }
        }
        
        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                padding: 15px;
            }
            
            .sidebar {
                transform: translateX(-100%);
            }
            
            .sidebar.active {
                transform: translateX(0);
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .action-buttons {
                flex-direction: column;
            }
            
            .action-buttons button {
                width: 100%;
            }
            
            .top-nav {
                flex-direction: column;
                gap: 15px;
            }
            
            .nav-links {
                width: 100%;
                justify-content: space-between;
            }
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <!-- Sidebar -->
        <div class="sidebar">
            <div class="sidebar-header">
                <div class="parent-avatar">
                    <i class="fas fa-user-friends"></i>
                </div>
                <h5><?php echo htmlspecialchars($parent_name); ?></h5>
                <p>Parent Portal</p>
            </div>
            
            <div class="sidebar-menu">
                <div class="menu-section">
                    <h6>Navigation</h6>
                    <a href="parent_dashboard.php" class="menu-item active">
                        <i class="fas fa-home"></i>
                        <span>Dashboard</span>
                    </a>
                    <a href="#" class="menu-item">
                        <i class="fas fa-calendar-alt"></i>
                        <span>Calendar</span>
                    </a>
                    <a href="#" class="menu-item">
                        <i class="fas fa-envelope"></i>
                        <span>Messages</span>
                    </a>
                    <a href="#" class="menu-item">
                        <i class="fas fa-cog"></i>
                        <span>Settings</span>
                    </a>
                </div>
                
                <div class="menu-section">
                    <h6>My Students</h6>
                    
                    <?php if (empty($students)): ?>
                        <div class="text-center py-3">
                            <i class="fas fa-user-graduate fa-lg text-white-50 mb-2"></i>
                            <p class="small text-white-50">No students linked</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($students as $student): ?>
                            <div class="student-card <?php echo isset($_GET['student_id']) && $_GET['student_id'] == $student['id'] ? 'active' : ''; ?>"
                                 onclick="window.location.href='?student_id=<?php echo $student['id']; ?>'">
                                <div class="d-flex align-items-center">
                                    <div class="student-avatar">
                                        <i class="fas fa-user-graduate"></i>
                                    </div>
                                    <div class="student-info">
                                        <h6><?php echo htmlspecialchars($student['full_name']); ?></h6>
                                        <p><?php echo htmlspecialchars($student['program_name'] ?? 'General Program'); ?></p>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                
                <?php if (!empty($recent_messages)): ?>
                <div class="menu-section">
                    <h6>Recent Notices</h6>
                    <?php foreach ($recent_messages as $message): ?>
                        <div class="message-card">
                            <div class="message-header">
                                <span class="message-title"><?php echo htmlspecialchars($message['title']); ?></span>
                            </div>
                            <p class="small mb-2"><?php echo htmlspecialchars(substr($message['content'], 0, 80)) . '...'; ?></p>
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="message-type <?php echo $message['message_type']; ?>">
                                    <?php echo ucfirst($message['message_type']); ?>
                                </span>
                                <span class="message-date">
                                    <?php echo date('M j', strtotime($message['created_at'])); ?>
                                </span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Main Content -->
        <div class="main-content">
            <!-- Top Navigation -->
            <div class="top-nav">
                <h4 class="mb-0">Parent Dashboard</h4>
                <div class="nav-links">
                    <a href="#" class="nav-link" data-bs-toggle="modal" data-bs-target="#linkStudentModal">
                        <i class="fas fa-link me-1"></i> Link Student
                    </a>
                    <a href="#" class="nav-link">
                        <i class="fas fa-bell me-1"></i> Notifications
                    </a>
                    <a href="?logout=true" class="nav-link logout">
                        <i class="fas fa-sign-out-alt me-1"></i> Logout
                    </a>
                </div>
            </div>
            
            <?php if ($selected_student): ?>
                <div class="welcome-header">
                    <h2><?php echo htmlspecialchars($selected_student['full_name']); ?></h2>
                    <p>
                        <i class="fas fa-graduation-cap me-2"></i>
                        <?php echo htmlspecialchars($selected_student['program_name'] ?? 'General Program'); ?>
                        <?php if ($selected_student['program_level']): ?>
                            • <?php echo htmlspecialchars($selected_student['program_level']); ?>
                        <?php endif; ?>
                    </p>
                </div>
                
                <div class="action-buttons">
                    <button class="btn btn-primary" onclick="printReport()">
                        <i class="fas fa-print me-2"></i>Print Report
                    </button>
                    <button class="btn btn-outline" onclick="contactTeacher()">
                        <i class="fas fa-envelope me-2"></i>Contact Teacher
                    </button>
                    <button class="btn btn-outline" onclick="downloadTranscript()">
                        <i class="fas fa-download me-2"></i>Download Transcript
                    </button>
                </div>
                
                <div class="stats-grid">
                    <div class="stat-card primary">
                        <div class="stat-header">
                            <div>
                                <div class="stat-value"><?php echo count($student_grades); ?></div>
                                <div class="stat-label">Total Courses</div>
                            </div>
                            <div class="stat-icon">
                                <i class="fas fa-book"></i>
                            </div>
                        </div>
                    </div>
                    
                    <div class="stat-card info">
                        <div class="stat-header">
                            <div>
                                <div class="stat-value">
                                    <?php 
                                    $total_score = 0;
                                    $course_count = count($student_grades);
                                    if ($course_count > 0) {
                                        foreach ($student_grades as $grade) {
                                            $total_score += $grade['total_score'];
                                        }
                                        echo number_format($total_score / $course_count, 1);
                                    } else {
                                        echo '0';
                                    }
                                    ?>
                                </div>
                                <div class="stat-label">Average Score</div>
                            </div>
                            <div class="stat-icon">
                                <i class="fas fa-chart-line"></i>
                            </div>
                        </div>
                    </div>
                    
                    <div class="stat-card success">
                        <div class="stat-header">
                            <div>
                                <div class="stat-value">
                                    <?php 
                                    echo getAttendancePercentage(
                                        $student_attendance['present_days'] ?? 0, 
                                        $student_attendance['total_days'] ?? 0
                                    ); 
                                    ?>%
                                </div>
                                <div class="stat-label">Attendance Rate</div>
                            </div>
                            <div class="stat-icon">
                                <i class="fas fa-calendar-check"></i>
                            </div>
                        </div>
                    </div>
                    
                    <div class="stat-card <?php echo $fee_balance > 0 ? 'danger' : 'success'; ?>">
                        <div class="stat-header">
                            <div>
                                <div class="stat-value">Ksh <?php echo number_format($fee_balance); ?></div>
                                <div class="stat-label">Fee Balance</div>
                            </div>
                            <div class="stat-icon">
                                <i class="fas fa-money-bill-wave"></i>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="tabs-container">
                    <ul class="nav nav-tabs" role="tablist">
                        <li class="nav-item">
                            <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#grades">
                                <i class="fas fa-chart-bar me-2"></i>Academic Grades
                            </button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#attendance">
                                <i class="fas fa-calendar-check me-2"></i>Attendance
                            </button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#fees">
                                <i class="fas fa-money-bill-wave me-2"></i>Fee Statement
                            </button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#assignments">
                                <i class="fas fa-tasks me-2"></i>Assignments
                            </button>
                        </li>
                    </ul>
                    
                    <div class="tab-content mt-4">
                        <!-- Grades Tab -->
                        <div class="tab-pane fade show active" id="grades">
                            <div class="section-header">
                                <h4>Academic Performance</h4>
                                <span class="badge-count"><?php echo count($student_grades); ?> courses enrolled</span>
                            </div>
                            
                            <?php if (empty($student_grades)): ?>
                                <div class="empty-state">
                                    <i class="fas fa-book-open"></i>
                                    <h3>No Grades Available</h3>
                                    <p>This student hasn't been enrolled in any courses yet.</p>
                                </div>
                            <?php else: ?>
                                <div class="table-container">
                                    <table class="table">
                                        <thead>
                                            <tr>
                                                <th>Course Code</th>
                                                <th>Course Name</th>
                                                <th>Credits</th>
                                                <th>Assignment</th>
                                                <th>Midterm</th>
                                                <th>Final</th>
                                                <th>Total</th>
                                                <th>Grade</th>
                                                <th>Status</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($student_grades as $grade): 
                                                $total = $grade['total_score'];
                                                $grade_letter = getGradeLetter($total);
                                                $status = $total >= 50 ? 'Pass' : 'Fail';
                                            ?>
                                            <tr>
                                                <td><strong><?php echo htmlspecialchars($grade['course_code']); ?></strong></td>
                                                <td>
                                                    <?php echo htmlspecialchars($grade['course_name']); ?>
                                                    <?php if ($grade['lecturer_name']): ?>
                                                        <br><small class="text-muted">
                                                            <i class="fas fa-user-tie"></i>
                                                            <?php echo htmlspecialchars($grade['lecturer_name']); ?>
                                                        </small>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?php echo $grade['credits']; ?></td>
                                                <td><span class="badge bg-light text-dark"><?php echo $grade['assignment_score']; ?>/30</span></td>
                                                <td><span class="badge bg-light text-dark"><?php echo $grade['midterm_score']; ?>/30</span></td>
                                                <td><span class="badge bg-light text-dark"><?php echo $grade['final_score']; ?>/40</span></td>
                                                <td><strong><?php echo number_format($total, 1); ?></strong></td>
                                                <td><span class="grade-badge grade-<?php echo strtolower($grade_letter); ?>"><?php echo $grade_letter; ?></span></td>
                                                <td><span class="status-badge status-<?php echo strtolower($status); ?>"><?php echo $status; ?></span></td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                
                                <div class="mt-4 p-4 bg-light rounded">
                                    <div class="row text-center">
                                        <div class="col-md-3">
                                            <h4><?php 
                                                $total_credits = array_sum(array_column($student_grades, 'credits'));
                                                echo $total_credits;
                                            ?></h4>
                                            <small class="text-muted">Total Credits</small>
                                        </div>
                                        <div class="col-md-3">
                                            <h4><?php 
                                                if ($course_count > 0) {
                                                    echo number_format($total_score / $course_count, 2);
                                                } else {
                                                    echo '0.00';
                                                }
                                            ?></h4>
                                            <small class="text-muted">GPA</small>
                                        </div>
                                        <div class="col-md-3">
                                            <h4 class="text-success"><?php 
                                                $passed = 0;
                                                foreach ($student_grades as $g) {
                                                    if ($g['total_score'] >= 50) $passed++;
                                                }
                                                echo $passed;
                                            ?></h4>
                                            <small class="text-muted">Courses Passed</small>
                                        </div>
                                        <div class="col-md-3">
                                            <h4 class="text-danger"><?php echo $course_count - $passed; ?></h4>
                                            <small class="text-muted">Courses Failed</small>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                        
                        <!-- Attendance Tab -->
                        <div class="tab-pane fade" id="attendance">
                            <div class="section-header">
                                <h4>Attendance Report</h4>
                                <span class="badge-count"><?php echo date('F Y'); ?></span>
                            </div>
                            
                            <div class="attendance-grid">
                                <div class="attendance-card">
                                    <div class="attendance-icon present">
                                        <i class="fas fa-check-circle"></i>
                                    </div>
                                    <div class="attendance-value"><?php echo $student_attendance['present_days'] ?? 0; ?></div>
                                    <div class="attendance-label">Present Days</div>
                                </div>
                                
                                <div class="attendance-card">
                                    <div class="attendance-icon absent">
                                        <i class="fas fa-times-circle"></i>
                                    </div>
                                    <div class="attendance-value"><?php echo $student_attendance['absent_days'] ?? 0; ?></div>
                                    <div class="attendance-label">Absent Days</div>
                                </div>
                                
                                <div class="attendance-card">
                                    <div class="attendance-icon late">
                                        <i class="fas fa-clock"></i>
                                    </div>
                                    <div class="attendance-value"><?php echo $student_attendance['late_days'] ?? 0; ?></div>
                                    <div class="attendance-label">Late Arrivals</div>
                                </div>
                                
                                <div class="attendance-card">
                                    <div class="attendance-icon excused">
                                        <i class="fas fa-file-medical"></i>
                                    </div>
                                    <div class="attendance-value"><?php echo $student_attendance['excused_days'] ?? 0; ?></div>
                                    <div class="attendance-label">Excused Days</div>
                                </div>
                            </div>
                            
                            <?php if (!empty($recent_attendance)): ?>
                            <div class="section-header mt-4">
                                <h4>Recent Attendance History</h4>
                            </div>
                            <div class="table-container">
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th>Date</th>
                                            <th>Status</th>
                                            <th>Class</th>
                                            <th>Notes</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($recent_attendance as $att): ?>
                                        <tr>
                                            <td><?php echo date('M j, Y', strtotime($att['date'])); ?></td>
                                            <td>
                                                <span class="status-badge status-<?php echo $att['status']; ?>">
                                                    <?php echo ucfirst($att['status']); ?>
                                                </span>
                                            </td>
                                            <td><?php echo htmlspecialchars($att['class_name'] ?? 'N/A'); ?></td>
                                            <td><?php echo htmlspecialchars($att['notes'] ?? '-'); ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php endif; ?>
                        </div>
                        
                        <!-- Fees Tab -->
                        <div class="tab-pane fade" id="fees">
                            <div class="section-header">
                                <h4>Fee Statement</h4>
                                <span class="badge-count">Academic Year <?php echo date('Y'); ?></span>
                            </div>
                            
                            <div class="fee-summary">
                                <div class="fee-item">
                                    <div class="fee-label">
                                        <i class="fas fa-info-circle me-2"></i>
                                        Total Outstanding Balance
                                    </div>
                                    <div class="fee-amount <?php echo $fee_balance > 0 ? 'due' : 'paid'; ?>">
                                        Ksh <?php echo number_format($fee_balance); ?>
                                    </div>
                                </div>
                                
                                <?php if ($fee_balance > 0): ?>
                                <div class="fee-item">
                                    <div class="fee-label">
                                        <i class="fas fa-exclamation-triangle me-2 text-warning"></i>
                                        Payment Required
                                    </div>
                                    <div class="fee-amount due">
                                        Urgent
                                    </div>
                                </div>
                                <?php else: ?>
                                <div class="fee-item">
                                    <div class="fee-label">
                                        <i class="fas fa-check-circle me-2 text-success"></i>
                                        Account Status
                                    </div>
                                    <div class="fee-amount paid">
                                        Paid in Full
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>
                            
                            <?php if (!empty($student_fees)): ?>
                            <div class="table-container mt-4">
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th>Fee Type</th>
                                            <th>Amount</th>
                                            <th>Paid</th>
                                            <th>Balance</th>
                                            <th>Due Date</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($student_fees as $fee): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($fee['fee_type']); ?></td>
                                            <td>Ksh <?php echo number_format($fee['amount'], 2); ?></td>
                                            <td>Ksh <?php echo number_format($fee['paid_amount'], 2); ?></td>
                                            <td>Ksh <?php echo number_format($fee['balance'], 2); ?></td>
                                            <td><?php echo date('M j, Y', strtotime($fee['due_date'])); ?></td>
                                            <td>
                                                <span class="status-badge status-<?php echo $fee['status']; ?>">
                                                    <?php echo ucfirst($fee['status']); ?>
                                                </span>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php endif; ?>
                            
                            <div class="action-buttons mt-4">
                                <button class="btn btn-primary" onclick="makePayment()">
                                    <i class="fas fa-credit-card me-2"></i>Make Payment
                                </button>
                                <button class="btn btn-outline" onclick="downloadStatement()">
                                    <i class="fas fa-file-download me-2"></i>Download Statement
                                </button>
                            </div>
                        </div>
                        
                        <!-- Assignments Tab -->
                        <div class="tab-pane fade" id="assignments">
                            <div class="section-header">
                                <h4>Recent Assignments</h4>
                                <span class="badge-count">Last 5 assignments</span>
                            </div>
                            
                            <?php if (empty($recent_assignments)): ?>
                                <div class="empty-state">
                                    <i class="fas fa-tasks"></i>
                                    <h3>No Assignments Yet</h3>
                                    <p>No assignments have been posted for this student.</p>
                                </div>
                            <?php else: ?>
                                <div class="table-container">
                                    <table class="table">
                                        <thead>
                                            <tr>
                                                <th>Assignment</th>
                                                <th>Course</th>
                                                <th>Due Date</th>
                                                <th>Score</th>
                                                <th>Max Score</th>
                                                <th>Percentage</th>
                                                <th>Status</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($recent_assignments as $assignment): 
                                                $percentage = $assignment['max_grade'] > 0 ? 
                                                    round(($assignment['grade'] / $assignment['max_grade']) * 100, 1) : 0;
                                                $status = $assignment['grade'] !== null ? 'Graded' : 'Pending';
                                            ?>
                                            <tr>
                                                <td><strong><?php echo htmlspecialchars($assignment['assignment_name']); ?></strong></td>
                                                <td><?php echo htmlspecialchars($assignment['course_name']); ?></td>
                                                <td><?php echo date('M j, Y', strtotime($assignment['due_date'])); ?></td>
                                                <td><?php echo $assignment['grade'] ?? '-'; ?></td>
                                                <td><?php echo $assignment['max_grade']; ?></td>
                                                <td>
                                                    <?php if ($assignment['grade'] !== null): ?>
                                                        <span class="badge bg-<?php echo $percentage >= 70 ? 'success' : ($percentage >= 50 ? 'warning' : 'danger'); ?>">
                                                            <?php echo $percentage; ?>%
                                                        </span>
                                                    <?php else: ?>
                                                        -
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <span class="status-badge status-<?php echo strtolower($status); ?>">
                                                        <?php echo $status; ?>
                                                    </span>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-user-friends"></i>
                    <h3>Welcome to Parent Portal</h3>
                    <p>Select a student from the sidebar to view their academic progress, attendance records, and fee information.</p>
                    
                    <div class="features-grid mt-4">
                        <div class="feature-card">
                            <i class="fas fa-graduation-cap"></i>
                            <h6>Academic Grades</h6>
                            <p class="small text-muted">Monitor performance across all courses</p>
                        </div>
                        <div class="feature-card">
                            <i class="fas fa-calendar-check"></i>
                            <h6>Attendance Tracking</h6>
                            <p class="small text-muted">View daily attendance records</p>
                        </div>
                        <div class="feature-card">
                            <i class="fas fa-money-bill-wave"></i>
                            <h6>Fee Management</h6>
                            <p class="small text-muted">Check balances and make payments</p>
                        </div>
                        <div class="feature-card">
                            <i class="fas fa-tasks"></i>
                            <h6>Assignments</h6>
                            <p class="small text-muted">Track homework and projects</p>
                        </div>
                    </div>
                    
                    <?php if (!empty($upcoming_events)): ?>
                    <div class="mt-5">
                        <h4 class="mb-3"><i class="fas fa-calendar-alt me-2"></i>Upcoming School Events</h4>
                        <div class="row">
                            <?php foreach ($upcoming_events as $event): ?>
                            <div class="col-md-6 mb-3">
                                <div class="feature-card text-start">
                                    <div class="d-flex justify-content-between mb-2">
                                        <h6><?php echo htmlspecialchars($event['title']); ?></h6>
                                        <span class="badge bg-primary">
                                            <?php echo date('M j', strtotime($event['event_date'])); ?>
                                        </span>
                                    </div>
                                    <p class="small text-muted mb-2">
                                        <i class="fas fa-map-marker-alt me-1"></i>
                                        <?php echo htmlspecialchars($event['location'] ?? 'TBA'); ?>
                                    </p>
                                    <?php if ($event['event_time']): ?>
                                    <p class="small text-muted">
                                        <i class="fas fa-clock me-1"></i>
                                        <?php echo date('g:i A', strtotime($event['event_time'])); ?>
                                    </p>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

     <div class="modal fade" id="linkStudentModal" tabindex="-1" aria-labelledby="linkStudentModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="linkStudentModalLabel">
                        <i class="fas fa-link me-2"></i>Link Student to Your Account
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <?php if (isset($link_success)): ?>
                        <div class="alert alert-success">
                            <i class="fas fa-check-circle me-2"></i><?php echo $link_success; ?>
                        </div>
                    <?php elseif (isset($link_error)): ?>
                        <div class="alert alert-danger">
                            <i class="fas fa-exclamation-circle me-2"></i><?php echo $link_error; ?>
                        </div>
                    <?php endif; ?>
                    
                    <form method="POST">
                        <div class="mb-3">
                            <label for="student_code" class="form-label fw-bold">
                                <i class="fas fa-user-graduate me-2"></i>Student Identifier
                            </label>
                            <input type="text" class="form-control form-control-lg" id="student_code" name="student_code" required 
                                   placeholder="Enter Student ID, Email, or Phone Number">
                            <div class="form-text">
                                <i class="fas fa-info-circle me-1"></i>
                                You can use the student's ID number, email address, or phone number to link them to your account.
                            </div>
                        </div>
                        
                        <div class="alert alert-info">
                            <strong><i class="fas fa-lightbulb me-2"></i>Tip:</strong> 
                            Ask your child or the school administration for their student information if you don't have it.
                        </div>
                        
                        <div class="d-grid gap-2">
                            <button type="submit" name="link_student" class="btn btn-primary btn-lg">
                                <i class="fas fa-link me-2"></i>Link Student
                            </button>
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                                <i class="fas fa-times me-2"></i>Cancel
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function printReport() {
            window.print();
        }

        function contactTeacher() {
            alert('Contact teacher functionality will be available soon. You can reach out through the school administration office.');
        }

        function downloadTranscript() {
            alert('Transcript download feature coming soon!');
        }

        function makePayment() {
            alert('Online payment system will be integrated soon. Please visit the school bursar office for payment.');
        }

        function downloadStatement() {
            const studentName = '<?php echo $selected_student['full_name'] ?? 'Student'; ?>';
            const csvContent = generateFeeStatementCSV();
            const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `Fee_Statement_${studentName}_${new Date().toISOString().split('T')[0]}.csv`;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            window.URL.revokeObjectURL(url);
        }

        function generateFeeStatementCSV() {
            const rows = [];
            rows.push(['Fee Statement - Bright Future School']);
            rows.push(['Student Name', '<?php echo $selected_student['full_name'] ?? ''; ?>']);
            rows.push(['Program', '<?php echo $selected_student['program_name'] ?? ''; ?>']);
            rows.push(['Generated Date', new Date().toLocaleDateString()]);
            rows.push([]);
            rows.push(['Fee Type', 'Amount', 'Paid', 'Balance', 'Due Date', 'Status']);
            
            <?php if (!empty($student_fees)): ?>
            <?php foreach ($student_fees as $fee): ?>
            rows.push([
                '<?php echo addslashes($fee['fee_type']); ?>',
                '<?php echo $fee['amount']; ?>',
                '<?php echo $fee['paid_amount']; ?>',
                '<?php echo $fee['balance']; ?>',
                '<?php echo $fee['due_date']; ?>',
                '<?php echo $fee['status']; ?>'
            ]);
            <?php endforeach; ?>
            <?php endif; ?>
            
            rows.push([]);
            rows.push(['Total Balance', '<?php echo $fee_balance; ?>']);
            
            return rows.map(row => row.join(',')).join('\n');
        }

        // Show modal if there's an error or success message
        <?php if (isset($link_success) || isset($link_error)): ?>
            document.addEventListener('DOMContentLoaded', function() {
                var modal = new bootstrap.Modal(document.getElementById('linkStudentModal'));
                modal.show();
            });
        <?php endif; ?>

        // Print styling
        const style = document.createElement('style');
        style.textContent = `
            @media print {
                body {
                    background: white;
                    padding: 0;
                }
                .sidebar, .top-nav, .action-buttons, .btn {
                    display: none !important;
                }
                .main-content {
                    margin-left: 0 !important;
                    padding: 0 !important;
                }
                .welcome-header {
                    background: white !important;
                    color: black !important;
                    border: 1px solid #ddd;
                }
                .stat-card, .table-container, .attendance-card, .fee-summary {
                    box-shadow: none !important;
                    border: 1px solid #ddd !important;
                }
            }
        `;
        document.head.appendChild(style);
             // Show modal if there's an error or success message
        <?php if (isset($link_success) || isset($link_error)): ?>
            document.addEventListener('DOMContentLoaded', function() {
                var modal = new bootstrap.Modal(document.getElementById('linkStudentModal'));
                modal.show();
                
                <?php if (isset($link_success)): ?>
                // Auto-close success modal after 3 seconds
                setTimeout(function() {
                    modal.hide();
                    // Refresh page to show newly linked student
                    window.location.href = 'parent_dashboard.php';
                }, 3000);
                <?php endif; ?>
            });
        <?php endif; ?>
    </script>
</body>
</html>