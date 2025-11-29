<?php
require_once 'includes/auth.php';
redirectIfNotLoggedIn();

if ($_SESSION['role'] !== 'student') {
    header("Location: unauthorized.php");
    exit();
}

$pdo = getDB();
$student_id = $_SESSION['user_id'];

$student_stmt = $pdo->prepare("SELECT * FROM students WHERE id = ?");
$student_stmt->execute([$student_id]);
$student = $student_stmt->fetch();

$results_stmt = $pdo->prepare("
    SELECT c.course_code, c.course_name, c.credits,
           sc.assignment_score, sc.midterm_score, sc.final_score, sc.total_score,
           CASE 
               WHEN sc.total_score >= 70 THEN 'A'
               WHEN sc.total_score >= 60 THEN 'B'
               WHEN sc.total_score >= 50 THEN 'C'
               WHEN sc.total_score >= 40 THEN 'D'
               ELSE 'F'
           END as grade,
           sc.academic_year, sc.semester
    FROM courses c 
    JOIN student_courses sc ON c.id = sc.course_id 
    WHERE sc.student_id = ?
    ORDER BY sc.academic_year DESC, sc.semester
");
$results_stmt->execute([$student_id]);
$all_results = $results_stmt->fetchAll(PDO::FETCH_ASSOC);

$gpa_stmt = $pdo->prepare("
    SELECT 
        SUM(CASE 
            WHEN sc.total_score >= 70 THEN 4 * c.credits
            WHEN sc.total_score >= 60 THEN 3 * c.credits
            WHEN sc.total_score >= 50 THEN 2 * c.credits
            WHEN sc.total_score >= 40 THEN 1 * c.credits
            ELSE 0
        END) / SUM(c.credits) as cumulative_gpa,
        SUM(c.credits) as total_credits
    FROM student_courses sc
    JOIN courses c ON sc.course_id = c.id
    WHERE sc.student_id = ?
");
$gpa_stmt->execute([$student_id]);
$gpa_data = $gpa_stmt->fetch();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Academic Transcript - HackBright School</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
    <?php include 'header.php'; ?>
    
    <div class="container mt-4">
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <div class="row">
                            <div class="col-md-6">
                                <h4>Academic Transcript</h4>
                            </div>
                            <div class="col-md-6 text-end">
                                <button class="btn btn-primary" onclick="window.print()">
                                    <i class="fas fa-print me-1"></i>Print Transcript
                                </button>
                            </div>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="row mb-4">
                            <div class="col-md-8">
                                <h5>HackBright School</h5>
                                <p class="mb-1">Official Academic Transcript</p>
                            </div>
                            <div class="col-md-4 text-end">
                                <p class="mb-1"><strong>Student:</strong> <?php echo htmlspecialchars($student['full_name']); ?></p>
                                <p class="mb-1"><strong>ID:</strong> <?php echo htmlspecialchars($student['student_id']); ?></p>
                                <p class="mb-1"><strong>Program:</strong> <?php echo htmlspecialchars($student['program_name']); ?></p>
                            </div>
                        </div>
                        
                        <div class="row mb-4">
                            <div class="col-md-4">
                                <div class="card bg-light">
                                    <div class="card-body text-center">
                                        <h6>Cumulative GPA</h6>
                                        <h3 class="text-primary"><?php echo number_format($gpa_data['cumulative_gpa'] ?? 0, 2); ?></h3>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="card bg-light">
                                    <div class="card-body text-center">
                                        <h6>Total Credits</h6>
                                        <h3 class="text-success"><?php echo $gpa_data['total_credits'] ?? 0; ?></h3>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="card bg-light">
                                    <div class="card-body text-center">
                                        <h6>Status</h6>
                                        <h3 class="text-info">Active</h3>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <?php
                        $grouped_results = [];
                        foreach ($all_results as $result) {
                            $key = $result['academic_year'] . '-' . $result['semester'];
                            $grouped_results[$key][] = $result;
                        }
                        ?>
                        
                        <?php foreach ($grouped_results as $semester => $courses): ?>
                            <h5 class="mt-4"><?php echo htmlspecialchars($semester); ?> Semester</h5>
                            <div class="table-responsive">
                                <table class="table table-bordered">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Course Code</th>
                                            <th>Course Name</th>
                                            <th>Credits</th>
                                            <th>Assignment</th>
                                            <th>Midterm</th>
                                            <th>Final</th>
                                            <th>Total</th>
                                            <th>Grade</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php 
                                        $semester_credits = 0;
                                        $semester_points = 0;
                                        ?>
                                        <?php foreach ($courses as $course): ?>
                                        <?php
                                        $grade_points = 0;
                                        if ($course['total_score'] >= 70) $grade_points = 4;
                                        elseif ($course['total_score'] >= 60) $grade_points = 3;
                                        elseif ($course['total_score'] >= 50) $grade_points = 2;
                                        elseif ($course['total_score'] >= 40) $grade_points = 1;
                                        
                                        $semester_credits += $course['credits'];
                                        $semester_points += $grade_points * $course['credits'];
                                        ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($course['course_code']); ?></td>
                                            <td><?php echo htmlspecialchars($course['course_name']); ?></td>
                                            <td><?php echo htmlspecialchars($course['credits']); ?></td>
                                            <td><?php echo $course['assignment_score'] ?? '-'; ?></td>
                                            <td><?php echo $course['midterm_score'] ?? '-'; ?></td>
                                            <td><?php echo $course['final_score'] ?? '-'; ?></td>
                                            <td><strong><?php echo $course['total_score'] ?? '-'; ?></strong></td>
                                            <td><strong><?php echo $course['grade']; ?></strong></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                    <tfoot>
                                        <tr>
                                            <td colspan="2"><strong>Semester Summary</strong></td>
                                            <td><strong><?php echo $semester_credits; ?> Credits</strong></td>
                                            <td colspan="4"></td>
                                            <td><strong>GPA: <?php echo $semester_credits > 0 ? number_format($semester_points / $semester_credits, 2) : '0.00'; ?></strong></td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <?php include 'footer.php'; ?>
</body>
</html>