<?php
require_once 'includes/auth.php';

// Fetch tenders from database
$pdo = getDB();
$tenders_stmt = $pdo->query("SELECT * FROM tenders WHERE closing_date >= CURDATE() ORDER BY closing_date ASC");
$current_tenders = $tenders_stmt->fetchAll(PDO::FETCH_ASSOC);

$closed_tenders_stmt = $pdo->query("SELECT * FROM tenders WHERE closing_date < CURDATE() ORDER BY closing_date DESC");
$closed_tenders = $closed_tenders_stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tenders - HackBridge School</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body class="homepage-body">
    <nav class="navbar navbar-expand-lg navbar-dark homepage-navbar fixed-top">
        <div class="container">
            <a class="navbar-brand fw-bold" href="home.php">
                <i class="fas fa-graduation-cap me-2"></i>
                HackBridge School
            </a>
            <div class="collapse navbar-collapse">
                <ul class="navbar-nav me-auto">
                    <li class="nav-item"><a class="nav-link" href="home.php">Home</a></li>
                    <li class="nav-item"><a class="nav-link" href="about.php">About</a></li>
                    <li class="nav-item"><a class="nav-link" href="events.php">Events</a></li>
                    <li class="nav-item"><a class="nav-link" href="community.php">Community</a></li>
                    <li class="nav-item"><a class="nav-link active" href="tenders.php">Tenders</a></li>
                    <li class="nav-item"><a class="nav-link" href="contact.php">Contact</a></li>
                    <li class="nav-item"><a class="nav-link" href="login.php">Login</a></li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container mt-5 pt-5">
        <div class="row">
            <div class="col-12">
                <div class="card homepage-feature-card">
                    <div class="card-body p-5">
                        <h1 class="text-center mb-4">Current Tenders</h1>
                        
                        <!-- Current Tenders -->
                        <?php if (empty($current_tenders)): ?>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle me-2"></i>
                                There are currently no open tenders. Please check back later for new opportunities.
                            </div>
                        <?php else: ?>
                            <div class="row">
                                <?php foreach ($current_tenders as $tender): ?>
                                    <div class="col-md-6 mb-4">
                                        <div class="card h-100 border-primary shadow-sm">
                                            <div class="card-header bg-primary text-white">
                                                <h5 class="card-title mb-0">
                                                    <i class="fas fa-file-contract me-2"></i>
                                                    <?php echo htmlspecialchars($tender['title']); ?>
                                                </h5>
                                            </div>
                                            <div class="card-body">
                                                <p class="card-text">
                                                    <strong><i class="fas fa-hashtag me-2"></i>Reference:</strong> 
                                                    <?php echo htmlspecialchars($tender['tender_number']); ?>
                                                </p>
                                                <p class="card-text">
                                                    <strong><i class="fas fa-calendar-alt me-2"></i>Closing Date:</strong> 
                                                    <?php echo date('F j, Y', strtotime($tender['closing_date'])); ?>
                                                    <?php if (!empty($tender['closing_time'])): ?>
                                                        at <?php echo htmlspecialchars($tender['closing_time']); ?>
                                                    <?php endif; ?>
                                                </p>
                                                <?php if (!empty($tender['opening_date'])): ?>
                                                    <p class="card-text">
                                                        <strong><i class="fas fa-calendar-check me-2"></i>Opening Date:</strong> 
                                                        <?php echo date('F j, Y', strtotime($tender['opening_date'])); ?>
                                                    </p>
                                                <?php endif; ?>
                                                <p class="card-text">
                                                    <strong><i class="fas fa-tags me-2"></i>Category:</strong> 
                                                    <?php echo htmlspecialchars($tender['category']); ?>
                                                </p>
                                                <p class="card-text"><?php echo htmlspecialchars($tender['description']); ?></p>
                                                
                                                <?php if (!empty($tender['document_file'])): ?>
                                                    <div class="mb-3">
                                                        <a href="uploads/tenders/<?php echo htmlspecialchars($tender['document_file']); ?>" 
                                                           class="btn btn-outline-primary btn-sm" 
                                                           target="_blank"
                                                           download>
                                                            <i class="fas fa-download me-1"></i>
                                                            Download Tender Document
                                                        </a>
                                                    </div>
                                                <?php endif; ?>
                                                
                                                <?php if (!empty($tender['requirements'])): ?>
                                                    <div class="alert alert-warning small">
                                                        <strong>Requirements:</strong><br>
                                                        <?php echo nl2br(htmlspecialchars($tender['requirements'])); ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                            <div class="card-footer bg-light">
                                                <small class="text-muted">
                                                    <i class="fas fa-clock me-1"></i>
                                                    Posted on: <?php echo date('F j, Y', strtotime($tender['created_at'])); ?>
                                                </small>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <!-- Closed Tenders -->
                        <?php if (!empty($closed_tenders)): ?>
                            <h3 class="mb-4 mt-5 text-secondary">Closed Tenders</h3>
                            <div class="row">
                                <?php foreach ($closed_tenders as $tender): ?>
                                    <div class="col-md-6 mb-4">
                                        <div class="card h-100 border-secondary">
                                            <div class="card-header bg-secondary text-white">
                                                <h5 class="card-title mb-0">
                                                    <i class="fas fa-file-contract me-2"></i>
                                                    <?php echo htmlspecialchars($tender['title']); ?>
                                                </h5>
                                            </div>
                                            <div class="card-body">
                                                <p class="card-text">
                                                    <strong>Reference:</strong> 
                                                    <?php echo htmlspecialchars($tender['tender_number']); ?>
                                                </p>
                                                <p class="card-text">
                                                    <strong>Closed on:</strong> 
                                                    <?php echo date('F j, Y', strtotime($tender['closing_date'])); ?>
                                                </p>
                                                <p class="card-text">
                                                    <strong>Category:</strong> 
                                                    <?php echo htmlspecialchars($tender['category']); ?>
                                                </p>
                                                <p class="card-text"><?php echo htmlspecialchars($tender['description']); ?></p>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <!-- Tender Application Process -->
                        <div class="mt-5">
                            <h4 class="mb-3">Tender Application Process</h4>
                            <div class="row">
                                <div class="col-md-6">
                                    <ol class="list-group list-group-numbered">
                                        <li class="list-group-item">Download tender documents when available</li>
                                        <li class="list-group-item">Submit completed applications before deadline</li>
                                        <li class="list-group-item">Attend pre-bid meetings if required</li>
                                        <li class="list-group-item">Await evaluation and award notification</li>
                                    </ol>
                                </div>
                                <div class="col-md-6">
                                    <div class="alert alert-info">
                                        <h5><i class="fas fa-exclamation-circle me-2"></i>Important Notes</h5>
                                        <ul class="mb-0">
                                            <li>All applications must be submitted before the closing date and time</li>
                                            <li>Late submissions will not be considered</li>
                                            <li>Ensure all required documents are included</li>
                                            <li>For inquiries, contact the procurement office</li>
                                        </ul>
                                    </div>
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