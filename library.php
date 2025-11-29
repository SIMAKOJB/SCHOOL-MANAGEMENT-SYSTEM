<?php
require_once 'includes/auth.php';
redirectIfNotLoggedIn();

$pdo = getDB();
$user_id = $_SESSION['user_id'];
$role = $_SESSION['role'];
$full_name = $_SESSION['full_name'] ?? 'User';

$books = [];
$borrowed_books = [];
$categories = [];
$error = '';
$success = '';

// Define library actions based on role
$can_manage_library = in_array($role, ['admin', 'librarian']);

// Get books from database
try {
    $books_query = "
        SELECT b.*, bc.category_name, 
               COUNT(br.id) as total_borrowed,
               COUNT(CASE WHEN br.return_date IS NULL THEN 1 END) as currently_borrowed
        FROM books b
        LEFT JOIN book_categories bc ON b.category_id = bc.id
        LEFT JOIN book_loans br ON b.id = br.book_id
        GROUP BY b.id
        ORDER BY b.title
    ";
    
    // Apply filters if any
    $category_filter = $_GET['category'] ?? '';
    $search_query = $_GET['search'] ?? '';
    $availability_filter = $_GET['availability'] ?? '';
    
    $where_conditions = [];
    $params = [];
    
    if ($category_filter) {
        $where_conditions[] = "b.category_id = ?";
        $params[] = $category_filter;
    }
    
    if ($search_query) {
        $where_conditions[] = "(b.title LIKE ? OR b.author LIKE ? OR b.isbn LIKE ?)";
        $params[] = "%$search_query%";
        $params[] = "%$search_query%";
        $params[] = "%$search_query%";
    }
    
    if ($availability_filter === 'available') {
        $where_conditions[] = "b.copies_available > 0";
    } elseif ($availability_filter === 'unavailable') {
        $where_conditions[] = "b.copies_available <= 0";
    }
    
    if (!empty($where_conditions)) {
        $books_query = str_replace("GROUP BY b.id", "WHERE " . implode(" AND ", $where_conditions) . " GROUP BY b.id", $books_query);
    }
    
    $stmt = $pdo->prepare($books_query);
    $stmt->execute($params);
    $books = $stmt->fetchAll();
    
} catch (Exception $e) {
    $error = "Failed to load books: " . $e->getMessage();
}

// Get book categories
try {
    $categories_stmt = $pdo->query("SELECT * FROM book_categories ORDER BY category_name");
    $categories = $categories_stmt->fetchAll();
} catch (Exception $e) {
    // Continue without categories
}

// Get user's borrowed books
if ($role === 'student') {
    try {
        $borrowed_query = "
            SELECT bl.*, b.title, b.author, b.isbn, bc.category_name
            FROM book_loans bl
            JOIN books b ON bl.book_id = b.id
            LEFT JOIN book_categories bc ON b.category_id = bc.id
            WHERE bl.user_id = ? AND bl.return_date IS NULL
            ORDER BY bl.due_date
        ";
        $stmt = $pdo->prepare($borrowed_query);
        $stmt->execute([$user_id]);
        $borrowed_books = $stmt->fetchAll();
    } catch (Exception $e) {
        // Continue without borrowed books data
    }
}

// Handle book borrowing (students only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['borrow_book']) && $role === 'student') {
    $book_id = intval($_POST['book_id'] ?? 0);
    
    if ($book_id <= 0) {
        $error = "Invalid book selection.";
    } else {
        try {
            // Check if book is available
            $book_check = $pdo->prepare("SELECT copies_available FROM books WHERE id = ?");
            $book_check->execute([$book_id]);
            $book = $book_check->fetch();
            
            if (!$book) {
                $error = "Book not found.";
            } elseif ($book['copies_available'] <= 0) {
                $error = "This book is currently unavailable.";
            } else {
                // Check if user already has this book borrowed
                $existing_loan = $pdo->prepare("
                    SELECT id FROM book_loans 
                    WHERE user_id = ? AND book_id = ? AND return_date IS NULL
                ");
                $existing_loan->execute([$user_id, $book_id]);
                
                if ($existing_loan->fetch()) {
                    $error = "You have already borrowed this book.";
                } else {
                    // Check if user has reached borrowing limit (5 books)
                    $borrow_count = $pdo->prepare("
                        SELECT COUNT(*) as count FROM book_loans 
                        WHERE user_id = ? AND return_date IS NULL
                    ");
                    $borrow_count->execute([$user_id]);
                    $count = $borrow_count->fetch();
                    
                    if ($count['count'] >= 5) {
                        $error = "You have reached the maximum borrowing limit of 5 books.";
                    } else {
                        // Create loan record
                        $due_date = date('Y-m-d', strtotime('+14 days')); // 2 weeks loan period
                        $insert_stmt = $pdo->prepare("
                            INSERT INTO book_loans (book_id, user_id, borrow_date, due_date)
                            VALUES (?, ?, CURDATE(), ?)
                        ");
                        $insert_stmt->execute([$book_id, $user_id, $due_date]);
                        
                        // Update available copies
                        $update_stmt = $pdo->prepare("
                            UPDATE books SET copies_available = copies_available - 1 
                            WHERE id = ?
                        ");
                        $update_stmt->execute([$book_id]);
                        
                        // Log activity
                        $book_info = $pdo->prepare("SELECT title FROM books WHERE id = ?");
                        $book_info->execute([$book_id]);
                        $book_data = $book_info->fetch();
                        
                        $activity_stmt = $pdo->prepare("
                            INSERT INTO activities (description, user_id, activity_type) 
                            VALUES (?, ?, 'library')
                        ");
                        $activity_stmt->execute(["Book borrowed: {$book_data['title']}", $user_id]);
                        
                        $success = "Book borrowed successfully! Due date: " . date('M j, Y', strtotime($due_date));
                        
                        // Refresh data
                        header("Location: library.php");
                        exit();
                    }
                }
            }
        } catch (Exception $e) {
            $error = "Failed to borrow book: " . $e->getMessage();
        }
    }
}

// Handle book return (students and library staff)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['return_book']) && ($role === 'student' || $can_manage_library)) {
    $loan_id = intval($_POST['loan_id'] ?? 0);
    
    if ($loan_id <= 0) {
        $error = "Invalid loan selection.";
    } else {
        try {
            // Check if user has permission to return this book
            $loan_check = $pdo->prepare("
                SELECT bl.*, b.title 
                FROM book_loans bl 
                JOIN books b ON bl.book_id = b.id 
                WHERE bl.id = ?
            ");
            $loan_check->execute([$loan_id]);
            $loan = $loan_check->fetch();
            
            if (!$loan) {
                $error = "Loan record not found.";
            } elseif ($role === 'student' && $loan['user_id'] != $user_id) {
                $error = "You can only return books that you borrowed.";
            } else {
                // Update loan record
                $return_stmt = $pdo->prepare("
                    UPDATE book_loans 
                    SET return_date = CURDATE() 
                    WHERE id = ?
                ");
                $return_stmt->execute([$loan_id]);
                
                // Update available copies
                $update_stmt = $pdo->prepare("
                    UPDATE books SET copies_available = copies_available + 1 
                    WHERE id = ?
                ");
                $update_stmt->execute([$loan['book_id']]);
                
                // Log activity
                $user_info = $pdo->prepare("SELECT full_name FROM users WHERE id = ?");
                $user_info->execute([$loan['user_id']]);
                $user_data = $user_info->fetch();
                
                $activity_stmt = $pdo->prepare("
                    INSERT INTO activities (description, user_id, activity_type) 
                    VALUES (?, ?, 'library')
                ");
                $activity_stmt->execute(["Book returned: {$loan['title']} by {$user_data['full_name']}", $user_id]);
                
                $success = "Book returned successfully!";
                
                // Refresh data
                header("Location: library.php");
                exit();
            }
        } catch (Exception $e) {
            $error = "Failed to return book: " . $e->getMessage();
        }
    }
}

// Handle adding new book (library staff only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_book']) && $can_manage_library) {
    $title = trim($_POST['title'] ?? '');
    $author = trim($_POST['author'] ?? '');
    $isbn = trim($_POST['isbn'] ?? '');
    $category_id = intval($_POST['category_id'] ?? 0);
    $total_copies = intval($_POST['total_copies'] ?? 1);
    $description = trim($_POST['description'] ?? '');
    $publisher = trim($_POST['publisher'] ?? '');
    $publication_year = intval($_POST['publication_year'] ?? date('Y'));
    
    if (empty($title) || empty($author)) {
        $error = "Title and author are required.";
    } elseif ($total_copies < 1) {
        $error = "Total copies must be at least 1.";
    } else {
        try {
            // Check if ISBN already exists
            if (!empty($isbn)) {
                $isbn_check = $pdo->prepare("SELECT id FROM books WHERE isbn = ?");
                $isbn_check->execute([$isbn]);
                if ($isbn_check->fetch()) {
                    $error = "A book with this ISBN already exists.";
                }
            }
            
            if (empty($error)) {
                $insert_stmt = $pdo->prepare("
                    INSERT INTO books (title, author, isbn, category_id, total_copies, copies_available, description, publisher, publication_year)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $insert_stmt->execute([
                    $title, $author, $isbn, $category_id, $total_copies, $total_copies, 
                    $description, $publisher, $publication_year
                ]);
                
                // Log activity
                $activity_stmt = $pdo->prepare("
                    INSERT INTO activities (description, user_id, activity_type) 
                    VALUES (?, ?, 'library')
                ");
                $activity_stmt->execute(["New book added: $title by $author", $user_id]);
                
                $success = "Book added successfully!";
                
                // Refresh data
                header("Location: library.php");
                exit();
            }
        } catch (Exception $e) {
            $error = "Failed to add book: " . $e->getMessage();
        }
    }
}

// Calculate library statistics
$total_books = count($books);
$available_books = array_sum(array_column($books, 'copies_available'));
$borrowed_books_count = $total_books - $available_books;
$categories_count = count(array_unique(array_column($books, 'category_id')));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Library - HackBridge School</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary: #2c3e50;
            --secondary: #3498db;
            --success: #27ae60;
            --warning: #f39c12;
            --danger: #e74c3c;
        }
        
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            padding-top: 20px;
        }
        
        .library-container {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            margin: 20px;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }
        
        .library-header {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
            padding: 2rem 0;
            margin-bottom: 2rem;
        }
        
        .book-card {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
            border: none;
            transition: transform 0.3s;
            height: 100%;
        }
        
        .book-card:hover {
            transform: translateY(-5px);
        }
        
        .book-cover {
            width: 100%;
            height: 200px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 3rem;
            margin-bottom: 1rem;
        }
        
        .availability-badge {
            padding: 0.3rem 0.8rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        
        .available { background: var(--success); color: white; }
        .unavailable { background: var(--danger); color: white; }
        
        .category-badge {
            background: var(--primary);
            color: white;
            padding: 0.3rem 0.8rem;
            border-radius: 15px;
            font-size: 0.8rem;
        }
        
        .nav-tabs .nav-link {
            color: var(--primary);
            font-weight: 500;
            border: none;
            padding: 1rem 1.5rem;
        }
        
        .nav-tabs .nav-link.active {
            color: var(--secondary);
            border-bottom: 3px solid var(--secondary);
            background: transparent;
        }
        
        .navbar-custom {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
        }
        
        .stats-card {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            text-align: center;
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
            border: none;
        }
        
        .user-welcome {
            background: rgba(255, 255, 255, 0.1);
            padding: 0.5rem 1rem;
            border-radius: 10px;
            margin-left: 1rem;
        }
        
        .empty-state {
            text-align: center;
            padding: 3rem 1rem;
            color: #6c757d;
        }
        
        .borrowed-book {
            border-left: 4px solid var(--warning);
        }
        
        .overdue-book {
            border-left: 4px solid var(--danger);
        }
        
        .search-box {
            background: white;
            border-radius: 10px;
            padding: 1rem;
            margin-bottom: 1rem;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
    </style>
</head>
<body>
    <!-- Navigation Header -->
    <nav class="navbar navbar-expand-lg navbar-dark navbar-custom">
        <div class="container">
            <a class="navbar-brand" href="dashboard.php">
                <i class="fas fa-graduation-cap me-2"></i>
                HackBridge School
            </a>
            <div class="navbar-nav ms-auto">
                <span class="user-welcome text-light">
                    <i class="fas fa-user me-1"></i>
                    <?php echo htmlspecialchars($full_name); ?> (<?php echo ucfirst($role); ?>)
                </span>
                <a class="nav-link" href="dashboard.php">
                    <i class="fas fa-tachometer-alt me-1"></i>Dashboard
                </a>
                <?php if ($role === 'admin'): ?>
                    <a class="nav-link" href="admin_dashboard.php">
                        <i class="fas fa-cog me-1"></i>Admin
                    </a>
                <?php endif; ?>
                <a class="nav-link" href="courses.php">
                    <i class="fas fa-book me-1"></i>Courses
                </a>
                <a class="nav-link" href="materials.php">
                    <i class="fas fa-file-alt me-1"></i>Materials
                </a>
                <a class="nav-link" href="assignments.php">
                    <i class="fas fa-tasks me-1"></i>Assignments
                </a>
                <a class="nav-link" href="results.php">
                    <i class="fas fa-chart-bar me-1"></i>Results
                </a>
                <a class="nav-link active" href="library.php">
                    <i class="fas fa-book-reader me-1"></i>Library
                </a>
                <a class="nav-link" href="settings.php">
                    <i class="fas fa-sliders-h me-1"></i>Settings
                </a>
                <a class="nav-link" href="logout.php">
                    <i class="fas fa-sign-out-alt me-1"></i>Logout
                </a>
            </div>
        </div>
    </nav>
    
    <div class="library-container">
        <div class="library-header">
            <div class="container">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h1 class="h2 mb-2">
                            <i class="fas fa-book-reader me-2"></i>
                            School Library
                        </h1>
                        <p class="mb-0">
                            Explore our collection of books and manage your borrowings
                        </p>
                    </div>
                    <div class="col-md-4 text-md-end">
                        <span class="badge bg-light text-dark">
                            <i class="fas fa-book me-1"></i>
                            <?php echo $total_books; ?> Books
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <div class="container">
            <!-- Alert Messages -->
            <?php if ($success): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle me-2"></i>
                    <?php echo htmlspecialchars($success); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-circle me-2"></i>
                    <?php echo htmlspecialchars($error); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <!-- Search and Filters -->
            <div class="search-box">
                <form method="GET" action="" class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Search Books</label>
                        <input type="text" class="form-control" name="search" 
                               value="<?php echo htmlspecialchars($search_query); ?>" 
                               placeholder="Search by title, author, or ISBN...">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Category</label>
                        <select class="form-select" name="category">
                            <option value="">All Categories</option>
                            <?php foreach ($categories as $category): ?>
                                <option value="<?php echo $category['id']; ?>" 
                                    <?php echo $category_filter == $category['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($category['category_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Availability</label>
                        <select class="form-select" name="availability">
                            <option value="">All Books</option>
                            <option value="available" <?php echo $availability_filter == 'available' ? 'selected' : ''; ?>>Available Only</option>
                            <option value="unavailable" <?php echo $availability_filter == 'unavailable' ? 'selected' : ''; ?>>Unavailable Only</option>
                        </select>
                    </div>
                    <div class="col-md-2 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary w-100 me-2">
                            <i class="fas fa-search me-2"></i>Search
                        </button>
                        <a href="library.php" class="btn btn-outline-secondary">
                            <i class="fas fa-times"></i>
                        </a>
                    </div>
                </form>
            </div>

            <!-- Library Statistics -->
            <div class="row mb-4">
                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="stats-card">
                        <i class="fas fa-book fa-2x text-primary mb-2"></i>
                        <h4><?php echo $total_books; ?></h4>
                        <p class="mb-0">Total Books</p>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="stats-card">
                        <i class="fas fa-check-circle fa-2x text-success mb-2"></i>
                        <h4><?php echo $available_books; ?></h4>
                        <p class="mb-0">Available Now</p>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="stats-card">
                        <i class="fas fa-users fa-2x text-info mb-2"></i>
                        <h4><?php echo $borrowed_books_count; ?></h4>
                        <p class="mb-0">Currently Borrowed</p>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="stats-card">
                        <i class="fas fa-tags fa-2x text-warning mb-2"></i>
                        <h4><?php echo $categories_count; ?></h4>
                        <p class="mb-0">Categories</p>
                    </div>
                </div>
            </div>

            <ul class="nav nav-tabs mb-4" id="libraryTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="catalog-tab" data-bs-toggle="tab" data-bs-target="#catalog" type="button" role="tab">
                        <i class="fas fa-book me-2"></i>Book Catalog
                    </button>
                </li>
                <?php if ($role === 'student'): ?>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="mybooks-tab" data-bs-toggle="tab" data-bs-target="#mybooks" type="button" role="tab">
                        <i class="fas fa-clipboard-list me-2"></i>My Books
                        <?php if (count($borrowed_books) > 0): ?>
                            <span class="badge bg-danger ms-1"><?php echo count($borrowed_books); ?></span>
                        <?php endif; ?>
                    </button>
                </li>
                <?php endif; ?>
                <?php if ($can_manage_library): ?>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="manage-tab" data-bs-toggle="tab" data-bs-target="#manage" type="button" role="tab">
                        <i class="fas fa-plus me-2"></i>Add Book
                    </button>
                </li>
                <?php endif; ?>
            </ul>

            <div class="tab-content" id="libraryTabsContent">
                <!-- Book Catalog Tab -->
                <div class="tab-pane fade show active" id="catalog" role="tabpanel">
                    <?php if (empty($books)): ?>
                        <div class="empty-state">
                            <i class="fas fa-book fa-4x text-muted mb-3"></i>
                            <h4 class="text-muted">No Books Found</h4>
                            <p class="text-muted">No books match your search criteria.</p>
                            <?php if ($can_manage_library): ?>
                                <a href="#manage" class="btn btn-primary" data-bs-toggle="tab">
                                    <i class="fas fa-plus me-2"></i>Add First Book
                                </a>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="row">
                            <?php foreach ($books as $book): 
                                $is_available = $book['copies_available'] > 0;
                                $cover_color = $is_available ? 'bg-success' : 'bg-secondary';
                            ?>
                                <div class="col-lg-4 col-md-6 mb-4">
                                    <div class="book-card">
                                        <div class="book-cover <?php echo $cover_color; ?>">
                                            <i class="fas fa-book"></i>
                                        </div>
                                        
                                        <div class="d-flex justify-content-between align-items-start mb-2">
                                            <h5 class="mb-0"><?php echo htmlspecialchars($book['title']); ?></h5>
                                            <span class="availability-badge <?php echo $is_available ? 'available' : 'unavailable'; ?>">
                                                <?php echo $is_available ? 'Available' : 'Unavailable'; ?>
                                            </span>
                                        </div>
                                        
                                        <p class="text-muted mb-2">
                                            <i class="fas fa-user me-1"></i>
                                            <?php echo htmlspecialchars($book['author']); ?>
                                        </p>
                                        
                                        <?php if (!empty($book['category_name'])): ?>
                                            <span class="category-badge mb-2 d-inline-block">
                                                <?php echo htmlspecialchars($book['category_name']); ?>
                                            </span>
                                        <?php endif; ?>
                                        
                                        <?php if (!empty($book['isbn'])): ?>
                                            <p class="small text-muted mb-2">
                                                <strong>ISBN:</strong> <?php echo htmlspecialchars($book['isbn']); ?>
                                            </p>
                                        <?php endif; ?>
                                        
                                        <?php if (!empty($book['description'])): ?>
                                            <p class="small text-muted mb-3">
                                                <?php echo htmlspecialchars(substr($book['description'], 0, 100)); ?>
                                                <?php echo strlen($book['description']) > 100 ? '...' : ''; ?>
                                            </p>
                                        <?php endif; ?>
                                        
                                        <div class="d-flex justify-content-between align-items-center">
                                            <small class="text-muted">
                                                <i class="fas fa-copy me-1"></i>
                                                <?php echo $book['copies_available']; ?> of <?php echo $book['total_copies']; ?> available
                                            </small>
                                            <div>
                                                <?php if ($role === 'student' && $is_available): ?>
                                                    <form method="POST" action="" class="d-inline">
                                                        <input type="hidden" name="book_id" value="<?php echo $book['id']; ?>">
                                                        <button type="submit" name="borrow_book" class="btn btn-success btn-sm">
                                                            <i class="fas fa-plus me-1"></i>Borrow
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                                <button class="btn btn-outline-primary btn-sm" 
                                                        data-bs-toggle="modal" 
                                                        data-bs-target="#bookDetailsModal"
                                                        data-book-title="<?php echo htmlspecialchars($book['title']); ?>"
                                                        data-book-author="<?php echo htmlspecialchars($book['author']); ?>"
                                                        data-book-isbn="<?php echo htmlspecialchars($book['isbn'] ?? 'N/A'); ?>"
                                                        data-book-category="<?php echo htmlspecialchars($book['category_name'] ?? 'Uncategorized'); ?>"
                                                        data-book-publisher="<?php echo htmlspecialchars($book['publisher'] ?? 'N/A'); ?>"
                                                        data-book-year="<?php echo htmlspecialchars($book['publication_year'] ?? 'N/A'); ?>"
                                                        data-book-description="<?php echo htmlspecialchars($book['description'] ?? 'No description available.'); ?>"
                                                        data-book-available="<?php echo $book['copies_available']; ?>"
                                                        data-book-total="<?php echo $book['total_copies']; ?>">
                                                    <i class="fas fa-info-circle me-1"></i>Details
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- My Books Tab (Students Only) -->
                <?php if ($role === 'student'): ?>
                <div class="tab-pane fade" id="mybooks" role="tabpanel">
                    <?php if (empty($borrowed_books)): ?>
                        <div class="empty-state">
                            <i class="fas fa-clipboard-list fa-4x text-muted mb-3"></i>
                            <h4 class="text-muted">No Borrowed Books</h4>
                            <p class="text-muted">You haven't borrowed any books yet. Browse the catalog to find interesting books!</p>
                            <a href="#catalog" class="btn btn-primary" data-bs-toggle="tab">
                                <i class="fas fa-book me-2"></i>Browse Catalog
                            </a>
                        </div>
                    <?php else: ?>
                        <div class="row">
                            <?php foreach ($borrowed_books as $loan): 
                                $due_date = new DateTime($loan['due_date']);
                                $now = new DateTime();
                                $is_overdue = $due_date < $now;
                                $card_class = $is_overdue ? 'overdue-book' : 'borrowed-book';
                            ?>
                                <div class="col-lg-6 mb-4">
                                    <div class="book-card <?php echo $card_class; ?>">
                                        <div class="d-flex justify-content-between align-items-start mb-3">
                                            <h5 class="mb-0"><?php echo htmlspecialchars($loan['title']); ?></h5>
                                            <?php if ($is_overdue): ?>
                                                <span class="badge bg-danger">Overdue</span>
                                            <?php endif; ?>
                                        </div>
                                        
                                        <p class="text-muted mb-2">
                                            <i class="fas fa-user me-1"></i>
                                            <?php echo htmlspecialchars($loan['author']); ?>
                                        </p>
                                        
                                        <?php if (!empty($loan['category_name'])): ?>
                                            <span class="category-badge mb-3 d-inline-block">
                                                <?php echo htmlspecialchars($loan['category_name']); ?>
                                            </span>
                                        <?php endif; ?>
                                        
                                        <div class="mb-3">
                                            <div class="row">
                                                <div class="col-6">
                                                    <small class="text-muted">
                                                        <strong>Borrowed:</strong><br>
                                                        <?php echo date('M j, Y', strtotime($loan['borrow_date'])); ?>
                                                    </small>
                                                </div>
                                                <div class="col-6">
                                                    <small class="text-muted <?php echo $is_overdue ? 'text-danger' : ''; ?>">
                                                        <strong>Due Date:</strong><br>
                                                        <?php echo date('M j, Y', strtotime($loan['due_date'])); ?>
                                                    </small>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <?php if ($is_overdue): ?>
                                            <div class="alert alert-warning mb-3">
                                                <i class="fas fa-exclamation-triangle me-2"></i>
                                                This book is overdue. Please return it as soon as possible.
                                            </div>
                                        <?php endif; ?>
                                        
                                        <div class="d-flex justify-content-between align-items-center">
                                            <small class="text-muted">
                                                Days <?php echo $is_overdue ? 'overdue' : 'remaining' ?>: 
                                                <strong><?php echo abs($now->diff($due_date)->days); ?></strong>
                                            </small>
                                            <form method="POST" action="" class="d-inline">
                                                <input type="hidden" name="loan_id" value="<?php echo $loan['id']; ?>">
                                                <button type="submit" name="return_book" class="btn btn-primary btn-sm">
                                                    <i class="fas fa-undo me-1"></i>Return Book
                                                </button>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        
                        <!-- Borrowing Summary -->
                        <div class="card mt-4">
                            <div class="card-body">
                                <h5 class="card-title">
                                    <i class="fas fa-chart-bar me-2"></i>Borrowing Summary
                                </h5>
                                <div class="row">
                                    <div class="col-md-4">
                                        <strong>Total Borrowed:</strong> <?php echo count($borrowed_books); ?>
                                    </div>
                                    <div class="col-md-4">
                                        <strong>Overdue Books:</strong> 
                                        <span class="text-danger">
                                            <?php echo count(array_filter($borrowed_books, fn($loan) => (new DateTime($loan['due_date'])) < new DateTime())); ?>
                                        </span>
                                    </div>
                                    <div class="col-md-4">
                                        <strong>Remaining Limit:</strong> 
                                        <?php echo 5 - count($borrowed_books); ?> books
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <!-- Add Book Tab (Library Staff Only) -->
                <?php if ($can_manage_library): ?>
                <div class="tab-pane fade" id="manage" role="tabpanel">
                    <div class="card">
                        <div class="card-body">
                            <h4 class="mb-4"><i class="fas fa-plus-circle me-2"></i>Add New Book</h4>
                            <form method="POST" action="">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Title</label>
                                        <input type="text" class="form-control" name="title" 
                                               placeholder="Enter book title" required>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Author</label>
                                        <input type="text" class="form-control" name="author" 
                                               placeholder="Enter author name" required>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">ISBN (Optional)</label>
                                        <input type="text" class="form-control" name="isbn" 
                                               placeholder="Enter ISBN number">
                                    </div>
                                                                        <div class="col-md-6 mb-3">
                                        <label class="form-label">Category</label>
                                        <select class="form-select" name="category_id" required>
                                            <option value="">Select Category</option>
                                            <?php foreach ($categories as $category): ?>
                                                <option value="<?php echo $category['id']; ?>">
                                                    <?php echo htmlspecialchars($category['category_name']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Publisher (Optional)</label>
                                        <input type="text" class="form-control" name="publisher" 
                                               placeholder="Enter publisher name">
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Publication Year</label>
                                        <input type="number" class="form-control" name="publication_year" 
                                               min="1900" max="<?php echo date('Y'); ?>" 
                                               value="<?php echo date('Y'); ?>" 
                                               placeholder="Enter publication year">
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Total Copies</label>
                                        <input type="number" class="form-control" name="total_copies" 
                                               min="1" value="1" required>
                                    </div>
                                    <div class="col-12 mb-3">
                                        <label class="form-label">Description (Optional)</label>
                                        <textarea class="form-control" name="description" rows="4" 
                                                  placeholder="Enter book description..."></textarea>
                                    </div>
                                    <div class="col-12">
                                        <button type="submit" name="add_book" class="btn btn-primary">
                                            <i class="fas fa-plus me-2"></i>Add Book to Library
                                        </button>
                                        <button type="reset" class="btn btn-outline-secondary">
                                            <i class="fas fa-undo me-2"></i>Reset Form
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Book Details Modal -->
    <div class="modal fade" id="bookDetailsModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="bookDetailsTitle">Book Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-4 text-center">
                            <div class="book-cover bg-primary mb-3 mx-auto" style="width: 150px; height: 200px;">
                                <i class="fas fa-book fa-2x"></i>
                            </div>
                            <div id="bookAvailability" class="mb-3"></div>
                        </div>
                        <div class="col-md-8">
                            <table class="table table-borderless">
                                <tr>
                                    <th width="30%">Title:</th>
                                    <td id="bookDetailTitle"></td>
                                </tr>
                                <tr>
                                    <th>Author:</th>
                                    <td id="bookDetailAuthor"></td>
                                </tr>
                                <tr>
                                    <th>ISBN:</th>
                                    <td id="bookDetailIsbn"></td>
                                </tr>
                                <tr>
                                    <th>Category:</th>
                                    <td id="bookDetailCategory"></td>
                                </tr>
                                <tr>
                                    <th>Publisher:</th>
                                    <td id="bookDetailPublisher"></td>
                                </tr>
                                <tr>
                                    <th>Publication Year:</th>
                                    <td id="bookDetailYear"></td>
                                </tr>
                                <tr>
                                    <th>Copies:</th>
                                    <td id="bookDetailCopies"></td>
                                </tr>
                                <tr>
                                    <th>Description:</th>
                                    <td id="bookDetailDescription"></td>
                                </tr>
                            </table>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Book Details Modal functionality
        document.addEventListener('DOMContentLoaded', function() {
            const bookDetailsModal = document.getElementById('bookDetailsModal');
            if (bookDetailsModal) {
                bookDetailsModal.addEventListener('show.bs.modal', function(event) {
                    const button = event.relatedTarget;
                    
                    // Extract book data from button attributes
                    const title = button.getAttribute('data-book-title');
                    const author = button.getAttribute('data-book-author');
                    const isbn = button.getAttribute('data-book-isbn');
                    const category = button.getAttribute('data-book-category');
                    const publisher = button.getAttribute('data-book-publisher');
                    const year = button.getAttribute('data-book-year');
                    const description = button.getAttribute('data-book-description');
                    const available = button.getAttribute('data-book-available');
                    const total = button.getAttribute('data-book-total');
                    
                    // Update modal content
                    document.getElementById('bookDetailsTitle').textContent = title;
                    document.getElementById('bookDetailTitle').textContent = title;
                    document.getElementById('bookDetailAuthor').textContent = author;
                    document.getElementById('bookDetailIsbn').textContent = isbn;
                    document.getElementById('bookDetailCategory').textContent = category;
                    document.getElementById('bookDetailPublisher').textContent = publisher;
                    document.getElementById('bookDetailYear').textContent = year;
                    document.getElementById('bookDetailDescription').textContent = description;
                    document.getElementById('bookDetailCopies').textContent = 
                        `${available} available out of ${total} total copies`;
                    
                    // Update availability badge
                    const availabilityDiv = document.getElementById('bookAvailability');
                    if (available > 0) {
                        availabilityDiv.innerHTML = 
                            '<span class="badge available">Available for Borrowing</span>';
                    } else {
                        availabilityDiv.innerHTML = 
                            '<span class="badge unavailable">Currently Unavailable</span>';
                    }
                });
            }
            
            // Auto-dismiss alerts after 5 seconds
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                setTimeout(() => {
                    if (alert) {
                        const bsAlert = new bootstrap.Alert(alert);
                        bsAlert.close();
                    }
                }, 5000);
            });
        });
    </script>
</body>
</html>