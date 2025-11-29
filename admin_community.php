<?php
require_once 'includes/auth.php';

$pdo = getDB();

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Add News
    if (isset($_POST['add_news'])) {
        $title = $_POST['news_title'];
        $content = $_POST['news_content'];
        $author = $_POST['news_author'];
        $status = $_POST['news_status'];
        
        $attachment = null;
        if (isset($_FILES['news_attachment']) && $_FILES['news_attachment']['error'] === UPLOAD_ERR_OK) {
            $upload_dir = 'uploads/community/news/';
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            
            $file_extension = pathinfo($_FILES['news_attachment']['name'], PATHINFO_EXTENSION);
            $filename = uniqid() . '_news.' . $file_extension;
            $destination = $upload_dir . $filename;
            
            if (move_uploaded_file($_FILES['news_attachment']['tmp_name'], $destination)) {
                $attachment = $filename;
            }
        }
        
        $stmt = $pdo->prepare("INSERT INTO community_news (title, content, author, attachment, status) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$title, $content, $author, $attachment, $status]);
        $success = "News added successfully!";
    }
    
    // Add Volunteer Opportunity
    if (isset($_POST['add_volunteer'])) {
        $title = $_POST['volunteer_title'];
        $description = $_POST['volunteer_description'];
        $category = $_POST['volunteer_category'];
        $deadline = $_POST['volunteer_deadline'];
        $contact_person = $_POST['contact_person'];
        $contact_email = $_POST['contact_email'];
        $status = $_POST['volunteer_status'];
        
        $stmt = $pdo->prepare("INSERT INTO volunteer_opportunities (title, description, category, deadline, contact_person, contact_email, status) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$title, $description, $category, $deadline, $contact_person, $contact_email, $status]);
        $success = "Volunteer opportunity added successfully!";
    }
}

// Delete operations
if (isset($_GET['delete_news'])) {
    $news_id = $_GET['delete_news'];
    $stmt = $pdo->prepare("DELETE FROM community_news WHERE id = ?");
    $stmt->execute([$news_id]);
    $success = "News deleted successfully!";
}

if (isset($_GET['delete_volunteer'])) {
    $volunteer_id = $_GET['delete_volunteer'];
    $stmt = $pdo->prepare("DELETE FROM volunteer_opportunities WHERE id = ?");
    $stmt->execute([$volunteer_id]);
    $success = "Volunteer opportunity deleted successfully!";
}

// Fetch data
$news_stmt = $pdo->query("SELECT * FROM community_news ORDER BY created_at DESC");
$all_news = $news_stmt->fetchAll(PDO::FETCH_ASSOC);

$volunteer_stmt = $pdo->query("SELECT * FROM volunteer_opportunities ORDER BY created_at DESC");
$all_volunteers = $volunteer_stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Community - HackBridge School</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body>
    <div class="container mt-5">
        <h1 class="mb-4">Manage Community Content</h1>
        
        <?php if (isset($success)): ?>
            <div class="alert alert-success"><?php echo $success; ?></div>
        <?php endif; ?>

        <ul class="nav nav-tabs mb-4" id="communityTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active" id="news-tab" data-bs-toggle="tab" data-bs-target="#news" type="button" role="tab">School News</button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="volunteer-tab" data-bs-toggle="tab" data-bs-target="#volunteer" type="button" role="tab">Volunteer Opportunities</button>
            </li>
        </ul>

        <div class="tab-content" id="communityTabsContent">
            <!-- News Management Tab -->
            <div class="tab-pane fade show active" id="news" role="tabpanel">
                <div class="row">
                    <div class="col-md-4">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="card-title mb-0">Add News</h5>
                            </div>
                            <div class="card-body">
                                <form method="POST" enctype="multipart/form-data">
                                    <div class="mb-3">
                                        <label class="form-label">Title</label>
                                        <input type="text" name="news_title" class="form-control" required>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Content</label>
                                        <textarea name="news_content" class="form-control" rows="4" required></textarea>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Author</label>
                                        <input type="text" name="news_author" class="form-control">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Attachment</label>
                                        <input type="file" name="news_attachment" class="form-control">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Status</label>
                                        <select name="news_status" class="form-select">
                                            <option value="published">Published</option>
                                            <option value="draft">Draft</option>
                                        </select>
                                    </div>
                                    <button type="submit" name="add_news" class="btn btn-primary">Add News</button>
                                </form>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-8">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="card-title mb-0">All News</h5>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-striped">
                                        <thead>
                                            <tr>
                                                <th>Title</th>
                                                <th>Author</th>
                                                <th>Date</th>
                                                <th>Status</th>
                                                <th>Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($all_news as $news): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($news['title']); ?></td>
                                                <td><?php echo htmlspecialchars($news['author']); ?></td>
                                                <td><?php echo date('M j, Y', strtotime($news['created_at'])); ?></td>
                                                <td>
                                                    <span class="badge bg-<?php echo $news['status'] === 'published' ? 'success' : 'secondary'; ?>">
                                                        <?php echo ucfirst($news['status']); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <a href="?delete_news=<?php echo $news['id']; ?>" 
                                                       class="btn btn-sm btn-outline-danger" 
                                                       onclick="return confirm('Delete this news?')">
                                                        Delete
                                                    </a>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Volunteer Opportunities Tab -->
            <div class="tab-pane fade" id="volunteer" role="tabpanel">
                <div class="row">
                    <div class="col-md-4">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="card-title mb-0">Add Volunteer Opportunity</h5>
                            </div>
                            <div class="card-body">
                                <form method="POST">
                                    <div class="mb-3">
                                        <label class="form-label">Title</label>
                                        <input type="text" name="volunteer_title" class="form-control" required>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Description</label>
                                        <textarea name="volunteer_description" class="form-control" rows="4" required></textarea>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Category</label>
                                        <select name="volunteer_category" class="form-select" required>
                                            <option value="">Select Category</option>
                                            <option value="Event Support">Event Support</option>
                                            <option value="Classroom Assistance">Classroom Assistance</option>
                                            <option value="Fundraising">Fundraising</option>
                                            <option value="Sports">Sports</option>
                                            <option value="Other">Other</option>
                                        </select>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Application Deadline</label>
                                        <input type="date" name="volunteer_deadline" class="form-control" required>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Contact Person</label>
                                        <input type="text" name="contact_person" class="form-control">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Contact Email</label>
                                        <input type="email" name="contact_email" class="form-control">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Status</label>
                                        <select name="volunteer_status" class="form-select">
                                            <option value="active">Active</option>
                                            <option value="inactive">Inactive</option>
                                        </select>
                                    </div>
                                    <button type="submit" name="add_volunteer" class="btn btn-warning">Add Opportunity</button>
                                </form>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-8">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="card-title mb-0">All Volunteer Opportunities</h5>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-striped">
                                        <thead>
                                            <tr>
                                                <th>Title</th>
                                                <th>Category</th>
                                                <th>Deadline</th>
                                                <th>Status</th>
                                                <th>Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($all_volunteers as $volunteer): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($volunteer['title']); ?></td>
                                                <td><?php echo htmlspecialchars($volunteer['category']); ?></td>
                                                <td><?php echo date('M j, Y', strtotime($volunteer['deadline'])); ?></td>
                                                <td>
                                                    <span class="badge bg-<?php echo $volunteer['status'] === 'active' ? 'success' : 'secondary'; ?>">
                                                        <?php echo ucfirst($volunteer['status']); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <a href="?delete_volunteer=<?php echo $volunteer['id']; ?>" 
                                                       class="btn btn-sm btn-outline-danger" 
                                                       onclick="return confirm('Delete this opportunity?')">
                                                        Delete
                                                    </a>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>