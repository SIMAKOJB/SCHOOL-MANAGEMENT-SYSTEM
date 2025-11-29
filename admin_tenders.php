<?php
require_once 'includes/auth.php';

$pdo = getDB();

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_tender'])) {
        $title = $_POST['title'];
        $tender_number = $_POST['tender_number'];
        $description = $_POST['description'];
        $category = $_POST['category'];
        $closing_date = $_POST['closing_date'];
        $closing_time = $_POST['closing_time'];
        $opening_date = $_POST['opening_date'];
        $requirements = $_POST['requirements'];
        
        $document_file = null;
        if (isset($_FILES['document_file']) && $_FILES['document_file']['error'] === UPLOAD_ERR_OK) {
            $upload_dir = 'uploads/tenders/';
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            
            $file_extension = pathinfo($_FILES['document_file']['name'], PATHINFO_EXTENSION);
            $filename = uniqid() . '_' . preg_replace('/[^a-zA-Z0-9]/', '_', $title) . '.' . $file_extension;
            $destination = $upload_dir . $filename;
            
            if (move_uploaded_file($_FILES['document_file']['tmp_name'], $destination)) {
                $document_file = $filename;
            }
        }
        
        $stmt = $pdo->prepare("INSERT INTO tenders (title, tender_number, description, category, closing_date, closing_time, opening_date, requirements, document_file) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$title, $tender_number, $description, $category, $closing_date, $closing_time, $opening_date, $requirements, $document_file]);
        $success = "Tender added successfully!";
    }
}

// Delete tender
if (isset($_GET['delete'])) {
    $tender_id = $_GET['delete'];
    
    // Get tender document to delete file
    $stmt = $pdo->prepare("SELECT document_file FROM tenders WHERE id = ?");
    $stmt->execute([$tender_id]);
    $tender = $stmt->fetch();
    
    if ($tender && $tender['document_file']) {
        $file_path = 'uploads/tenders/' . $tender['document_file'];
        if (file_exists($file_path)) {
            unlink($file_path);
        }
    }
    
    $stmt = $pdo->prepare("DELETE FROM tenders WHERE id = ?");
    $stmt->execute([$tender_id]);
    $success = "Tender deleted successfully!";
}

// Fetch all tenders
$tenders_stmt = $pdo->query("SELECT * FROM tenders ORDER BY closing_date DESC");
$tenders = $tenders_stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Tenders - HackBridge School</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body>
    <div class="container mt-5">
        <h1 class="mb-4">Manage Tenders</h1>
        
        <?php if (isset($success)): ?>
            <div class="alert alert-success"><?php echo $success; ?></div>
        <?php endif; ?>

        <div class="row">
            <div class="col-md-4">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title mb-0">Add New Tender</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" enctype="multipart/form-data">
                            <div class="mb-3">
                                <label class="form-label">Tender Title</label>
                                <input type="text" name="title" class="form-control" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Tender Number</label>
                                <input type="text" name="tender_number" class="form-control" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Description</label>
                                <textarea name="description" class="form-control" rows="3" required></textarea>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Category</label>
                                <select name="category" class="form-select" required>
                                    <option value="">Select Category</option>
                                    <option value="Construction">Construction</option>
                                    <option value="Supplies">Supplies</option>
                                    <option value="Services">Services</option>
                                    <option value="Consultancy">Consultancy</option>
                                    <option value="ICT">ICT</option>
                                    <option value="Other">Other</option>
                                </select>
                            </div>
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Closing Date</label>
                                    <input type="date" name="closing_date" class="form-control" required>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Closing Time</label>
                                    <input type="time" name="closing_time" class="form-control">
                                </div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Opening Date</label>
                                <input type="date" name="opening_date" class="form-control">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Requirements</label>
                                <textarea name="requirements" class="form-control" rows="3" placeholder="List any specific requirements..."></textarea>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Tender Document</label>
                                <input type="file" name="document_file" class="form-control" accept=".pdf,.doc,.docx">
                                <div class="form-text">Upload tender document (PDF, Word)</div>
                            </div>
                            <button type="submit" name="add_tender" class="btn btn-primary">Add Tender</button>
                        </form>
                    </div>
                </div>
            </div>
            
            <div class="col-md-8">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title mb-0">All Tenders</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>Tender No.</th>
                                        <th>Title</th>
                                        <th>Category</th>
                                        <th>Closing Date</th>
                                        <th>Document</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($tenders as $tender): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($tender['tender_number']); ?></td>
                                        <td><?php echo htmlspecialchars($tender['title']); ?></td>
                                        <td><?php echo htmlspecialchars($tender['category']); ?></td>
                                        <td><?php echo date('M j, Y', strtotime($tender['closing_date'])); ?></td>
                                        <td>
                                            <?php if ($tender['document_file']): ?>
                                                <span class="badge bg-success">Available</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary">None</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (strtotime($tender['closing_date']) >= time()): ?>
                                                <span class="badge bg-primary">Active</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary">Closed</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <a href="?delete=<?php echo $tender['id']; ?>" 
                                               class="btn btn-sm btn-outline-danger" 
                                               onclick="return confirm('Are you sure you want to delete this tender?')">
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
</body>
</html>