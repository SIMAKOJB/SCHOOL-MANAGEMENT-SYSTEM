<?php
require_once 'includes/auth.php';
redirectIfNotLoggedIn();

$pdo = getDB();
$user_id = $_SESSION['user_id'];
$role = $_SESSION['role'];
$full_name = $_SESSION['full_name'] ?? 'User';

$materials = [];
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

// Get materials based on selected course or all accessible courses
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
            $materials_query = "
                SELECT lm.*, c.course_code, c.course_name, u.full_name as uploaded_by 
                FROM learning_materials lm 
                JOIN courses c ON lm.course_id = c.id 
                LEFT JOIN users u ON lm.uploaded_by = u.id 
                WHERE lm.course_id = ? AND lm.is_active = 1 
                ORDER BY lm.upload_date DESC
            ";
            $stmt = $pdo->prepare($materials_query);
            $stmt->execute([$selected_course_id]);
            $materials = $stmt->fetchAll();
        } else {
            $error = "You don't have access to materials for this course.";
        }
    } else {
        // Show recent materials from all accessible courses
        if ($role === 'lecturer') {
            $materials_query = "
                SELECT lm.*, c.course_code, c.course_name, u.full_name as uploaded_by 
                FROM learning_materials lm 
                JOIN courses c ON lm.course_id = c.id 
                LEFT JOIN users u ON lm.uploaded_by = u.id 
                WHERE c.lecturer_id = ? AND lm.is_active = 1 
                ORDER BY lm.upload_date DESC 
                LIMIT 20
            ";
            $stmt = $pdo->prepare($materials_query);
            $stmt->execute([$user_id]);
        } elseif ($role === 'student') {
            $materials_query = "
                SELECT lm.*, c.course_code, c.course_name, u.full_name as uploaded_by 
                FROM learning_materials lm 
                JOIN courses c ON lm.course_id = c.id 
                JOIN student_courses sc ON c.id = sc.course_id 
                LEFT JOIN users u ON lm.uploaded_by = u.id 
                WHERE sc.student_id = ? AND sc.status = 'registered' AND lm.is_active = 1 
                ORDER BY lm.upload_date DESC 
                LIMIT 20
            ";
            $stmt = $pdo->prepare($materials_query);
            $stmt->execute([$user_id]);
        } else {
            $materials_query = "
                SELECT lm.*, c.course_code, c.course_name, u.full_name as uploaded_by 
                FROM learning_materials lm 
                JOIN courses c ON lm.course_id = c.id 
                LEFT JOIN users u ON lm.uploaded_by = u.id 
                WHERE lm.is_active = 1 
                ORDER BY lm.upload_date DESC 
                LIMIT 20
            ";
            $stmt = $pdo->query($materials_query);
        }
        $materials = $stmt->fetchAll();
    }
} catch (Exception $e) {
    $error = "Failed to load learning materials: " . $e->getMessage();
}

// Handle file upload (lecturers and admin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_material']) && in_array($role, ['lecturer', 'admin'])) {
    $course_id = intval($_POST['course_id'] ?? 0);
    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    
    if (empty($course_id) || empty($title)) {
        $error = "Course and title are required.";
    } else {
        // Check if user has permission to upload to this course
        $can_upload = false;
        if ($role === 'admin') {
            $can_upload = true;
        } elseif ($role === 'lecturer') {
            $check_stmt = $pdo->prepare("SELECT id FROM courses WHERE id = ? AND lecturer_id = ?");
            $check_stmt->execute([$course_id, $user_id]);
            $can_upload = (bool)$check_stmt->fetch();
        }
        
        if (!$can_upload) {
            $error = "You don't have permission to upload materials for this course.";
        } elseif (!isset($_FILES['material_file']) || $_FILES['material_file']['error'] !== UPLOAD_ERR_OK) {
            $error = "Please select a valid file to upload.";
        } else {
            $file = $_FILES['material_file'];
            $allowed_types = ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'txt', 'zip', 'jpg', 'jpeg', 'png'];
            $file_extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            
            if (!in_array($file_extension, $allowed_types)) {
                $error = "File type not allowed. Allowed types: " . implode(', ', $allowed_types);
            } elseif ($file['size'] > 10 * 1024 * 1024) { // 10MB limit
                $error = "File size too large. Maximum size is 10MB.";
            } else {
                try {
                    // Create uploads directory if it doesn't exist
                    $upload_dir = 'uploads/materials/';
                    if (!is_dir($upload_dir)) {
                        mkdir($upload_dir, 0755, true);
                    }
                    
                    // Generate unique filename
                    $filename = uniqid() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $file['name']);
                    $file_path = $upload_dir . $filename;
                    
                    if (move_uploaded_file($file['tmp_name'], $file_path)) {
                        // Insert into database
                        $insert_stmt = $pdo->prepare("
                            INSERT INTO learning_materials (course_id, title, description, file_path, file_type, file_size, upload_date, uploaded_by, is_active)
                            VALUES (?, ?, ?, ?, ?, ?, CURDATE(), ?, 1)
                        ");
                        $insert_stmt->execute([
                            $course_id, 
                            $title, 
                            $description, 
                            $file_path, 
                            $file_extension, 
                            $file['size'],
                            $user_id
                        ]);
                        
                        // Log activity
                        $course_info = $pdo->prepare("SELECT course_code FROM courses WHERE id = ?");
                        $course_info->execute([$course_id]);
                        $course = $course_info->fetch();
                        
                        $activity_stmt = $pdo->prepare("
                            INSERT INTO activities (description, user_id, activity_type) 
                            VALUES (?, ?, 'material')
                        ");
                        $activity_stmt->execute(["New learning material uploaded: $title for {$course['course_code']}", $user_id]);
                        
                        $success = "Material uploaded successfully!";
                        
                        // Refresh materials list
                        if ($selected_course_id > 0) {
                            $stmt = $pdo->prepare($materials_query);
                            $stmt->execute([$selected_course_id]);
                            $materials = $stmt->fetchAll();
                        }
                    } else {
                        $error = "Failed to upload file. Please try again.";
                    }
                } catch (Exception $e) {
                    $error = "Failed to upload material: " . $e->getMessage();
                }
            }
        }
    }
}

// Handle material deletion (lecturers and admin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_material']) && in_array($role, ['lecturer', 'admin'])) {
    $material_id = intval($_POST['material_id'] ?? 0);
    
    if ($material_id <= 0) {
        $error = "Invalid material selection.";
    } else {
        try {
            // Check if user has permission to delete this material
            $can_delete = false;
            if ($role === 'admin') {
                $can_delete = true;
            } elseif ($role === 'lecturer') {
                $check_stmt = $pdo->prepare("
                    SELECT lm.id FROM learning_materials lm 
                    JOIN courses c ON lm.course_id = c.id 
                    WHERE lm.id = ? AND c.lecturer_id = ?
                ");
                $check_stmt->execute([$material_id, $user_id]);
                $can_delete = (bool)$check_stmt->fetch();
            }
            
            if (!$can_delete) {
                $error = "You don't have permission to delete this material.";
            } else {
                // Get material info for logging
                $material_info = $pdo->prepare("SELECT title, file_path FROM learning_materials WHERE id = ?");
                $material_info->execute([$material_id]);
                $material = $material_info->fetch();
                
                if ($material) {
                    // Delete file from server
                    if (file_exists($material['file_path'])) {
                        unlink($material['file_path']);
                    }
                    
                    // Delete from database
                    $delete_stmt = $pdo->prepare("DELETE FROM learning_materials WHERE id = ?");
                    $delete_stmt->execute([$material_id]);
                    
                    // Log activity
                    $activity_stmt = $pdo->prepare("
                        INSERT INTO activities (description, user_id, activity_type) 
                        VALUES (?, ?, 'material')
                    ");
                    $activity_stmt->execute(["Learning material deleted: {$material['title']}", $user_id]);
                    
                    $success = "Material deleted successfully!";
                    
                    // Refresh materials list
                    if ($selected_course_id > 0) {
                        $stmt = $pdo->prepare($materials_query);
                        $stmt->execute([$selected_course_id]);
                        $materials = $stmt->fetchAll();
                    }
                }
            }
        } catch (Exception $e) {
            $error = "Failed to delete material: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Learning Materials - HackBridge School</title>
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
        
        .materials-container {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            margin: 20px;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }
        
        .materials-header {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
            padding: 2rem 0;
            margin-bottom: 2rem;
        }
        
        .material-card {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
            border: none;
            transition: transform 0.3s;
        }
        
        .material-card:hover {
            transform: translateY(-5px);
        }
        
        .file-icon {
            font-size: 2rem;
            margin-right: 1rem;
        }
        
        .file-pdf { color: #e74c3c; }
        .file-doc { color: #3498db; }
        .file-ppt { color: #e67e22; }
        .file-img { color: #9b59b6; }
        .file-zip { color: #34495e; }
        .file-txt { color: #95a5a6; }
        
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
        
        .course-badge {
            background: var(--primary);
            color: white;
            padding: 0.3rem 0.8rem;
            border-radius: 20px;
            font-size: 0.9rem;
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
                <a class="nav-link active" href="materials.php">
                    <i class="fas fa-file-alt me-1"></i>Materials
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
    
    <div class="materials-container">
        <div class="materials-header">
            <div class="container">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h1 class="h2 mb-2">
                            <i class="fas fa-file-alt me-2"></i>
                            Learning Materials
                        </h1>
                        <p class="mb-0">
                            <?php echo $role === 'student' ? 'Access your course materials and resources' : 'Manage and share learning materials with students'; ?>
                        </p>
                    </div>
                    <div class="col-md-4 text-md-end">
                        <span class="badge bg-light text-dark">
                            <i class="fas fa-file me-1"></i>
                            <?php echo count($materials); ?> Materials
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
                                <a href="materials.php" class="btn btn-outline-secondary">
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
                        <i class="fas fa-file-alt fa-2x text-primary mb-2"></i>
                        <h4><?php echo count($materials); ?></h4>
                        <p class="mb-0">Total Materials</p>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="stats-card">
                        <i class="fas fa-book fa-2x text-success mb-2"></i>
                        <h4><?php echo count($courses); ?></h4>
                        <p class="mb-0">Accessible Courses</p>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="stats-card">
                        <i class="fas fa-hdd fa-2x text-info mb-2"></i>
                        <h4><?php echo round(array_sum(array_column($materials, 'file_size')) / (1024 * 1024), 1); ?>MB</h4>
                        <p class="mb-0">Total Storage</p>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="stats-card">
                        <i class="fas fa-calendar fa-2x text-warning mb-2"></i>
                        <h4><?php echo date('M Y'); ?></h4>
                        <p class="mb-0">Current Month</p>
                    </div>
                </div>
            </div>

            <ul class="nav nav-tabs mb-4" id="materialsTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="browse-tab" data-bs-toggle="tab" data-bs-target="#browse" type="button" role="tab">
                        <i class="fas fa-search me-2"></i>Browse Materials
                    </button>
                </li>
                <?php if (in_array($role, ['lecturer', 'admin'])): ?>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="upload-tab" data-bs-toggle="tab" data-bs-target="#upload" type="button" role="tab">
                        <i class="fas fa-upload me-2"></i>Upload Material
                    </button>
                </li>
                <?php endif; ?>
            </ul>

            <div class="tab-content" id="materialsTabsContent">
                <!-- Browse Materials Tab -->
                <div class="tab-pane fade show active" id="browse" role="tabpanel">
                    <?php if (empty($materials)): ?>
                        <div class="empty-state">
                            <i class="fas fa-file-alt fa-4x text-muted mb-3"></i>
                            <h4 class="text-muted">No Materials Found</h4>
                            <p class="text-muted">
                                <?php if ($selected_course_id > 0): ?>
                                    No materials available for this course yet.
                                <?php else: ?>
                                    No learning materials available in your accessible courses.
                                <?php endif; ?>
                            </p>
                            <?php if (in_array($role, ['lecturer', 'admin'])): ?>
                                <a href="#upload" class="btn btn-primary" data-bs-toggle="tab">
                                    <i class="fas fa-upload me-2"></i>Upload First Material
                                </a>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="row">
                            <?php foreach ($materials as $material): ?>
                                <div class="col-lg-6 mb-4">
                                    <div class="material-card">
                                        <div class="d-flex align-items-start">
                                            <?php
                                            $file_class = 'file-txt';
                                            $file_icon = 'fa-file';
                                            switch ($material['file_type']) {
                                                case 'pdf': $file_class = 'file-pdf'; $file_icon = 'fa-file-pdf'; break;
                                                case 'doc': case 'docx': $file_class = 'file-doc'; $file_icon = 'fa-file-word'; break;
                                                case 'ppt': case 'pptx': $file_class = 'file-ppt'; $file_icon = 'fa-file-powerpoint'; break;
                                                case 'jpg': case 'jpeg': case 'png': $file_class = 'file-img'; $file_icon = 'fa-file-image'; break;
                                                case 'zip': $file_class = 'file-zip'; $file_icon = 'fa-file-archive'; break;
                                                default: $file_class = 'file-txt'; $file_icon = 'fa-file';
                                            }
                                            ?>
                                            <div class="file-icon <?php echo $file_class; ?>">
                                                <i class="fas <?php echo $file_icon; ?>"></i>
                                            </div>
                                            <div class="flex-grow-1">
                                                <div class="d-flex justify-content-between align-items-start mb-2">
                                                    <h5 class="mb-0"><?php echo htmlspecialchars($material['title']); ?></h5>
                                                    <div class="dropdown">
                                                        <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                                            <i class="fas fa-ellipsis-v"></i>
                                                        </button>
                                                        <ul class="dropdown-menu">
                                                            <li>
                                                                <a class="dropdown-item" href="<?php echo htmlspecialchars($material['file_path']); ?>" target="_blank" download>
                                                                    <i class="fas fa-download me-2"></i>Download
                                                                </a>
                                                            </li>
                                                            <?php if (in_array($role, ['lecturer', 'admin'])): ?>
                                                            <li><hr class="dropdown-divider"></li>
                                                            <li>
                                                                <button class="dropdown-item text-danger" data-bs-toggle="modal" data-bs-target="#deleteMaterialModal"
                                                                        data-material-id="<?php echo $material['id']; ?>"
                                                                        data-material-title="<?php echo htmlspecialchars($material['title']); ?>">
                                                                    <i class="fas fa-trash me-2"></i>Delete
                                                                </button>
                                                            </li>
                                                            <?php endif; ?>
                                                        </ul>
                                                    </div>
                                                </div>
                                                
                                                <?php if (!empty($material['description'])): ?>
                                                    <p class="text-muted mb-2"><?php echo htmlspecialchars($material['description']); ?></p>
                                                <?php endif; ?>
                                                
                                                <div class="mb-3">
                                                    <span class="course-badge"><?php echo htmlspecialchars($material['course_code']); ?></span>
                                                    <span class="badge bg-secondary"><?php echo strtoupper($material['file_type']); ?></span>
                                                    <span class="badge bg-info"><?php echo round($material['file_size'] / 1024, 1); ?> KB</span>
                                                </div>
                                                
                                                <div class="d-flex justify-content-between align-items-center">
                                                    <small class="text-muted">
                                                        <i class="fas fa-calendar me-1"></i>
                                                        <?php echo date('M j, Y', strtotime($material['upload_date'])); ?>
                                                    </small>
                                                    <small class="text-muted">
                                                        <i class="fas fa-user me-1"></i>
                                                        <?php echo htmlspecialchars($material['uploaded_by'] ?? 'System'); ?>
                                                    </small>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Upload Material Tab (Lecturers and Admin Only) -->
                <?php if (in_array($role, ['lecturer', 'admin'])): ?>
                <div class="tab-pane fade" id="upload" role="tabpanel">
                    <div class="card">
                        <div class="card-body">
                            <h4 class="mb-4"><i class="fas fa-upload me-2"></i>Upload New Material</h4>
                            <form method="POST" action="" enctype="multipart/form-data">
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
                                        <label class="form-label">Material Title</label>
                                        <input type="text" class="form-control" name="title" 
                                               placeholder="e.g., Lecture Notes Week 1" required>
                                    </div>
                                    <div class="col-12 mb-3">
                                        <label class="form-label">Description (Optional)</label>
                                        <textarea class="form-control" name="description" rows="3" 
                                                  placeholder="Brief description of the material..."></textarea>
                                    </div>
                                    <div class="col-12 mb-3">
                                        <label class="form-label">Select File</label>
                                        <input type="file" class="form-control" name="material_file" 
                                               accept=".pdf,.doc,.docx,.ppt,.pptx,.txt,.zip,.jpg,.jpeg,.png" required>
                                        <small class="text-muted">
                                            Allowed file types: PDF, DOC, DOCX, PPT, PPTX, TXT, ZIP, JPG, JPEG, PNG (Max: 10MB)
                                        </small>
                                    </div>
                                </div>
                                <button type="submit" name="upload_material" class="btn btn-primary">
                                    <i class="fas fa-upload me-2"></i>Upload Material
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Delete Material Modal -->
    <?php if (in_array($role, ['lecturer', 'admin'])): ?>
    <div class="modal fade" id="deleteMaterialModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title text-danger">Delete Material</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="">
                    <div class="modal-body">
                        <input type="hidden" name="material_id" id="delete_material_id">
                        <div class="text-center">
                            <i class="fas fa-exclamation-triangle fa-3x text-warning mb-3"></i>
                            <h5>Are you sure you want to delete this material?</h5>
                            <p class="mb-2"><strong id="delete_material_title"></strong></p>
                            <p class="text-danger"><small>This action cannot be undone. The file will be permanently deleted.</small></p>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="delete_material" class="btn btn-danger">Delete Material</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Delete Material Modal
            const deleteModal = document.getElementById('deleteMaterialModal');
            if (deleteModal) {
                deleteModal.addEventListener('show.bs.modal', function(event) {
                    const button = event.relatedTarget;
                    const materialId = button.getAttribute('data-material-id');
                    const materialTitle = button.getAttribute('data-material-title');
                    
                    document.getElementById('delete_material_id').value = materialId;
                    document.getElementById('delete_material_title').textContent = materialTitle;
                });
            }
            
            // Tab persistence
            const triggerTabList = [].slice.call(document.querySelectorAll('#materialsTabs button'));
            triggerTabList.forEach(function (triggerEl) {
                const tabTrigger = new bootstrap.Tab(triggerEl);
                triggerEl.addEventListener('click', function (event) {
                    event.preventDefault();
                    tabTrigger.show();
                });
            });

            // File input preview
            const fileInput = document.querySelector('input[type="file"]');
            if (fileInput) {
                fileInput.addEventListener('change', function() {
                    const file = this.files[0];
                    if (file) {
                        const fileSize = (file.size / (1024 * 1024)).toFixed(2);
                        if (fileSize > 10) {
                            alert('File size exceeds 10MB limit. Please choose a smaller file.');
                            this.value = '';
                        }
                    }
                });
            }
        });
    </script>
</body>
</html>