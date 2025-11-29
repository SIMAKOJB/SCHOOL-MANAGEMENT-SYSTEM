<?php
require_once 'includes/auth.php';

$pdo = getDB();

// Add new program
if (isset($_POST['add_program'])) {
    $program_name = $_POST['program_name'];
    $program_code = $_POST['program_code'];
    $description = $_POST['description'];
    $requirements = $_POST['requirements'];
    $duration = $_POST['duration'];
    
    $stmt = $pdo->prepare("INSERT INTO programs (program_name, program_code, description, requirements, duration) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute([$program_name, $program_code, $description, $requirements, $duration]);
    $success = "Program added successfully!";
}

// Delete program
if (isset($_GET['delete'])) {
    $program_id = $_GET['delete'];
    $stmt = $pdo->prepare("DELETE FROM programs WHERE id = ?");
    $stmt->execute([$program_id]);
    $success = "Program deleted successfully!";
}

// Toggle program status
if (isset($_GET['toggle_status'])) {
    $program_id = $_GET['toggle_status'];
    $stmt = $pdo->prepare("UPDATE programs SET status = IF(status = 'active', 'inactive', 'active') WHERE id = ?");
    $stmt->execute([$program_id]);
    $success = "Program status updated!";
}

// Fetch all programs
$programs_stmt = $pdo->query("SELECT * FROM programs ORDER BY program_name");
$programs = $programs_stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Programs - HackBright School</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body>
    <div class="container mt-5">
        <h1 class="mb-4">Manage Programs</h1>
        
        <?php if (isset($success)): ?>
            <div class="alert alert-success"><?php echo $success; ?></div>
        <?php endif; ?>

        <div class="row">
            <div class="col-md-4">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title mb-0">Add New Program</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <div class="mb-3">
                                <label class="form-label">Program Name</label>
                                <input type="text" name="program_name" class="form-control" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Program Code</label>
                                <input type="text" name="program_code" class="form-control">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Description</label>
                                <textarea name="description" class="form-control" rows="3"></textarea>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Requirements</label>
                                <textarea name="requirements" class="form-control" rows="3"></textarea>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Duration</label>
                                <input type="text" name="duration" class="form-control" placeholder="e.g., 4 years">
                            </div>
                            <button type="submit" name="add_program" class="btn btn-primary">Add Program</button>
                        </form>
                    </div>
                </div>
            </div>
            
            <div class="col-md-8">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title mb-0">Available Programs</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>Program Name</th>
                                        <th>Code</th>
                                        <th>Duration</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($programs as $program): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($program['program_name']); ?></td>
                                        <td><?php echo htmlspecialchars($program['program_code']); ?></td>
                                        <td><?php echo htmlspecialchars($program['duration']); ?></td>
                                        <td>
                                            <span class="badge bg-<?php echo $program['status'] === 'active' ? 'success' : 'secondary'; ?>">
                                                <?php echo ucfirst($program['status']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <a href="?toggle_status=<?php echo $program['id']; ?>" class="btn btn-sm btn-outline-primary">
                                                <?php echo $program['status'] === 'active' ? 'Deactivate' : 'Activate'; ?>
                                            </a>
                                            <a href="?delete=<?php echo $program['id']; ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Are you sure?')">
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