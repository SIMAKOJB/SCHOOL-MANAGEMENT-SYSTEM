<?php
require_once 'includes/auth.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HackBridge School - Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <style>
        .homepage-hero {
            background:url(background.jpg);
            background-position: center;
            background-size: cover;
            min-height: 80vh;
            color:white;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .homepage-feature-card {
            background: white;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            transition: all 0.3s ease;
            color: #374151;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
        }
        
        .homepage-feature-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
        }
        
        .homepage-login-btn {
            border-radius: 8px;
            padding: 12px 28px;
            font-weight: 500;
            transition: all 0.3s ease;
            margin: 6px;
        }
        
        .homepage-navbar {
            background: #15124dff !important;
        }
        
        .homepage-stat {
            background: #bbb8ecff;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            padding: 2rem;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark homepage-navbar fixed-top">
        <div class="container">
            <a class="navbar-brand fw-bold" href="home.php">
                <i class="fas fa-graduation-cap me-2"></i>
                HackBridge School
            </a>
            
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav me-auto">
                    <li class="nav-item">
                        <a class="nav-link active" href="home.php">Home</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="about.php">About</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="contact.php">Contact</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="events.php">Events</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="tenders.php">Tenders</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="community.php">Community</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="self_registration.php">Registration</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="kuccps_admission.php">KUCCPS Admission</a>
                    </li>
                </ul>
                
                <ul class="navbar-nav">
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" id="loginDropdown" role="button" data-bs-toggle="dropdown">
                            <i class="fas fa-sign-in-alt me-1"></i>Login
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item" href="login.php?role=student">
                                <i class="fas fa-user-graduate me-2"></i>Student
                            </a></li>
                            <li><a class="dropdown-item" href="login.php?role=lecturer">
                                <i class="fas fa-chalkboard-teacher me-2"></i>Lecturer
                            </a></li>
                            <li><a class="dropdown-item" href="login.php?role=parent">
                                <i class="fas fa-user-friends me-2"></i>Parent
                            </a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="login.php?role=admin">
                                <i class="fas fa-user-shield me-2"></i>Admin
                            </a></li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <section class="homepage-hero text-center">
        <div class="container">
            <h1 class="display-4 fw-bold mb-4">HackBridge School College System</h1>
            <h2 class="lead mb-4 fs-5">Advanced platform for college administration and academic management</h2>
            <div class="mt-4">
                <a href="login.php?role=admin" class="btn btn-light homepage-login-btn">
                    <i class="fas fa-user-shield me-2"></i>Admin
                </a>
                <a href="login.php?role=lecturer" class="btn btn-outline-light homepage-login-btn">
                    <i class="fas fa-chalkboard-teacher me-2"></i>Lecturer
                </a>
                <a href="login.php?role=parent" class="btn btn-outline-light homepage-login-btn">
                    <i class="fas fa-user-friends me-2"></i>Parent
                </a>
                <a href="login.php?role=student" class="btn btn-outline-light homepage-login-btn">
                    <i class="fas fa-user-graduate me-2"></i>Student
                </a>
            </div>
        </div>
    </section>

    <section class="py-5 bg-light">
        <div class="container">
            <h2 class="text-center mb-5 fw-bold">College System Features</h2>
            <div class="row">
                <div class="col-md-3 mb-4">
                    <div class="card homepage-feature-card h-100">
                        <div class="card-body text-center p-4">
                            <div class="mb-4">
                                <i class="fas fa-user-tie fa-3x text-primary"></i>
                            </div>
                            <h5 class="card-title fw-bold">Administration</h5>
                            <p class="card-text">Manage students, lecturers, programs, and college operations with advanced tools.</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-3 mb-4">
                    <div class="card homepage-feature-card h-100">
                        <div class="card-body text-center p-4">
                            <div class="mb-4">
                                <i class="fas fa-chalkboard-teacher fa-3x text-success"></i>
                            </div>
                            <h5 class="card-title fw-bold">Lecturers</h5>
                            <p class="card-text">Manage courses, enter grades, track student progress, and upload materials.</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-3 mb-4">
                    <div class="card homepage-feature-card h-100">
                        <div class="card-body text-center p-4">
                            <div class="mb-4">
                                <i class="fas fa-user-graduate fa-3x text-info"></i>
                            </div>
                            <h5 class="card-title fw-bold">Students</h5>
                            <p class="card-text">Course registration, view grades, academic transcripts, and fee management.</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-3 mb-4">
                    <div class="card homepage-feature-card h-100">
                        <div class="card-body text-center p-4">
                            <div class="mb-4">
                                <i class="fas fa-user-friends fa-3x text-warning"></i>
                            </div>
                            <h5 class="card-title fw-bold">Parents</h5>
                            <p class="card-text">Monitor student academic progress, attendance, and fee payments.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="py-5">
        <div class="container">
            <div class="row align-items-center">
                <div class="col-md-6">
                    <h2 class="fw-bold mb-4">HackBridge School College</h2>
                    <p class="lead mb-4">Providing quality tertiary education and professional development for career success.</p>
                    <p>Our college management system ensures efficient administration, academic excellence, and seamless communication between all stakeholders in the educational process.</p>
                    <div class="mt-4">
                        <a href="about.php" class="btn btn-primary btn-lg">
                            About Our College
                            <i class="fas fa-arrow-right ms-2"></i>
                        </a>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="rounded-3 overflow-hidden">
                        <img src="college.jpg" alt="College Campus" class="img-fluid rounded-3">
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="py-5 bg-light">
        <div class="container">
            <div class="row text-center">
                <div class="col-md-3 mb-4">
                    <div class="homepage-stat">
                        <h3 class="display-6 fw-bold text-primary">1,200+</h3>
                        <p class="mb-0 fw-medium">Students</p>
                    </div>
                </div>
                <div class="col-md-3 mb-4">
                    <div class="homepage-stat">
                        <h3 class="display-6 fw-bold text-success">85+</h3>
                        <p class="mb-0 fw-medium">Lecturers</p>
                    </div>
                </div>
                <div class="col-md-3 mb-4">
                    <div class="homepage-stat">
                        <h3 class="display-6 fw-bold text-warning">15+</h3>
                        <p class="mb-0 fw-medium">Programs</p>
                    </div>
                </div>
                <div class="col-md-3 mb-4">
                    <div class="homepage-stat">
                        <h3 class="display-6 fw-bold text-info">95%</h3>
                        <p class="mb-0 fw-medium">Graduate Employment</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <footer class="py-5 bg-dark text-white">
        <div class="container">
            <div class="row">
                <div class="col-md-4 mb-4">
                    <h5 class="fw-bold mb-3">
                        <i class="fas fa-graduation-cap me-2"></i>
                        HackBridge School
                    </h5>
                    <p>Excellence in tertiary education and professional training for career development.</p>
                </div>
                <div class="col-md-4 mb-4">
                    <h5 class="fw-bold mb-3">Quick Links</h5>
                    <ul class="list-unstyled">
                        <li class="mb-2"><a href="home.php" class="text-decoration-none text-white-50">Home</a></li>
                        <li class="mb-2"><a href="about.php" class="text-decoration-none text-white-50">About</a></li>
                        <li class="mb-2"><a href="contact.php" class="text-decoration-none text-white-50">Contact</a></li>
                        <li class="mb-2"><a href="events.php" class="text-decoration-none text-white-50">Events</a></li>
                        <li class="mb-2"><a href="tenders.php" class="text-decoration-none text-white-50">Tenders</a></li>
                    </ul>
                </div>
                <div class="col-md-4 mb-4">
                    <h5 class="fw-bold mb-3">Academic</h5>
                    <ul class="list-unstyled">
                        <li class="mb-2"><a href="self_registration.php" class="text-decoration-none text-white-50">Student Registration</a></li>
                        <li class="mb-2"><a href="kuccps_admission.php" class="text-decoration-none text-white-50">KUCCPS Admission</a></li>
                        <li class="mb-2"><a href="programs.php" class="text-decoration-none text-white-50">Programs</a></li>
                        <li class="mb-2"><a href="admissions.php" class="text-decoration-none text-white-50">Admissions</a></li>
                    </ul>
                </div>
            </div>
            <hr class="my-4">
            <div class="text-center">
                <p class="mb-0">&copy; 2025 HackBridge School. All rights reserved.</p>
            </div>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>