<?php
require_once 'includes/auth.php';
redirectIfNotLoggedIn();

$role = getUserRole();

if ($role === 'admin') {
    header("Location: admin_dashboard.php");
    exit();
} elseif ($role === 'lecturer') {
    header("Location: teacher_dashboard.php");
    exit();
} elseif ($role === 'student') {
    header("Location: student_dashboard.php");
    exit();
} elseif ($role === 'parent') {
    header("Location: parent_dashboard.php");
    exit();
} elseif ($role === 'bursar') {
    header("Location: bursar_dashboard.php");
    exit();
} else {
    // Default fallback
    header("Location: login.php");
    exit();
}
?>