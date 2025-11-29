<?php
require_once 'includes/auth.php';

// Fetch available programs from database
$pdo = getDB();
$programs_stmt = $pdo->query("SELECT program_name FROM programs WHERE status = 'active' ORDER BY program_name");
$available_programs = $programs_stmt->fetchAll(PDO::FETCH_COLUMN);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $student_name = $_POST['student_name'];
    $kcse_index = $_POST['kcse_index'];
    $kcse_year = $_POST['kcse_year'];
    $mean_grade = $_POST['mean_grade'];
    $phone = $_POST['phone'];
    $email = $_POST['email'];
    $program_choice_1 = $_POST['program_choice_1'];
    $program_choice_2 = $_POST['program_choice_2'];
    $program_choice_3 = $_POST['program_choice_3'];
    
    $stmt = $pdo->prepare("INSERT INTO kuccps_applications (student_name, kcse_index, kcse_year, mean_grade, phone, email, program_choice_1, program_choice_2, program_choice_3) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
    
    if ($stmt->execute([$student_name, $kcse_index, $kcse_year, $mean_grade, $phone, $email, $program_choice_1, $program_choice_2, $program_choice_3])) {
        $success = "KUCCPS application submitted successfully!";
    } else {
        $error = "Application failed. Please try again.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>2025/2026 KUCCPS Admission - HackBright School</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body class="homepage-body">
    <nav class="navbar navbar-expand-lg navbar-dark homepage-navbar fixed-top">
        <div class="container">
            <a class="navbar-brand fw-bold" href="home.php">
                <i class="fas fa-graduation-cap me-2"></i>
                HackBright School
            </a>
        </div>
    </nav>

    <div class="container mt-5 pt-5">
        <div class="row justify-content-center">
            <div class="col-md-10">
                <div class="card homepage-feature-card">
                    <div class="card-body p-5">
                        <h1 class="text-center mb-4">2025/2026 KUCCPS Admission</h1>
                        
                        <?php if (isset($success)): ?>
                            <div class="alert alert-success"><?php echo $success; ?></div>
                        <?php endif; ?>
                        <?php if (isset($error)): ?>
                            <div class="alert alert-danger"><?php echo $error; ?></div>
                        <?php endif; ?>

                        <div class="alert alert-info mb-4">
                            <h5><i class="fas fa-info-circle me-2"></i>Admission Requirements</h5>
                            <ul class="mb-0">
                                <li>Minimum mean grade of C+</li>
                                <li>Original KCSE certificate</li>
                                <li>National ID card</li>
                                <li>Birth certificate</li>
                                <li>Passport photo</li>
                            </ul>
                        </div>

                        <form method="POST">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Full Name</label>
                                    <input type="text" name="student_name" class="form-control" required>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">KCSE Index Number</label>
                                    <input type="text" name="kcse_index" class="form-control" required>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">KCSE Year</label>
                                    <input type="number" name="kcse_year" class="form-control" min="2010" max="2025" required>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Mean Grade</label>
                                    <select name="mean_grade" class="form-select" required>
                                        <option value="">Select Grade</option>
                                        <option value="A">A</option>
                                        <option value="A-">A-</option>
                                        <option value="B+">B+</option>
                                        <option value="B">B</option>
                                        <option value="B-">B-</option>
                                        <option value="C+">C+</option>
                                        <option value="C">C</option>
                                        <option value="C-">C-</option>
                                        <option value="D+">D+</option>
                                        <option value="D">D</option>
                                        <option value="D-">D-</option>
                                        <option value="E">E</option>
                                    </select>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Phone Number</label>
                                    <input type="text" name="phone" class="form-control" required>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Email Address</label>
                                    <input type="email" name="email" class="form-control" required>
                                </div>
                            </div>
                            
                            <h5 class="mt-4 mb-3">Program Choices</h5>
                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label class="form-label">1st Choice</label>
                                    <select name="program_choice_1" class="form-select" required>
                                        <option value="">Select Program</option>
                                        <?php foreach ($available_programs as $program): ?>
                                            <option value="<?php echo htmlspecialchars($program); ?>"><?php echo htmlspecialchars($program); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label class="form-label">2nd Choice</label>
                                    <select name="program_choice_2" class="form-select" required>
                                        <option value="">Select Program</option>
                                        <?php foreach ($available_programs as $program): ?>
                                            <option value="<?php echo htmlspecialchars($program); ?>"><?php echo htmlspecialchars($program); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label class="form-label">3rd Choice</label>
                                    <select name="program_choice_3" class="form-select" required>
                                        <option value="">Select Program</option>
                                        <?php foreach ($available_programs as $program): ?>
                                            <option value="<?php echo htmlspecialchars($program); ?>"><?php echo htmlspecialchars($program); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            
                            <button type="submit" class="btn btn-primary btn-lg w-100 mt-3">Submit KUCCPS Application</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>