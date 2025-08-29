<?php
// Database configuration
define('DB_HOST', 'localhost');
define('DB_NAME', 'lms_db');
define('DB_USER', 'root');
define('DB_PASS', '');

// Create database connection
try {
    $pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME, DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

// Initialize database tables
function initializeDatabase($pdo) {
    // Users table
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(50) UNIQUE NOT NULL,
        password VARCHAR(255) NOT NULL,
        name VARCHAR(100) NOT NULL,
        email VARCHAR(100) NOT NULL,
        role ENUM('student', 'instructor', 'admin') DEFAULT 'student',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
    
    // Courses table
    $pdo->exec("CREATE TABLE IF NOT EXISTS courses (
        id INT AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(255) NOT NULL,
        description TEXT,
        instructor_id INT,
        duration VARCHAR(50),
        lessons INT DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (instructor_id) REFERENCES users(id)
    )");
    
    // Enrollments table
    $pdo->exec("CREATE TABLE IF NOT EXISTS enrollments (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT,
        course_id INT,
        progress INT DEFAULT 0,
        enrolled_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY unique_enrollment (user_id, course_id),
        FOREIGN KEY (user_id) REFERENCES users(id),
        FOREIGN KEY (course_id) REFERENCES courses(id)
    )");
    
    // Lessons table
    $pdo->exec("CREATE TABLE IF NOT EXISTS lessons (
        id INT AUTO_INCREMENT PRIMARY KEY,
        course_id INT,
        title VARCHAR(255) NOT NULL,
        content TEXT,
        order_index INT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (course_id) REFERENCES courses(id)
    )");
    
    // Lesson progress table
    $pdo->exec("CREATE TABLE IF NOT EXISTS lesson_progress (
        id INT AUTO_INCREMENT PRIMARY KEY,
        enrollment_id INT,
        lesson_id INT,
        completed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY unique_lesson_progress (enrollment_id, lesson_id),
        FOREIGN KEY (enrollment_id) REFERENCES enrollments(id),
        FOREIGN KEY (lesson_id) REFERENCES lessons(id)
    )");
    
    // Insert default admin user if not exists
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE username = 'admin'");
    $stmt->execute();
    if ($stmt->fetchColumn() == 0) {
        $hashedPassword = password_hash('admin123', PASSWORD_DEFAULT);
        $pdo->prepare("INSERT INTO users (username, password, name, email, role) 
                      VALUES ('admin', ?, 'Administrator', 'admin@lms.com', 'admin')")
            ->execute([$hashedPassword]);
    }
    
    // Insert default student user if not exists
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE username = 'student'");
    $stmt->execute();
    if ($stmt->fetchColumn() == 0) {
        $hashedPassword = password_hash('password', PASSWORD_DEFAULT);
        $pdo->prepare("INSERT INTO users (username, password, name, email) 
                      VALUES ('student', ?, 'John Doe', 'student@lms.com')")
            ->execute([$hashedPassword]);
    }
    
    // Insert sample courses if none exist
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM courses");
    $stmt->execute();
    if ($stmt->fetchColumn() == 0) {
        // Get admin ID
        $stmt = $pdo->prepare("SELECT id FROM users WHERE username = 'admin'");
        $stmt->execute();
        $adminId = $stmt->fetchColumn();
        
        // Insert sample courses
        $sampleCourses = [
            ['title' => 'Advanced Web Development', 'description' => 'Learn HTML, CSS, JavaScript, and React', 'duration' => '6 weeks', 'lessons' => 12],
            ['title' => 'Database Management', 'description' => 'SQL, MongoDB, Data Modeling', 'duration' => '4 weeks', 'lessons' => 8],
            ['title' => 'Cybersecurity Fundamentals', 'description' => 'Security Principles, Threat Detection', 'duration' => '5 weeks', 'lessons' => 10],
            ['title' => 'Machine Learning Basics', 'description' => 'Algorithms, Data Preprocessing, Models', 'duration' => '8 weeks', 'lessons' => 14],
            ['title' => 'Project Management', 'description' => 'Agile, Scrum, Team Management', 'duration' => '5 weeks', 'lessons' => 9],
            ['title' => 'Digital Marketing', 'description' => 'SEO, Social Media, Content Strategy', 'duration' => '4 weeks', 'lessons' => 7]
        ];
        
        foreach ($sampleCourses as $course) {
            $pdo->prepare("INSERT INTO courses (title, description, instructor_id, duration, lessons) 
                          VALUES (?, ?, ?, ?, ?)")
                ->execute([$course['title'], $course['description'], $adminId, $course['duration'], $course['lessons']]);
        }
    }
}

// Initialize the database
initializeDatabase($pdo);

// Start session
session_start();

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['login'])) {
        handleLogin($pdo);
    } elseif (isset($_POST['register'])) {
        handleRegistration($pdo);
    } elseif (isset($_POST['enroll'])) {
        handleEnrollment($pdo);
    } elseif (isset($_POST['complete_lesson'])) {
        handleLessonCompletion($pdo);
    }
}

// Handle GET requests
if (isset($_GET['action'])) {
    if ($_GET['action'] === 'logout') {
        handleLogout();
    } elseif ($_GET['action'] === 'enroll' && isset($_GET['course_id'])) {
        handleEnrollmentGet($pdo);
    } elseif ($_GET['action'] === 'complete_lesson' && isset($_GET['lesson_id'])) {
        handleLessonCompletionGet($pdo);
    }
}

function handleLogin($pdo) {
    global $error;
    
    $username = $_POST['username'];
    $password = $_POST['password'];
    
    try {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = :username");
        $stmt->execute(['username' => $username]);
        $user = $stmt->fetch();
        
        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['user'] = [
                'id' => $user['id'],
                'name' => $user['name'],
                'username' => $user['username'],
                'email' => $user['email'],
                'role' => $user['role']
            ];
            header("Location: " . $_SERVER['PHP_SELF']);
            exit();
        } else {
            $error = "Invalid username or password";
        }
    } catch (PDOException $e) {
        $error = "Database error: " . $e->getMessage();
    }
}

function handleRegistration($pdo) {
    global $error, $success;
    
    $name = $_POST['name'];
    $username = $_POST['username'];
    $email = $_POST['email'];
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    
    if ($password !== $confirm_password) {
        $error = "Passwords do not match";
        return;
    }
    
    try {
        // Check if username already exists
        $stmt = $pdo->prepare("SELECT id FROM users WHERE username = :username");
        $stmt->execute(['username' => $username]);
        if ($stmt->fetch()) {
            $error = "Username already exists";
            return;
        }
        
        // Check if email already exists
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = :email");
        $stmt->execute(['email' => $email]);
        if ($stmt->fetch()) {
            $error = "Email already exists";
            return;
        }
        
        // Insert new user
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("INSERT INTO users (name, username, email, password) VALUES (:name, :username, :email, :password)");
        $stmt->execute([
            'name' => $name,
            'username' => $username,
            'email' => $email,
            'password' => $hashed_password
        ]);
        
        $success = "Registration successful! You can now login.";
    } catch (PDOException $e) {
        $error = "Database error: " . $e->getMessage();
    }
}

function handleEnrollment($pdo) {
    if (!isset($_SESSION['user'])) return;
    
    $user_id = $_SESSION['user']['id'];
    $course_id = $_POST['course_id'];
    
    try {
        $stmt = $pdo->prepare("INSERT INTO enrollments (user_id, course_id) VALUES (:user_id, :course_id)");
        $stmt->execute(['user_id' => $user_id, 'course_id' => $course_id]);
        
        header("Location: " . $_SERVER['PHP_SELF'] . "?page=course&id=" . $course_id);
        exit();
    } catch (PDOException $e) {
        // If it's a duplicate entry error, ignore it
        if ($e->getCode() !== '23000') {
            $error = "Database error: " . $e->getMessage();
        }
    }
}

function handleEnrollmentGet($pdo) {
    if (!isset($_SESSION['user'])) return;
    
    $user_id = $_SESSION['user']['id'];
    $course_id = $_GET['course_id'];
    
    try {
        $stmt = $pdo->prepare("INSERT INTO enrollments (user_id, course_id) VALUES (:user_id, :course_id)");
        $stmt->execute(['user_id' => $user_id, 'course_id' => $course_id]);
        
        header("Location: " . $_SERVER['PHP_SELF'] . "?page=course&id=" . $course_id);
        exit();
    } catch (PDOException $e) {
        // If it's a duplicate entry error, ignore it
        if ($e->getCode() !== '23000') {
            $error = "Database error: " . $e->getMessage();
        }
    }
}

function handleLessonCompletion($pdo) {
    if (!isset($_SESSION['user'])) return;
    
    $user_id = $_SESSION['user']['id'];
    $lesson_id = $_POST['lesson_id'];
    
    try {
        // Get enrollment ID
        $stmt = $pdo->prepare("
            SELECT e.id 
            FROM enrollments e 
            JOIN lessons l ON e.course_id = l.course_id 
            WHERE e.user_id = :user_id AND l.id = :lesson_id
        ");
        $stmt->execute(['user_id' => $user_id, 'lesson_id' => $lesson_id]);
        $enrollment = $stmt->fetch();
        
        if ($enrollment) {
            // Record lesson completion
            $stmt = $pdo->prepare("INSERT INTO lesson_progress (enrollment_id, lesson_id) VALUES (:enrollment_id, :lesson_id)");
            $stmt->execute(['enrollment_id' => $enrollment['id'], 'lesson_id' => $lesson_id]);
            
            // Update overall progress
            updateCourseProgress($pdo, $enrollment['id']);
        }
        
        header("Location: " . $_SERVER['HTTP_REFERER']);
        exit();
    } catch (PDOException $e) {
        // If it's a duplicate entry error, ignore it
        if ($e->getCode() !== '23000') {
            $error = "Database error: " . $e->getMessage();
        }
    }
}

function handleLessonCompletionGet($pdo) {
    if (!isset($_SESSION['user'])) return;
    
    $user_id = $_SESSION['user']['id'];
    $lesson_id = $_GET['lesson_id'];
    
    try {
        // Get enrollment ID
        $stmt = $pdo->prepare("
            SELECT e.id 
            FROM enrollments e 
            JOIN lessons l ON e.course_id = l.course_id 
            WHERE e.user_id = :user_id AND l.id = :lesson_id
        ");
        $stmt->execute(['user_id' => $user_id, 'lesson_id' => $lesson_id]);
        $enrollment = $stmt->fetch();
        
        if ($enrollment) {
            // Record lesson completion
            $stmt = $pdo->prepare("INSERT INTO lesson_progress (enrollment_id, lesson_id) VALUES (:enrollment_id, :lesson_id)");
            $stmt->execute(['enrollment_id' => $enrollment['id'], 'lesson_id' => $lesson_id]);
            
            // Update overall progress
            updateCourseProgress($pdo, $enrollment['id']);
        }
        
        header("Location: " . $_SERVER['HTTP_REFERER']);
        exit();
    } catch (PDOException $e) {
        // If it's a duplicate entry error, ignore it
        if ($e->getCode() !== '23000') {
            $error = "Database error: " . $e->getMessage();
        }
    }
}

function updateCourseProgress($pdo, $enrollment_id) {
    try {
        // Get total lessons in course
        $stmt = $pdo->prepare("
            SELECT COUNT(l.id) as total_lessons
            FROM lessons l
            JOIN enrollments e ON l.course_id = e.course_id
            WHERE e.id = :enrollment_id
        ");
        $stmt->execute(['enrollment_id' => $enrollment_id]);
        $total_lessons = $stmt->fetch()['total_lessons'];
        
        if ($total_lessons > 0) {
            // Get completed lessons
            $stmt = $pdo->prepare("
                SELECT COUNT(lp.id) as completed_lessons
                FROM lesson_progress lp
                JOIN lessons l ON lp.lesson_id = l.id
                JOIN enrollments e ON lp.enrollment_id = e.id
                WHERE e.id = :enrollment_id
            ");
            $stmt->execute(['enrollment_id' => $enrollment_id]);
            $completed_lessons = $stmt->fetch()['completed_lessons'];
            
            // Calculate progress percentage
            $progress = round(($completed_lessons / $total_lessons) * 100);
            
            // Update enrollment progress
            $stmt = $pdo->prepare("UPDATE enrollments SET progress = :progress WHERE id = :enrollment_id");
            $stmt->execute(['progress' => $progress, 'enrollment_id' => $enrollment_id]);
        }
    } catch (PDOException $e) {
        // Silently fail for now
    }
}

function handleLogout() {
    session_destroy();
    header("Location: " . $_SERVER['PHP_SELF']);
    exit();
}

function getCourses($pdo) {
    try {
        $stmt = $pdo->query("
            SELECT c.*, u.name as instructor_name 
            FROM courses c 
            LEFT JOIN users u ON c.instructor_id = u.id 
            ORDER BY c.created_at DESC
        ");
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}

function getEnrolledCourses($pdo, $user_id) {
    try {
        $stmt = $pdo->prepare("
            SELECT c.*, e.progress, u.name as instructor_name 
            FROM enrollments e 
            JOIN courses c ON e.course_id = c.id 
            LEFT JOIN users u ON c.instructor_id = u.id 
            WHERE e.user_id = :user_id 
            ORDER BY e.enrolled_at DESC
        ");
        $stmt->execute(['user_id' => $user_id]);
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}

function getCourse($pdo, $course_id) {
    try {
        $stmt = $pdo->prepare("
            SELECT c.*, u.name as instructor_name 
            FROM courses c 
            LEFT JOIN users u ON c.instructor_id = u.id 
            WHERE c.id = :course_id
        ");
        $stmt->execute(['course_id' => $course_id]);
        return $stmt->fetch();
    } catch (PDOException $e) {
        return null;
    }
}

function getLessons($pdo, $course_id) {
    try {
        $stmt = $pdo->prepare("
            SELECT * FROM lessons 
            WHERE course_id = :course_id 
            ORDER BY order_index ASC
        ");
        $stmt->execute(['course_id' => $course_id]);
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}

function isEnrolled($pdo, $user_id, $course_id) {
    try {
        $stmt = $pdo->prepare("
            SELECT id FROM enrollments 
            WHERE user_id = :user_id AND course_id = :course_id
        ");
        $stmt->execute(['user_id' => $user_id, 'course_id' => $course_id]);
        return $stmt->fetch() !== false;
    } catch (PDOException $e) {
        return false;
    }
}

function isLessonCompleted($pdo, $user_id, $lesson_id) {
    try {
        $stmt = $pdo->prepare("
            SELECT lp.id 
            FROM lesson_progress lp
            JOIN enrollments e ON lp.enrollment_id = e.id
            WHERE e.user_id = :user_id AND lp.lesson_id = :lesson_id
        ");
        $stmt->execute(['user_id' => $user_id, 'lesson_id' => $lesson_id]);
        return $stmt->fetch() !== false;
    } catch (PDOException $e) {
        return false;
    }
}

// Initialize variables
$error = '';
$success = '';
$page = isset($_GET['page']) ? $_GET['page'] : 'home';
$user = isset($_SESSION['user']) ? $_SESSION['user'] : null;

// Add sample lessons if needed
function addSampleLessons($pdo) {
    // Check if any lessons exist
    $stmt = $pdo->query("SELECT COUNT(*) FROM lessons");
    if ($stmt->fetchColumn() == 0) {
        // Get all courses
        $courses = $pdo->query("SELECT id, title FROM courses")->fetchAll();
        
        foreach ($courses as $course) {
            $lessonTitles = [
                'Advanced Web Development' => [
                    'Introduction to HTML5', 
                    'CSS3 and Responsive Design', 
                    'JavaScript Fundamentals', 
                    'Advanced JavaScript', 
                    'Introduction to React', 
                    'React Hooks and State Management', 
                    'React Router', 
                    'API Integration'
                ],
                'Database Management' => [
                    'Database Fundamentals', 
                    'SQL Basics', 
                    'Advanced SQL', 
                    'NoSQL Databases', 
                    'MongoDB Fundamentals', 
                    'Data Modeling', 
                    'Database Administration'
                ],
                'Cybersecurity Fundamentals' => [
                    'Introduction to Cybersecurity', 
                    'Security Principles', 
                    'Cryptography Basics', 
                    'Network Security', 
                    'Web Application Security', 
                    'Threat Detection'
                ],
                'Machine Learning Basics' => [
                    'Introduction to Machine Learning', 
                    'Data Preprocessing', 
                    'Supervised Learning', 
                    'Unsupervised Learning', 
                    'Neural Networks', 
                    'Model Evaluation'
                ],
                'Project Management' => [
                    'Project Management Fundamentals', 
                    'Agile Methodology', 
                    'Scrum Framework', 
                    'Team Management', 
                    'Risk Management', 
                    'Project Documentation'
                ],
                'Digital Marketing' => [
                    'Digital Marketing Overview', 
                    'SEO Fundamentals', 
                    'Social Media Marketing', 
                    'Content Strategy', 
                    'Email Marketing', 
                    'Analytics and Reporting'
                ]
            ];
            
            if (isset($lessonTitles[$course['title']])) {
                $order = 1;
                foreach ($lessonTitles[$course['title']] as $lessonTitle) {
                    $pdo->prepare("INSERT INTO lessons (course_id, title, order_index) VALUES (?, ?, ?)")
                        ->execute([$course['id'], $lessonTitle, $order]);
                    $order++;
                }
            }
        }
    }
}

// Add sample lessons
addSampleLessons($pdo);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>LearnHub LMS</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #4361ee;
            --secondary: #3a0ca3;
            --accent: #7209b7;
            --success: #4cc9f0;
            --warning: #f72585;
            --light: #f8f9fa;
            --dark: #212529;
            --gray: #6c757d;
            --light-gray: #e9ecef;
            --border-radius: 10px;
            --box-shadow: 0 4px 8px rgba(0, 0, 0, 0.05);
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        body {
            background-color: #f5f7fb;
            color: var(--dark);
            line-height: 1.6;
        }
        
        .container {
            display: grid;
            grid-template-columns: 250px 1fr;
            min-height: 100vh;
        }
        
        /* Header Styles */
        header {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
            padding: 1rem 2rem;
            grid-column: 1 / -1;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }
        
        .logo {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 1.5rem;
            font-weight: 700;
        }
        
        .user-menu {
            display: flex;
            align-items: center;
            gap: 15px;
        }
        
        .avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background-color: var(--accent);
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
        }
        
        /* Sidebar Styles */
        .sidebar {
            background-color: white;
            padding: 1.5rem 0;
            border-right: 1px solid var(--light-gray);
            height: 100%;
        }
        
        .sidebar-menu {
            list-style: none;
        }
        
        .menu-item {
            padding: 0.9rem 1.5rem;
            display: flex;
            align-items: center;
            gap: 12px;
            cursor: pointer;
            transition: all 0.3s ease;
            color: var(--gray);
            font-weight: 500;
        }
        
        .menu-item:hover, .menu-item.active {
            background-color: #f0f5ff;
            color: var(--primary);
            border-left: 4px solid var(--primary);
        }
        
        .menu-item i {
            width: 20px;
            text-align: center;
        }
        
        /* Main Content Styles */
        main {
            padding: 2rem;
            overflow-y: auto;
        }
        
        .page-title {
            margin-bottom: 1.5rem;
            font-size: 1.8rem;
            color: var(--dark);
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .dashboard-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .card {
            background: white;
            border-radius: var(--border-radius);
            padding: 1.5rem;
            box-shadow: var(--box-shadow);
        }
        
        .stat-card {
            display: flex;
            flex-direction: column;
        }
        
        .stat-value {
            font-size: 2.2rem;
            font-weight: 700;
            margin: 10px 0;
            color: var(--primary);
        }
        
        .stat-label {
            color: var(--gray);
            font-size: 0.9rem;
        }
        
        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.2rem;
        }
        
        .card-title {
            font-size: 1.2rem;
            font-weight: 600;
        }
        
        .see-all {
            color: var(--primary);
            text-decoration: none;
            font-size: 0.9rem;
        }
        
        /* Course and Progress Styles */
        .course-list, .progress-list {
            list-style: none;
        }
        
        .course-item, .progress-item {
            padding: 1rem;
            border-bottom: 1px solid var(--light-gray);
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        
        .course-info {
            display: flex;
            align-items: center;
            gap: 15px;
        }
        
        .course-icon {
            width: 48px;
            height: 48px;
            border-radius: 10px;
            background: linear-gradient(135deg, var(--primary), var(--accent));
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.2rem;
        }
        
        .course-title {
            font-weight: 600;
        }
        
        .course-desc {
            font-size: 0.9rem;
            color: var(--gray);
        }
        
        .progress-bar {
            height: 8px;
            width: 100%;
            background-color: var(--light-gray);
            border-radius: 4px;
            margin: 8px 0;
            overflow: hidden;
        }
        
        .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, var(--primary), var(--success));
            border-radius: 4px;
        }
        
        .progress-value {
            font-size: 0.9rem;
            color: var(--gray);
        }
        
        .btn {
            padding: 0.6rem 1.2rem;
            border-radius: 6px;
            border: none;
            cursor: pointer;
            font-weight: 500;
            transition: all 0.3s ease;
            display: inline-block;
            text-decoration: none;
            text-align: center;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
        }
        
        .btn-primary:hover {
            opacity: 0.9;
            transform: translateY(-2px);
        }
        
        .btn-sm {
            padding: 0.4rem 0.8rem;
            font-size: 0.9rem;
        }
        
        /* Login Form */
        .login-container {
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100vh;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
        }
        
        .login-form {
            background: white;
            padding: 2rem;
            border-radius: var(--border-radius);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
            width: 100%;
            max-width: 400px;
        }
        
        .login-form h2 {
            text-align: center;
            margin-bottom: 1.5rem;
            color: var(--dark);
        }
        
        .form-group {
            margin-bottom: 1.2rem;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 500;
        }
        
        .form-group input {
            width: 100%;
            padding: 0.8rem;
            border: 1px solid var(--light-gray);
            border-radius: 4px;
            font-size: 1rem;
        }
        
        /* Alert Styles */
        .alert {
            padding: 1rem;
            border-radius: 4px;
            margin-bottom: 1.5rem;
        }
        
        .alert-error {
            background-color: #ffe6e6;
            color: #d8000c;
            border: 1px solid #ffb3b3;
        }
        
        .alert-success {
            background-color: #e6ffe6;
            color: #006400;
            border: 1px solid #b3ffb3;
        }
        
        /* Responsive Styles */
        @media (max-width: 992px) {
            .container {
                grid-template-columns: 1fr;
            }
            
            .sidebar {
                display: none;
            }
            
            .dashboard-cards {
                grid-template-columns: 1fr 1fr;
            }
        }
        
        @media (max-width: 768px) {
            .dashboard-cards {
                grid-template-columns: 1fr;
            }
            
            header {
                padding: 1rem;
            }
            
            .logo span {
                display: none;
            }
        }
        
        /* Lesson Styles */
        .lesson-list {
            list-style: none;
            margin-top: 1.5rem;
        }
        
        .lesson-item {
            padding: 1rem;
            border: 1px solid var(--light-gray);
            border-radius: var(--border-radius);
            margin-bottom: 1rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .lesson-info {
            display: flex;
            align-items: center;
            gap: 15px;
        }
        
        .lesson-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background-color: var(--light-gray);
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .lesson-completed {
            background-color: var(--success);
            color: white;
        }
        
        /* Form Styles */
        .form-container {
            max-width: 600px;
            margin: 0 auto;
        }
        
        .form-actions {
            display: flex;
            justify-content: flex-end;
            gap: 1rem;
            margin-top: 1.5rem;
        }
        
        /* Registration Form */
        .registration-container {
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            padding: 2rem;
        }
        
        .registration-form {
            background: white;
            padding: 2rem;
            border-radius: var(--border-radius);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
            width: 100%;
            max-width: 500px;
        }
        
        .registration-form h2 {
            text-align: center;
            margin-bottom: 1.5rem;
            color: var(--dark);
        }
        
        .tabs {
            display: flex;
            margin-bottom: 1.5rem;
            border-bottom: 1px solid var(--light-gray);
        }
        
        .tab {
            padding: 0.8rem 1.5rem;
            cursor: pointer;
            border-bottom: 3px solid transparent;
        }
        
        .tab.active {
            border-bottom-color: var(--primary);
            color: var(--primary);
            font-weight: 600;
        }
    </style>
</head>
<body>
    <?php if (!$user): ?>
    <div class="tabs" style="position: absolute; top: 0; left: 0; right: 0; background: white; z-index: 1000;">
        <div class="tab active" onclick="showLogin()">Login</div>
        <div class="tab" onclick="showRegister()">Register</div>
    </div>
    
    <div class="login-container" id="loginContainer">
        <div class="login-form">
            <h2><i class="fas fa-graduation-cap"></i> LearnHub LMS</h2>
            
            <?php if ($error): ?>
                <div class="alert alert-error"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <?php if ($success): ?>
                <div class="alert alert-success"><?php echo $success; ?></div>
            <?php endif; ?>
            
            <form method="post">
                <div class="form-group">
                    <label for="username">Username</label>
                    <input type="text" id="username" name="username" required>
                </div>
                
                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" required>
                </div>
                
                <button type="submit" name="login" class="btn btn-primary" style="width: 100%;">Login</button>
            </form>
            
            <div style="margin-top: 1.5rem; padding: 1rem; background: #f5f7fb; border-radius: 4px;">
                <p style="margin: 0; font-size: 0.9rem; text-align: center;">
                    <strong>Demo Credentials:</strong><br>
                    Username: <code>student</code> / Password: <code>password</code><br>
                    Username: <code>admin</code> / Password: <code>admin123</code>
                </p>
            </div>
        </div>
    </div>
    
    <div class="registration-container" id="registerContainer" style="display: none;">
        <div class="registration-form">
            <h2><i class="fas fa-user-plus"></i> Create Account</h2>
            
            <?php if ($error): ?>
                <div class="alert alert-error"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <form method="post">
                <input type="hidden" name="register" value="1">
                <div class="form-group">
                    <label for="name">Full Name</label>
                    <input type="text" id="name" name="name" required>
                </div>
                
                <div class="form-group">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" required>
                </div>
                
                <div class="form-group">
                    <label for="reg_username">Username</label>
                    <input type="text" id="reg_username" name="username" required>
                </div>
                
                <div class="form-group">
                    <label for="reg_password">Password</label>
                    <input type="password" id="reg_password" name="password" required>
                </div>
                
                <div class="form-group">
                    <label for="confirm_password">Confirm Password</label>
                    <input type="password" id="confirm_password" name="confirm_password" required>
                </div>
                
                <button type="submit" class="btn btn-primary" style="width: 100%;">Register</button>
            </form>
            
            <div style="margin-top: 1.5rem; text-align: center;">
                <p>Already have an account? <a href="javascript:void(0)" onclick="showLogin()" style="color: var(--primary);">Login here</a></p>
            </div>
        </div>
    </div>
    
    <script>
        function showLogin() {
            document.getElementById('loginContainer').style.display = 'flex';
            document.getElementById('registerContainer').style.display = 'none';
            document.querySelectorAll('.tab')[0].classList.add('active');
            document.querySelectorAll('.tab')[1].classList.remove('active');
        }
        
        function showRegister() {
            document.getElementById('loginContainer').style.display = 'none';
            document.getElementById('registerContainer').style.display = 'flex';
            document.querySelectorAll('.tab')[0].classList.remove('active');
            document.querySelectorAll('.tab')[1].classList.add('active');
        }
    </script>
    
    <?php else: ?>
    <div class="container">
        <header>
            <div class="logo">
                <i class="fas fa-graduation-cap"></i>
                <span>LearnHub LMS</span>
            </div>
            <div class="user-menu">
                <i class="fas fa-bell"></i>
                <div class="avatar"><?php echo strtoupper(substr($user['name'], 0, 1)); ?></div>
                <span><?php echo $user['name']; ?> (<?php echo $user['role']; ?>)</span>
                <a href="?action=logout" style="color: white; margin-left: 15px;"><i class="fas fa-sign-out-alt"></i></a>
            </div>
        </header>
        
        <aside class="sidebar">
            <ul class="sidebar-menu">
                <li class="menu-item <?php echo $page === 'home' ? 'active' : ''; ?>">
                    <a href="?page=home" style="display: flex; align-items: center; gap: 12px; text-decoration: none; color: inherit;">
                        <i class="fas fa-home"></i>
                        <span>Dashboard</span>
                    </a>
                </li>
                <li class="menu-item <?php echo $page === 'courses' ? 'active' : ''; ?>">
                    <a href="?page=courses" style="display: flex; align-items: center; gap: 12px; text-decoration: none; color: inherit;">
                        <i class="fas fa-book"></i>
                        <span>My Courses</span>
                    </a>
                </li>
                <li class="menu-item <?php echo $page === 'all-courses' ? 'active' : ''; ?>">
                    <a href="?page=all-courses" style="display: flex; align-items: center; gap: 12px; text-decoration: none; color: inherit;">
                        <i class="fas fa-search"></i>
                        <span>Browse Courses</span>
                    </a>
                </li>
                <li class="menu-item">
                    <a href="?page=profile" style="display: flex; align-items: center; gap: 12px; text-decoration: none; color: inherit;">
                        <i class="fas fa-user"></i>
                        <span>Profile</span>
                    </a>
                </li>
                <?php if ($user['role'] === 'admin'): ?>
                <li class="menu-item">
                    <a href="?page=admin" style="display: flex; align-items: center; gap: 12px; text-decoration: none; color: inherit;">
                        <i class="fas fa-cog"></i>
                        <span>Admin Panel</span>
                    </a>
                </li>
                <?php endif; ?>
            </ul>
        </aside>
        
        <main>
            <?php if ($page === 'home'): ?>
                <h1 class="page-title">
                    <i class="fas fa-home"></i>
                    Dashboard
                </h1>
                
                <div class="dashboard-cards">
                    <?php
                    $enrolled_courses = getEnrolledCourses($pdo, $user['id']);
                    $total_courses = count($enrolled_courses);
                    $total_progress = 0;
                    
                    foreach ($enrolled_courses as $course) {
                        $total_progress += $course['progress'];
                    }
                    
                    $avg_progress = $total_courses > 0 ? round($total_progress / $total_courses) : 0;
                    ?>
                    <div class="card stat-card">
                        <div class="stat-value"><?php echo $total_courses; ?></div>
                        <div class="stat-label">Enrolled Courses</div>
                        <i class="fas fa-book stat-icon"></i>
                    </div>
                    
                    <div class="card stat-card">
                        <div class="stat-value"><?php echo $avg_progress; ?>%</div>
                        <div class="stat-label">Average Progress</div>
                        <i class="fas fa-chart-line stat-icon"></i>
                    </div>
                    
                    <div class="card stat-card">
                        <div class="stat-value">12</div>
                        <div class="stat-label">Hours Spent</div>
                        <i class="fas fa-clock stat-icon"></i>
                    </div>
                    
                    <div class="card stat-card">
                        <div class="stat-value">3</div>
                        <div class="stat-label">Certificates</div>
                        <i class="fas fa-certificate stat-icon"></i>
                    </div>
                </div>
                
                <div class="card">
                    <div class="card-header">
                        <h2 class="card-title">My Courses</h2>
                        <a href="?page=courses" class="see-all">See All</a>
                    </div>
                    
                    <ul class="course-list">
                        <?php foreach ($enrolled_courses as $course): ?>
                        <li class="course-item">
                            <div class="course-info">
                                <div class="course-icon">
                                    <i class="fas fa-book"></i>
                                </div>
                                <div>
                                    <div class="course-title"><?php echo $course['title']; ?></div>
                                    <div class="course-desc"><?php echo $course['description']; ?></div>
                                    <div class="progress-bar">
                                        <div class="progress-fill" style="width: <?php echo $course['progress']; ?>%"></div>
                                    </div>
                                    <div class="progress-value"><?php echo $course['progress']; ?>% Complete</div>
                                </div>
                            </div>
                            <a href="?page=course&id=<?php echo $course['id']; ?>" class="btn btn-primary">Continue</a>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                
            <?php elseif ($page === 'courses'): ?>
                <h1 class="page-title">
                    <i class="fas fa-book"></i>
                    My Courses
                </h1>
                
                <div class="card">
                    <ul class="course-list">
                        <?php 
                        $enrolled_courses = getEnrolledCourses($pdo, $user['id']);
                        if (count($enrolled_courses) > 0): 
                            foreach ($enrolled_courses as $course): 
                        ?>
                        <li class="course-item">
                            <div class="course-info">
                                <div class="course-icon">
                                    <i class="fas fa-book"></i>
                                </div>
                                <div>
                                    <div class="course-title"><?php echo $course['title']; ?></div>
                                    <div class="course-desc"><?php echo $course['description']; ?></div>
                                    <div class="progress-bar">
                                        <div class="progress-fill" style="width: <?php echo $course['progress']; ?>%"></div>
                                    </div>
                                    <div class="progress-value"><?php echo $course['progress']; ?>% Complete</div>
                                </div>
                            </div>
                            <a href="?page=course&id=<?php echo $course['id']; ?>" class="btn btn-primary">Continue</a>
                        </li>
                        <?php 
                            endforeach;
                        else: 
                        ?>
                        <li style="padding: 2rem; text-align: center;">
                            <p>You haven't enrolled in any courses yet.</p>
                            <a href="?page=all-courses" class="btn btn-primary" style="margin-top: 1rem;">Browse Courses</a>
                        </li>
                        <?php endif; ?>
                    </ul>
                </div>
                
            <?php elseif ($page === 'all-courses'): ?>
                <h1 class="page-title">
                    <i class="fas fa-search"></i>
                    Browse Courses
                </h1>
                
                <div class="card">
                    <ul class="course-list">
                        <?php 
                        $courses = getCourses($pdo);
                        foreach ($courses as $course): 
                            $is_enrolled = isEnrolled($pdo, $user['id'], $course['id']);
                        ?>
                        <li class="course-item">
                            <div class="course-info">
                                <div class="course-icon">
                                    <i class="fas fa-book"></i>
                                </div>
                                <div>
                                    <div class="course-title"><?php echo $course['title']; ?></div>
                                    <div class="course-desc"><?php echo $course['description']; ?></div>
                                    <div style="font-size: 0.9rem; color: var(--gray); margin-top: 5px;">
                                        <i class="fas fa-user"></i> <?php echo $course['instructor_name']; ?> 
                                        | <i class="fas fa-clock"></i> <?php echo $course['duration']; ?>
                                        | <i class="fas fa-book"></i> <?php echo $course['lessons']; ?> lessons
                                    </div>
                                </div>
                            </div>
                            <?php if ($is_enrolled): ?>
                                <a href="?page=course&id=<?php echo $course['id']; ?>" class="btn btn-primary">Continue</a>
                            <?php else: ?>
                                <a href="?action=enroll&course_id=<?php echo $course['id']; ?>" class="btn btn-primary">Enroll</a>
                            <?php endif; ?>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                
            <?php elseif ($page === 'course' && isset($_GET['id'])): ?>
                <?php
                $course_id = $_GET['id'];
                $course = getCourse($pdo, $course_id);
                $lessons = getLessons($pdo, $course_id);
                $is_enrolled = isEnrolled($pdo, $user['id'], $course_id);
                
                if (!$course) {
                    echo "<p>Course not found.</p>";
                } elseif (!$is_enrolled) {
                    echo "<p>You are not enrolled in this course.</p>";
                } else {
                ?>
                <h1 class="page-title">
                    <i class="fas fa-book"></i>
                    <?php echo $course['title']; ?>
                </h1>
                
                <div class="card">
                    <div style="margin-bottom: 1.5rem;">
                        <p><?php echo $course['description']; ?></p>
                        <div style="font-size: 0.9rem; color: var(--gray); margin-top: 10px;">
                            <i class="fas fa-user"></i> Instructor: <?php echo $course['instructor_name']; ?> 
                            | <i class="fas fa-clock"></i> Duration: <?php echo $course['duration']; ?>
                            | <i class="fas fa-book"></i> Lessons: <?php echo $course['lessons']; ?>
                        </div>
                    </div>
                    
                    <h3>Lessons</h3>
                    <ul class="lesson-list">
                        <?php foreach ($lessons as $lesson): 
                            $is_completed = isLessonCompleted($pdo, $user['id'], $lesson['id']);
                        ?>
                        <li class="lesson-item">
                            <div class="lesson-info">
                                <div class="lesson-icon <?php echo $is_completed ? 'lesson-completed' : ''; ?>">
                                    <i class="fas <?php echo $is_completed ? 'fa-check' : 'fa-book'; ?>"></i>
                                </div>
                                <div>
                                    <div class="course-title"><?php echo $lesson['title']; ?></div>
                                </div>
                            </div>
                            <?php if ($is_completed): ?>
                                <span style="color: var(--success);"><i class="fas fa-check-circle"></i> Completed</span>
                            <?php else: ?>
                                <a href="?action=complete_lesson&lesson_id=<?php echo $lesson['id']; ?>" class="btn btn-primary btn-sm">Mark Complete</a>
                            <?php endif; ?>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <?php } ?>
                
            <?php elseif ($page === 'profile'): ?>
                <h1 class="page-title">
                    <i class="fas fa-user"></i>
                    My Profile
                </h1>
                
                <div class="card">
                    <div class="form-container">
                        <form method="post">
                            <div class="form-group">
                                <label for="name">Full Name</label>
                                <input type="text" id="name" name="name" value="<?php echo $user['name']; ?>" required>
                            </div>
                            
                            <div class="form-group">
                                <label for="email">Email</label>
                                <input type="email" id="email" name="email" value="<?php echo $user['email']; ?>" required>
                            </div>
                            
                            <div class="form-group">
                                <label for="username">Username</label>
                                <input type="text" id="username" name="username" value="<?php echo $user['username']; ?>" required>
                            </div>
                            
                            <div class="form-group">
                                <label for="password">New Password (leave blank to keep current)</label>
                                <input type="password" id="password" name="password">
                            </div>
                            
                            <div class="form-group">
                                <label for="confirm_password">Confirm New Password</label>
                                <input type="password" id="confirm_password" name="confirm_password">
                            </div>
                            
                            <div class="form-actions">
                                <button type="button" class="btn" onclick="history.back()">Cancel</button>
                                <button type="submit" name="update_profile" class="btn btn-primary">Save Changes</button>
                            </div>
                        </form>
                    </div>
                </div>
                
            <?php else: ?>
                <h1 class="page-title">
                    <i class="fas fa-home"></i>
                    Dashboard
                </h1>
                <p>Select an option from the sidebar to get started.</p>
            <?php endif; ?>
        </main>
    </div>
    <?php endif; ?>

    <script>
        // Simple interactivity
        document.addEventListener('DOMContentLoaded', function() {
            // Add fade-in animation to cards
            const cards = document.querySelectorAll('.card');
            cards.forEach((card, index) => {
                card.style.animation = `fadeIn 0.5s ease ${index * 0.1}s forwards`;
                card.style.opacity = 0;
            });
            
            // Add animation for lesson items
            const lessonItems = document.querySelectorAll('.lesson-item');
            lessonItems.forEach((item, index) => {
                item.style.animation = `slideIn 0.3s ease ${index * 0.05}s forwards`;
                item.style.opacity = 0;
                item.style.transform = 'translateX(-20px)';
            });
        });
        
        // Add some CSS animations
        const style = document.createElement('style');
        style.textContent = `
            @keyframes fadeIn {
                from { opacity: 0; transform: translateY(20px); }
                to { opacity: 1; transform: translateY(0); }
            }
            
            @keyframes slideIn {
                from { opacity: 0; transform: translateX(-20px); }
                to { opacity: 1; transform: translateX(0); }
            }
            
            .card, .lesson-item {
                animation-fill-mode: both;
            }
        `;
        document.head.appendChild(style);
    </script>
</body>
</html>
