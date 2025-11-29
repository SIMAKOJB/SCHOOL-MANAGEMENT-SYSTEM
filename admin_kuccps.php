<?php
require_once 'includes/auth.php';
require_once 'config/email_config.php';

$pdo = getDB();

$status_filter = $_GET['status'] ?? '';
$search = $_GET['search'] ?? '';

$query = "SELECT * FROM kuccps_applications WHERE 1=1";
$params = [];

if ($status_filter) {
    $query .= " AND status = ?";
    $params[] = $status_filter;
}

if ($search) {
    $query .= " AND (student_name LIKE ? OR kcse_index LIKE ? OR email LIKE ? OR program_choice_1 LIKE ? OR program_choice_2 LIKE ? OR program_choice_3 LIKE ?)";
    $search_term = "%$search%";
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
}

$query .= " ORDER BY application_date DESC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$applications = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Function to send email notification using PHPMailer
function sendStatusNotification($student_name, $email, $status, $notes = '') {
    $subject = "KUCCPS Application Status Update - HackBridge School";
    
    $status_messages = [
        'pending' => 'is pending review',
        'reviewed' => 'has been reviewed and is under consideration',
        'accepted' => 'has been accepted! Congratulations!',
        'rejected' => 'has been rejected'
    ];
    
    $message = "
    <html>
    <head>
        <style>
            body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
            .container { max-width: 600px; margin: 0 auto; padding: 20px; }
            .header { background: linear-gradient(135deg, #1a472a, #2d5a3d); color: white; padding: 20px; text-align: center; border-radius: 10px 10px 0 0; }
            .content { background: #f9f9f9; padding: 20px; border-radius: 0 0 10px 10px; }
            .status-accepted { color: #27ae60; font-weight: bold; }
            .status-rejected { color: #e74c3c; font-weight: bold; }
            .status-reviewed { color: #3498db; font-weight: bold; }
            .status-pending { color: #f39c12; font-weight: bold; }
            .footer { margin-top: 20px; padding-top: 20px; border-top: 1px solid #ddd; color: #666; font-size: 14px; }
        </style>
    </head>
    <body>
        <div class='container'>
            <div class='header'>
                <h1>HackBridge School</h1>
                <h2>KUCCPS Application Update</h2>
            </div>
            <div class='content'>
                <p>Dear $student_name,</p>
                <p>Your KUCCPS application to HachBridge School <span class='status-$status'>" . $status_messages[$status] . "</span>.</p>
                " . ($notes ? "<p><strong>Additional Notes:</strong> $notes</p>" : "") . "
                <p>You can check your application status anytime by logging into our portal.</p>
                <div class='footer'>
                    <p>Best regards,<br>Admissions Office<br>HackBridge School<br>
                    Email: admissions@hackbridgeschool.com<br>
                    Phone: +254 XXX XXX XXX</p>
                </div>
            </div>
        </div>
    </body>
    </html>
    ";
    
    return sendEmail($email, $subject, $message, $student_name);
}

if (isset($_POST['update_status'])) {
    $application_id = $_POST['application_id'];
    $status = $_POST['status'];
    $notes = $_POST['notes'] ?? '';

    // First get application details for email
    $stmt = $pdo->prepare("SELECT * FROM kuccps_applications WHERE id = ?");
    $stmt->execute([$application_id]);
    $application = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($application) {
        // Update application status
        $update_stmt = $pdo->prepare("UPDATE kuccps_applications SET status = ?, notes = ? WHERE id = ?");
        if ($update_stmt->execute([$status, $notes, $application_id])) {
            $success = "Application status updated successfully!";
            
            // Send email notification to student using PHPMailer
            $email_sent = sendStatusNotification(
                $application['student_name'],
                $application['email'],
                $status,
                $notes
            );
            
            if ($email_sent) {
                $success .= " Email notification sent to student.";
            } else {
                $success .= " Failed to send email notification.";
            }
            
            // Log activity
            $pdo->prepare("INSERT INTO activities (description, activity_type) VALUES (?, 'kuccps')")->execute(["KUCCPS application updated: {$application['student_name']} - $status"]);
        } else {
            $error = "Failed to update application status!";
        }
    } else {
        $error = "Application not found!";
    }
}

$pending_count = $pdo->query("SELECT COUNT(*) FROM kuccps_applications WHERE status = 'pending'")->fetchColumn();
$reviewed_count = $pdo->query("SELECT COUNT(*) FROM kuccps_applications WHERE status = 'reviewed'")->fetchColumn();
$accepted_count = $pdo->query("SELECT COUNT(*) FROM kuccps_applications WHERE status = 'accepted'")->fetchColumn();
$rejected_count = $pdo->query("SELECT COUNT(*) FROM kuccps_applications WHERE status = 'rejected'")->fetchColumn();
$total_count = $pdo->query("SELECT COUNT(*) FROM kuccps_applications")->fetchColumn();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KUCCPS Applications - HackBridge School</title>
    <link rel="stylesheet" href="assets/css/admin_users.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <div class="dashboard-container">
        <div class="dashboard-content">
            <div class="dashboard-header">
                <div class="header-main">
                    <div class="header-icon">
                        <i class="fas fa-file-signature"></i>
                    </div>
                    <div class="header-text">
                        <h1>KUCCPS Applications</h1>
                        <p>Manage student applications and admissions</p>
                    </div>
                </div>
                <div class="header-actions">
                    <button class="btn-outline" onclick="exportToCSV()">
                        <i class="fas fa-download"></i>
                        Export
                    </button>
                    <button class="btn-outline" onclick="printTable()">
                        <i class="fas fa-print"></i>
                        Print
                    </button>
                </div>
            </div>

            <?php if (isset($success)): ?>
                <div class="alert-success">
                    <i class="fas fa-check-circle"></i>
                    <div>
                        <strong>Success</strong>
                        <p><?php echo $success; ?></p>
                    </div>
                    <button class="alert-close">&times;</button>
                </div>
            <?php endif; ?>
            
            <?php if (isset($error)): ?>
                <div class="alert-error">
                    <i class="fas fa-exclamation-triangle"></i>
                    <div>
                        <strong>Error</strong>
                        <p><?php echo $error; ?></p>
                    </div>
                    <button class="alert-close">&times;</button>
                </div>
            <?php endif; ?>

            <div class="dashboard-grid">
                <div class="filter-section">
                    <div class="section-header">
                        <i class="fas fa-filter"></i>
                        <h3>Filter & Search</h3>
                    </div>
                    <form method="GET" class="filter-form">
                        <div class="form-row">
                            <div class="form-group">
                                <label>Status Filter</label>
                                <select name="status" class="form-select" onchange="this.form.submit()">
                                    <option value="">All Status</option>
                                    <option value="pending" <?php echo $status_filter == 'pending' ? 'selected' : ''; ?>>Pending</option>
                                    <option value="reviewed" <?php echo $status_filter == 'reviewed' ? 'selected' : ''; ?>>Reviewed</option>
                                    <option value="accepted" <?php echo $status_filter == 'accepted' ? 'selected' : ''; ?>>Accepted</option>
                                    <option value="rejected" <?php echo $status_filter == 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Search Applications</label>
                                <div class="search-input">
                                    <i class="fas fa-search"></i>
                                    <input type="text" name="search" placeholder="Search by name, index, email or program..." value="<?php echo htmlspecialchars($search); ?>">
                                </div>
                            </div>
                            <div class="form-actions">
                                <button type="submit" class="btn-primary">
                                    <i class="fas fa-search"></i>
                                    Search
                                </button>
                                <a href="admin_kuccps.php" class="btn-secondary">
                                    <i class="fas fa-refresh"></i>
                                    Reset
                                </a>
                            </div>
                        </div>
                    </form>
                </div>

                <div class="stats-section">
                    <div class="stat-grid">
                        <div class="stat-card mini">
                            <div class="stat-content">
                                <h3><?php echo $pending_count; ?></h3>
                                <p>Pending</p>
                                <span class="stat-trend">
                                    <i class="fas fa-clock"></i>
                                    Awaiting review
                                </span>
                            </div>
                        </div>
                        <div class="stat-card mini">
                            <div class="stat-content">
                                <h3><?php echo $reviewed_count; ?></h3>
                                <p>Reviewed</p>
                                <span class="stat-trend">
                                    <i class="fas fa-eye"></i>
                                    Under consideration
                                </span>
                            </div>
                        </div>
                        <div class="stat-card mini">
                            <div class="stat-content">
                                <h3><?php echo $accepted_count; ?></h3>
                                <p>Accepted</p>
                                <span class="stat-trend">
                                    <i class="fas fa-check"></i>
                                    Approved
                                </span>
                            </div>
                        </div>
                        <div class="stat-card mini">
                            <div class="stat-content">
                                <h3><?php echo $rejected_count; ?></h3>
                                <p>Rejected</p>
                                <span class="stat-trend">
                                    <i class="fas fa-times"></i>
                                    Not approved
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="table-section">
                <div class="section-header">
                    <div class="header-left">
                        <i class="fas fa-list"></i>
                        <h3>Applications Directory</h3>
                        <span class="badge-count"><?php echo count($applications); ?> applications</span>
                    </div>
                    <div class="header-info">
                        <span class="total-count">Total: <?php echo $total_count; ?></span>
                    </div>
                </div>

                <div class="table-container">
                    <table class="data-table" id="applicationsTable">
                        <thead>
                            <tr>
                                <th>Student Information</th>
                                <th>KCSE Details</th>
                                <th>Program Choices</th>
                                <th>Contact</th>
                                <th>Application Date</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($applications)): ?>
                                <tr>
                                    <td colspan="7">
                                        <div class="empty-state">
                                            <i class="fas fa-file-alt"></i>
                                            <h4>No applications found</h4>
                                            <p>Try adjusting your search criteria</p>
                                        </div>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($applications as $app): ?>
                                <tr class="data-row">
                                    <td>
                                        <div class="user-profile">
                                            <div class="user-avatar">
                                                <i class="fas fa-user-graduate"></i>
                                            </div>
                                            <div class="user-info">
                                                <strong><?php echo htmlspecialchars($app['student_name']); ?></strong>
                                                <span>ID: <?php echo $app['id']; ?></span>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="kcse-info">
                                            <div class="kcse-index">
                                                <strong><?php echo htmlspecialchars($app['kcse_index']); ?></strong>
                                                <span>Year: <?php echo $app['kcse_year']; ?></span>
                                            </div>
                                            <div class="mean-grade">
                                                <span class="grade-badge"><?php echo htmlspecialchars($app['mean_grade']); ?></span>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="program-choices">
                                            <div class="choice-item">
                                                <small>1st: </small>
                                                <span><?php echo htmlspecialchars($app['program_choice_1']); ?></span>
                                            </div>
                                            <div class="choice-item">
                                                <small>2nd: </small>
                                                <span><?php echo htmlspecialchars($app['program_choice_2']); ?></span>
                                            </div>
                                            <div class="choice-item">
                                                <small>3rd: </small>
                                                <span><?php echo htmlspecialchars($app['program_choice_3']); ?></span>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="contact-info">
                                            <a href="mailto:<?php echo htmlspecialchars($app['email']); ?>" class="email">
                                                <i class="fas fa-envelope"></i>
                                                <?php echo htmlspecialchars($app['email']); ?>
                                            </a>
                                            <div class="phone">
                                                <i class="fas fa-phone"></i>
                                                <?php echo htmlspecialchars($app['phone']); ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="date-info">
                                            <strong><?php echo date('M j, Y', strtotime($app['application_date'])); ?></strong>
                                            <span><?php echo date('g:i A', strtotime($app['application_date'])); ?></span>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="status-badge status-<?php echo $app['status']; ?>">
                                            <i class="fas fa-<?php 
                                                switch($app['status']) {
                                                    case 'pending': echo 'clock'; break;
                                                    case 'reviewed': echo 'eye'; break;
                                                    case 'accepted': echo 'check'; break;
                                                    case 'rejected': echo 'times'; break;
                                                    default: echo 'question';
                                                }
                                            ?>"></i>
                                            <?php echo ucfirst($app['status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="action-buttons">
                                            <div class="btn-group">
                                                <button class="btn-edit" onclick="openStatusModal(<?php echo htmlspecialchars(json_encode($app)); ?>)">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <button class="btn-view" onclick="viewApplication(<?php echo $app['id']; ?>)">
                                                    <i class="fas fa-eye"></i>
                                                </button>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <?php if (!empty($applications)): ?>
                <div class="table-footer">
                    <div class="footer-info">
                        <i class="fas fa-info-circle"></i>
                        Showing <?php echo count($applications); ?> applications
                        <?php if ($status_filter): ?>
                            with status: <strong><?php echo $status_filter; ?></strong>
                        <?php endif; ?>
                        <?php if ($search): ?>
                            matching: "<strong><?php echo htmlspecialchars($search); ?></strong>"
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="modal" id="statusModal">
        <div class="modal-content">
            <div class="modal-header">
                <div class="modal-title">
                    <i class="fas fa-edit"></i>
                    <div>
                        <h3>Update Application Status</h3>
                        <p>Change application status and add notes</p>
                    </div>
                </div>
                <button class="modal-close" onclick="closeModal('statusModal')">&times;</button>
            </div>
            <form method="POST" id="statusForm">
                <input type="hidden" name="application_id" id="application_id">
                <div class="modal-body">
                    <div class="application-preview">
                        <h4 id="preview_student_name"></h4>
                        <p id="preview_program_choices"></p>
                        <p><strong>Email:</strong> <span id="preview_email"></span></p>
                    </div>
                    <div class="form-grid">
                        <div class="form-group full-width">
                            <label>Status</label>
                            <select name="status" id="status_select" required>
                                <option value="pending">Pending</option>
                                <option value="reviewed">Reviewed</option>
                                <option value="accepted">Accepted</option>
                                <option value="rejected">Rejected</option>
                            </select>
                        </div>
                        <div class="form-group full-width">
                            <label>Notes (Optional)</label>
                            <textarea name="notes" id="status_notes" placeholder="Add any notes or comments that will be included in the email notification..." rows="3"></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-secondary" onclick="closeModal('statusModal')">
                        Cancel
                    </button>
                    <button type="submit" name="update_status" class="btn-primary">
                        <i class="fas fa-paper-plane"></i>
                        Update & Notify
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script src="assets/js/admin_users.js"></script>
    <script>
        function openStatusModal(application) {
            document.getElementById('statusModal').style.display = 'flex';
            document.getElementById('application_id').value = application.id;
            document.getElementById('preview_student_name').textContent = application.student_name;
            document.getElementById('preview_email').textContent = application.email;
            document.getElementById('preview_program_choices').textContent = 
                `Choices: ${application.program_choice_1}, ${application.program_choice_2}, ${application.program_choice_3}`;
            document.getElementById('status_select').value = application.status;
            document.getElementById('status_notes').value = application.notes || '';
            document.body.style.overflow = 'hidden';
        }

        function viewApplication(id) {
            window.open(`view_application.php?id=${id}`, '_blank');
        }

        function printTable() {
            const table = document.getElementById('applicationsTable');
            const printWindow = window.open('', '_blank');
            
            printWindow.document.write(`
                <html>
                    <head>
                        <title>KUCCPS Applications Report</title>
                        <style>
                            body { font-family: Arial, sans-serif; margin: 20px; }
                            table { width: 100%; border-collapse: collapse; margin: 20px 0; }
                            th, td { border: 1px solid #ddd; padding: 12px; text-align: left; }
                            th { background-color: #2c3e50; color: white; font-weight: bold; }
                            .status-badge { padding: 4px 8px; border-radius: 12px; color: white; font-size: 12px; }
                            .status-pending { background-color: #f39c12; }
                            .status-reviewed { background-color: #3498db; }
                            .status-accepted { background-color: #27ae60; }
                            .status-rejected { background-color: #e74c3c; }
                        </style>
                    </head>
                    <body>
                        <h1>KUCCPS Applications Report</h1>
                        <p>Generated on: ${new Date().toLocaleString()}</p>
                        ${table.outerHTML}
                    </body>
                </html>
            `);
            printWindow.document.close();
            printWindow.print();
        }

        function exportToCSV() {
            const rows = [];
            const headers = ['Student Name', 'KCSE Index', 'KCSE Year', 'Mean Grade', 'Phone', 'Email', 'Program Choice 1', 'Program Choice 2', 'Program Choice 3', 'Application Date', 'Status'];
            rows.push(headers.join(','));
            
            document.querySelectorAll('#applicationsTable .data-row').forEach(row => {
                const cells = row.querySelectorAll('td');
                const studentName = cells[0].querySelector('.user-info strong').textContent;
                const kcseIndex = cells[1].querySelector('.kcse-index strong').textContent;
                const kcseYear = cells[1].querySelector('.kcse-index span').textContent.replace('Year: ', '');
                const meanGrade = cells[1].querySelector('.grade-badge').textContent;
                const phone = cells[3].querySelector('.phone').textContent.trim();
                const email = cells[3].querySelector('.email').textContent.trim();
                const choices = cells[2].querySelectorAll('.choice-item span');
                const program1 = choices[0].textContent;
                const program2 = choices[1].textContent;
                const program3 = choices[2].textContent;
                const appDate = cells[4].querySelector('strong').textContent;
                const status = cells[5].querySelector('.status-badge').textContent.trim();
                
                const rowData = [
                    `"${studentName.replace(/"/g, '""')}"`,
                    `"${kcseIndex.replace(/"/g, '""')}"`,
                    `"${kcseYear.replace(/"/g, '""')}"`,
                    `"${meanGrade.replace(/"/g, '""')}"`,
                    `"${phone.replace(/"/g, '""')}"`,
                    `"${email.replace(/"/g, '""')}"`,
                    `"${program1.replace(/"/g, '""')}"`,
                    `"${program2.replace(/"/g, '""')}"`,
                    `"${program3.replace(/"/g, '""')}"`,
                    `"${appDate.replace(/"/g, '""')}"`,
                    `"${status.replace(/"/g, '""')}"`
                ];
                
                rows.push(rowData.join(','));
            });
            
            const csvContent = rows.join('\n');
            const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `kuccps_applications_${new Date().toISOString().split('T')[0]}.csv`;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            window.URL.revokeObjectURL(url);
        }

        document.addEventListener('DOMContentLoaded', function() {
            document.querySelectorAll('.alert-close').forEach(button => {
                button.addEventListener('click', function() {
                    this.closest('.alert-success, .alert-error').style.display = 'none';
                });
            });
            
            const modals = document.querySelectorAll('.modal');
            modals.forEach(modal => {
                modal.addEventListener('click', function(event) {
                    if (event.target === modal) {
                        closeModal(modal.id);
                    }
                });
            });
            
            document.addEventListener('keydown', function(event) {
                if (event.key === 'Escape') {
                    modals.forEach(modal => {
                        closeModal(modal.id);
                    });
                }
            });
        });

        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
            document.body.style.overflow = 'auto';
        }
    </script>
</body>
</html>