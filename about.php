<?php
require_once 'includes/auth.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>About Us - HackBridge School</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary fixed-top">
        <div class="container">
            <a class="navbar-brand fw-bold" href="home.php">
                <i class="fas fa-graduation-cap me-2"></i>
                HackBridge School
            </a>
            <div class="collapse navbar-collapse">
                <ul class="navbar-nav me-auto">
                    <li class="nav-item"><a class="nav-link" href="home.php">Home</a></li>
                    <li class="nav-item"><a class="nav-link active" href="about.php">About</a></li>
                    <li class="nav-item"><a class="nav-link" href="contact.php">Contact</a></li>
                    <li class="nav-item"><a class="nav-link" href="login.php">Login</a></li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container mt-5 pt-5">
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-body p-5">
                        <h1 class="text-center mb-4">About HackBridge School</h1>
                        
                        <div class="row mb-5">
                            <div class="col-md-6">
                                <h3>Our Mission</h3>
                                <p>To provide quality tertiary education that empowers students to achieve their full potential and become skilled professionals.</p>
                            </div>
                            <div class="col-md-6">
                                <h3>Our Vision</h3>
                                <p>To be a leading college institution recognized for academic excellence and career development.</p>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-12">
                                <h3>College History</h3>
                                <p>Established in 2025, HackBridge School has been committed to providing exceptional tertiary education for over 15 years. Our dedicated lecturers and comprehensive curriculum have helped thousands of students achieve their career goals.</p>
                                
                                <h3 class="mt-4">Academic Programs</h3>
                                <ul>
                                    <li>Certificate Programs (6-12 months)</li>
                                    <li>Diploma Programs (2-3 years)</li>
                                    <li>Degree Programs (4 years)</li>
                                    <li>Professional Courses</li>
                                    <li>Industrial Attachment Programs</li>
                                </ul>

                                <h3 class="mt-4">Departments</h3>
                                <div class="row">
                                    <div class="col-md-4">
                                        <div class="card mb-3">
                                            <div class="card-body text-center">
                                                <i class="fas fa-laptop-code fa-2x text-primary mb-2"></i>
                                                <h6>Computer Science</h6>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="card mb-3">
                                            <div class="card-body text-center">
                                                <i class="fas fa-chart-line fa-2x text-success mb-2"></i>
                                                <h6>Business Studies</h6>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="card mb-3">
                                            <div class="card-body text-center">
                                                <i class="fas fa-cogs fa-2x text-warning mb-2"></i>
                                                <h6>Engineering</h6>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <h3 class="mt-4">Our Values</h3>
                                <div class="row">
                                    <div class="col-md-6">
                                        <h6>Excellence</h6>
                                        <p class="small">Commitment to high academic standards and quality education.</p>
                                    </div>
                                    <div class="col-md-6">
                                        <h6>Innovation</h6>
                                        <p class="small">Embracing new technologies and teaching methodologies.</p>
                                    </div>
                                    <div class="col-md-6">
                                        <h6>Integrity</h6>
                                        <p class="small">Maintaining high ethical standards in all operations.</p>
                                    </div>
                                    <div class="col-md-6">
                                        <h6>Professionalism</h6>
                                        <p class="small">Preparing students for successful careers.</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <footer class="bg-dark text-white text-center py-3 mt-5">
        <div class="container">
            <p>&copy; 2025 HackBridge School. All rights reserved.</p>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>