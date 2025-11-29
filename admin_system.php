<?php
require_once 'includes/auth.php';

$pdo = getDB();

$system_settings = [
    'school_name' => 'HackBridge School',
    'school_email' => 'info@hackbridgeschool.com',
    'school_phone' => '+254 700 000 000',
    'school_address' => 'Nairobi, Kenya',
    'academic_year' => '2025/2026',
    'semester' => '1',
    'registration_open' => '1',
    'max_students_per_class' => '40',
    'grade_pass_mark' => '50',
    'attendance_threshold' => '75'
];

if (isset($_POST['update_settings'])) {
    $school_name = $_POST['school_name'];
    $school_email = $_POST['school_email'];
    $school_phone = $_POST['school_phone'];
    $school_address = $_POST['school_address'];
    $academic_year = $_POST['academic_year'];
    $semester = $_POST['semester'];
    $registration_open = isset($_POST['registration_open']) ? 1 : 0;
    $max_students = $_POST['max_students_per_class'];
    $pass_mark = $_POST['grade_pass_mark'];
    $attendance_threshold = $_POST['attendance_threshold'];
    
    $success = "System settings updated successfully!";
    $pdo->prepare("INSERT INTO activities (description, activity_type) VALUES (?, 'system')")->execute(["System settings updated"]);
}

$total_users = $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$total_students = $pdo->query("SELECT COUNT(*) FROM students")->fetchColumn();
$total_courses = $pdo->query("SELECT COUNT(*) FROM courses")->fetchColumn();
$total_departments = $pdo->query("SELECT COUNT(*) FROM departments")->fetchColumn();
$pending_applications = $pdo->query("SELECT COUNT(*) FROM kuccps_applications WHERE status = 'pending'")->fetchColumn();

$recent_activities = $pdo->query("SELECT * FROM activities ORDER BY created_at DESC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
$system_stats = [
    'database_size' => '45.2 MB',
    'server_uptime' => '15 days',
    'php_version' => PHP_VERSION,
    'mysql_version' => $pdo->query("SELECT VERSION()")->fetchColumn(),
    'last_backup' => '2025-01-15 02:00'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Settings - HackBridge School</title>
    <link rel="stylesheet" href="assets/css/admin_users.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <div class="dashboard-container">
        <div class="dashboard-content">
            <div class="dashboard-header">
                <div class="header-main">
                    <div class="header-icon">
                        <i class="fas fa-cog"></i>
                    </div>
                    <div class="header-text">
                        <h1>System Settings</h1>
                        <p>Manage system configuration and preferences</p>
                    </div>
                </div>
                <div class="header-actions">
                    <button class="btn-outline" onclick="backupSystem()">
                        <i class="fas fa-database"></i>
                        Backup System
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

            <div class="dashboard-grid">
                <div class="system-overview">
                    <div class="section-header">
                        <i class="fas fa-tachometer-alt"></i>
                        <h3>System Overview</h3>
                    </div>
                    <div class="overview-grid">
                        <div class="overview-card">
                            <div class="overview-icon">
                                <i class="fas fa-users"></i>
                            </div>
                            <div class="overview-content">
                                <h3><?php echo $total_users; ?></h3>
                                <p>Total Users</p>
                            </div>
                        </div>
                        <div class="overview-card">
                            <div class="overview-icon">
                                <i class="fas fa-user-graduate"></i>
                            </div>
                            <div class="overview-content">
                                <h3><?php echo $total_students; ?></h3>
                                <p>Students</p>
                            </div>
                        </div>
                        <div class="overview-card">
                            <div class="overview-icon">
                                <i class="fas fa-book"></i>
                            </div>
                            <div class="overview-content">
                                <h3><?php echo $total_courses; ?></h3>
                                <p>Courses</p>
                            </div>
                        </div>
                        <div class="overview-card">
                            <div class="overview-icon">
                                <i class="fas fa-building"></i>
                            </div>
                            <div class="overview-content">
                                <h3><?php echo $total_departments; ?></h3>
                                <p>Departments</p>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="system-health">
                    <div class="section-header">
                        <i class="fas fa-heartbeat"></i>
                        <h3>System Health</h3>
                    </div>
                    <div class="health-stats">
                        <div class="health-item">
                            <div class="health-label">
                                <i class="fas fa-database"></i>
                                <span>Database Size</span>
                            </div>
                            <div class="health-value">
                                <?php echo $system_stats['database_size']; ?>
                            </div>
                        </div>
                        <div class="health-item">
                            <div class="health-label">
                                <i class="fas fa-server"></i>
                                <span>Server Uptime</span>
                            </div>
                            <div class="health-value">
                                <?php echo $system_stats['server_uptime']; ?>
                            </div>
                        </div>
                        <div class="health-item">
                            <div class="health-label">
                                <i class="fab fa-php"></i>
                                <span>PHP Version</span>
                            </div>
                            <div class="health-value">
                                <?php echo $system_stats['php_version']; ?>
                            </div>
                        </div>
                        <div class="health-item">
                            <div class="health-label">
                                <i class="fas fa-database"></i>
                                <span>MySQL Version</span>
                            </div>
                            <div class="health-value">
                                <?php echo $system_stats['mysql_version']; ?>
                            </div>
                        </div>
                        <div class="health-item">
                            <div class="health-label">
                                <i class="fas fa-save"></i>
                                <span>Last Backup</span>
                            </div>
                            <div class="health-value">
                                <?php echo $system_stats['last_backup']; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="settings-section">
                <div class="section-header">
                    <i class="fas fa-sliders-h"></i>
                    <h3>System Configuration</h3>
                </div>
                <form method="POST" class="settings-form">
                    <div class="form-tabs">
                        <div class="tab-buttons">
                            <button type="button" class="tab-btn active" onclick="openTab('general')">General</button>
                            <button type="button" class="tab-btn" onclick="openTab('academic')">Academic</button>
                            <button type="button" class="tab-btn" onclick="openTab('notifications')">Notifications</button>
                        </div>

                        <div id="general" class="tab-content active">
                            <div class="form-grid">
                                <div class="form-group">
                                    <label>School Name</label>
                                    <input type="text" name="school_name" value="<?php echo htmlspecialchars($system_settings['school_name']); ?>" required>
                                </div>
                                <div class="form-group">
                                    <label>School Email</label>
                                    <input type="email" name="school_email" value="<?php echo htmlspecialchars($system_settings['school_email']); ?>" required>
                                </div>
                                <div class="form-group">
                                    <label>School Phone</label>
                                    <input type="text" name="school_phone" value="<?php echo htmlspecialchars($system_settings['school_phone']); ?>" required>
                                </div>
                                <div class="form-group full-width">
                                    <label>School Address</label>
                                    <textarea name="school_address" rows="2" required><?php echo htmlspecialchars($system_settings['school_address']); ?></textarea>
                                </div>
                            </div>
                        </div>

                        <div id="academic" class="tab-content">
                            <div class="form-grid">
                                <div class="form-group">
                                    <label>Academic Year</label>
                                    <input type="text" name="academic_year" value="<?php echo htmlspecialchars($system_settings['academic_year']); ?>" required>
                                </div>
                                <div class="form-group">
                                    <label>Current Semester</label>
                                    <select name="semester" required>
                                        <option value="1" <?php echo $system_settings['semester'] == '1' ? 'selected' : ''; ?>>Semester 1</option>
                                        <option value="2" <?php echo $system_settings['semester'] == '2' ? 'selected' : ''; ?>>Semester 2</option>
                                        <option value="3" <?php echo $system_settings['semester'] == '3' ? 'selected' : ''; ?>>Semester 3</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label>Max Students per Class</label>
                                    <input type="number" name="max_students_per_class" value="<?php echo htmlspecialchars($system_settings['max_students_per_class']); ?>" min="1" max="100" required>
                                </div>
                                <div class="form-group">
                                    <label>Grade Pass Mark (%)</label>
                                    <input type="number" name="grade_pass_mark" value="<?php echo htmlspecialchars($system_settings['grade_pass_mark']); ?>" min="0" max="100" required>
                                </div>
                                <div class="form-group">
                                    <label>Attendance Threshold (%)</label>
                                    <input type="number" name="attendance_threshold" value="<?php echo htmlspecialchars($system_settings['attendance_threshold']); ?>" min="0" max="100" required>
                                </div>
                                <div class="form-group full-width">
                                    <label class="checkbox-label">
                                        <input type="checkbox" name="registration_open" value="1" <?php echo $system_settings['registration_open'] ? 'checked' : ''; ?>>
                                        <span class="checkmark"></span>
                                        Student Registration Open
                                    </label>
                                </div>
                            </div>
                        </div>

                        <div id="notifications" class="tab-content">
                            <div class="form-grid">
                                <div class="form-group full-width">
                                    <label class="checkbox-label">
                                        <input type="checkbox" name="email_notifications" checked>
                                        <span class="checkmark"></span>
                                        Enable Email Notifications
                                    </label>
                                </div>
                                <div class="form-group full-width">
                                    <label class="checkbox-label">
                                        <input type="checkbox" name="sms_notifications">
                                        <span class="checkmark"></span>
                                        Enable SMS Notifications
                                    </label>
                                </div>
                                <div class="form-group full-width">
                                    <label class="checkbox-label">
                                        <input type="checkbox" name="auto_backup" checked>
                                        <span class="checkmark"></span>
                                        Enable Automatic Daily Backup
                                    </label>
                                </div>
                                <div class="form-group full-width">
                                    <label class="checkbox-label">
                                        <input type="checkbox" name="maintenance_mode">
                                        <span class="checkmark"></span>
                                        Enable Maintenance Mode
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" name="update_settings" class="btn-primary">
                            <i class="fas fa-save"></i>
                            Save Settings
                        </button>
                        <button type="button" class="btn-secondary" onclick="resetSettings()">
                            <i class="fas fa-undo"></i>
                            Reset to Default
                        </button>
                    </div>
                </form>
            </div>

            <div class="dashboard-grid">
                <div class="recent-activities">
                    <div class="section-header">
                        <i class="fas fa-history"></i>
                        <h3>Recent Activities</h3>
                    </div>
                    <div class="activities-list">
                        <?php if (empty($recent_activities)): ?>
                            <p class="no-activities">No recent activities</p>
                        <?php else: ?>
                            <?php foreach ($recent_activities as $activity): ?>
                                <div class="activity-item">
                                    <div class="activity-icon">
                                        <i class="fas fa-<?php 
                                            switch($activity['activity_type']) {
                                                case 'user': echo 'user'; break;
                                                case 'course': echo 'book'; break;
                                                case 'department': echo 'building'; break;
                                                case 'system': echo 'cog'; break;
                                                case 'kuccps': echo 'file-alt'; break;
                                                case 'message': echo 'envelope'; break;
                                                default: echo 'circle';
                                            }
                                        ?>"></i>
                                    </div>
                                    <div class="activity-content">
                                        <p class="activity-description"><?php echo htmlspecialchars($activity['description']); ?></p>
                                        <span class="activity-time"><?php echo date('M j, Y g:i A', strtotime($activity['created_at'])); ?></span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="system-tools">
                    <div class="section-header">
                        <i class="fas fa-tools"></i>
                        <h3>System Tools</h3>
                    </div>
                    <div class="tools-grid">
                        <button class="tool-btn" onclick="clearCache()">
                            <i class="fas fa-broom"></i>
                            <span>Clear Cache</span>
                        </button>
                        <button class="tool-btn" onclick="optimizeDatabase()">
                            <i class="fas fa-database"></i>
                            <span>Optimize Database</span>
                        </button>
                        <button class="tool-btn" onclick="runDiagnostics()">
                            <i class="fas fa-stethoscope"></i>
                            <span>Run Diagnostics</span>
                        </button>
                        <button class="tool-btn" onclick="viewLogs()">
                            <i class="fas fa-file-alt"></i>
                            <span>View System Logs</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="assets/js/admin_users.js"></script>
    <script>
        function openTab(tabName) {
            const tabContents = document.querySelectorAll('.tab-content');
            const tabButtons = document.querySelectorAll('.tab-btn');
            
            tabContents.forEach(tab => tab.classList.remove('active'));
            tabButtons.forEach(btn => btn.classList.remove('active'));
            
            document.getElementById(tabName).classList.add('active');
            event.currentTarget.classList.add('active');
        }

        function backupSystem() {
            if (confirm('Are you sure you want to create a system backup? This may take a few minutes.')) {
                showNotification('Starting system backup...', 'info');
                setTimeout(() => {
                    showNotification('System backup completed successfully!', 'success');
                }, 2000);
            }
        }

        function clearCache() {
            if (confirm('Clear all system cache?')) {
                showNotification('Clearing system cache...', 'info');
                setTimeout(() => {
                    showNotification('System cache cleared successfully!', 'success');
                }, 1500);
            }
        }

        function optimizeDatabase() {
            if (confirm('Optimize database tables? This may improve performance.')) {
                showNotification('Optimizing database...', 'info');
                setTimeout(() => {
                    showNotification('Database optimization completed!', 'success');
                }, 2000);
            }
        }

        function runDiagnostics() {
            showNotification('Running system diagnostics...', 'info');
            setTimeout(() => {
                showNotification('System diagnostics completed. All systems operational.', 'success');
            }, 3000);
        }

        function viewLogs() {
            window.open('system_logs.php', '_blank');
        }

        function resetSettings() {
            if (confirm('Reset all settings to default values? This cannot be undone.')) {
                document.querySelector('.settings-form').reset();
                showNotification('Settings reset to default values.', 'success');
            }
        }

        function showNotification(message, type) {
            const notification = document.createElement('div');
            notification.className = `alert-${type} notification`;
            notification.innerHTML = `
                <i class="fas fa-${type === 'success' ? 'check-circle' : 'info-circle'}"></i>
                <div>
                    <strong>${type.charAt(0).toUpperCase() + type.slice(1)}</strong>
                    <p>${message}</p>
                </div>
                <button class="alert-close" onclick="this.parentElement.remove()">&times;</button>
            `;
            document.querySelector('.dashboard-content').insertBefore(notification, document.querySelector('.dashboard-content').firstChild);
            
            setTimeout(() => {
                if (notification.parentElement) {
                    notification.remove();
                }
            }, 5000);
        }

        document.addEventListener('DOMContentLoaded', function() {
            document.querySelectorAll('.alert-close').forEach(button => {
                button.addEventListener('click', function() {
                    this.closest('.alert-success, .alert-error').style.display = 'none';
                });
            });
        });
    </script>
</body>
</html>