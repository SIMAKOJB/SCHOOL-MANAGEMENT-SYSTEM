<?php
require_once 'includes/auth.php';
require_once 'config/email_config.php';

$pdo = getDB();

$sent_count = $pdo->query("SELECT COUNT(*) FROM messages")->fetchColumn();
$today_count = $pdo->query("SELECT COUNT(*) FROM messages WHERE DATE(created_at) = CURDATE()")->fetchColumn();

if (isset($_POST['send_message'])) {
    $title = $_POST['title'];
    $content = $_POST['content'];
    $message_type = $_POST['message_type'];
    $send_sms = isset($_POST['send_sms']) ? 1 : 0;
    $recipient_type = $_POST['recipient_type'];
    $specific_recipient = $_POST['specific_recipient'] ?? '';
    
    $sender_id = $_SESSION['user_id'];
    
    $stmt = $pdo->prepare("INSERT INTO messages (sender_id, title, content, message_type, send_sms) VALUES (?, ?, ?, ?, ?)");
    
    if ($stmt->execute([$sender_id, $title, $content, $message_type, $send_sms])) {
        $message_id = $pdo->lastInsertId();
        $success = "Message sent successfully!";
        
        $recipients = [];
        
        if ($recipient_type === 'all') {
            $recipients = $pdo->query("SELECT id, email, full_name FROM users WHERE role IN ('student', 'lecturer', 'parent', 'bursar')")->fetchAll();
        } elseif ($recipient_type === 'role') {
            $recipients = $pdo->prepare("SELECT id, email, full_name FROM users WHERE role = ?")->execute([$specific_recipient]);
            $recipients = $pdo->prepare("SELECT id, email, full_name FROM users WHERE role = ?")->fetchAll([$specific_recipient]);
        } elseif ($recipient_type === 'user') {
            $recipients = $pdo->prepare("SELECT id, email, full_name FROM users WHERE id = ?")->execute([$specific_recipient]);
            $recipients = $pdo->prepare("SELECT id, email, full_name FROM users WHERE id = ?")->fetchAll([$specific_recipient]);
        }
        
        $email_count = 0;
        foreach ($recipients as $recipient) {
            $delivery_stmt = $pdo->prepare("INSERT INTO delivery_logs (message_id, recipient_id, email_status) VALUES (?, ?, 'sent')");
            $delivery_stmt->execute([$message_id, $recipient['id']]);
            
            $email_sent = sendMessageNotification($recipient['full_name'], $recipient['email'], $title, $content, $message_type);
            if ($email_sent) {
                $email_count++;
            }
        }
        
        $success .= " Sent to " . count($recipients) . " recipients. " . $email_count . " email notifications delivered.";
        
        $pdo->prepare("INSERT INTO activities (description, activity_type) VALUES (?, 'message')")->execute(["New message sent: $title"]);
    } else {
        $error = "Failed to send message!";
    }
}

function sendMessageNotification($recipient_name, $email, $title, $content, $message_type) {
    $subject = "HackBridge School - $title";
    
    $type_icons = [
        'announcement' => 'bullhorn',
        'reminder' => 'bell',
        'event' => 'calendar-alt'
    ];
    
    $message = "
    <html>
    <head>
        <style>
            body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
            .container { max-width: 600px; margin: 0 auto; padding: 20px; }
            .header { background: linear-gradient(135deg, #1a472a, #2d5a3d); color: white; padding: 20px; text-align: center; border-radius: 10px 10px 0 0; }
            .content { background: #f9f9f9; padding: 20px; border-radius: 0 0 10px 10px; }
            .message-type { background: #e74c3c; color: white; padding: 5px 10px; border-radius: 15px; font-size: 12px; display: inline-block; margin-bottom: 15px; }
            .footer { margin-top: 20px; padding-top: 20px; border-top: 1px solid #ddd; color: #666; font-size: 14px; }
        </style>
    </head>
    <body>
        <div class='container'>
            <div class='header'>
                <h1>HackBridge School</h1>
                <h2>School Communication</h2>
            </div>
            <div class='content'>
                <p>Dear $recipient_name,</p>
                <div class='message-type'>" . ucfirst($message_type) . "</div>
                <h3>$title</h3>
                <p>" . nl2br(htmlspecialchars($content)) . "</p>
                <div class='footer'>
                    <p>This is an automated message from HackBridge School.<br>
                    Please do not reply to this email.</p>
                </div>
            </div>
        </div>
    </body>
    </html>
    ";
    
    return sendEmail($email, $subject, $message, $recipient_name);
}

$messages = $pdo->query("SELECT m.*, u.full_name as sender_name 
                         FROM messages m 
                         JOIN users u ON m.sender_id = u.id 
                         ORDER BY m.created_at DESC")->fetchAll(PDO::FETCH_ASSOC);

$users = $pdo->query("SELECT id, full_name, email, role FROM users WHERE role != 'admin' ORDER BY full_name")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Messages - HackBridge School</title>
    <link rel="stylesheet" href="assets/css/admin_users.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <div class="dashboard-container">
        <div class="dashboard-content">
            <div class="dashboard-header">
                <div class="header-main">
                    <div class="header-icon">
                        <i class="fas fa-envelope"></i>
                    </div>
                    <div class="header-text">
                        <h1>School Communications</h1>
                        <p>Send messages and announcements to students, staff, and parents</p>
                    </div>
                </div>
                <button class="btn-primary-lg" onclick="openComposeModal()">
                    <i class="fas fa-paper-plane"></i>
                    <span>Compose Message</span>
                </button>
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
                <div class="stats-section">
                    <div class="stat-grid">
                        <div class="stat-card mini">
                            <div class="stat-content">
                                <h3><?php echo $sent_count; ?></h3>
                                <p>Total Messages</p>
                                <span class="stat-trend">
                                    <i class="fas fa-envelope"></i>
                                    All time
                                </span>
                            </div>
                        </div>
                        <div class="stat-card mini">
                            <div class="stat-content">
                                <h3><?php echo $today_count; ?></h3>
                                <p>Today's Messages</p>
                                <span class="stat-trend">
                                    <i class="fas fa-calendar-day"></i>
                                    This day
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="quick-actions">
                    <div class="section-header">
                        <i class="fas fa-bolt"></i>
                        <h3>Quick Templates</h3>
                    </div>
                    <div class="template-buttons">
                        <button class="btn-outline" onclick="loadTemplate('fee_reminder')">
                            <i class="fas fa-money-bill-wave"></i>
                            Fee Reminder
                        </button>
                        <button class="btn-outline" onclick="loadTemplate('event_announcement')">
                            <i class="fas fa-calendar-alt"></i>
                            Event Announcement
                        </button>
                        <button class="btn-outline" onclick="loadTemplate('academic_update')">
                            <i class="fas fa-graduation-cap"></i>
                            Academic Update
                        </button>
                    </div>
                </div>
            </div>

            <div class="table-section">
                <div class="section-header">
                    <div class="header-left">
                        <i class="fas fa-history"></i>
                        <h3>Message History</h3>
                        <span class="badge-count"><?php echo count($messages); ?> messages</span>
                    </div>
                    <div class="header-actions">
                        <button class="btn-outline" onclick="exportMessages()">
                            <i class="fas fa-download"></i>
                            Export
                        </button>
                    </div>
                </div>

                <div class="table-container">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Message</th>
                                <th>Type</th>
                                <th>Sender</th>
                                <th>Recipients</th>
                                <th>Sent Date</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($messages)): ?>
                                <tr>
                                    <td colspan="6">
                                        <div class="empty-state">
                                            <i class="fas fa-envelope"></i>
                                            <h4>No messages sent yet</h4>
                                            <p>Start by composing your first message</p>
                                            <button class="btn-primary" onclick="openComposeModal()">
                                                Compose First Message
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($messages as $message): ?>
                                <tr class="data-row">
                                    <td>
                                        <div class="message-preview">
                                            <strong><?php echo htmlspecialchars($message['title']); ?></strong>
                                            <p><?php echo htmlspecialchars(substr($message['content'], 0, 100)) . '...'; ?></p>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="type-badge type-<?php echo $message['message_type']; ?>">
                                            <i class="fas fa-<?php 
                                                switch($message['message_type']) {
                                                    case 'announcement': echo 'bullhorn'; break;
                                                    case 'reminder': echo 'bell'; break;
                                                    case 'event': echo 'calendar-alt'; break;
                                                    default: echo 'envelope';
                                                }
                                            ?>"></i>
                                            <?php echo ucfirst($message['message_type']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="user-info">
                                            <strong><?php echo htmlspecialchars($message['sender_name']); ?></strong>
                                        </div>
                                    </td>
                                    <td>
                                        <?php
                                        $recipient_count = $pdo->query("SELECT COUNT(*) FROM delivery_logs WHERE message_id = {$message['id']}")->fetchColumn();
                                        ?>
                                        <span class="recipient-count"><?php echo $recipient_count; ?> recipients</span>
                                    </td>
                                    <td>
                                        <div class="date-info">
                                            <strong><?php echo date('M j, Y', strtotime($message['created_at'])); ?></strong>
                                            <span><?php echo date('g:i A', strtotime($message['created_at'])); ?></span>
                                        </div>
                                    </td>
                                    <td>
                                        <?php
                                        $delivered_count = $pdo->query("SELECT COUNT(*) FROM delivery_logs WHERE message_id = {$message['id']} AND email_status = 'sent'")->fetchColumn();
                                        $success_rate = $recipient_count > 0 ? round(($delivered_count / $recipient_count) * 100) : 0;
                                        ?>
                                        <div class="delivery-status">
                                            <div class="status-bar">
                                                <div class="status-fill" style="width: <?php echo $success_rate; ?>%"></div>
                                            </div>
                                            <span class="status-text"><?php echo $success_rate; ?>% delivered</span>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="modal" id="composeModal">
        <div class="modal-content">
            <div class="modal-header">
                <div class="modal-title">
                    <i class="fas fa-paper-plane"></i>
                    <div>
                        <h3>Compose Message</h3>
                        <p>Send message to students, staff, or parents</p>
                    </div>
                </div>
                <button class="modal-close" onclick="closeModal('composeModal')">&times;</button>
            </div>
            <form method="POST" id="composeForm">
                <div class="modal-body">
                    <div class="form-grid">
                        <div class="form-group full-width">
                            <label>Recipient Type</label>
                            <select name="recipient_type" id="recipient_type" onchange="toggleRecipientSelection()" required>
                                <option value="">Select Recipients</option>
                                <option value="all">All Users (Students, Lecturers, Parents, Bursar)</option>
                                <option value="role">Specific Role</option>
                                <option value="user">Specific User</option>
                            </select>
                        </div>
                        
                        <div class="form-group full-width" id="role_selection" style="display: none;">
                            <label>Select Role</label>
                            <select name="specific_recipient" id="role_select">
                                <option value="student">Students</option>
                                <option value="lecturer">Lecturers</option>
                                <option value="parent">Parents</option>
                                <option value="bursar">Bursar</option>
                            </select>
                        </div>
                        
                        <div class="form-group full-width" id="user_selection" style="display: none;">
                            <label>Select User</label>
                            <select name="specific_recipient" id="user_select">
                                <?php foreach ($users as $user): ?>
                                    <option value="<?php echo $user['id']; ?>">
                                        <?php echo htmlspecialchars($user['full_name'] . ' (' . $user['email'] . ') - ' . ucfirst($user['role'])); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-group full-width">
                            <label>Message Type</label>
                            <select name="message_type" required>
                                <option value="announcement">Announcement</option>
                                <option value="reminder">Reminder</option>
                                <option value="event">Event</option>
                            </select>
                        </div>
                        
                        <div class="form-group full-width">
                            <label>Subject</label>
                            <input type="text" name="title" placeholder="Enter message subject" required>
                        </div>
                        
                        <div class="form-group full-width">
                            <label>Message Content</label>
                            <textarea name="content" placeholder="Type your message here..." rows="6" required></textarea>
                        </div>
                        
                        <div class="form-group full-width">
                            <label class="checkbox-label">
                                <input type="checkbox" name="send_sms" value="1">
                                <span class="checkmark"></span>
                                Also send as SMS notification
                            </label>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-secondary" onclick="closeModal('composeModal')">
                        Cancel
                    </button>
                    <button type="submit" name="send_message" class="btn-primary">
                        <i class="fas fa-paper-plane"></i>
                        Send Message
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script src="assets/js/admin_users.js"></script>
    <script>
        function openComposeModal() {
            document.getElementById('composeModal').style.display = 'flex';
            document.getElementById('composeForm').reset();
            toggleRecipientSelection();
            document.body.style.overflow = 'hidden';
        }

        function toggleRecipientSelection() {
            const recipientType = document.getElementById('recipient_type').value;
            const roleSelection = document.getElementById('role_selection');
            const userSelection = document.getElementById('user_selection');
            
            roleSelection.style.display = 'none';
            userSelection.style.display = 'none';
            
            if (recipientType === 'role') {
                roleSelection.style.display = 'block';
            } else if (recipientType === 'user') {
                userSelection.style.display = 'block';
            }
        }

        function loadTemplate(templateType) {
            const templates = {
                'fee_reminder': {
                    title: 'School Fees Payment Reminder',
                    content: 'Dear student/parent,\n\nThis is a reminder that the school fees for the current term are due. Please ensure payment is made by the deadline to avoid any inconveniences.\n\nYou can make payments through our online portal or at the bursar\'s office.\n\nThank you for your cooperation.\n\nBest regards,\nHackBridge School Administration',
                    type: 'reminder'
                },
                'event_announcement': {
                    title: 'Upcoming School Event',
                    content: 'We are excited to announce an upcoming school event!\n\nEvent details will be shared soon. Please keep this date reserved in your calendar.\n\nMore information including time, venue, and specific activities will be communicated in the coming days.\n\nWe look forward to your participation!\n\nBest regards,\nHackBridge School Administration',
                    type: 'event'
                },
                'academic_update': {
                    title: 'Important Academic Update',
                    content: 'Dear students and parents,\n\nThis message contains important academic updates regarding the current semester.\n\nPlease check the school portal for detailed information about timetable changes, examination schedules, and other academic matters.\n\nFor any queries, please contact the academic office.\n\nBest regards,\nHackBridge School Academic Department',
                    type: 'announcement'
                }
            };
            
            const template = templates[templateType];
            if (template) {
                document.querySelector('input[name="title"]').value = template.title;
                document.querySelector('textarea[name="content"]').value = template.content;
                document.querySelector('select[name="message_type"]').value = template.type;
                openComposeModal();
            }
        }

        function exportMessages() {
            const rows = [];
            const headers = ['Subject', 'Type', 'Sender', 'Recipients', 'Sent Date', 'Content Preview'];
            rows.push(headers.join(','));
            
            document.querySelectorAll('.data-table .data-row').forEach(row => {
                const cells = row.querySelectorAll('td');
                const subject = cells[0].querySelector('strong').textContent;
                const type = cells[1].querySelector('.type-badge').textContent.trim();
                const sender = cells[2].querySelector('strong').textContent;
                const recipients = cells[3].querySelector('.recipient-count').textContent;
                const sentDate = cells[4].querySelector('strong').textContent;
                const content = cells[0].querySelector('p').textContent;
                
                const rowData = [
                    `"${subject.replace(/"/g, '""')}"`,
                    `"${type.replace(/"/g, '""')}"`,
                    `"${sender.replace(/"/g, '""')}"`,
                    `"${recipients.replace(/"/g, '""')}"`,
                    `"${sentDate.replace(/"/g, '""')}"`,
                    `"${content.replace(/"/g, '""')}"`
                ];
                
                rows.push(rowData.join(','));
            });
            
            const csvContent = rows.join('\n');
            const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `messages_export_${new Date().toISOString().split('T')[0]}.csv`;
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
        });

        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
            document.body.style.overflow = 'auto';
        }
    </script>
</body>
</html>