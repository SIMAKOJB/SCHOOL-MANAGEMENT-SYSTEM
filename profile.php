<?php
require_once 'includes/auth.php';
redirectIfNotLoggedIn();

$pdo = getDB();
$user_id = $_SESSION['user_id'];
$role = $_SESSION['role'];

if ($role !== 'student') {
    header("Location: unauthorized.php");
    exit();
}

$profile = null;
$academic_records = [];
$documents = [];
$update_success = false;
$update_error = '';

try {
    // Get user data from users table
    $user_stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $user_stmt->execute([$user_id]);
    $user_data = $user_stmt->fetch();
    
    // Try to find student record - they might not exist yet
    $student_stmt = $pdo->prepare("SELECT * FROM students WHERE email = ? OR id = ?");
    $student_stmt->execute([$user_data['email'], $user_id]);
    $student_data = $student_stmt->fetch();
    
    // Merge user and student data
    if ($student_data) {
        $profile = array_merge($user_data, $student_data);
    } else {
        $profile = $user_data;
        $profile['student_id'] = 'STU' . str_pad($user_id, 6, '0', STR_PAD_LEFT);
        $profile['program_name'] = 'Not assigned';
        $profile['status'] = 'Active';
        $profile['grade_level'] = 'Not set';
    }
    
} catch (Exception $e) {
    $update_error = "Database error: " . $e->getMessage();
}

try {
    $academic_stmt = $pdo->prepare("
        SELECT * FROM student_academic_records 
        WHERE student_id = ? 
        ORDER BY academic_year DESC, semester DESC 
        LIMIT 5
    ");
    $academic_stmt->execute([$user_id]);
    $academic_records = $academic_stmt->fetchAll();
} catch (Exception $e) {
    $academic_records = [];
}

try {
    $documents_stmt = $pdo->prepare("
        SELECT * FROM student_documents 
        WHERE student_id = ? 
        ORDER BY upload_date DESC 
        LIMIT 10
    ");
    $documents_stmt->execute([$user_id]);
    $documents = $documents_stmt->fetchAll();
} catch (Exception $e) {
    $documents = [];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $full_name = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $emergency_contact = trim($_POST['emergency_contact'] ?? '');
    $emergency_contact_name = trim($_POST['emergency_contact_name'] ?? '');
    
    try {
        // Update users table
        $user_update_stmt = $pdo->prepare("
            UPDATE users SET 
            full_name = ?, email = ?, phone = ?
            WHERE id = ?
        ");
        $user_update_stmt->execute([$full_name, $email, $phone, $user_id]);
        
        // Check if student record exists
        $check_stmt = $pdo->prepare("SELECT id FROM students WHERE email = ? OR id = ?");
        $check_stmt->execute([$email, $user_id]);
        $existing_student = $check_stmt->fetch();
        
        if ($existing_student) {
            // Update existing student record
            $student_update_stmt = $pdo->prepare("
                UPDATE students SET 
                full_name = ?, email = ?, phone = ?, address = ?, 
                emergency_contact = ?, emergency_contact_name = ?, updated_at = CURRENT_TIMESTAMP 
                WHERE id = ?
            ");
            $student_update_stmt->execute([
                $full_name, $email, $phone, $address, 
                $emergency_contact, $emergency_contact_name, $existing_student['id']
            ]);
        } else {
            // Create new student record
            $student_insert_stmt = $pdo->prepare("
                INSERT INTO students (id, full_name, email, phone, address, 
                emergency_contact, emergency_contact_name, status, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, 'Active', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
            ");
            $student_insert_stmt->execute([
                $user_id, $full_name, $email, $phone, $address,
                $emergency_contact, $emergency_contact_name
            ]);
        }
        
        $update_success = true;
        
        // Refresh profile data
        $user_stmt->execute([$user_id]);
        $user_data = $user_stmt->fetch();
        
        $student_stmt->execute([$user_data['email'], $user_id]);
        $student_data = $student_stmt->fetch();
        
        if ($student_data) {
            $profile = array_merge($user_data, $student_data);
        } else {
            $profile = $user_data;
        }
        
        // Update session data
        $_SESSION['full_name'] = $full_name;
        $_SESSION['email'] = $email;
        
    } catch (Exception $e) {
        $update_error = "Failed to update profile: " . $e->getMessage();
    }
}

// Ensure profile has all required fields with safe defaults
$profile = array_merge([
    'id' => $user_id,
    'full_name' => $_SESSION['full_name'] ?? 'Student',
    'email' => $_SESSION['email'] ?? '',
    'phone' => '',
    'student_id' => 'STU' . str_pad($user_id, 6, '0', STR_PAD_LEFT),
    'program_name' => 'Not assigned',
    'status' => 'Active',
    'grade_level' => 'Not set',
    'address' => '',
    'emergency_contact' => '',
    'emergency_contact_name' => '',
    'enrollment_date' => null,
    'date_of_birth' => null,
    'gender' => '',
    'nationality' => '',
    'id_number' => ''
], $profile ?? []);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Profile - HackBridge School</title>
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
        
        .profile-header {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
            padding: 2rem 0;
            border-radius: 15px;
            margin-bottom: 2rem;
        }
        
        .profile-avatar {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            background: white;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto;
            border: 5px solid white;
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
        }
        
        .profile-avatar i {
            font-size: 3rem;
            color: var(--primary);
        }
        
        .info-card {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
            border: none;
        }
        
        .info-label {
            font-weight: 600;
            color: var(--primary);
            margin-bottom: 0.5rem;
        }
        
        .info-value {
            color: #555;
            margin-bottom: 1rem;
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
        
        .status-badge {
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-weight: 600;
        }
        
        .status-active { background: #d4edda; color: #155724; }
        .status-inactive { background: #f8d7da; color: #721c24; }
        .status-graduated { background: #d1ecf1; color: #0c5460; }
        
        .dashboard-wrapper {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            margin: 20px;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }
        
        .navbar-custom {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
        }
    </style>
</head>
<body>
    <!-- Simple Header since header.php doesn't exist -->
    <nav class="navbar navbar-expand-lg navbar-dark navbar-custom">
        <div class="container">
            <a class="navbar-brand" href="#">
                <i class="fas fa-graduation-cap me-2"></i>
                HackBridge School
            </a>
            <div class="navbar-nav ms-auto">
                <a class="nav-link" href="dashboard.php">
                    <i class="fas fa-tachometer-alt me-1"></i>Dashboard
                </a>
                <a class="nav-link active" href="profile.php">
                    <i class="fas fa-user me-1"></i>Profile
                </a>
                <a class="nav-link" href="logout.php">
                    <i class="fas fa-sign-out-alt me-1"></i>Logout
                </a>
            </div>
        </div>
    </nav>
    
    <div class="dashboard-wrapper">
        <div class="container py-4">
            <?php if ($update_success): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle me-2"></i>
                    Profile updated successfully!
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if ($update_error): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-circle me-2"></i>
                    <?php echo htmlspecialchars($update_error); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <div class="profile-header">
                <div class="container">
                    <div class="row align-items-center">
                        <div class="col-md-3 text-center">
                            <div class="profile-avatar">
                                <i class="fas fa-user-graduate"></i>
                            </div>
                        </div>
                        <div class="col-md-9">
                            <h1 class="display-5 fw-bold"><?php echo htmlspecialchars($profile['full_name']); ?></h1>
                            <p class="lead mb-2"><?php echo htmlspecialchars($profile['program_name']); ?></p>
                            <div class="d-flex flex-wrap gap-2">
                                <span class="status-badge status-<?php echo strtolower($profile['status']); ?>">
                                    <?php echo htmlspecialchars($profile['status']); ?>
                                </span>
                                <span class="badge bg-light text-dark">
                                    Student ID: <?php echo htmlspecialchars($profile['student_id']); ?>
                                </span>
                                <?php if (!empty($profile['grade_level']) && $profile['grade_level'] !== 'Not set'): ?>
                                <span class="badge bg-info text-dark">
                                    Grade: <?php echo htmlspecialchars($profile['grade_level']); ?>
                                </span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <ul class="nav nav-tabs mb-4" id="profileTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="personal-tab" data-bs-toggle="tab" data-bs-target="#personal" type="button" role="tab">
                        <i class="fas fa-user me-2"></i>Personal Info
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="academic-tab" data-bs-toggle="tab" data-bs-target="#academic" type="button" role="tab">
                        <i class="fas fa-graduation-cap me-2"></i>Academic Records
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="documents-tab" data-bs-toggle="tab" data-bs-target="#documents" type="button" role="tab">
                        <i class="fas fa-file-alt me-2"></i>Documents
                    </button>
                </li>
            </ul>

            <div class="tab-content" id="profileTabsContent">
                <!-- Personal Information Tab -->
                <div class="tab-pane fade show active" id="personal" role="tabpanel">
                    <div class="row">
                        <div class="col-lg-8">
                            <div class="info-card">
                                <h4 class="mb-4"><i class="fas fa-edit me-2"></i>Edit Personal Information</h4>
                                <form method="POST" action="">
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Full Name</label>
                                            <input type="text" class="form-control" name="full_name" 
                                                   value="<?php echo htmlspecialchars($profile['full_name']); ?>" required>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Email</label>
                                            <input type="email" class="form-control" name="email" 
                                                   value="<?php echo htmlspecialchars($profile['email']); ?>" required>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Phone</label>
                                            <input type="tel" class="form-control" name="phone" 
                                                   value="<?php echo htmlspecialchars($profile['phone']); ?>">
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Emergency Contact Phone</label>
                                            <input type="tel" class="form-control" name="emergency_contact" 
                                                   value="<?php echo htmlspecialchars($profile['emergency_contact']); ?>">
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Emergency Contact Name</label>
                                            <input type="text" class="form-control" name="emergency_contact_name" 
                                                   value="<?php echo htmlspecialchars($profile['emergency_contact_name']); ?>">
                                        </div>
                                        <div class="col-12 mb-3">
                                            <label class="form-label">Address</label>
                                            <textarea class="form-control" name="address" rows="3"><?php echo htmlspecialchars($profile['address']); ?></textarea>
                                        </div>
                                    </div>
                                    <button type="submit" name="update_profile" class="btn btn-primary">
                                        <i class="fas fa-save me-2"></i>Update Profile
                                    </button>
                                </form>
                            </div>
                        </div>
                        <div class="col-lg-4">
                            <div class="info-card">
                                <h5 class="mb-3"><i class="fas fa-info-circle me-2"></i>Academic Information</h5>
                                <div class="info-label">Student ID</div>
                                <div class="info-value"><?php echo htmlspecialchars($profile['student_id']); ?></div>
                                
                                <div class="info-label">Program</div>
                                <div class="info-value"><?php echo htmlspecialchars($profile['program_name']); ?></div>
                                
                                <div class="info-label">Status</div>
                                <div class="info-value">
                                    <span class="status-badge status-<?php echo strtolower($profile['status']); ?>">
                                        <?php echo htmlspecialchars($profile['status']); ?>
                                    </span>
                                </div>
                                
                                <div class="info-label">Grade Level</div>
                                <div class="info-value"><?php echo htmlspecialchars($profile['grade_level']); ?></div>
                                
                                <div class="info-label">Enrollment Date</div>
                                <div class="info-value"><?php echo $profile['enrollment_date'] ? date('M j, Y', strtotime($profile['enrollment_date'])) : 'Not set'; ?></div>
                            </div>

                            <div class="info-card">
                                <h5 class="mb-3"><i class="fas fa-id-card me-2"></i>Personal Details</h5>
                                <div class="info-label">Date of Birth</div>
                                <div class="info-value"><?php echo $profile['date_of_birth'] ? date('M j, Y', strtotime($profile['date_of_birth'])) : 'Not set'; ?></div>
                                
                                <div class="info-label">Gender</div>
                                <div class="info-value"><?php echo htmlspecialchars($profile['gender'] ?: 'Not set'); ?></div>
                                
                                <div class="info-label">Nationality</div>
                                <div class="info-value"><?php echo htmlspecialchars($profile['nationality'] ?: 'Not set'); ?></div>
                                
                                <div class="info-label">ID Number</div>
                                <div class="info-value"><?php echo htmlspecialchars($profile['id_number'] ?: 'Not set'); ?></div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Academic Records Tab -->
                <div class="tab-pane fade" id="academic" role="tabpanel">
                    <div class="info-card">
                        <h4 class="mb-4"><i class="fas fa-graduation-cap me-2"></i>Academic History</h4>
                        <?php if (count($academic_records) > 0): ?>
                            <div class="table-responsive">
                                <table class="table table-striped">
                                    <thead>
                                        <tr>
                                            <th>Academic Year</th>
                                            <th>Semester</th>
                                            <th>GPA</th>
                                            <th>Credits Completed</th>
                                            <th>Standing</th>
                                            <th>Remarks</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($academic_records as $record): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($record['academic_year']); ?></td>
                                            <td>Semester <?php echo htmlspecialchars($record['semester']); ?></td>
                                            <td>
                                                <span class="fw-bold <?php echo ($record['gpa'] ?? 0) >= 3.0 ? 'text-success' : (($record['gpa'] ?? 0) >= 2.0 ? 'text-warning' : 'text-danger'); ?>">
                                                    <?php echo $record['gpa'] ?? 'N/A'; ?>
                                                </span>
                                            </td>
                                            <td><?php echo htmlspecialchars($record['credits_completed'] ?? 0); ?></td>
                                            <td>
                                                <span class="badge bg-<?php echo ($record['standing'] ?? 'Good') === 'Good' ? 'success' : (($record['standing'] ?? 'Good') === 'Warning' ? 'warning' : 'danger'); ?>">
                                                    <?php echo htmlspecialchars($record['standing'] ?? 'Good'); ?>
                                                </span>
                                            </td>
                                            <td><?php echo htmlspecialchars($record['remarks'] ?? '-'); ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-4">
                                <i class="fas fa-graduation-cap fa-3x text-muted mb-3"></i>
                                <p class="text-muted">No academic records found.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Documents Tab -->
                <div class="tab-pane fade" id="documents" role="tabpanel">
                    <div class="info-card">
                        <h4 class="mb-4"><i class="fas fa-file-alt me-2"></i>Student Documents</h4>
                        <?php if (count($documents) > 0): ?>
                            <div class="table-responsive">
                                <table class="table table-striped">
                                    <thead>
                                        <tr>
                                            <th>Document Name</th>
                                            <th>Type</th>
                                            <th>Upload Date</th>
                                            <th>Status</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($documents as $doc): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($doc['document_name']); ?></td>
                                            <td>
                                                <span class="badge bg-secondary">
                                                    <?php echo htmlspecialchars(str_replace('_', ' ', $doc['document_type'])); ?>
                                                </span>
                                            </td>
                                            <td><?php echo date('M j, Y', strtotime($doc['upload_date'])); ?></td>
                                            <td>
                                                <span class="badge bg-<?php echo $doc['status'] === 'Approved' ? 'success' : ($doc['status'] === 'Rejected' ? 'danger' : 'warning'); ?>">
                                                    <?php echo htmlspecialchars($doc['status']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if ($doc['file_path']): ?>
                                                    <a href="<?php echo htmlspecialchars($doc['file_path']); ?>" class="btn btn-sm btn-outline-primary" target="_blank">
                                                        <i class="fas fa-download me-1"></i>Download
                                                    </a>
                                                <?php else: ?>
                                                    <span class="text-muted">No file</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-4">
                                <i class="fas fa-file-alt fa-3x text-muted mb-3"></i>
                                <p class="text-muted">No documents uploaded yet.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>