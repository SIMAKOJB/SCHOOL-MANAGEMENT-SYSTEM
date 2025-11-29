<?php
require_once 'includes/auth.php';

// Fetch events from database
$pdo = getDB();
$events_stmt = $pdo->query("SELECT * FROM events WHERE event_date >= CURDATE() ORDER BY event_date ASC");
$upcoming_events = $events_stmt->fetchAll(PDO::FETCH_ASSOC);

$past_events_stmt = $pdo->query("SELECT * FROM events WHERE event_date < CURDATE() ORDER BY event_date DESC");
$past_events = $past_events_stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Events - HackBridge School</title>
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
                    <li class="nav-item"><a class="nav-link active" href="events.php">Events</a></li>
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
                        <h1 class="text-center mb-4">School Events</h1>
                        
                        <!-- Upcoming Events -->
                        <h3 class="mb-4 text-primary">Upcoming Events</h3>
                        <div class="row">
                            <?php if (empty($upcoming_events)): ?>
                                <div class="col-12">
                                    <div class="alert alert-info text-center">
                                        <i class="fas fa-calendar-times me-2"></i>
                                        No upcoming events scheduled. Check back later!
                                    </div>
                                </div>
                            <?php else: ?>
                                <?php foreach ($upcoming_events as $event): ?>
                                    <div class="col-md-6 mb-4">
                                        <div class="card h-100 shadow-sm">
                                            <?php if (!empty($event['event_image'])): ?>
                                                <img src="uploads/events/<?php echo htmlspecialchars($event['event_image']); ?>" 
                                                     class="card-img-top" 
                                                     alt="<?php echo htmlspecialchars($event['title']); ?>"
                                                     style="height: 200px; object-fit: cover;">
                                            <?php endif; ?>
                                            <div class="card-body">
                                                <h5 class="card-title text-primary"><?php echo htmlspecialchars($event['title']); ?></h5>
                                                <p class="card-text">
                                                    <strong><i class="fas fa-calendar-alt me-2"></i>Date:</strong> 
                                                    <?php echo date('F j, Y', strtotime($event['event_date'])); ?>
                                                </p>
                                                <?php if (!empty($event['event_time'])): ?>
                                                    <p class="card-text">
                                                        <strong><i class="fas fa-clock me-2"></i>Time:</strong> 
                                                        <?php echo htmlspecialchars($event['event_time']); ?>
                                                    </p>
                                                <?php endif; ?>
                                                <?php if (!empty($event['location'])): ?>
                                                    <p class="card-text">
                                                        <strong><i class="fas fa-map-marker-alt me-2"></i>Location:</strong> 
                                                        <?php echo htmlspecialchars($event['location']); ?>
                                                    </p>
                                                <?php endif; ?>
                                                <p class="card-text"><?php echo htmlspecialchars($event['description']); ?></p>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>

                        <!-- Past Events -->
                        <?php if (!empty($past_events)): ?>
                            <h3 class="mb-4 mt-5 text-secondary">Past Events</h3>
                            <div class="row">
                                <?php foreach ($past_events as $event): ?>
                                    <div class="col-md-6 mb-4">
                                        <div class="card h-100 border-secondary">
                                            <?php if (!empty($event['event_image'])): ?>
                                                <img src="uploads/events/<?php echo htmlspecialchars($event['event_image']); ?>" 
                                                     class="card-img-top" 
                                                     alt="<?php echo htmlspecialchars($event['title']); ?>"
                                                     style="height: 200px; object-fit: cover; opacity: 0.7;">
                                            <?php endif; ?>
                                            <div class="card-body">
                                                <h5 class="card-title text-secondary"><?php echo htmlspecialchars($event['title']); ?></h5>
                                                <p class="card-text">
                                                    <strong><i class="fas fa-calendar-alt me-2"></i>Date:</strong> 
                                                    <?php echo date('F j, Y', strtotime($event['event_date'])); ?>
                                                </p>
                                                <p class="card-text"><?php echo htmlspecialchars($event['description']); ?></p>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>