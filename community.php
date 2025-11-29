<?php
require_once 'includes/auth.php';

// Fetch community content from database
$pdo = getDB();

// Fetch latest news
$news_stmt = $pdo->query("SELECT * FROM community_news WHERE status = 'published' ORDER BY created_at DESC LIMIT 3");
$latest_news = $news_stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch upcoming events
$events_stmt = $pdo->query("SELECT * FROM events WHERE event_date >= CURDATE() ORDER BY event_date ASC LIMIT 3");
$upcoming_events = $events_stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch volunteer opportunities
$volunteer_stmt = $pdo->query("SELECT * FROM volunteer_opportunities WHERE deadline >= CURDATE() AND status = 'active' ORDER BY deadline ASC LIMIT 3");
$volunteer_opportunities = $volunteer_stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Community Portal - HackBridge School</title>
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
                    <li class="nav-item"><a class="nav-link active" href="community.php">Community</a></li>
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
                        <h1 class="text-center mb-4">Community Portal</h1>
                        
                        <div class="row">
                            <!-- School News Section -->
                            <div class="col-md-4 mb-4">
                                <div class="card text-center h-100">
                                    <div class="card-header bg-primary text-white">
                                        <i class="fas fa-newspaper fa-2x mb-2"></i>
                                        <h5 class="mb-0">School News</h5>
                                    </div>
                                    <div class="card-body">
                                        <?php if (empty($latest_news)): ?>
                                            <p class="text-muted">No news available at the moment.</p>
                                        <?php else: ?>
                                            <?php foreach ($latest_news as $news): ?>
                                                <div class="text-start mb-3 pb-2 border-bottom">
                                                    <h6 class="text-primary"><?php echo htmlspecialchars($news['title']); ?></h6>
                                                    <p class="small text-muted mb-1">
                                                        <?php echo date('M j, Y', strtotime($news['created_at'])); ?>
                                                    </p>
                                                    <p class="small mb-2">
                                                        <?php echo strlen($news['content']) > 100 ? 
                                                            substr(htmlspecialchars($news['content']), 0, 100) . '...' : 
                                                            htmlspecialchars($news['content']); ?>
                                                    </p>
                                                    <?php if (!empty($news['attachment'])): ?>
                                                        <a href="uploads/community/news/<?php echo htmlspecialchars($news['attachment']); ?>" 
                                                           class="btn btn-sm btn-outline-primary" 
                                                           target="_blank">
                                                            <i class="fas fa-download me-1"></i>Attachment
                                                        </a>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                        <a href="community_news.php" class="btn btn-primary btn-sm mt-2">View All News</a>
                                    </div>
                                </div>
                            </div>

                            <!-- Event Calendar Section -->
                            <div class="col-md-4 mb-4">
                                <div class="card text-center h-100">
                                    <div class="card-header bg-success text-white">
                                        <i class="fas fa-calendar-alt fa-2x mb-2"></i>
                                        <h5 class="mb-0">Event Calendar</h5>
                                    </div>
                                    <div class="card-body">
                                        <?php if (empty($upcoming_events)): ?>
                                            <p class="text-muted">No upcoming events scheduled.</p>
                                        <?php else: ?>
                                            <?php foreach ($upcoming_events as $event): ?>
                                                <div class="text-start mb-3 pb-2 border-bottom">
                                                    <h6 class="text-success"><?php echo htmlspecialchars($event['title']); ?></h6>
                                                    <p class="small text-muted mb-1">
                                                        <i class="fas fa-calendar me-1"></i>
                                                        <?php echo date('M j, Y', strtotime($event['event_date'])); ?>
                                                    </p>
                                                    <?php if (!empty($event['event_time'])): ?>
                                                        <p class="small text-muted mb-2">
                                                            <i class="fas fa-clock me-1"></i>
                                                            <?php echo htmlspecialchars($event['event_time']); ?>
                                                        </p>
                                                    <?php endif; ?>
                                                    <p class="small mb-2">
                                                        <?php echo strlen($event['description']) > 80 ? 
                                                            substr(htmlspecialchars($event['description']), 0, 80) . '...' : 
                                                            htmlspecialchars($event['description']); ?>
                                                    </p>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                        <a href="events.php" class="btn btn-success btn-sm mt-2">View All Events</a>
                                    </div>
                                </div>
                            </div>

                            <!-- Volunteer Opportunities Section -->
                            <div class="col-md-4 mb-4">
                                <div class="card text-center h-100">
                                    <div class="card-header bg-warning text-dark">
                                        <i class="fas fa-hands-helping fa-2x mb-2"></i>
                                        <h5 class="mb-0">Volunteer Opportunities</h5>
                                    </div>
                                    <div class="card-body">
                                        <?php if (empty($volunteer_opportunities)): ?>
                                            <p class="text-muted">No current volunteer opportunities.</p>
                                        <?php else: ?>
                                            <?php foreach ($volunteer_opportunities as $opportunity): ?>
                                                <div class="text-start mb-3 pb-2 border-bottom">
                                                    <h6 class="text-warning"><?php echo htmlspecialchars($opportunity['title']); ?></h6>
                                                    <p class="small text-muted mb-1">
                                                        <i class="fas fa-clock me-1"></i>
                                                        Apply by: <?php echo date('M j, Y', strtotime($opportunity['deadline'])); ?>
                                                    </p>
                                                    <p class="small mb-2">
                                                        <?php echo strlen($opportunity['description']) > 80 ? 
                                                            substr(htmlspecialchars($opportunity['description']), 0, 80) . '...' : 
                                                            htmlspecialchars($opportunity['description']); ?>
                                                    </p>
                                                    <span class="badge bg-info"><?php echo htmlspecialchars($opportunity['category']); ?></span>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                        <a href="volunteer.php" class="btn btn-warning btn-sm mt-2">View All Opportunities</a>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Additional Community Features -->
                        <div class="row mt-4">
                            <div class="col-md-6 mb-3">
                                <div class="card">
                                    <div class="card-body text-center">
                                        <i class="fas fa-photo-video fa-2x text-info mb-3"></i>
                                        <h5>Photo Gallery</h5>
                                        <p class="text-muted">View photos from recent school events and activities</p>
                                        <a href="gallery.php" class="btn btn-outline-info">View Gallery</a>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <div class="card">
                                    <div class="card-body text-center">
                                        <i class="fas fa-comments fa-2x text-purple mb-3"></i>
                                        <h5>Discussion Forum</h5>
                                        <p class="text-muted">Join conversations with other parents and community members</p>
                                        <a href="forum.php" class="btn btn-outline-purple">Visit Forum</a>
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