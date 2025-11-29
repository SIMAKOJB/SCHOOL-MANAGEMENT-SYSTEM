<?php
require_once 'includes/auth.php';
redirectIfNotLoggedIn();

$pdo = getDB();
$user_id = $_SESSION['user_id'];
$role = $_SESSION['role'];
$full_name = $_SESSION['full_name'] ?? 'User';

// Initialize variables
$fees = [];
$payment_history = [];
$outstanding_fees = [];
$error = '';
$success = '';

// Check if user can manage fees (admin and accountant roles)
$can_manage_fees = in_array($role, ['admin', 'accountant']);
$is_student = $role === 'student';

// Get fee structure and payments based on role
try {
    if ($can_manage_fees) {
        // Admin/Accountant view - all fees
        $fees_query = "
            SELECT f.*, u.full_name as student_name, u.grade_level,
                   fc.fee_category_name, fc.amount as category_amount,
                   fc.due_date, fc.frequency
            FROM fees f
            JOIN users u ON f.student_id = u.id
            JOIN fee_categories fc ON f.fee_category_id = fc.id
            ORDER BY f.due_date DESC, u.full_name
        ";
        $fees = $pdo->query($fees_query)->fetchAll();
        
        // Get outstanding fees
        $outstanding_query = "
            SELECT f.*, u.full_name, u.grade_level, fc.fee_category_name,
                   fc.amount, fc.due_date,
                   DATEDIFF(CURDATE(), fc.due_date) as days_overdue
            FROM fees f
            JOIN users u ON f.student_id = u.id
            JOIN fee_categories fc ON f.fee_category_id = fc.id
            WHERE f.status = 'unpaid' AND fc.due_date < CURDATE()
            ORDER BY fc.due_date ASC
        ";
        $outstanding_fees = $pdo->query($outstanding_query)->fetchAll();
        
    } elseif ($is_student) {
        // Student view - only their fees
        $fees_query = "
            SELECT f.*, fc.fee_category_name, fc.amount, fc.due_date,
                   fc.frequency, fc.description,
                   DATEDIFF(CURDATE(), fc.due_date) as days_overdue
            FROM fees f
            JOIN fee_categories fc ON f.fee_category_id = fc.id
            WHERE f.student_id = ?
            ORDER BY fc.due_date DESC
        ";
        $stmt = $pdo->prepare($fees_query);
        $stmt->execute([$user_id]);
        $fees = $stmt->fetchAll();
        
        // Get payment history
        $payment_query = "
            SELECT p.*, fc.fee_category_name, f.amount
            FROM payments p
            JOIN fees f ON p.fee_id = f.id
            JOIN fee_categories fc ON f.fee_category_id = fc.id
            WHERE f.student_id = ?
            ORDER BY p.payment_date DESC
        ";
        $payment_stmt = $pdo->prepare($payment_query);
        $payment_stmt->execute([$user_id]);
        $payment_history = $payment_stmt->fetchAll();
    }
    
} catch (Exception $e) {
    $error = "Failed to load fee data: " . $e->getMessage();
}

// Get fee categories for dropdown
try {
    $categories_stmt = $pdo->query("SELECT * FROM fee_categories ORDER BY fee_category_name");
    $fee_categories = $categories_stmt->fetchAll();
} catch (Exception $e) {
    $fee_categories = [];
}

// Get students for admin dropdown
$students = [];
if ($can_manage_fees) {
    try {
        $students_stmt = $pdo->query("SELECT id, full_name, grade_level FROM users WHERE role = 'student' ORDER BY full_name");
        $students = $students_stmt->fetchAll();
    } catch (Exception $e) {
        // Continue without students list
    }
}

// Handle fee payment (students and staff)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['make_payment'])) {
    $fee_id = intval($_POST['fee_id'] ?? 0);
    $payment_amount = floatval($_POST['payment_amount'] ?? 0);
    $payment_method = $_POST['payment_method'] ?? '';
    $transaction_id = trim($_POST['transaction_id'] ?? '');
    
    if ($fee_id <= 0 || $payment_amount <= 0) {
        $error = "Invalid payment amount or fee selection.";
    } elseif (empty($payment_method)) {
        $error = "Please select a payment method.";
    } else {
        try {
            // Verify fee exists and get details
            $fee_check = $pdo->prepare("
                SELECT f.*, fc.amount as category_amount, fc.fee_category_name
                FROM fees f
                JOIN fee_categories fc ON f.fee_category_id = fc.id
                WHERE f.id = ?
            ");
            $fee_check->execute([$fee_id]);
            $fee = $fee_check->fetch();
            
            if (!$fee) {
                $error = "Fee record not found.";
            } elseif ($is_student && $fee['student_id'] != $user_id) {
                $error = "You can only pay your own fees.";
            } elseif ($fee['status'] === 'paid') {
                $error = "This fee has already been paid.";
            } elseif ($payment_amount > $fee['category_amount']) {
                $error = "Payment amount cannot exceed the fee amount.";
            } else {
                // Start transaction
                $pdo->beginTransaction();
                
                try {
                    // Record payment
                    $payment_stmt = $pdo->prepare("
                        INSERT INTO payments (fee_id, amount, payment_method, transaction_id, payment_date)
                        VALUES (?, ?, ?, ?, CURDATE())
                    ");
                    $payment_stmt->execute([$fee_id, $payment_amount, $payment_method, $transaction_id]);
                    
                    // Update fee status
                    $update_fee_stmt = $pdo->prepare("
                        UPDATE fees 
                        SET amount_paid = amount_paid + ?, 
                            status = CASE WHEN (amount_paid + ?) >= ? THEN 'paid' ELSE 'partial' END
                        WHERE id = ?
                    ");
                    $update_fee_stmt->execute([$payment_amount, $payment_amount, $fee['category_amount'], $fee_id]);
                    
                    // Log activity
                    $student_name = $is_student ? 'themselves' : 'a student';
                    $activity_stmt = $pdo->prepare("
                        INSERT INTO activities (description, user_id, activity_type) 
                        VALUES (?, ?, 'fees')
                    ");
                    $activity_stmt->execute(["Fee payment made: {$fee['fee_category_name']} for {$student_name}", $user_id]);
                    
                    $pdo->commit();
                    $success = "Payment of $" . number_format($payment_amount, 2) . " processed successfully!";
                    
                    // Refresh page
                    header("Location: fees.php");
                    exit();
                    
                } catch (Exception $e) {
                    $pdo->rollBack();
                    throw $e;
                }
            }
        } catch (Exception $e) {
            $error = "Failed to process payment: " . $e->getMessage();
        }
    }
}

// Handle adding new fee (admin/accountant only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_fee']) && $can_manage_fees) {
    $student_id = intval($_POST['student_id'] ?? 0);
    $fee_category_id = intval($_POST['fee_category_id'] ?? 0);
    $custom_amount = floatval($_POST['custom_amount'] ?? 0);
    $due_date = $_POST['due_date'] ?? '';
    $notes = trim($_POST['notes'] ?? '');
    
    if ($student_id <= 0 || $fee_category_id <= 0) {
        $error = "Please select both student and fee category.";
    } elseif (empty($due_date)) {
        $error = "Due date is required.";
    } else {
        try {
            // Get category details
            $category_stmt = $pdo->prepare("SELECT * FROM fee_categories WHERE id = ?");
            $category_stmt->execute([$fee_category_id]);
            $category = $category_stmt->fetch();
            
            if (!$category) {
                $error = "Invalid fee category.";
            } else {
                $amount = $custom_amount > 0 ? $custom_amount : $category['amount'];
                
                // Check if fee already exists for this student and category
                $existing_fee = $pdo->prepare("
                    SELECT id FROM fees 
                    WHERE student_id = ? AND fee_category_id = ? AND status != 'paid'
                ");
                $existing_fee->execute([$student_id, $fee_category_id]);
                
                if ($existing_fee->fetch()) {
                    $error = "This student already has an unpaid fee for this category.";
                } else {
                    $insert_stmt = $pdo->prepare("
                        INSERT INTO fees (student_id, fee_category_id, amount_paid, status, due_date, notes)
                        VALUES (?, ?, 0, 'unpaid', ?, ?)
                    ");
                    $insert_stmt->execute([$student_id, $fee_category_id, $due_date, $notes]);
                    
                    // Log activity
                    $student_info = $pdo->prepare("SELECT full_name FROM users WHERE id = ?");
                    $student_info->execute([$student_id]);
                    $student = $student_info->fetch();
                    
                    $activity_stmt = $pdo->prepare("
                        INSERT INTO activities (description, user_id, activity_type) 
                        VALUES (?, ?, 'fees')
                    ");
                    $activity_stmt->execute(["New fee assigned: {$category['fee_category_name']} for {$student['full_name']}", $user_id]);
                    
                    $success = "Fee assigned successfully!";
                    
                    // Refresh page
                    header("Location: fees.php");
                    exit();
                }
            }
        } catch (Exception $e) {
            $error = "Failed to assign fee: " . $e->getMessage();
        }
    }
}

// Calculate statistics
$total_fees = count($fees);
$total_paid = array_sum(array_column($fees, 'amount_paid'));
$total_outstanding = 0;
$overdue_count = 0;

foreach ($fees as $fee) {
    if ($fee['status'] !== 'paid') {
        $total_outstanding += ($fee['amount'] - $fee['amount_paid']);
        if (strtotime($fee['due_date']) < time()) {
            $overdue_count++;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fee Management - HackBridge School</title>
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
        }
        
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            padding-top: 20px;
        }
        
        .fees-container {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            margin: 20px;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }
        
        .fees-header {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
            padding: 2rem 0;
            margin-bottom: 2rem;
        }
        
        .fee-card {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
            border: none;
            transition: transform 0.3s;
        }
        
        .fee-card:hover {
            transform: translateY(-3px);
        }
        
        .status-badge {
            padding: 0.4rem 1rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        
        .paid { background: var(--success); color: white; }
        .unpaid { background: var(--danger); color: white; }
        .partial { background: var(--warning); color: white; }
        .overdue { background: var(--danger); color: white; }
        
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
        
        .stats-card {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            text-align: center;
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
            border: none;
            margin-bottom: 1.5rem;
        }
        
        .progress {
            height: 8px;
            margin: 0.5rem 0;
        }
        
        .payment-history {
            border-left: 4px solid var(--success);
        }
        
        .overdue-fee {
            border-left: 4px solid var(--danger);
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0% { box-shadow: 0 0 0 0 rgba(231, 76, 60, 0.4); }
            70% { box-shadow: 0 0 0 10px rgba(231, 76, 60, 0); }
            100% { box-shadow: 0 0 0 0 rgba(231, 76, 60, 0); }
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
    <nav class="navbar navbar-expand-lg navbar-dark" style="background: linear-gradient(135deg, var(--primary), var(--secondary));">
        <div class="container">
            <a class="navbar-brand" href="dashboard.php">
                <i class="fas fa-graduation-cap me-2"></i>
                HackBridge School
            </a>
            <div class="navbar-nav ms-auto">
                <span class="user-welcome text-light" style="background: rgba(255, 255, 255, 0.1); padding: 0.5rem 1rem; border-radius: 10px; margin-left: 1rem;">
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
                <a class="nav-link" href="courses.php">
                    <i class="fas fa-book me-1"></i>Courses
                </a>
                <a class="nav-link" href="materials.php">
                    <i class="fas fa-file-alt me-1"></i>Materials
                </a>
                <a class="nav-link" href="assignments.php">
                    <i class="fas fa-tasks me-1"></i>Assignments
                </a>
                <a class="nav-link" href="results.php">
                    <i class="fas fa-chart-bar me-1"></i>Results
                </a>
                <a class="nav-link" href="library.php">
                    <i class="fas fa-book-reader me-1"></i>Library
                </a>
                <a class="nav-link active" href="fees.php">
                    <i class="fas fa-money-bill-wave me-1"></i>Fees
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
    
    <div class="fees-container">
        <div class="fees-header">
            <div class="container">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h1 class="h2 mb-2">
                            <i class="fas fa-money-bill-wave me-2"></i>
                            Fee Management
                        </h1>
                        <p class="mb-0">
                            <?php echo $is_student ? 'View and pay your school fees' : 'Manage student fees and payments'; ?>
                        </p>
                    </div>
                    <div class="col-md-4 text-md-end">
                        <span class="badge bg-light text-dark">
                            <i class="fas fa-dollar-sign me-1"></i>
                            Total: $<?php echo number_format($total_paid + $total_outstanding, 2); ?>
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

            <!-- Statistics Cards -->
            <div class="row mb-4">
                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="stats-card">
                        <i class="fas fa-receipt fa-2x text-primary mb-2"></i>
                        <h4><?php echo $total_fees; ?></h4>
                        <p class="mb-0">Total Fees</p>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="stats-card">
                        <i class="fas fa-check-circle fa-2x text-success mb-2"></i>
                        <h4>$<?php echo number_format($total_paid, 2); ?></h4>
                        <p class="mb-0">Total Paid</p>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="stats-card">
                        <i class="fas fa-exclamation-triangle fa-2x text-warning mb-2"></i>
                        <h4>$<?php echo number_format($total_outstanding, 2); ?></h4>
                        <p class="mb-0">Outstanding</p>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="stats-card">
                        <i class="fas fa-clock fa-2x text-danger mb-2"></i>
                        <h4><?php echo $overdue_count; ?></h4>
                        <p class="mb-0">Overdue</p>
                    </div>
                </div>
            </div>

            <ul class="nav nav-tabs mb-4" id="feesTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="fees-tab" data-bs-toggle="tab" data-bs-target="#fees" type="button" role="tab">
                        <i class="fas fa-list me-2"></i>
                        <?php echo $is_student ? 'My Fees' : 'All Fees'; ?>
                    </button>
                </li>
                <?php if ($is_student): ?>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="history-tab" data-bs-toggle="tab" data-bs-target="#history" type="button" role="tab">
                        <i class="fas fa-history me-2"></i>Payment History
                    </button>
                </li>
                <?php endif; ?>
                <?php if ($can_manage_fees && !empty($outstanding_fees)): ?>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="overdue-tab" data-bs-toggle="tab" data-bs-target="#overdue" type="button" role="tab">
                        <i class="fas fa-exclamation-triangle me-2"></i>Overdue Fees
                        <span class="badge bg-danger ms-1"><?php echo count($outstanding_fees); ?></span>
                    </button>
                </li>
                <?php endif; ?>
                <?php if ($can_manage_fees): ?>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="add-tab" data-bs-toggle="tab" data-bs-target="#add" type="button" role="tab">
                        <i class="fas fa-plus me-2"></i>Assign Fee
                    </button>
                </li>
                <?php endif; ?>
            </ul>

            <div class="tab-content" id="feesTabsContent">
                <!-- Fees List Tab -->
                <div class="tab-pane fade show active" id="fees" role="tabpanel">
                    <?php if (empty($fees)): ?>
                        <div class="empty-state">
                            <i class="fas fa-receipt fa-4x text-muted mb-3"></i>
                            <h4 class="text-muted">No Fees Found</h4>
                            <p class="text-muted">
                                <?php echo $is_student ? 'You don\'t have any fees assigned yet.' : 'No fees have been assigned to students.'; ?>
                            </p>
                        </div>
                    <?php else: ?>
                        <div class="row">
                            <?php foreach ($fees as $fee): 
                                $is_overdue = strtotime($fee['due_date']) < time() && $fee['status'] !== 'paid';
                                $card_class = $is_overdue ? 'overdue-fee' : '';
                                $progress = ($fee['amount_paid'] / $fee['amount']) * 100;
                            ?>
                                <div class="col-lg-6 mb-4">
                                    <div class="fee-card <?php echo $card_class; ?>">
                                        <div class="d-flex justify-content-between align-items-start mb-3">
                                            <h5 class="mb-0"><?php echo htmlspecialchars($fee['fee_category_name']); ?></h5>
                                            <span class="status-badge <?php echo $fee['status']; ?>">
                                                <?php echo ucfirst($fee['status']); ?>
                                                <?php if ($is_overdue): ?> &bull; Overdue <?php endif; ?>
                                            </span>
                                        </div>
                                        
                                        <?php if ($can_manage_fees): ?>
                                            <p class="text-muted mb-2">
                                                <i class="fas fa-user me-1"></i>
                                                <?php echo htmlspecialchars($fee['student_name']); ?>
                                                (Grade <?php echo htmlspecialchars($fee['grade_level']); ?>)
                                            </p>
                                        <?php endif; ?>
                                        
                                        <div class="mb-3">
                                            <div class="d-flex justify-content-between mb-1">
                                                <span>Amount: <strong>$<?php echo number_format($fee['amount'], 2); ?></strong></span>
                                                <span>Paid: <strong>$<?php echo number_format($fee['amount_paid'], 2); ?></strong></span>
                                            </div>
                                            <div class="progress">
                                                <div class="progress-bar 
                                                    <?php echo $fee['status'] === 'paid' ? 'bg-success' : ($fee['status'] === 'partial' ? 'bg-warning' : 'bg-danger'); ?>" 
                                                    style="width: <?php echo $progress; ?>%">
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <div class="row mb-3">
                                            <div class="col-6">
                                                <small class="text-muted">
                                                    <strong>Due Date:</strong><br>
                                                    <?php echo date('M j, Y', strtotime($fee['due_date'])); ?>
                                                </small>
                                            </div>
                                            <div class="col-6">
                                                <small class="text-muted">
                                                    <strong>Frequency:</strong><br>
                                                    <?php echo ucfirst($fee['frequency']); ?>
                                                </small>
                                            </div>
                                        </div>
                                        
                                        <?php if ($is_overdue): ?>
                                            <div class="alert alert-warning mb-3">
                                                <i class="fas fa-exclamation-triangle me-2"></i>
                                                This fee is overdue by <?php echo $fee['days_overdue'] ?? 'several'; ?> days.
                                            </div>
                                        <?php endif; ?>
                                        
                                        <div class="d-flex justify-content-between align-items-center">
                                            <?php if ($fee['status'] !== 'paid'): ?>
                                                <small class="text-muted">
                                                    Balance: <strong>$<?php echo number_format($fee['amount'] - $fee['amount_paid'], 2); ?></strong>
                                                </small>
                                                <button class="btn btn-primary btn-sm" 
                                                        data-bs-toggle="modal" 
                                                        data-bs-target="#paymentModal"
                                                        data-fee-id="<?php echo $fee['id']; ?>"
                                                        data-fee-title="<?php echo htmlspecialchars($fee['fee_category_name']); ?>"
                                                        data-fee-balance="<?php echo $fee['amount'] - $fee['amount_paid']; ?>"
                                                        data-student-name="<?php echo htmlspecialchars($can_manage_fees ? $fee['student_name'] : 'Your'); ?>">
                                                    <i class="fas fa-credit-card me-1"></i>Pay Now
                                                </button>
                                            <?php else: ?>
                                                <small class="text-success">
                                                    <i class="fas fa-check-circle me-1"></i>Fully Paid
                                                </small>
                                                <span class="text-muted">
                                                    Paid on <?php echo date('M j, Y'); ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Payment History Tab (Students Only) -->
                <?php if ($is_student): ?>
                <div class="tab-pane fade" id="history" role="tabpanel">
                    <?php if (empty($payment_history)): ?>
                        <div class="empty-state">
                            <i class="fas fa-history fa-4x text-muted mb-3"></i>
                            <h4 class="text-muted">No Payment History</h4>
                            <p class="text-muted">You haven't made any payments yet.</p>
                        </div>
                    <?php else: ?>
                        <div class="row">
                            <?php foreach ($payment_history as $payment): ?>
                                <div class="col-12 mb-3">
                                    <div class="fee-card payment-history">
                                        <div class="row align-items-center">
                                            <div class="col-md-3">
                                                <h6 class="mb-1"><?php echo htmlspecialchars($payment['fee_category_name']); ?></h6>
                                                <small class="text-muted">
                                                    <?php echo date('M j, Y', strtotime($payment['payment_date'])); ?>
                                                </small>
                                            </div>
                                            <div class="col-md-2">
                                                <strong class="text-success">
                                                    $<?php echo number_format($payment['amount'], 2); ?>
                                                </strong>
                                            </div>
                                            <div class="col-md-3">
                                                <small class="text-muted">
                                                    Method: <?php echo ucfirst($payment['payment_method']); ?>
                                                </small>
                                            </div>
                                            <div class="col-md-2">
                                                <small class="text-muted">
                                                    Ref: <?php echo htmlspecialchars($payment['transaction_id'] ?? 'N/A'); ?>
                                                </small>
                                            </div>
                                            <div class="col-md-2 text-end">
                                                <span class="badge bg-success">Completed</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <!-- Overdue Fees Tab (Staff Only) -->
                <?php if ($can_manage_fees && !empty($outstanding_fees)): ?>
                <div class="tab-pane fade" id="overdue" role="tabpanel">
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        The following fees are overdue and require immediate attention.
                    </div>
                    
                    <div class="row">
                        <?php foreach ($outstanding_fees as $fee): ?>
                            <div class="col-lg-6 mb-4">
                                <div class="fee-card overdue-fee">
                                    <div class="d-flex justify-content-between align-items-start mb-3">
                                        <h5 class="mb-0 text-danger"><?php echo htmlspecialchars($fee['fee_category_name']); ?></h5>
                                        <span class="status-badge overdue">OVERDUE</span>
                                    </div>
                                    
                                    <p class="text-muted mb-2">
                                        <i class="fas fa-user me-1"></i>
                                        <?php echo htmlspecialchars($fee['full_name']); ?>
                                        (Grade <?php echo htmlspecialchars($fee['grade_level']); ?>)
                                    </p>
                                    
                                    <div class="mb-3">
                                        <div class="row">
                                            <div class="col-6">
                                                <small class="text-muted">
                                                    <strong>Due Date:</strong><br>
                                                    <?php echo date('M j, Y', strtotime($fee['due_date'])); ?>
                                                </small>
                                            </div>
                                            <div class="col-6">
                                                <small class="text-danger">
                                                    <strong>Days Overdue:</strong><br>
                                                    <?php echo $fee['days_overdue']; ?> days
                                                </small>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="alert alert-danger mb-3">
                                        <i class="fas fa-clock me-2"></i>
                                        This fee has been overdue for <?php echo $fee['days_overdue']; ?> days.
                                        Amount: <strong>$<?php echo number_format($fee['amount'], 2); ?></strong>
                                    </div>
                                    
                                    <div class="d-flex justify-content-between align-items-center">
                                        <small class="text-muted">
                                            Contact: <?php echo htmlspecialchars($fee['full_name']); ?>'s guardian
                                        </small>
                                        <button class="btn btn-warning btn-sm" 
                                                data-bs-toggle="modal" 
                                                data-bs-target="#paymentModal"
                                                data-fee-id="<?php echo $fee['id']; ?>"
                                                data-fee-title="<?php echo htmlspecialchars($fee['fee_category_name']); ?>"
                                                data-fee-balance="<?php echo $fee['amount']; ?>"
                                                data-student-name="<?php echo htmlspecialchars($fee['full_name']); ?>">
                                            <i class="fas fa-credit-card me-1"></i>Record Payment
                                        </button>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Add Fee Tab (Staff Only) -->
                <?php if ($can_manage_fees): ?>
                <div class="tab-pane fade" id="add" role="tabpanel">
                    <div class="card">
                        <div class="card-body">
                            <h4 class="mb-4"><i class="fas fa-plus-circle me-2"></i>Assign New Fee</h4>
                            <form method="POST" action="">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Student</label>
                                        <select class="form-select" name="student_id" required>
                                            <option value="">Select Student</option>
                                            <?php foreach ($students as $student): ?>
                                                <option value="<?php echo $student['id']; ?>">
                                                    <?php echo htmlspecialchars($student['full_name']); ?> 
                                                    (Grade <?php echo htmlspecialchars($student['grade_level']); ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Fee Category</label>
                                        <select class="form-select" name="fee_category_id" required>
                                            <option value="">Select Category</option>
                                            <?php foreach ($fee_categories as $category): ?>
                                                <option value="<?php echo $category['id']; ?>" 
                                                    data-amount="<?php echo $category['amount']; ?>">
                                                    <?php echo htmlspecialchars($category['fee_category_name']); ?> 
                                                    - $<?php echo number_format($category['amount'], 2); ?>
                                                    (<?php echo ucfirst($category['frequency']); ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Custom Amount (Optional)</label>
                                        <input type="number" class="form-control" name="custom_amount" 
                                               min="0" step="0.01" placeholder="Leave empty for category default">
                                        <small class="form-text text-muted">
                                            If specified, this amount will override the category default
                                        </small>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Due Date</label>
                                        <input type="date" class="form-control" name="due_date" 
                                               min="<?php echo date('Y-m-d'); ?>" required>
                                    </div>
                                    <div class="col-12 mb-3">
                                        <label class="form-label">Notes (Optional)</label>
                                        <textarea class="form-control" name="notes" rows="3" 
                                                  placeholder="Additional notes about this fee..."></textarea>
                                    </div>
                                    <div class="col-12">
                                        <button type="submit" name="add_fee" class="btn btn-primary">
                                            <i class="fas fa-plus me-2"></i>Assign Fee
                                        </button>
                                        <button type="reset" class="btn btn-outline-secondary">
                                            <i class="fas fa-undo me-2"></i>Reset Form
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Payment Modal -->
    <div class="modal fade" id="paymentModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Process Payment</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form method="POST" action="" id="paymentForm">
                        <input type="hidden" name="fee_id" id="modalFeeId">
                        
                        <div class="mb-3">
                            <label class="form-label">Fee Description</label>
                            <input type="text" class="form-control" id="modalFeeTitle" readonly>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Student</label>
                            <input type="text" class="form-control" id="modalStudentName" readonly>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Outstanding Balance</label>
                            <input type="text" class="form-control" id="modalFeeBalance" readonly>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Payment Amount *</label>
                            <input type="number" class="form-control" name="payment_amount" 
                                   step="0.01" min="0.01" required 
                                   placeholder="Enter payment amount">
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Payment Method *</label>
                            <select class="form-select" name="payment_method" required>
                                <option value="">Select Method</option>
                                <option value="cash">Cash</option>
                                <option value="credit_card">Credit Card</option>
                                <option value="debit_card">Debit Card</option>
                                <option value="bank_transfer">Bank Transfer</option>
                                <option value="check">Check</option>
                                <option value="online">Online Payment</option>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Transaction ID (Optional)</label>
                            <input type="text" class="form-control" name="transaction_id" 
                                   placeholder="Enter transaction reference">
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" form="paymentForm" name="make_payment" class="btn btn-success">
                        <i class="fas fa-credit-card me-2"></i>Process Payment
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Payment Modal functionality
        document.addEventListener('DOMContentLoaded', function() {
            const paymentModal = document.getElementById('paymentModal');
            if (paymentModal) {
                paymentModal.addEventListener('show.bs.modal', function(event) {
                    const button = event.relatedTarget;
                    
                    // Extract fee data from button attributes
                    const feeId = button.getAttribute('data-fee-id');
                    const feeTitle = button.getAttribute('data-fee-title');
                    const feeBalance = button.getAttribute('data-fee-balance');
                    const studentName = button.getAttribute('data-student-name');
                    
                    // Update modal content
                    document.getElementById('modalFeeId').value = feeId;
                    document.getElementById('modalFeeTitle').value = feeTitle;
                    document.getElementById('modalStudentName').value = studentName;
                    document.getElementById('modalFeeBalance').value = '$' + parseFloat(feeBalance).toFixed(2);
                    
                    // Set max payment amount
                    const paymentInput = document.querySelector('input[name="payment_amount"]');
                    paymentInput.max = feeBalance;
                    paymentInput.placeholder = 'Max: $' + parseFloat(feeBalance).toFixed(2);
                });
            }
            
            // Auto-dismiss alerts after 5 seconds
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                setTimeout(() => {
                    if (alert) {
                        const bsAlert = new bootstrap.Alert(alert);
                        bsAlert.close();
                    }
                }, 5000);
            });
            
            // Custom amount validation
            const categorySelect = document.querySelector('select[name="fee_category_id"]');
            const customAmountInput = document.querySelector('input[name="custom_amount"]');
            
            if (categorySelect && customAmountInput) {
                categorySelect.addEventListener('change', function() {
                    const selectedOption = this.options[this.selectedIndex];
                    const defaultAmount = selectedOption.getAttribute('data-amount');
                    customAmountInput.placeholder = 'Category default: $' + parseFloat(defaultAmount).toFixed(2);
                });
            }
        });
    </script>
</body>
</html>