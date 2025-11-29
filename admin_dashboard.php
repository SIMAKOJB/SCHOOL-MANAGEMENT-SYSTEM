<?php
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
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

$admin_name = $_SESSION['full_name'];

// Get statistics
$total_students = $pdo->query("SELECT COUNT(*) FROM students WHERE status = 'Active'")->fetchColumn();
$total_lecturers = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'lecturer'")->fetchColumn();
$total_parents = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'parent'")->fetchColumn();
$total_courses = $pdo->query("SELECT COUNT(*) FROM courses")->fetchColumn();
$total_programs = $pdo->query("SELECT COUNT(*) FROM programs WHERE status = 'active'")->fetchColumn();
$total_departments = $pdo->query("SELECT COUNT(*) FROM departments WHERE status = 'active'")->fetchColumn();
$pending_applications = $pdo->query("SELECT COUNT(*) FROM kuccps_applications WHERE status = 'pending'")->fetchColumn();
$active_events = $pdo->query("SELECT COUNT(*) FROM events WHERE event_date >= CURDATE()")->fetchColumn();
$open_tenders = $pdo->query("SELECT COUNT(*) FROM tenders WHERE status = 'active' AND closing_date >= CURDATE()")->fetchColumn();
$unread_messages = $pdo->query("SELECT COUNT(*) FROM delivery_logs WHERE read_status = 0")->fetchColumn();

// Get recent activities
$recent_activities = $pdo->query("
    SELECT a.*, u.full_name as user_name 
    FROM activities a 
    LEFT JOIN users u ON a.user_id = u.id 
    ORDER BY a.created_at DESC 
    LIMIT 8
")->fetchAll(PDO::FETCH_ASSOC);

// Get recent KUCCPS applications
$recent_applications = $pdo->query("
    SELECT * FROM kuccps_applications 
    ORDER BY application_date DESC 
    LIMIT 5
")->fetchAll(PDO::FETCH_ASSOC);

// Get upcoming events
$upcoming_events = $pdo->query("
    SELECT * FROM events 
    WHERE event_date >= CURDATE() 
    ORDER BY event_date ASC 
    LIMIT 5
")->fetchAll(PDO::FETCH_ASSOC);

// Get enrollment statistics
$enrollment_stats = $pdo->query("
    SELECT p.program_name, COUNT(s.id) as student_count
    FROM programs p
    LEFT JOIN students s ON p.id = s.program_id AND s.status = 'Active'
    GROUP BY p.id, p.program_name
    ORDER BY student_count DESC
    LIMIT 5
")->fetchAll(PDO::FETCH_ASSOC);

// Get fee collection stats
$total_fees_due = $pdo->query("
    SELECT COALESCE(SUM(amount), 0) as total 
    FROM student_fees 
    WHERE status IN ('pending', 'partial')
")->fetchColumn();

$total_fees_collected = $pdo->query("
    SELECT COALESCE(SUM(paid_amount), 0) as total 
    FROM student_fees
")->fetchColumn();

// Get grade distribution
$grade_distribution = $pdo->query("
    SELECT 
        SUM(CASE WHEN score >= 80 THEN 1 ELSE 0 END) as grade_a,
        SUM(CASE WHEN score >= 70 AND score < 80 THEN 1 ELSE 0 END) as grade_b,
        SUM(CASE WHEN score >= 60 AND score < 70 THEN 1 ELSE 0 END) as grade_c,
        SUM(CASE WHEN score >= 50 AND score < 60 THEN 1 ELSE 0 END) as grade_d,
        SUM(CASE WHEN score < 50 THEN 1 ELSE 0 END) as grade_f
    FROM grades
")->fetch(PDO::FETCH_ASSOC);

// Get recent registrations
$recent_registrations = $pdo->query("
    SELECT full_name, role, created_at 
    FROM users 
    WHERE role != 'admin' 
    ORDER BY created_at DESC 
    LIMIT 5
")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - HackBridge School</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/chart.js@3.9.1/dist/chart.min.css" rel="stylesheet">
    <style>
        :root {
            --primary: #6366f1;
            --primary-dark: #4f46e5;
            --secondary: #8b5cf6;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --info: #3b82f6;
            --dark: #1e293b;
            --light: #f8fafc;
            --sidebar-bg: linear-gradient(180deg, #1e293b 0%, #334155 100%);
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: var(--light);
            overflow-x: hidden;
        }
        
        .sidebar {
            position: fixed;
            top: 0;
            left: 0;
            height: 100vh;
            width: 280px;
            background: var(--sidebar-bg);
            color: white;
            overflow-y: auto;
            box-shadow: 4px 0 20px rgba(0,0,0,0.1);
            z-index: 1000;
            transition: all 0.3s;
        }
        
        .sidebar-header {
            padding: 25px 20px;
            background: rgba(0,0,0,0.2);
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }
        
        .sidebar-header h4 {
            font-weight: 700;
            margin-bottom: 5px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .sidebar-header small {
            opacity: 0.8;
        }
        
        .nav-section {
            padding: 20px 0;
        }
        
        .nav-section-title {
            padding: 10px 20px;
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 1px;
            opacity: 0.6;
            margin-top: 10px;
        }
        
        .sidebar .nav-link {
            color: rgba(255,255,255,0.8);
            padding: 12px 20px;
            margin: 3px 10px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            gap: 12px;
            transition: all 0.3s;
            font-weight: 500;
        }
        
        .sidebar .nav-link:hover {
            background: rgba(255,255,255,0.1);
            color: white;
            transform: translateX(5px);
        }
        
        .sidebar .nav-link.active {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
            box-shadow: 0 4px 15px rgba(99, 102, 241, 0.3);
        }
        
        .sidebar .nav-link i {
            width: 20px;
            text-align: center;
        }
        
        .badge-notification {
            background: var(--danger);
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 0.7rem;
            font-weight: 700;
            margin-left: auto;
        }
        
        .main-content {
            margin-left: 280px;
            padding: 30px;
            min-height: 100vh;
        }
        
        .top-header {
            background: white;
            border-radius: 20px;
            padding: 25px 30px;
            margin-bottom: 30px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.05);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .welcome-text h1 {
            font-size: 1.8rem;
            font-weight: 700;
            color: var(--dark);
            margin-bottom: 5px;
        }
        
        .welcome-text p {
            color: #64748b;
            margin: 0;
        }
        
        .header-actions {
            display: flex;
            gap: 15px;
            align-items: center;
        }
        
        .date-badge {
            background: var(--light);
            padding: 10px 20px;
            border-radius: 12px;
            font-weight: 600;
            color: var(--dark);
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: white;
            border-radius: 18px;
            padding: 25px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.05);
            transition: all 0.3s;
            border: 2px solid transparent;
            position: relative;
            overflow: hidden;
        }
        
        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 4px;
            background: linear-gradient(90deg, var(--primary), var(--secondary));
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 30px rgba(0,0,0,0.1);
            border-color: var(--primary);
        }
        
        .stat-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 15px;
        }
        
        .stat-icon {
            width: 55px;
            height: 55px;
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.4rem;
        }
        
        .stat-card.primary .stat-icon {
            background: rgba(99, 102, 241, 0.1);
            color: var(--primary);
        }
        
        .stat-card.success .stat-icon {
            background: rgba(16, 185, 129, 0.1);
            color: var(--success);
        }
        
        .stat-card.warning .stat-icon {
            background: rgba(245, 158, 11, 0.1);
            color: var(--warning);
        }
        
        .stat-card.danger .stat-icon {
            background: rgba(239, 68, 68, 0.1);
            color: var(--danger);
        }
        
        .stat-card.info .stat-icon {
            background: rgba(59, 130, 246, 0.1);
            color: var(--info);
        }
        
        .stat-value {
            font-size: 2.2rem;
            font-weight: 700;
            color: var(--dark);
            margin-bottom: 5px;
        }
        
        .stat-label {
            color: #64748b;
            font-size: 0.95rem;
            font-weight: 500;
        }
        
        .stat-change {
            display: flex;
            align-items: center;
            gap: 5px;
            font-size: 0.85rem;
            margin-top: 10px;
        }
        
        .stat-change.positive {
            color: var(--success);
        }
        
        .stat-change.negative {
            color: var(--danger);
        }
        
        .quick-actions {
            background: white;
            border-radius: 18px;
            padding: 25px;
            margin-bottom: 30px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.05);
        }
        
        .section-header {
            display: flex;
            justify-content: between;
            align-items: center;
            margin-bottom: 20px;
        }
        
        .section-header h5 {
            font-weight: 700;
            color: var(--dark);
            margin: 0;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .quick-action-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 15px;
        }
        
        .quick-action-btn {
            background: var(--light);
            border: 2px solid transparent;
            border-radius: 14px;
            padding: 20px 15px;
            text-align: center;
            transition: all 0.3s;
            cursor: pointer;
            text-decoration: none;
            color: var(--dark);
            display: block;
        }
        
        .quick-action-btn:hover {
            transform: translateY(-3px);
            border-color: var(--primary);
            box-shadow: 0 8px 20px rgba(99, 102, 241, 0.15);
            background: white;
            color: var(--primary);
        }
        
        .quick-action-btn i {
            font-size: 2rem;
            margin-bottom: 10px;
            display: block;
        }
        
        .quick-action-btn span {
            font-weight: 600;
            font-size: 0.9rem;
        }
        
        .content-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(450px, 1fr));
            gap: 25px;
            margin-bottom: 30px;
        }
        
        .content-card {
            background: white;
            border-radius: 18px;
            padding: 25px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.05);
        }
        
        .card-header-custom {
            display: flex;
            justify-content: between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 2px solid var(--light);
        }
        
        .card-header-custom h6 {
            font-weight: 700;
            color: var(--dark);
            margin: 0;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .view-all-link {
            color: var(--primary);
            text-decoration: none;
            font-weight: 600;
            font-size: 0.85rem;
            transition: all 0.3s;
        }
        
        .view-all-link:hover {
            color: var(--primary-dark);
        }
        
        .activity-list {
            max-height: 400px;
            overflow-y: auto;
        }
        
        .activity-item {
            padding: 15px;
            border-radius: 12px;
            background: var(--light);
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            gap: 15px;
            transition: all 0.3s;
        }
        
        .activity-item:hover {
            background: #e2e8f0;
            transform: translateX(5px);
        }
        
        .activity-icon {
            width: 45px;
            height: 45px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.1rem;
            flex-shrink: 0;
        }
        
        .activity-icon.system {
            background: rgba(99, 102, 241, 0.1);
            color: var(--primary);
        }
        
        .activity-icon.user {
            background: rgba(16, 185, 129, 0.1);
            color: var(--success);
        }
        
        .activity-icon.kuccps {
            background: rgba(245, 158, 11, 0.1);
            color: var(--warning);
        }
        
        .activity-icon.message {
            background: rgba(59, 130, 246, 0.1);
            color: var(--info);
        }
        
        .activity-content {
            flex: 1;
        }
        
        .activity-text {
            font-weight: 500;
            color: var(--dark);
            margin-bottom: 3px;
            font-size: 0.9rem;
        }
        
        .activity-time {
            font-size: 0.8rem;
            color: #64748b;
        }
        
        .application-item {
            padding: 15px;
            border-radius: 12px;
            background: var(--light);
            margin-bottom: 12px;
            transition: all 0.3s;
        }
        
        .application-item:hover {
            background: #e2e8f0;
        }
        
        .application-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 8px;
        }
        
        .application-name {
            font-weight: 600;
            color: var(--dark);
        }
        
        .application-date {
            font-size: 0.8rem;
            color: #64748b;
        }
        
        .application-details {
            font-size: 0.85rem;
            color: #64748b;
            margin-bottom: 8px;
        }
        
        .status-badge {
            padding: 5px 12px;
            border-radius: 8px;
            font-size: 0.75rem;
            font-weight: 600;
            display: inline-block;
        }
        
        .status-pending {
            background: rgba(245, 158, 11, 0.1);
            color: var(--warning);
        }
        
        .status-accepted {
            background: rgba(16, 185, 129, 0.1);
            color: var(--success);
        }
        
        .status-rejected {
            background: rgba(239, 68, 68, 0.1);
            color: var(--danger);
        }
        
        .status-reviewed {
            background: rgba(59, 130, 246, 0.1);
            color: var(--info);
        }
        
        .chart-container {
            position: relative;
            height: 300px;
        }
        
        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: #64748b;
        }
        
        .empty-state i {
            font-size: 3rem;
            margin-bottom: 15px;
            opacity: 0.5;
        }
        
        @media (max-width: 1200px) {
            .content-grid {
                grid-template-columns: 1fr;
            }
        }
        
        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
            }
            
            .sidebar.active {
                transform: translateX(0);
            }
            
            .main-content {
                margin-left: 0;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .quick-action-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }
        
        .system-status-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
        }
        
        .system-status-item {
            background: var(--light);
            border-radius: 12px;
            padding: 20px;
            text-align: center;
            transition: all 0.3s;
        }
        
        .system-status-item:hover {
            background: #e2e8f0;
        }
        
        .system-status-item i {
            font-size: 2rem;
            margin-bottom: 10px;
        }
        
        .system-status-item h6 {
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 8px;
            font-size: 0.9rem;
        }
        
        .enrollment-table {
            width: 100%;
        }
        
        .enrollment-table tr {
            border-bottom: 1px solid var(--light);
        }
        
        .enrollment-table td {
            padding: 12px 0;
        }
        
        .enrollment-bar {
            height: 8px;
            background: var(--light);
            border-radius: 10px;
            overflow: hidden;
            margin-top: 5px;
        }
        
        .enrollment-fill {
            height: 100%;
            background: linear-gradient(90deg, var(--primary), var(--secondary));
            border-radius: 10px;
            transition: width 0.3s;
        }
    </style>
</head>
<body>
    <div class="sidebar">
        <div class="sidebar-header">
            <h4>
                <i class="fas fa-graduation-cap"></i>
                HackBridge School
            </h4>
            <small>Administration Panel</small>
        </div>
        
        <div class="nav-section">
            <div class="nav-section-title">Main</div>
            <nav class="nav flex-column">
                <a class="nav-link active" href="admin_dashboard.php">
                    <i class="fas fa-th-large"></i>
                    <span>Dashboard</span>
                </a>
            </nav>
            
            <div class="nav-section-title">User Management</div>
            <nav class="nav flex-column">
                <a class="nav-link" href="admin_users.php?role=student">
                    <i class="fas fa-user-graduate"></i>
                    <span>Students</span>
                    <span class="badge-notification"><?php echo $total_students; ?></span>
                </a>
                <a class="nav-link" href="admin_users.php?role=lecturer">
                    <i class="fas fa-chalkboard-teacher"></i>
                    <span>Lecturers</span>
                    <span class="badge-notification"><?php echo $total_lecturers; ?></span>
                </a>
                <a class="nav-link" href="admin_users.php?role=parent">
                    <i class="fas fa-user-friends"></i>
                    <span>Parents</span>
                    <span class="badge-notification"><?php echo $total_parents; ?></span>
                </a>
                <a class="nav-link" href="admin_users.php">
                    <i class="fas fa-users-cog"></i>
                    <span>All Users</span>
                </a>
            </nav>
            
            <div class="nav-section-title">Academic</div>
            <nav class="nav flex-column">
                <a class="nav-link" href="admin_programs.php">
                    <i class="fas fa-book-open"></i>
                    <span>Programs</span>
                </a>
                <a class="nav-link" href="admin_courses.php">
                    <i class="fas fa-book"></i>
                    <span>Courses</span>
                </a>
                <a class="nav-link" href="admin_departments.php">
                    <i class="fas fa-building"></i>
                    <span>Departments</span>
                </a>
            </nav>
            
            <div class="nav-section-title">Content</div>
            <nav class="nav flex-column">
                <a class="nav-link" href="admin_events.php">
                    <i class="fas fa-calendar-alt"></i>
                    <span>Events</span>
                    <?php if ($active_events > 0): ?>
                        <span class="badge-notification"><?php echo $active_events; ?></span>
                    <?php endif; ?>
                </a>
                <a class="nav-link" href="admin_tenders.php">
                    <i class="fas fa-file-contract"></i>
                    <span>Tenders</span>
                    <?php if ($open_tenders > 0): ?>
                        <span class="badge-notification"><?php echo $open_tenders; ?></span>
                    <?php endif; ?>
                </a>
                <a class="nav-link" href="admin_community.php">
                    <i class="fas fa-newspaper"></i>
                    <span>Community News</span>
                </a>
            </nav>
            
            <div class="nav-section-title">Applications</div>
            <nav class="nav flex-column">
                <a class="nav-link" href="admin_kuccps.php">
                    <i class="fas fa-file-signature"></i>
                    <span>KUCCPS Applications</span>
                    <?php if ($pending_applications > 0): ?>
                        <span class="badge-notification"><?php echo $pending_applications; ?></span>
                    <?php endif; ?>
                </a>
                <a class="nav-link" href="admin_messages.php">
                    <i class="fas fa-envelope"></i>
                    <span>Messages</span>
                </a>
            </nav>
            
            <div class="nav-section-title">System</div>
            <nav class="nav flex-column">
                <a class="nav-link" href="admin_system.php">
                    <i class="fas fa-cog"></i>
                    <span>Settings</span>
                </a>
                <a class="nav-link" href="logout.php">
                    <i class="fas fa-sign-out-alt"></i>
                    <span>Logout</span>
                </a>
            </nav>
        </div>
    </div>
    
    <div class="main-content">
        <div class="top-header">
            <div class="welcome-text">
                <h1>Welcome back, <?php echo htmlspecialchars(explode(' ', $admin_name)[0]); ?>!</h1>
                <p>Here's what's happening in your school today</p>
            </div>
            <div class="header-actions">
                <div class="date-badge">
                    <i class="fas fa-calendar me-2"></i>
                    <?php echo date('l, F j, Y'); ?>
                </div>
            </div>
        </div>
        
        <div class="stats-grid">
            <div class="stat-card primary">
                <div class="stat-header">
                    <div>
                        <div class="stat-value"><?php echo $total_students; ?></div>
                        <div class="stat-label">Total Students</div>
                    </div>
                    <div class="stat-icon">
                        <i class="fas fa-user-graduate"></i>
                    </div>
                </div>
                <div class="stat-change positive">
                    <i class="fas fa-arrow-up"></i>
                    <span>Active enrollments</span>
                </div>
            </div>
            
            <div class="stat-card success">
                <div class="stat-header">
                    <div>
                        <div class="stat-value"><?php echo $total_lecturers; ?></div>
                        <div class="stat-label">Lecturers</div>
                    </div>
                    <div class="stat-icon">
                        <i class="fas fa-chalkboard-teacher"></i>
                    </div>
                </div>
                <div class="stat-change positive">
                    <i class="fas fa-check-circle"></i>
                    <span>Active staff</span>
                </div>
            </div>
            
            <div class="stat-card info">
                <div class="stat-header">
                    <div>
                        <div class="stat-value"><?php echo $total_courses; ?></div>
                        <div class="stat-label">Courses</div>
                    </div>
                    <div class="stat-icon">
                        <i class="fas fa-book"></i>
                    </div>
                </div>
                <div class="stat-change positive">
                    <i class="fas fa-graduation-cap"></i>
                    <span><?php echo $total_programs; ?> programs</span>
                </div>
            </div>
            
            <div class="stat-card warning">
                <div class="stat-header">
                    <div>
                        <div class="stat-value"><?php echo $pending_applications; ?></div>
                        <div class="stat-label">Pending Applications</div>
                    </div>
                    <div class="stat-icon">
                        <i class="fas fa-hourglass-half"></i>
                    </div>
                </div>
                <div class="stat-change">
                    <i class="fas fa-clock"></i>
                    <span>Needs review</span>
                </div>
            </div>
            
            <div class="stat-card danger">
                <div class="stat-header">
                    <div>
                        <div class="stat-value">Ksh <?php echo number_format($total_fees_due / 1000, 0); ?>K</div>
                        <div class="stat-label">Outstanding Fees</div>
                    </div>
                    <div class="stat-icon">
                        <i class="fas fa-money-bill-wave"></i>
                    </div>
                </div>
                <div class="stat-change">
                    <i class="fas fa-info-circle"></i>
                    <span>Collected: Ksh <?php echo number_format($total_fees_collected / 1000, 0); ?>K</span>
                </div>
            </div>
        </div>
        
        <div class="quick-actions">
            <div class="section-header">
                <h5>
                    <i class="fas fa-bolt"></i>
                    Quick Actions
                </h5>
            </div>
            <div class="quick-action-grid">
                <a href="admin_users.php?action=add&role=student" class="quick-action-btn">
                    <i class="fas fa-user-plus"></i>
                    <span>Add Student</span>
                </a>
                <a href="admin_users.php?action=add&role=lecturer" class="quick-action-btn">
                    <i class="fas fa-chalkboard-teacher"></i>
                    <span>Add Lecturer</span>
                </a>
                <a href="admin_programs.php?action=add" class="quick-action-btn">
                    <i class="fas fa-plus-circle"></i>
                    <span>New Program</span>
                </a>
                <a href="admin_courses.php?action=add" class="quick-action-btn">
                    <i class="fas fa-book-medical"></i>
                    <span>New Course</span>
                </a>
                <a href="admin_events.php?action=add" class="quick-action-btn">
                    <i class="fas fa-calendar-plus"></i>
                    <span>Create Event</span>
                </a>
                <a href="admin_messages.php?action=compose" class="quick-action-btn">
                    <i class="fas fa-paper-plane"></i>
                    <span>Send Message</span>
                </a>
            </div>
        </div>
        
        <div class="content-grid">
            <div class="content-card">
                <div class="card-header-custom">
                    <h6>
                        <i class="fas fa-history"></i>
                        Recent Activities
                    </h6>
                    <a href="admin_activities.php" class="view-all-link">
                        View All <i class="fas fa-arrow-right"></i>
                    </a>
                </div>
                <div class="activity-list">
                    <?php if (empty($recent_activities)): ?>
                        <div class="empty-state">
                            <i class="fas fa-history"></i>
                            <p>No recent activities</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($recent_activities as $activity): ?>
                            <div class="activity-item">
                                <div class="activity-icon <?php echo $activity['activity_type']; ?>">
                                    <i class="fas fa-<?php 
                                        echo $activity['activity_type'] == 'system' ? 'cog' : 
                                             ($activity['activity_type'] == 'user' ? 'user' : 
                                             ($activity['activity_type'] == 'kuccps' ? 'file-signature' : 
                                             ($activity['activity_type'] == 'message' ? 'envelope' : 
                                             ($activity['activity_type'] == 'grade' ? 'chart-bar' : 
                                             ($activity['activity_type'] == 'course' ? 'book' : 
                                             ($activity['activity_type'] == 'assignment' ? 'tasks' : 'bell'))))));
                                    ?>"></i>
                                </div>
                                <div class="activity-content">
                                    <div class="activity-text">
                                        <?php echo htmlspecialchars($activity['description']); ?>
                                    </div>
                                    <div class="activity-time">
                                        <i class="fas fa-clock me-1"></i>
                                        <?php echo date('M j, Y g:i A', strtotime($activity['created_at'])); ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
            
            <div class="content-card">
                <div class="card-header-custom">
                    <h6>
                        <i class="fas fa-file-signature"></i>
                        Recent KUCCPS Applications
                    </h6>
                    <a href="admin_kuccps.php" class="view-all-link">
                        View All <i class="fas fa-arrow-right"></i>
                    </a>
                </div>
                <?php if (empty($recent_applications)): ?>
                    <div class="empty-state">
                        <i class="fas fa-file-signature"></i>
                        <p>No recent applications</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($recent_applications as $app): ?>
                        <div class="application-item">
                            <div class="application-header">
                                <span class="application-name">
                                    <?php echo htmlspecialchars($app['student_name']); ?>
                                </span>
                                <span class="application-date">
                                    <?php echo date('M j, Y', strtotime($app['application_date'])); ?>
                                </span>
                            </div>
                            <div class="application-details">
                                <strong>Grade:</strong> <?php echo htmlspecialchars($app['mean_grade']); ?> • 
                                <strong>1st Choice:</strong> <?php echo htmlspecialchars($app['program_choice_1']); ?>
                            </div>
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="status-badge status-<?php echo $app['status']; ?>">
                                    <?php echo ucfirst($app['status']); ?>
                                </span>
                                <a href="admin_kuccps.php?id=<?php echo $app['id']; ?>" class="view-all-link">
                                    Review <i class="fas fa-arrow-right"></i>
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
        
        <div class="content-grid">
            <div class="content-card">
                <div class="card-header-custom">
                    <h6>
                        <i class="fas fa-chart-pie"></i>
                        Grade Distribution
                    </h6>
                </div>
                <div class="chart-container">
                    <canvas id="gradeChart"></canvas>
                </div>
            </div>
            
            <div class="content-card">
                <div class="card-header-custom">
                    <h6>
                        <i class="fas fa-users"></i>
                        Top Programs by Enrollment
                    </h6>
                </div>
                <?php if (empty($enrollment_stats)): ?>
                    <div class="empty-state">
                        <i class="fas fa-chart-bar"></i>
                        <p>No enrollment data available</p>
                    </div>
                <?php else: ?>
                    <table class="enrollment-table">
                        <?php 
                        $max_students = max(array_column($enrollment_stats, 'student_count'));
                        if ($max_students == 0) $max_students = 1;
                        ?>
                        <?php foreach ($enrollment_stats as $stat): ?>
                            <tr>
                                <td>
                                    <strong><?php echo htmlspecialchars($stat['program_name']); ?></strong>
                                    <div class="enrollment-bar">
                                        <div class="enrollment-fill" style="width: <?php echo ($stat['student_count'] / $max_students) * 100; ?>%"></div>
                                    </div>
                                </td>
                                <td style="text-align: right; width: 80px;">
                                    <strong><?php echo $stat['student_count']; ?></strong> students
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </table>
                <?php endif; ?>
            </div>
        </div>
        
        <?php if (!empty($upcoming_events)): ?>
        <div class="content-card">
            <div class="card-header-custom">
                <h6>
                    <i class="fas fa-calendar-alt"></i>
                    Upcoming Events
                </h6>
                <a href="admin_events.php" class="view-all-link">
                    View All <i class="fas fa-arrow-right"></i>
                </a>
            </div>
            <div class="row">
                <?php foreach ($upcoming_events as $event): ?>
                    <div class="col-md-4 mb-3">
                        <div class="activity-item">
                            <div class="activity-icon info">
                                <i class="fas fa-calendar-day"></i>
                            </div>
                            <div class="activity-content">
                                <div class="activity-text">
                                    <?php echo htmlspecialchars($event['title']); ?>
                                </div>
                                <div class="activity-time">
                                    <i class="fas fa-map-marker-alt me-1"></i>
                                    <?php echo htmlspecialchars($event['location'] ?? 'TBA'); ?>
                                </div>
                                <div class="activity-time">
                                    <i class="fas fa-clock me-1"></i>
                                    <?php echo date('M j, Y', strtotime($event['event_date'])); ?>
                                    <?php if ($event['event_time']): ?>
                                        at <?php echo date('g:i A', strtotime($event['event_time'])); ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
        
        <?php if (!empty($recent_registrations)): ?>
        <div class="content-card">
            <div class="card-header-custom">
                <h6>
                    <i class="fas fa-user-plus"></i>
                    Recent User Registrations
                </h6>
            </div>
            <div class="row">
                <?php foreach ($recent_registrations as $reg): ?>
                    <div class="col-md-6 col-lg-4 mb-3">
                        <div class="activity-item">
                            <div class="activity-icon <?php 
                                echo $reg['role'] == 'student' ? 'primary' : 
                                     ($reg['role'] == 'lecturer' ? 'success' : 
                                     ($reg['role'] == 'parent' ? 'info' : 'warning'));
                            ?>">
                                <i class="fas fa-<?php 
                                    echo $reg['role'] == 'student' ? 'user-graduate' : 
                                         ($reg['role'] == 'lecturer' ? 'chalkboard-teacher' : 
                                         ($reg['role'] == 'parent' ? 'user-friends' : 'user'));
                                ?>"></i>
                            </div>
                            <div class="activity-content">
                                <div class="activity-text">
                                    <?php echo htmlspecialchars($reg['full_name']); ?>
                                </div>
                                <div class="activity-time">
                                    <span class="status-badge status-<?php echo $reg['role']; ?>">
                                        <?php echo ucfirst($reg['role']); ?>
                                    </span>
                                </div>
                                <div class="activity-time">
                                    <i class="fas fa-clock me-1"></i>
                                    <?php echo date('M j, Y', strtotime($reg['created_at'])); ?>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
        
        <div class="content-card">
            <div class="card-header-custom">
                <h6>
                    <i class="fas fa-server"></i>
                    System Status
                </h6>
            </div>
            <div class="system-status-grid">
                <div class="system-status-item">
                    <i class="fas fa-database text-primary"></i>
                    <h6>Database</h6>
                    <span class="status-badge status-accepted">Online</span>
                </div>
                <div class="system-status-item">
                    <i class="fas fa-envelope text-success"></i>
                    <h6>Email Service</h6>
                    <span class="status-badge status-accepted">Active</span>
                </div>
                <div class="system-status-item">
                    <i class="fas fa-upload text-info"></i>
                    <h6>File Upload</h6>
                    <span class="status-badge status-accepted">Ready</span>
                </div>
                <div class="system-status-item">
                    <i class="fas fa-shield-alt text-warning"></i>
                    <h6>Security</h6>
                    <span class="status-badge status-accepted">Protected</span>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@3.9.1/dist/chart.min.js"></script>
    <script>
        // Grade Distribution Chart
        const gradeData = {
            labels: ['Grade A', 'Grade B', 'Grade C', 'Grade D', 'Grade F'],
            datasets: [{
                label: 'Number of Students',
                data: [
                    <?php echo $grade_distribution['grade_a'] ?? 0; ?>,
                    <?php echo $grade_distribution['grade_b'] ?? 0; ?>,
                    <?php echo $grade_distribution['grade_c'] ?? 0; ?>,
                    <?php echo $grade_distribution['grade_d'] ?? 0; ?>,
                    <?php echo $grade_distribution['grade_f'] ?? 0; ?>
                ],
                backgroundColor: [
                    'rgba(16, 185, 129, 0.8)',
                    'rgba(59, 130, 246, 0.8)',
                    'rgba(245, 158, 11, 0.8)',
                    'rgba(239, 68, 68, 0.8)',
                    'rgba(220, 38, 38, 0.8)'
                ],
                borderColor: [
                    'rgb(16, 185, 129)',
                    'rgb(59, 130, 246)',
                    'rgb(245, 158, 11)',
                    'rgb(239, 68, 68)',
                    'rgb(220, 38, 38)'
                ],
                borderWidth: 2
            }]
        };

        const gradeConfig = {
            type: 'doughnut',
            data: gradeData,
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            padding: 15,
                            font: {
                                size: 12,
                                family: "'Inter', sans-serif"
                            }
                        }
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                let label = context.label || '';
                                if (label) {
                                    label += ': ';
                                }
                                label += context.parsed + ' students';
                                return label;
                            }
                        }
                    }
                }
            }
        };

        const gradeChart = new Chart(
            document.getElementById('gradeChart'),
            gradeConfig
        );

        // Mobile menu toggle
        function toggleSidebar() {
            document.querySelector('.sidebar').classList.toggle('active');
        }

        // Auto-refresh activities every 30 seconds
        setInterval(function() {
            // You can implement AJAX refresh here if needed
            console.log('Checking for new activities...');
        }, 30000);

        // Smooth scroll for internal links
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function (e) {
                e.preventDefault();
                const target = document.querySelector(this.getAttribute('href'));
                if (target) {
                    target.scrollIntoView({
                        behavior: 'smooth'
                    });
                }
            });
        });

        // Add animation to stat cards on page load
        window.addEventListener('load', function() {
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

        // Quick action button effects
        document.querySelectorAll('.quick-action-btn').forEach(btn => {
            btn.addEventListener('mouseenter', function() {
                this.style.transform = 'translateY(-5px) scale(1.05)';
            });
            
            btn.addEventListener('mouseleave', function() {
                this.style.transform = 'translateY(0) scale(1)';
            });
        });

        // Activity list auto-scroll
        const activityList = document.querySelector('.activity-list');
        if (activityList) {
            activityList.addEventListener('wheel', function(e) {
                if (this.scrollHeight > this.clientHeight) {
                    e.stopPropagation();
                }
            });
        }

        // Print functionality
        function printDashboard() {
            window.print();
        }

        // Export functionality
        function exportData(type) {
            alert(`Exporting ${type} data... This feature will be implemented soon.`);
        }

        // Notification system (placeholder)
        function showNotification(message, type = 'info') {
            // Implement notification system here
            console.log(`${type}: ${message}`);
        }

        // Check for updates periodically
        function checkForUpdates() {
            // Implement update checking logic
            console.log('Checking for system updates...');
        }

        setInterval(checkForUpdates, 60000); // Check every minute

        // Initialize tooltips if Bootstrap is loaded
        if (typeof bootstrap !== 'undefined') {
            var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
            var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
                return new bootstrap.Tooltip(tooltipTriggerEl);
            });
        }
    </script>
</body>
</html>