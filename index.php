<?php
session_start();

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
        role ENUM('student', 'instructor', 'admin', 'superadmin') DEFAULT 'student',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
    
    // Courses table
    $pdo->exec("CREATE TABLE IF NOT EXISTS courses (
        id INT AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(255) NOT NULL,
        description TEXT,
        instructor_id INT,
        duration VARCHAR(50),
        level ENUM('beginner', 'intermediate', 'advanced') DEFAULT 'beginner',
        category VARCHAR(100),
        price DECIMAL(10,2) DEFAULT 0,
        image_url VARCHAR(255),
        status ENUM('draft', 'pending', 'approved', 'rejected') DEFAULT 'draft',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (instructor_id) REFERENCES users(id)
    )");
    
    // Course sections table
    $pdo->exec("CREATE TABLE IF NOT EXISTS course_sections (
        id INT AUTO_INCREMENT PRIMARY KEY,
        course_id INT,
        title VARCHAR(255) NOT NULL,
        description TEXT,
        order_index INT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (course_id) REFERENCES courses(id)
    )");
    
    // Section materials table
    $pdo->exec("CREATE TABLE IF NOT EXISTS section_materials (
        id INT AUTO_INCREMENT PRIMARY KEY,
        section_id INT,
        title VARCHAR(255) NOT NULL,
        type ENUM('text', 'pdf', 'video', 'link') DEFAULT 'text',
        content TEXT,
        file_path VARCHAR(255),
        order_index INT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (section_id) REFERENCES course_sections(id)
    )");
    
    // Quizzes table
    $pdo->exec("CREATE TABLE IF NOT EXISTS quizzes (
        id INT AUTO_INCREMENT PRIMARY KEY,
        section_id INT,
        title VARCHAR(255) NOT NULL,
        description TEXT,
        pass_percentage INT DEFAULT 70,
        time_limit INT DEFAULT 0,
        max_attempts INT DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (section_id) REFERENCES course_sections(id)
    )");
    
    // Quiz questions table
    $pdo->exec("CREATE TABLE IF NOT EXISTS quiz_questions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        quiz_id INT,
        question TEXT NOT NULL,
        option1 VARCHAR(255),
        option2 VARCHAR(255),
        option3 VARCHAR(255),
        option4 VARCHAR(255),
        correct_option INT,
        points INT DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (quiz_id) REFERENCES quizzes(id)
    )");
    
    // Enrollments table
    $pdo->exec("CREATE TABLE IF NOT EXISTS enrollments (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT,
        course_id INT,
        progress INT DEFAULT 0,
        completed TINYINT(1) DEFAULT 0,
        enrolled_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        completed_at TIMESTAMP NULL,
        UNIQUE KEY unique_enrollment (user_id, course_id),
        FOREIGN KEY (user_id) REFERENCES users(id),
        FOREIGN KEY (course_id) REFERENCES courses(id)
    )");
    
    // Section progress table
    $pdo->exec("CREATE TABLE IF NOT EXISTS section_progress (
        id INT AUTO_INCREMENT PRIMARY KEY,
        enrollment_id INT,
        section_id INT,
        completed TINYINT(1) DEFAULT 0,
        completed_at TIMESTAMP NULL,
        UNIQUE KEY unique_section_progress (enrollment_id, section_id),
        FOREIGN KEY (enrollment_id) REFERENCES enrollments(id),
        FOREIGN KEY (section_id) REFERENCES course_sections(id)
    )");
    
    // Quiz attempts table
    $pdo->exec("CREATE TABLE IF NOT EXISTS quiz_attempts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        enrollment_id INT,
        quiz_id INT,
        score INT,
        total_questions INT,
        passed TINYINT(1) DEFAULT 0,
        attempted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (enrollment_id) REFERENCES enrollments(id),
        FOREIGN KEY (quiz_id) REFERENCES quizzes(id)
    )");
    
    // Questions asked by students
    $pdo->exec("CREATE TABLE IF NOT EXISTS student_questions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT,
        course_id INT,
        section_id INT,
        question TEXT NOT NULL,
        answer TEXT,
        answered_by INT,
        asked_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        answered_at TIMESTAMP NULL,
        FOREIGN KEY (user_id) REFERENCES users(id),
        FOREIGN KEY (course_id) REFERENCES courses(id),
        FOREIGN KEY (section_id) REFERENCES course_sections(id),
        FOREIGN KEY (answered_by) REFERENCES users(id)
    )");
    
    // Certificates table
    $pdo->exec("CREATE TABLE IF NOT EXISTS certificates (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT,
        course_id INT,
        certificate_code VARCHAR(50) UNIQUE,
        issue_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id),
        FOREIGN KEY (course_id) REFERENCES courses(id)
    )");
    
    // Notifications table
    $pdo->exec("CREATE TABLE IF NOT EXISTS notifications (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT,
        title VARCHAR(255) NOT NULL,
        message TEXT,
        type VARCHAR(50),
        is_read TINYINT(1) DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id)
    )");
    
    // Insert default users if not exists
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE username = 'superadmin'");
    $stmt->execute();
    if ($stmt->fetchColumn() == 0) {
        $hashedPassword = password_hash('superadmin123', PASSWORD_DEFAULT);
        $pdo->prepare("INSERT INTO users (username, password, name, email, role) 
                      VALUES ('superadmin', ?, 'Super Administrator', 'superadmin@lms.com', 'superadmin')")
            ->execute([$hashedPassword]);
    }
    
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE username = 'admin'");
    $stmt->execute();
    if ($stmt->fetchColumn() == 0) {
        $hashedPassword = password_hash('admin123', PASSWORD_DEFAULT);
        $pdo->prepare("INSERT INTO users (username, password, name, email, role) 
                      VALUES ('admin', ?, 'Administrator', 'admin@lms.com', 'admin')")
            ->execute([$hashedPassword]);
    }
    
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE username = 'instructor'");
    $stmt->execute();
    if ($stmt->fetchColumn() == 0) {
        $hashedPassword = password_hash('instructor123', PASSWORD_DEFAULT);
        $pdo->prepare("INSERT INTO users (username, password, name, email, role) 
                      VALUES ('instructor', ?, 'John Instructor', 'instructor@lms.com', 'instructor')")
            ->execute([$hashedPassword]);
    }
    
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE username = 'student'");
    $stmt->execute();
    if ($stmt->fetchColumn() == 0) {
        $hashedPassword = password_hash('password', PASSWORD_DEFAULT);
        $pdo->prepare("INSERT INTO users (username, password, name, email) 
                      VALUES ('student', ?, 'Jane Student', 'student@lms.com')")
            ->execute([$hashedPassword]);
    }
}

// Initialize the database
initializeDatabase($pdo);

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['login'])) {
        handleLogin($pdo);
    } elseif (isset($_POST['register'])) {
        handleRegistration($pdo);
    } elseif (isset($_POST['create_course'])) {
        handleCreateCourse($pdo);
    } elseif (isset($_POST['add_section'])) {
        handleAddSection($pdo);
    } elseif (isset($_POST['add_material'])) {
        handleAddMaterial($pdo);
    } elseif (isset($_POST['add_quiz'])) {
        handleAddQuiz($pdo);
    } elseif (isset($_POST['add_question'])) {
        handleAddQuestion($pdo);
    } elseif (isset($_POST['submit_quiz'])) {
        handleSubmitQuiz($pdo);
    } elseif (isset($_POST['ask_question'])) {
        handleAskQuestion($pdo);
    } elseif (isset($_POST['answer_question'])) {
        handleAnswerQuestion($pdo);
    } elseif (isset($_POST['update_profile'])) {
        handleUpdateProfile($pdo);
    } elseif (isset($_POST['approve_course'])) {
        handleApproveCourse($pdo);
    } elseif (isset($_POST['reject_course'])) {
        handleRejectCourse($pdo);
    } elseif (isset($_POST['upload_certificate'])) {
        handleCertificateUpload($pdo);
    }
}

// Handle GET requests
if (isset($_GET['action'])) {
    if ($_GET['action'] === 'logout') {
        handleLogout();
    } elseif ($_GET['action'] === 'enroll' && isset($_GET['course_id'])) {
        handleEnrollment($pdo);
    } elseif ($_GET['action'] === 'complete_section' && isset($_GET['section_id'])) {
        handleCompleteSection($pdo);
    } elseif ($_GET['action'] === 'delete_course' && isset($_GET['course_id'])) {
        handleDeleteCourse($pdo);
    } elseif ($_GET['action'] === 'mark_notification_read' && isset($_GET['notification_id'])) {
        handleMarkNotificationRead($pdo);
    }
}

// Login function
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

// Registration function
function handleRegistration($pdo) {
    global $error, $success;
    
    $name = $_POST['name'];
    $username = $_POST['username'];
    $email = $_POST['email'];
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $role = isset($_POST['role']) ? $_POST['role'] : 'student';
    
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
        $stmt = $pdo->prepare("INSERT INTO users (name, username, email, password, role) VALUES (:name, :username, :email, :password, :role)");
        $stmt->execute([
            'name' => $name,
            'username' => $username,
            'email' => $email,
            'password' => $hashed_password,
            'role' => $role
        ]);
        
        $success = "Registration successful! You can now login.";
    } catch (PDOException $e) {
        $error = "Database error: " . $e->getMessage();
    }
}

// Course creation function
function handleCreateCourse($pdo) {
    if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'instructor') return;
    
    global $error, $success;
    
    $title = $_POST['title'];
    $description = $_POST['description'];
    $duration = $_POST['duration'];
    $level = $_POST['level'];
    $category = $_POST['category'];
    $price = $_POST['price'];
    $instructor_id = $_SESSION['user']['id'];
    
    try {
        $stmt = $pdo->prepare("INSERT INTO courses (title, description, instructor_id, duration, level, category, price, status) 
                              VALUES (:title, :description, :instructor_id, :duration, :level, :category, :price, 'draft')");
        $stmt->execute([
            'title' => $title,
            'description' => $description,
            'instructor_id' => $instructor_id,
            'duration' => $duration,
            'level' => $level,
            'category' => $category,
            'price' => $price
        ]);
        
        $course_id = $pdo->lastInsertId();
        
        // Create notification for admin
        createNotification($pdo, 1, "New Course Created", "Instructor {$_SESSION['user']['name']} created a new course: {$title}", "course_created");
        
        $success = "Course created successfully! You can now add sections and materials.";
        header("Location: " . $_SERVER['PHP_SELF'] . "?page=instructor_courses&course_id=" . $course_id);
        exit();
    } catch (PDOException $e) {
        $error = "Database error: " . $e->getMessage();
    }
}

// Add section function
function handleAddSection($pdo) {
    if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'instructor') return;
    
    global $error, $success;
    
    $course_id = $_POST['course_id'];
    $title = $_POST['title'];
    $description = $_POST['description'];
    
    // Get the next order index
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM course_sections WHERE course_id = :course_id");
    $stmt->execute(['course_id' => $course_id]);
    $order_index = $stmt->fetchColumn() + 1;
    
    try {
        $stmt = $pdo->prepare("INSERT INTO course_sections (course_id, title, description, order_index) 
                              VALUES (:course_id, :title, :description, :order_index)");
        $stmt->execute([
            'course_id' => $course_id,
            'title' => $title,
            'description' => $description,
            'order_index' => $order_index
        ]);
        
        $success = "Section added successfully!";
        header("Location: " . $_SERVER['HTTP_REFERER']);
        exit();
    } catch (PDOException $e) {
        $error = "Database error: " . $e->getMessage();
    }
}

// Add material function
function handleAddMaterial($pdo) {
    if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'instructor') return;
    
    global $error, $success;
    
    $section_id = $_POST['section_id'];
    $title = $_POST['title'];
    $type = $_POST['type'];
    $content = $_POST['content'];
    
    // Handle file upload
    $file_path = null;
    if ($type === 'pdf' && isset($_FILES['file']) && $_FILES['file']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = "uploads/materials/";
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        
        $file_name = time() . '_' . basename($_FILES['file']['name']);
        $target_path = $upload_dir . $file_name;
        
        if (move_uploaded_file($_FILES['file']['tmp_name'], $target_path)) {
            $file_path = $target_path;
        } else {
            $error = "Failed to upload file";
            return;
        }
    }
    
    // Get the next order index
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM section_materials WHERE section_id = :section_id");
    $stmt->execute(['section_id' => $section_id]);
    $order_index = $stmt->fetchColumn() + 1;
    
    try {
        $stmt = $pdo->prepare("INSERT INTO section_materials (section_id, title, type, content, file_path, order_index) 
                              VALUES (:section_id, :title, :type, :content, :file_path, :order_index)");
        $stmt->execute([
            'section_id' => $section_id,
            'title' => $title,
            'type' => $type,
            'content' => $content,
            'file_path' => $file_path,
            'order_index' => $order_index
        ]);
        
        $success = "Material added successfully!";
        header("Location: " . $_SERVER['HTTP_REFERER']);
        exit();
    } catch (PDOException $e) {
        $error = "Database error: " . $e->getMessage();
    }
}

// Add quiz function
function handleAddQuiz($pdo) {
    if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'instructor') return;
    
    global $error, $success;
    
    $section_id = $_POST['section_id'];
    $title = $_POST['title'];
    $description = $_POST['description'];
    $pass_percentage = $_POST['pass_percentage'];
    $time_limit = $_POST['time_limit'];
    $max_attempts = $_POST['max_attempts'];
    
    try {
        $stmt = $pdo->prepare("INSERT INTO quizzes (section_id, title, description, pass_percentage, time_limit, max_attempts) 
                              VALUES (:section_id, :title, :description, :pass_percentage, :time_limit, :max_attempts)");
        $stmt->execute([
            'section_id' => $section_id,
            'title' => $title,
            'description' => $description,
            'pass_percentage' => $pass_percentage,
            'time_limit' => $time_limit,
            'max_attempts' => $max_attempts
        ]);
        
        $quiz_id = $pdo->lastInsertId();
        
        $success = "Quiz created successfully! You can now add questions.";
        header("Location: " . $_SERVER['PHP_SELF'] . "?page=edit_quiz&quiz_id=" . $quiz_id);
        exit();
    } catch (PDOException $e) {
        $error = "Database error: " . $e->getMessage();
    }
}

// Add question function
function handleAddQuestion($pdo) {
    if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'instructor') return;
    
    global $error, $success;
    
    $quiz_id = $_POST['quiz_id'];
    $question = $_POST['question'];
    $option1 = $_POST['option1'];
    $option2 = $_POST['option2'];
    $option3 = $_POST['option3'];
    $option4 = $_POST['option4'];
    $correct_option = $_POST['correct_option'];
    $points = $_POST['points'];
    
    try {
        $stmt = $pdo->prepare("INSERT INTO quiz_questions (quiz_id, question, option1, option2, option3, option4, correct_option, points) 
                              VALUES (:quiz_id, :question, :option1, :option2, :option3, :option4, :correct_option, :points)");
        $stmt->execute([
            'quiz_id' => $quiz_id,
            'question' => $question,
            'option1' => $option1,
            'option2' => $option2,
            'option3' => $option3,
            'option4' => $option4,
            'correct_option' => $correct_option,
            'points' => $points
        ]);
        
        $success = "Question added successfully!";
        header("Location: " . $_SERVER['HTTP_REFERER']);
        exit();
    } catch (PDOException $e) {
        $error = "Database error: " . $e->getMessage();
    }
}

// Submit quiz function
function handleSubmitQuiz($pdo) {
    if (!isset($_SESSION['user'])) return;
    
    global $error, $success;
    
    $quiz_id = $_POST['quiz_id'];
    $answers = $_POST['answers'] ?? [];
    
    try {
        // Get quiz details
        $stmt = $pdo->prepare("SELECT * FROM quizzes WHERE id = :quiz_id");
        $stmt->execute(['quiz_id' => $quiz_id]);
        $quiz = $stmt->fetch();
        
        if (!$quiz) {
            $error = "Quiz not found";
            return;
        }
        
        // Get questions
        $stmt = $pdo->prepare("SELECT * FROM quiz_questions WHERE quiz_id = :quiz_id");
        $stmt->execute(['quiz_id' => $quiz_id]);
        $questions = $stmt->fetchAll();
        
        // Calculate score
        $score = 0;
        $total_points = 0;
        
        foreach ($questions as $question) {
            $total_points += $question['points'];
            if (isset($answers[$question['id']]) && $answers[$question['id']] == $question['correct_option']) {
                $score += $question['points'];
            }
        }
        
        // Check if passed
        $percentage = ($score / $total_points) * 100;
        $passed = $percentage >= $quiz['pass_percentage'];
        
        // Get enrollment ID
        $stmt = $pdo->prepare("
            SELECT e.id 
            FROM enrollments e 
            JOIN course_sections s ON e.course_id = s.course_id 
            JOIN quizzes q ON q.section_id = s.id 
            WHERE e.user_id = :user_id AND q.id = :quiz_id
        ");
        $stmt->execute(['user_id' => $_SESSION['user']['id'], 'quiz_id' => $quiz_id]);
        $enrollment = $stmt->fetch();
        
        if ($enrollment) {
            // Record quiz attempt
            $stmt = $pdo->prepare("INSERT INTO quiz_attempts (enrollment_id, quiz_id, score, total_questions, passed) 
                                  VALUES (:enrollment_id, :quiz_id, :score, :total_questions, :passed)");
            $stmt->execute([
                'enrollment_id' => $enrollment['id'],
                'quiz_id' => $quiz_id,
                'score' => $score,
                'total_questions' => count($questions),
                'passed' => $passed ? 1 : 0
            ]);
            
            if ($passed) {
                // Mark section as completed
                $stmt = $pdo->prepare("
                    SELECT sp.id 
                    FROM section_progress sp 
                    JOIN course_sections s ON sp.section_id = s.id 
                    JOIN quizzes q ON q.section_id = s.id 
                    WHERE sp.enrollment_id = :enrollment_id AND q.id = :quiz_id
                ");
                $stmt->execute(['enrollment_id' => $enrollment['id'], 'quiz_id' => $quiz_id]);
                $section_progress = $stmt->fetch();
                
                if ($section_progress) {
                    $stmt = $pdo->prepare("UPDATE section_progress SET completed = 1, completed_at = NOW() WHERE id = :id");
                    $stmt->execute(['id' => $section_progress['id']]);
                } else {
                    // Get section ID
                    $stmt = $pdo->prepare("SELECT section_id FROM quizzes WHERE id = :quiz_id");
                    $stmt->execute(['quiz_id' => $quiz_id]);
                    $quiz_data = $stmt->fetch();
                    
                    if ($quiz_data) {
                        $stmt = $pdo->prepare("INSERT INTO section_progress (enrollment_id, section_id, completed, completed_at) 
                                              VALUES (:enrollment_id, :section_id, 1, NOW())");
                        $stmt->execute([
                            'enrollment_id' => $enrollment['id'],
                            'section_id' => $quiz_data['section_id']
                        ]);
                    }
                }
                
                // Update course progress
                updateCourseProgress($pdo, $enrollment['id']);
                
                $success = "Congratulations! You passed the quiz with a score of " . round($percentage, 2) . "%";
            } else {
                $error = "You scored " . round($percentage, 2) . "%. You need at least " . $quiz['pass_percentage'] . "% to pass.";
            }
        }
        
        header("Location: " . $_SERVER['HTTP_REFERER']);
        exit();
    } catch (PDOException $e) {
        $error = "Database error: " . $e->getMessage();
    }
}

// Ask question function
function handleAskQuestion($pdo) {
    if (!isset($_SESSION['user'])) return;
    
    global $error, $success;
    
    $course_id = $_POST['course_id'];
    $section_id = $_POST['section_id'];
    $question = $_POST['question'];
    $user_id = $_SESSION['user']['id'];
    
    try {
        $stmt = $pdo->prepare("INSERT INTO student_questions (user_id, course_id, section_id, question) 
                              VALUES (:user_id, :course_id, :section_id, :question)");
        $stmt->execute([
            'user_id' => $user_id,
            'course_id' => $course_id,
            'section_id' => $section_id,
            'question' => $question
        ]);
        
        // Create notification for instructor
        $stmt = $pdo->prepare("SELECT instructor_id FROM courses WHERE id = :course_id");
        $stmt->execute(['course_id' => $course_id]);
        $course = $stmt->fetch();
        
        if ($course) {
            createNotification($pdo, $course['instructor_id'], "New Question", "Student {$_SESSION['user']['name']} asked a question in your course", "question_asked");
        }
        
        $success = "Question submitted successfully! The instructor will respond soon.";
        header("Location: " . $_SERVER['HTTP_REFERER']);
        exit();
    } catch (PDOException $e) {
        $error = "Database error: " . $e->getMessage();
    }
}

// Answer question function
function handleAnswerQuestion($pdo) {
    if (!isset($_SESSION['user']) || ($_SESSION['user']['role'] !== 'instructor' && $_SESSION['user']['role'] !== 'admin')) return;
    
    global $error, $success;
    
    $question_id = $_POST['question_id'];
    $answer = $_POST['answer'];
    $answered_by = $_SESSION['user']['id'];
    
    try {
        $stmt = $pdo->prepare("UPDATE student_questions SET answer = :answer, answered_by = :answered_by, answered_at = NOW() WHERE id = :question_id");
        $stmt->execute([
            'answer' => $answer,
            'answered_by' => $answered_by,
            'question_id' => $question_id
        ]);
        
        // Create notification for student
        $stmt = $pdo->prepare("SELECT user_id FROM student_questions WHERE id = :question_id");
        $stmt->execute(['question_id' => $question_id]);
        $question = $stmt->fetch();
        
        if ($question) {
            createNotification($pdo, $question['user_id'], "Question Answered", "Your question has been answered by the instructor", "question_answered");
        }
        
        $success = "Answer submitted successfully!";
        header("Location: " . $_SERVER['HTTP_REFERER']);
        exit();
    } catch (PDOException $e) {
        $error = "Database error: " . $e->getMessage();
    }
}

// Update profile function
function handleUpdateProfile($pdo) {
    if (!isset($_SESSION['user'])) return;
    
    global $error, $success;
    
    $name = $_POST['name'];
    $email = $_POST['email'];
    $username = $_POST['username'];
    $user_id = $_SESSION['user']['id'];
    
    // Check if new password is provided
    $password_update = "";
    $params = ['name' => $name, 'email' => $email, 'username' => $username, 'id' => $user_id];
    
    if (!empty($_POST['password'])) {
        if ($_POST['password'] !== $_POST['confirm_password']) {
            $error = "Passwords do not match";
            return;
        }
        
        $hashed_password = password_hash($_POST['password'], PASSWORD_DEFAULT);
        $password_update = ", password = :password";
        $params['password'] = $hashed_password;
    }
    
    try {
        // Check if username already exists (excluding current user)
        $stmt = $pdo->prepare("SELECT id FROM users WHERE username = :username AND id != :id");
        $stmt->execute(['username' => $username, 'id' => $user_id]);
        if ($stmt->fetch()) {
            $error = "Username already exists";
            return;
        }
        
        // Check if email already exists (excluding current user)
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = :email AND id != :id");
        $stmt->execute(['email' => $email, 'id' => $user_id]);
        if ($stmt->fetch()) {
            $error = "Email already exists";
            return;
        }
        
        $stmt = $pdo->prepare("UPDATE users SET name = :name, email = :email, username = :username $password_update WHERE id = :id");
        $stmt->execute($params);
        
        // Update session
        $_SESSION['user']['name'] = $name;
        $_SESSION['user']['email'] = $email;
        $_SESSION['user']['username'] = $username;
        
        $success = "Profile updated successfully!";
        header("Location: " . $_SERVER['HTTP_REFERER']);
        exit();
    } catch (PDOException $e) {
        $error = "Database error: " . $e->getMessage();
    }
}

// Approve course function
function handleApproveCourse($pdo) {
    if (!isset($_SESSION['user']) || ($_SESSION['user']['role'] !== 'admin' && $_SESSION['user']['role'] !== 'superadmin')) return;
    
    global $error, $success;
    
    $course_id = $_POST['course_id'];
    
    try {
        $stmt = $pdo->prepare("UPDATE courses SET status = 'approved' WHERE id = :course_id");
        $stmt->execute(['course_id' => $course_id]);
        
        // Create notification for instructor
        $stmt = $pdo->prepare("SELECT instructor_id FROM courses WHERE id = :course_id");
        $stmt->execute(['course_id' => $course_id]);
        $course = $stmt->fetch();
        
        if ($course) {
            createNotification($pdo, $course['instructor_id'], "Course Approved", "Your course has been approved by the administrator", "course_approved");
        }
        
        $success = "Course approved successfully!";
        header("Location: " . $_SERVER['HTTP_REFERER']);
        exit();
    } catch (PDOException $e) {
        $error = "Database error: " . $e->getMessage();
    }
}

// Reject course function
function handleRejectCourse($pdo) {
    if (!isset($_SESSION['user']) || ($_SESSION['user']['role'] !== 'admin' && $_SESSION['user']['role'] !== 'superadmin')) return;
    
    global $error, $success;
    
    $course_id = $_POST['course_id'];
    $reason = $_POST['reason'];
    
    try {
        $stmt = $pdo->prepare("UPDATE courses SET status = 'rejected' WHERE id = :course_id");
        $stmt->execute(['course_id' => $course_id]);
        
        // Create notification for instructor
        $stmt = $pdo->prepare("SELECT instructor_id FROM courses WHERE id = :course_id");
        $stmt->execute(['course_id' => $course_id]);
        $course = $stmt->fetch();
        
        if ($course) {
            createNotification($pdo, $course['instructor_id'], "Course Rejected", "Your course has been rejected. Reason: $reason", "course_rejected");
        }
        
        $success = "Course rejected successfully!";
        header("Location: " . $_SERVER['HTTP_REFERER']);
        exit();
    } catch (PDOException $e) {
        $error = "Database error: " . $e->getMessage();
    }
}

// Certificate upload function
function handleCertificateUpload($pdo) {
    if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'instructor') return;
    
    global $error, $success;
    
    $course_id = $_POST['course_id'];
    
    // Handle file upload
    if (isset($_FILES['certificate_template']) && $_FILES['certificate_template']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = "uploads/certificates/";
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        
        $file_name = 'certificate_' . $course_id . '.pdf';
        $target_path = $upload_dir . $file_name;
        
        if (move_uploaded_file($_FILES['certificate_template']['tmp_name'], $target_path)) {
            $success = "Certificate template uploaded successfully!";
        } else {
            $error = "Failed to upload certificate template";
        }
    } else {
        $error = "Please select a certificate template file";
    }
    
    header("Location: " . $_SERVER['HTTP_REFERER']);
    exit();
}

// Enrollment function
function handleEnrollment($pdo) {
    if (!isset($_SESSION['user'])) return;
    
    global $error, $success;
    
    $user_id = $_SESSION['user']['id'];
    $course_id = $_GET['course_id'];
    
    try {
        $stmt = $pdo->prepare("INSERT INTO enrollments (user_id, course_id) VALUES (:user_id, :course_id)");
        $stmt->execute(['user_id' => $user_id, 'course_id' => $course_id]);
        
        // Create notification for instructor
        $stmt = $pdo->prepare("SELECT instructor_id FROM courses WHERE id = :course_id");
        $stmt->execute(['course_id' => $course_id]);
        $course = $stmt->fetch();
        
        if ($course) {
            createNotification($pdo, $course['instructor_id'], "New Enrollment", "Student {$_SESSION['user']['name']} enrolled in your course", "enrollment");
        }
        
        $success = "Enrolled in course successfully!";
        header("Location: " . $_SERVER['PHP_SELF'] . "?page=course&id=" . $course_id);
        exit();
    } catch (PDOException $e) {
        // If it's a duplicate entry error, ignore it
        if ($e->getCode() !== '23000') {
            $error = "Database error: " . $e->getMessage();
        }
    }
}

// Complete section function
function handleCompleteSection($pdo) {
    if (!isset($_SESSION['user'])) return;
    
    global $error, $success;
    
    $user_id = $_SESSION['user']['id'];
    $section_id = $_GET['section_id'];
    
    try {
        // Get enrollment ID
        $stmt = $pdo->prepare("
            SELECT e.id 
            FROM enrollments e 
            JOIN course_sections s ON e.course_id = s.course_id 
            WHERE e.user_id = :user_id AND s.id = :section_id
        ");
        $stmt->execute(['user_id' => $user_id, 'section_id' => $section_id]);
        $enrollment = $stmt->fetch();
        
        if ($enrollment) {
            // Check if section progress already exists
            $stmt = $pdo->prepare("SELECT id FROM section_progress WHERE enrollment_id = :enrollment_id AND section_id = :section_id");
            $stmt->execute(['enrollment_id' => $enrollment['id'], 'section_id' => $section_id]);
            $section_progress = $stmt->fetch();
            
            if ($section_progress) {
                $stmt = $pdo->prepare("UPDATE section_progress SET completed = 1, completed_at = NOW() WHERE id = :id");
                $stmt->execute(['id' => $section_progress['id']]);
            } else {
                $stmt = $pdo->prepare("INSERT INTO section_progress (enrollment_id, section_id, completed, completed_at) 
                                      VALUES (:enrollment_id, :section_id, 1, NOW())");
                $stmt->execute([
                    'enrollment_id' => $enrollment['id'],
                    'section_id' => $section_id
                ]);
            }
            
            // Update course progress
            updateCourseProgress($pdo, $enrollment['id']);
            
            $success = "Section marked as completed!";
        }
        
        header("Location: " . $_SERVER['HTTP_REFERER']);
        exit();
    } catch (PDOException $e) {
        $error = "Database error: " . $e->getMessage();
    }
}

// Delete course function
function handleDeleteCourse($pdo) {
    if (!isset($_SESSION['user']) || ($_SESSION['user']['role'] !== 'admin' && $_SESSION['user']['role'] !== 'superadmin')) return;
    
    global $error, $success;
    
    $course_id = $_GET['course_id'];
    
    try {
        // Create notification for instructor
        $stmt = $pdo->prepare("SELECT instructor_id, title FROM courses WHERE id = :course_id");
        $stmt->execute(['course_id' => $course_id]);
        $course = $stmt->fetch();
        
        if ($course) {
            createNotification($pdo, $course['instructor_id'], "Course Deleted", "Your course '{$course['title']}' has been deleted by the administrator", "course_deleted");
        }
        
        $stmt = $pdo->prepare("DELETE FROM courses WHERE id = :course_id");
        $stmt->execute(['course_id' => $course_id]);
        
        $success = "Course deleted successfully!";
        header("Location: " . $_SERVER['PHP_SELF'] . "?page=admin_courses");
        exit();
    } catch (PDOException $e) {
        $error = "Database error: " . $e->getMessage();
    }
}

// Mark notification as read function
function handleMarkNotificationRead($pdo) {
    if (!isset($_SESSION['user'])) return;
    
    $notification_id = $_GET['notification_id'];
    $user_id = $_SESSION['user']['id'];
    
    try {
        $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE id = :notification_id AND user_id = :user_id");
        $stmt->execute(['notification_id' => $notification_id, 'user_id' => $user_id]);
        
        header("Location: " . $_SERVER['HTTP_REFERER']);
        exit();
    } catch (PDOException $e) {
        // Silently fail
    }
}

// Logout function
function handleLogout() {
    session_destroy();
    header("Location: " . $_SERVER['PHP_SELF']);
    exit();
}

// Update course progress function
function updateCourseProgress($pdo, $enrollment_id) {
    try {
        // Get total sections in course
        $stmt = $pdo->prepare("
            SELECT COUNT(s.id) as total_sections
            FROM course_sections s
            JOIN enrollments e ON s.course_id = e.course_id
            WHERE e.id = :enrollment_id
        ");
        $stmt->execute(['enrollment_id' => $enrollment_id]);
        $total_sections = $stmt->fetch()['total_sections'];
        
        if ($total_sections > 0) {
            // Get completed sections
            $stmt = $pdo->prepare("
                SELECT COUNT(sp.id) as completed_sections
                FROM section_progress sp
                JOIN course_sections s ON sp.section_id = s.id
                JOIN enrollments e ON sp.enrollment_id = e.id
                WHERE e.id = :enrollment_id AND sp.completed = 1
            ");
            $stmt->execute(['enrollment_id' => $enrollment_id]);
            $completed_sections = $stmt->fetch()['completed_sections'];
            
            // Calculate progress percentage
            $progress = round(($completed_sections / $total_sections) * 100);
            
            // Update enrollment progress
            $stmt = $pdo->prepare("UPDATE enrollments SET progress = :progress WHERE id = :enrollment_id");
            $stmt->execute(['progress' => $progress, 'enrollment_id' => $enrollment_id]);
            
            // Check if course is completed
            if ($progress >= 100) {
                $stmt = $pdo->prepare("UPDATE enrollments SET completed = 1, completed_at = NOW() WHERE id = :enrollment_id");
                $stmt->execute(['enrollment_id' => $enrollment_id]);
                
                // Generate certificate
                $stmt = $pdo->prepare("SELECT user_id, course_id FROM enrollments WHERE id = :enrollment_id");
                $stmt->execute(['enrollment_id' => $enrollment_id]);
                $enrollment = $stmt->fetch();
                
                if ($enrollment) {
                    $certificate_code = generateCertificateCode();
                    $stmt = $pdo->prepare("INSERT INTO certificates (user_id, course_id, certificate_code) VALUES (:user_id, :course_id, :certificate_code)");
                    $stmt->execute([
                        'user_id' => $enrollment['user_id'],
                        'course_id' => $enrollment['course_id'],
                        'certificate_code' => $certificate_code
                    ]);
                    
                    // Create notification for student
                    createNotification($pdo, $enrollment['user_id'], "Course Completed", "Congratulations! You have completed the course", "course_completed");
                }
            }
        }
    } catch (PDOException $e) {
        // Silently fail
    }
}

// Create notification function
function createNotification($pdo, $user_id, $title, $message, $type) {
    try {
        $stmt = $pdo->prepare("INSERT INTO notifications (user_id, title, message, type) VALUES (:user_id, :title, :message, :type)");
        $stmt->execute([
            'user_id' => $user_id,
            'title' => $title,
            'message' => $message,
            'type' => $type
        ]);
    } catch (PDOException $e) {
        // Silently fail
    }
}

// Generate certificate code function
function generateCertificateCode() {
    return strtoupper(substr(md5(uniqid(rand(), true)), 0, 10));
}

// Get user notifications function
function getNotifications($pdo, $user_id) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM notifications WHERE user_id = :user_id ORDER BY created_at DESC LIMIT 10");
        $stmt->execute(['user_id' => $user_id]);
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}

// Get unread notifications count function
function getUnreadNotificationsCount($pdo, $user_id) {
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = :user_id AND is_read = 0");
        $stmt->execute(['user_id' => $user_id]);
        return $stmt->fetchColumn();
    } catch (PDOException $e) {
        return 0;
    }
}

// Get courses function
function getCourses($pdo, $status = null, $instructor_id = null) {
    try {
        $sql = "SELECT c.*, u.name as instructor_name 
                FROM courses c 
                LEFT JOIN users u ON c.instructor_id = u.id";
        
        $params = [];
        
        if ($status) {
            $sql .= " WHERE c.status = :status";
            $params['status'] = $status;
        }
        
        if ($instructor_id) {
            if ($status) {
                $sql .= " AND c.instructor_id = :instructor_id";
            } else {
                $sql .= " WHERE c.instructor_id = :instructor_id";
            }
            $params['instructor_id'] = $instructor_id;
        }
        
        $sql .= " ORDER BY c.created_at DESC";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}

// Get course function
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

// Get course sections function
function getCourseSections($pdo, $course_id) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM course_sections WHERE course_id = :course_id ORDER BY order_index ASC");
        $stmt->execute(['course_id' => $course_id]);
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}

// Get section materials function
function getSectionMaterials($pdo, $section_id) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM section_materials WHERE section_id = :section_id ORDER BY order_index ASC");
        $stmt->execute(['section_id' => $section_id]);
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}

// Get section quiz function
function getSectionQuiz($pdo, $section_id) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM quizzes WHERE section_id = :section_id");
        $stmt->execute(['section_id' => $section_id]);
        return $stmt->fetch();
    } catch (PDOException $e) {
        return null;
    }
}

// Get quiz questions function
function getQuizQuestions($pdo, $quiz_id) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM quiz_questions WHERE quiz_id = :quiz_id ORDER BY id ASC");
        $stmt->execute(['quiz_id' => $quiz_id]);
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}

// Get enrolled courses function
function getEnrolledCourses($pdo, $user_id) {
    try {
        $stmt = $pdo->prepare("
            SELECT c.*, e.progress, e.completed, u.name as instructor_name 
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

// Check if user is enrolled function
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

// Get section progress function
function getSectionProgress($pdo, $enrollment_id, $section_id) {
    try {
        $stmt = $pdo->prepare("
            SELECT * FROM section_progress 
            WHERE enrollment_id = :enrollment_id AND section_id = :section_id
        ");
        $stmt->execute(['enrollment_id' => $enrollment_id, 'section_id' => $section_id]);
        return $stmt->fetch();
    } catch (PDOException $e) {
        return null;
    }
}

// Get student questions function
function getStudentQuestions($pdo, $course_id = null, $answered = null) {
    try {
        $sql = "SELECT sq.*, u.name as student_name, c.title as course_title, s.title as section_title 
                FROM student_questions sq 
                JOIN users u ON sq.user_id = u.id 
                JOIN courses c ON sq.course_id = c.id 
                JOIN course_sections s ON sq.section_id = s.id";
        
        $params = [];
        
        if ($course_id) {
            $sql .= " WHERE sq.course_id = :course_id";
            $params['course_id'] = $course_id;
        }
        
        if ($answered !== null) {
            if ($course_id) {
                $sql .= " AND sq.answer IS " . ($answered ? "NOT NULL" : "NULL");
            } else {
                $sql .= " WHERE sq.answer IS " . ($answered ? "NOT NULL" : "NULL");
            }
        }
        
        $sql .= " ORDER BY sq.asked_at DESC";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}

// Get certificate function
function getCertificate($pdo, $user_id, $course_id) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM certificates WHERE user_id = :user_id AND course_id = :course_id");
        $stmt->execute(['user_id' => $user_id, 'course_id' => $course_id]);
        return $stmt->fetch();
    } catch (PDOException $e) {
        return null;
    }
}

// Initialize variables
$error = '';
$success = '';
$page = isset($_GET['page']) ? $_GET['page'] : 'home';
$user = isset($_SESSION['user']) ? $_SESSION['user'] : null;

// Get notifications if user is logged in
if ($user) {
    $notifications = getNotifications($pdo, $user['id']);
    $unread_notifications_count = getUnreadNotificationsCount($pdo, $user['id']);
}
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
        
        .notification-badge {
            position: relative;
        }
        
        .badge {
            position: absolute;
            top: -5px;
            right: -5px;
            background-color: var(--warning);
            color: white;
            border-radius: 50%;
            width: 18px;
            height: 18px;
            font-size: 0.7rem;
            display: flex;
            align-items: center;
            justify-content: center;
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
        
        .btn-success {
            background: var(--success);
            color: white;
        }
        
        .btn-warning {
            background: var(--warning);
            color: white;
        }
        
        .btn-danger {
            background: #dc3545;
            color: white;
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
        
        .form-group input, .form-group select, .form-group textarea {
            width: 100%;
            padding: 0.8rem;
            border: 1px solid var(--light-gray);
            border-radius: 4px;
            font-size: 1rem;
        }
        
        .form-group textarea {
            min-height: 100px;
            resize: vertical;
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
        
        /* Quiz Styles */
        .quiz-container {
            margin-top: 2rem;
        }
        
        .quiz-question {
            margin-bottom: 2rem;
            padding: 1.5rem;
            border: 1px solid var(--light-gray);
            border-radius: var(--border-radius);
            background: white;
        }
        
        .quiz-options {
            margin-top: 1rem;
        }
        
        .quiz-option {
            display: block;
            margin-bottom: 0.5rem;
            padding: 0.8rem;
            border: 1px solid var(--light-gray);
            border-radius: 4px;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .quiz-option:hover {
            background-color: #f0f5ff;
        }
        
        .quiz-option input {
            margin-right: 10px;
        }
        
        /* Notification Styles */
        .notification-container {
            position: fixed;
            top: 80px;
            right: 20px;
            width: 350px;
            max-height: 400px;
            overflow-y: auto;
            background: white;
            border-radius: var(--border-radius);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
            z-index: 1000;
            display: none;
        }
        
        .notification-header {
            padding: 1rem;
            border-bottom: 1px solid var(--light-gray);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .notification-item {
            padding: 1rem;
            border-bottom: 1px solid var(--light-gray);
            cursor: pointer;
        }
        
        .notification-item.unread {
            background-color: #f0f7ff;
        }
        
        .notification-title {
            font-weight: 600;
            margin-bottom: 0.5rem;
        }
        
        .notification-time {
            font-size: 0.8rem;
            color: var(--gray);
        }
        
        /* Material Styles */
        .material-item {
            margin-bottom: 1.5rem;
            padding: 1.5rem;
            border: 1px solid var(--light-gray);
            border-radius: var(--border-radius);
            background: white;
        }
        
        .material-title {
            font-weight: 600;
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        /* Certificate Styles */
        .certificate {
            border: 2px solid #d4af37;
            padding: 2rem;
            text-align: center;
            background: #fffdf0;
            margin: 2rem auto;
            max-width: 800px;
        }
        
        .certificate-title {
            font-size: 2.5rem;
            color: #d4af37;
            margin-bottom: 1rem;
        }
        
        .certificate-subtitle {
            font-size: 1.2rem;
            margin-bottom: 2rem;
        }
        
        .certificate-body {
            margin-bottom: 2rem;
        }
        
        .certificate-footer {
            margin-top: 2rem;
            display: flex;
            justify-content: space-around;
        }
        
        .certificate-signature {
            border-top: 1px solid #000;
            padding-top: 0.5rem;
            width: 200px;
        }
        
        /* Badge Styles */
        .status-badge {
            padding: 0.3rem 0.8rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        
        .status-draft {
            background-color: #6c757d;
            color: white;
        }
        
        .status-pending {
            background-color: #ffc107;
            color: black;
        }
        
        .status-approved {
            background-color: #28a745;
            color: white;
        }
        
        .status-rejected {
            background-color: #dc3545;
            color: white;
        }
        
        /* Tab Styles */
        .tab-content {
            display: none;
        }
        
        .tab-content.active {
            display: block;
        }
        
        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
            z-index: 1000;
            justify-content: center;
            align-items: center;
        }
        
        .modal-content {
            background-color: white;
            padding: 2rem;
            border-radius: var(--border-radius);
            width: 90%;
            max-width: 500px;
            max-height: 80vh;
            overflow-y: auto;
        }
        
        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
        }
        
        .modal-title {
            font-size: 1.5rem;
            font-weight: 600;
        }
        
        .close-modal {
            cursor: pointer;
            font-size: 1.5rem;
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
                    Student: <code>student</code> / Password: <code>password</code><br>
                    Instructor: <code>instructor</code> / Password: <code>instructor123</code><br>
                    Admin: <code>admin</code> / Password: <code>admin123</code><br>
                    Super Admin: <code>superadmin</code> / Password: <code>superadmin123</code>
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
                
                <div class="form-group">
                    <label for="role">Role</label>
                    <select id="role" name="role">
                        <option value="student">Student</option>
                        <option value="instructor">Instructor</option>
                    </select>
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
                <div class="notification-badge" onclick="toggleNotifications()">
                    <i class="fas fa-bell"></i>
                    <?php if ($unread_notifications_count > 0): ?>
                        <span class="badge"><?php echo $unread_notifications_count; ?></span>
                    <?php endif; ?>
                </div>
                <div class="avatar"><?php echo strtoupper(substr($user['name'], 0, 1)); ?></div>
                <span><?php echo $user['name']; ?> (<?php echo $user['role']; ?>)</span>
                <a href="?action=logout" style="color: white; margin-left: 15px;"><i class="fas fa-sign-out-alt"></i></a>
            </div>
        </header>
        
        <div class="notification-container" id="notificationContainer">
            <div class="notification-header">
                <h3>Notifications</h3>
                <span onclick="toggleNotifications()"><i class="fas fa-times"></i></span>
            </div>
            <?php if (count($notifications) > 0): ?>
                <?php foreach ($notifications as $notification): ?>
                    <div class="notification-item <?php echo $notification['is_read'] ? '' : 'unread'; ?>" onclick="markNotificationRead(<?php echo $notification['id']; ?>)">
                        <div class="notification-title"><?php echo $notification['title']; ?></div>
                        <div class="notification-message"><?php echo $notification['message']; ?></div>
                        <div class="notification-time"><?php echo date('M j, Y g:i A', strtotime($notification['created_at'])); ?></div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="notification-item">
                    <div class="notification-message">No notifications</div>
                </div>
            <?php endif; ?>
        </div>
        
        <aside class="sidebar">
            <ul class="sidebar-menu">
                <li class="menu-item <?php echo $page === 'home' ? 'active' : ''; ?>">
                    <a href="?page=home" style="display: flex; align-items: center; gap: 12px; text-decoration: none; color: inherit;">
                        <i class="fas fa-home"></i>
                        <span>Dashboard</span>
                    </a>
                </li>
                
                <?php if ($user['role'] === 'student'): ?>
                    <li class="menu-item <?php echo $page === 'my_courses' ? 'active' : ''; ?>">
                        <a href="?page=my_courses" style="display: flex; align-items: center; gap: 12px; text-decoration: none; color: inherit;">
                            <i class="fas fa-book"></i>
                            <span>My Courses</span>
                        </a>
                    </li>
                    <li class="menu-item <?php echo $page === 'browse_courses' ? 'active' : ''; ?>">
                        <a href="?page=browse_courses" style="display: flex; align-items: center; gap: 12px; text-decoration: none; color: inherit;">
                            <i class="fas fa-search"></i>
                            <span>Browse Courses</span>
                        </a>
                    </li>
                    <li class="menu-item <?php echo $page === 'certificates' ? 'active' : ''; ?>">
                        <a href="?page=certificates" style="display: flex; align-items: center; gap: 12px; text-decoration: none; color: inherit;">
                            <i class="fas fa-certificate"></i>
                            <span>Certificates</span>
                        </a>
                    </li>
                <?php endif; ?>
                
                <?php if ($user['role'] === 'instructor'): ?>
                    <li class="menu-item <?php echo $page === 'instructor_courses' ? 'active' : ''; ?>">
                        <a href="?page=instructor_courses" style="display: flex; align-items: center; gap: 12px; text-decoration: none; color: inherit;">
                            <i class="fas fa-book"></i>
                            <span>My Courses</span>
                        </a>
                    </li>
                    <li class="menu-item <?php echo $page === 'create_course' ? 'active' : ''; ?>">
                        <a href="?page=create_course" style="display: flex; align-items: center; gap: 12px; text-decoration: none; color: inherit;">
                            <i class="fas fa-plus"></i>
                            <span>Create Course</span>
                        </a>
                    </li>
                    <li class="menu-item <?php echo $page === 'instructor_questions' ? 'active' : ''; ?>">
                        <a href="?page=instructor_questions" style="display: flex; align-items: center; gap: 12px; text-decoration: none; color: inherit;">
                            <i class="fas fa-question-circle"></i>
                            <span>Student Questions</span>
                        </a>
                    </li>
                <?php endif; ?>
                
                <?php if ($user['role'] === 'admin' || $user['role'] === 'superadmin'): ?>
                    <li class="menu-item <?php echo $page === 'admin_courses' ? 'active' : ''; ?>">
                        <a href="?page=admin_courses" style="display: flex; align-items: center; gap: 12px; text-decoration: none; color: inherit;">
                            <i class="fas fa-book"></i>
                            <span>Course Approval</span>
                        </a>
                    </li>
                    <li class="menu-item <?php echo $page === 'manage_users' ? 'active' : ''; ?>">
                        <a href="?page=manage_users" style="display: flex; align-items: center; gap: 12px; text-decoration: none; color: inherit;">
                            <i class="fas fa-users"></i>
                            <span>Manage Users</span>
                        </a>
                    </li>
                <?php endif; ?>
                
                <li class="menu-item <?php echo $page === 'profile' ? 'active' : ''; ?>">
                    <a href="?page=profile" style="display: flex; align-items: center; gap: 12px; text-decoration: none; color: inherit;">
                        <i class="fas fa-user"></i>
                        <span>Profile</span>
                    </a>
                </li>
            </ul>
        </aside>
        
        <main>
            <?php if ($page === 'home'): ?>
                <h1 class="page-title">
                    <i class="fas fa-home"></i>
                    Dashboard
                </h1>
                
                <?php if ($user['role'] === 'student'): ?>
                    <?php
                    $enrolled_courses = getEnrolledCourses($pdo, $user['id']);
                    $total_courses = count($enrolled_courses);
                    $completed_courses = 0;
                    $total_progress = 0;
                    
                    foreach ($enrolled_courses as $course) {
                        if ($course['completed']) {
                            $completed_courses++;
                        }
                        $total_progress += $course['progress'];
                    }
                    
                    $avg_progress = $total_courses > 0 ? round($total_progress / $total_courses) : 0;
                    ?>
                    <div class="dashboard-cards">
                        <div class="card stat-card">
                            <div class="stat-value"><?php echo $total_courses; ?></div>
                            <div class="stat-label">Enrolled Courses</div>
                            <i class="fas fa-book stat-icon"></i>
                        </div>
                        
                        <div class="card stat-card">
                            <div class="stat-value"><?php echo $completed_courses; ?></div>
                            <div class="stat-label">Completed Courses</div>
                            <i class="fas fa-certificate stat-icon"></i>
                        </div>
                        
                        <div class="card stat-card">
                            <div class="stat-value"><?php echo $avg_progress; ?>%</div>
                            <div class="stat-label">Average Progress</div>
                            <i class="fas fa-chart-line stat-icon"></i>
                        </div>
                        
                        <div class="card stat-card">
                            <div class="stat-value"><?php echo $unread_notifications_count; ?></div>
                            <div class="stat-label">Unread Notifications</div>
                            <i class="fas fa-bell stat-icon"></i>
                        </div>
                    </div>
                    
                    <div class="card">
                        <div class="card-header">
                            <h2 class="card-title">My Courses</h2>
                            <a href="?page=my_courses" class="see-all">See All</a>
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
                    
                <?php elseif ($user['role'] === 'instructor'): ?>
                    <?php
                    $my_courses = getCourses($pdo, null, $user['id']);
                    $total_courses = count($my_courses);
                    $published_courses = 0;
                    $pending_courses = 0;
                    
                    foreach ($my_courses as $course) {
                        if ($course['status'] === 'approved') {
                            $published_courses++;
                        } elseif ($course['status'] === 'pending') {
                            $pending_courses++;
                        }
                    }
                    
                    // Get student questions
                    $questions = getStudentQuestions($pdo, null, false);
                    $my_questions = 0;
                    
                    foreach ($questions as $question) {
                        // Check if this question is for one of my courses
                        $stmt = $pdo->prepare("SELECT instructor_id FROM courses WHERE id = :course_id");
                        $stmt->execute(['course_id' => $question['course_id']]);
                        $course = $stmt->fetch();
                        
                        if ($course && $course['instructor_id'] == $user['id']) {
                            $my_questions++;
                        }
                    }
                    ?>
                    <div class="dashboard-cards">
                        <div class="card stat-card">
                            <div class="stat-value"><?php echo $total_courses; ?></div>
                            <div class="stat-label">Total Courses</div>
                            <i class="fas fa-book stat-icon"></i>
                        </div>
                        
                        <div class="card stat-card">
                            <div class="stat-value"><?php echo $published_courses; ?></div>
                            <div class="stat-label">Published Courses</div>
                            <i class="fas fa-check-circle stat-icon"></i>
                        </div>
                        
                        <div class="card stat-card">
                            <div class="stat-value"><?php echo $pending_courses; ?></div>
                            <div class="stat-label">Pending Courses</div>
                            <i class="fas fa-clock stat-icon"></i>
                        </div>
                        
                        <div class="card stat-card">
                            <div class="stat-value"><?php echo $my_questions; ?></div>
                            <div class="stat-label">Pending Questions</div>
                            <i class="fas fa-question-circle stat-icon"></i>
                        </div>
                    </div>
                    
                    <div class="card">
                        <div class="card-header">
                            <h2 class="card-title">My Courses</h2>
                            <a href="?page=instructor_courses" class="see-all">See All</a>
                        </div>
                        
                        <ul class="course-list">
                            <?php foreach ($my_courses as $course): ?>
                            <li class="course-item">
                                <div class="course-info">
                                    <div class="course-icon">
                                        <i class="fas fa-book"></i>
                                    </div>
                                    <div>
                                        <div class="course-title"><?php echo $course['title']; ?></div>
                                        <div class="course-desc"><?php echo $course['description']; ?></div>
                                        <div>
                                            <span class="status-badge status-<?php echo $course['status']; ?>">
                                                <?php echo ucfirst($course['status']); ?>
                                            </span>
                                        </div>
                                    </div>
                                </div>
                                <a href="?page=edit_course&id=<?php echo $course['id']; ?>" class="btn btn-primary">Edit</a>
                            </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    
                <?php elseif ($user['role'] === 'admin' || $user['role'] === 'superadmin'): ?>
                    <?php
                    $all_courses = getCourses($pdo);
                    $total_courses = count($all_courses);
                    $pending_courses = 0;
                    
                    foreach ($all_courses as $course) {
                        if ($course['status'] === 'pending') {
                            $pending_courses++;
                        }
                    }
                    
                    // Get all users
                    $stmt = $pdo->prepare("SELECT COUNT(*) FROM users");
                    $stmt->execute();
                    $total_users = $stmt->fetchColumn();
                    
                    // Get all instructors
                    $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role = 'instructor'");
                    $stmt->execute();
                    $total_instructors = $stmt->fetchColumn();
                    
                    // Get all students
                    $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role = 'student'");
                    $stmt->execute();
                    $total_students = $stmt->fetchColumn();
                    ?>
                    <div class="dashboard-cards">
                        <div class="card stat-card">
                            <div class="stat-value"><?php echo $total_courses; ?></div>
                            <div class="stat-label">Total Courses</div>
                            <i class="fas fa-book stat-icon"></i>
                        </div>
                        
                        <div class="card stat-card">
                            <div class="stat-value"><?php echo $pending_courses; ?></div>
                            <div class="stat-label">Pending Approval</div>
                            <i class="fas fa-clock stat-icon"></i>
                        </div>
                        
                        <div class="card stat-card">
                            <div class="stat-value"><?php echo $total_users; ?></div>
                            <div class="stat-label">Total Users</div>
                            <i class="fas fa-users stat-icon"></i>
                        </div>
                        
                        <div class="card stat-card">
                            <div class="stat-value"><?php echo $unread_notifications_count; ?></div>
                            <div class="stat-label">Unread Notifications</div>
                            <i class="fas fa-bell stat-icon"></i>
                        </div>
                    </div>
                    
                    <div class="card">
                        <div class="card-header">
                            <h2 class="card-title">Courses Pending Approval</h2>
                            <a href="?page=admin_courses" class="see-all">See All</a>
                        </div>
                        
                        <ul class="course-list">
                            <?php 
                            $pending_courses_list = array_filter($all_courses, function($course) {
                                return $course['status'] === 'pending';
                            });
                            
                            if (count($pending_courses_list) > 0): 
                                foreach ($pending_courses_list as $course): 
                            ?>
                            <li class="course-item">
                                <div class="course-info">
                                    <div class="course-icon">
                                        <i class="fas fa-book"></i>
                                    </div>
                                    <div>
                                        <div class="course-title"><?php echo $course['title']; ?></div>
                                        <div class="course-desc"><?php echo $course['description']; ?></div>
                                        <div>Instructor: <?php echo $course['instructor_name']; ?></div>
                                    </div>
                                </div>
                                <div>
                                    <form method="post" style="display: inline-block;">
                                        <input type="hidden" name="course_id" value="<?php echo $course['id']; ?>">
                                        <button type="submit" name="approve_course" class="btn btn-success btn-sm">Approve</button>
                                    </form>
                                    <button onclick="openRejectModal(<?php echo $course['id']; ?>)" class="btn btn-danger btn-sm">Reject</button>
                                </div>
                            </li>
                            <?php 
                                endforeach;
                            else: 
                            ?>
                            <li style="padding: 2rem; text-align: center;">
                                <p>No courses pending approval</p>
                            </li>
                            <?php endif; ?>
                        </ul>
                    </div>
                    
                    <!-- Reject Course Modal -->
                    <div class="modal" id="rejectModal">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h2 class="modal-title">Reject Course</h2>
                                <span class="close-modal" onclick="closeModal('rejectModal')">&times;</span>
                            </div>
                            <form method="post">
                                <input type="hidden" name="course_id" id="rejectCourseId">
                                <div class="form-group">
                                    <label for="reason">Reason for rejection</label>
                                    <textarea id="reason" name="reason" required></textarea>
                                </div>
                                <div class="form-actions">
                                    <button type="button" class="btn" onclick="closeModal('rejectModal')">Cancel</button>
                                    <button type="submit" name="reject_course" class="btn btn-danger">Reject Course</button>
                                </div>
                            </form>
                        </div>
                    </div>
                    
                <?php endif; ?>
                
            <?php elseif ($page === 'my_courses' && $user['role'] === 'student'): ?>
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
                            <a href="?page=browse_courses" class="btn btn-primary" style="margin-top: 1rem;">Browse Courses</a>
                        </li>
                        <?php endif; ?>
                    </ul>
                </div>
                
            <?php elseif ($page === 'browse_courses' && $user['role'] === 'student'): ?>
                <h1 class="page-title">
                    <i class="fas fa-search"></i>
                    Browse Courses
                </h1>
                
                <div class="card">
                    <ul class="course-list">
                        <?php 
                        $courses = getCourses($pdo, 'approved');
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
                                        | <i class="fas fa-level-up-alt"></i> <?php echo ucfirst($course['level']); ?>
                                        | <i class="fas fa-tag"></i> <?php echo $course['category']; ?>
                                        <?php if ($course['price'] > 0): ?>
                                            | <i class="fas fa-dollar-sign"></i> <?php echo $course['price']; ?>
                                        <?php else: ?>
                                            | <span style="color: var(--success);">Free</span>
                                        <?php endif; ?>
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
                $sections = getCourseSections($pdo, $course_id);
                $is_enrolled = isEnrolled($pdo, $user['id'], $course_id);
                
                if (!$course) {
                    echo "<p>Course not found.</p>";
                } elseif ($course['status'] !== 'approved' && $user['role'] !== 'instructor' && $user['role'] !== 'admin' && $user['role'] !== 'superadmin') {
                    echo "<p>This course is not available yet.</p>";
                } elseif (!$is_enrolled && $user['role'] === 'student') {
                    echo "<p>You are not enrolled in this course.</p>";
                    echo "<a href='?action=enroll&course_id=$course_id' class='btn btn-primary'>Enroll Now</a>";
                } else {
                    // Get enrollment ID for progress tracking
                    $enrollment_id = null;
                    if ($user['role'] === 'student') {
                        $stmt = $pdo->prepare("SELECT id FROM enrollments WHERE user_id = :user_id AND course_id = :course_id");
                        $stmt->execute(['user_id' => $user['id'], 'course_id' => $course_id]);
                        $enrollment = $stmt->fetch();
                        $enrollment_id = $enrollment ? $enrollment['id'] : null;
                    }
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
                            | <i class="fas fa-level-up-alt"></i> Level: <?php echo ucfirst($course['level']); ?>
                            | <i class="fas fa-tag"></i> Category: <?php echo $course['category']; ?>
                            <?php if ($course['price'] > 0): ?>
                                | <i class="fas fa-dollar-sign"></i> Price: <?php echo $course['price']; ?>
                            <?php else: ?>
                                | <span style="color: var(--success);">Free</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <h3>Course Content</h3>
                    <ul class="lesson-list">
                        <?php foreach ($sections as $section): 
                            $materials = getSectionMaterials($pdo, $section['id']);
                            $quiz = getSectionQuiz($pdo, $section['id']);
                            
                            // Check if section is completed
                            $section_completed = false;
                            if ($enrollment_id) {
                                $section_progress = getSectionProgress($pdo, $enrollment_id, $section['id']);
                                $section_completed = $section_progress && $section_progress['completed'];
                            }
                        ?>
                        <li class="lesson-item">
                            <div class="lesson-info">
                                <div class="lesson-icon <?php echo $section_completed ? 'lesson-completed' : ''; ?>">
                                    <i class="fas <?php echo $section_completed ? 'fa-check' : 'fa-book'; ?>"></i>
                                </div>
                                <div>
                                    <div class="course-title"><?php echo $section['title']; ?></div>
                                    <div class="course-desc"><?php echo $section['description']; ?></div>
                                </div>
                            </div>
                            <div>
                                <a href="?page=section&id=<?php echo $section['id']; ?>" class="btn btn-primary btn-sm">View</a>
                                <?php if ($section_completed): ?>
                                    <span style="color: var(--success); margin-left: 10px;"><i class="fas fa-check-circle"></i> Completed</span>
                                <?php endif; ?>
                            </div>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                
                <!-- Ask Question Button -->
                <div style="margin-top: 2rem; text-align: center;">
                    <button onclick="openQuestionModal()" class="btn btn-primary">
                        <i class="fas fa-question-circle"></i> Ask a Question
                    </button>
                </div>
                
                <!-- Ask Question Modal -->
                <div class="modal" id="questionModal">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h2 class="modal-title">Ask a Question</h2>
                            <span class="close-modal" onclick="closeModal('questionModal')">&times;</span>
                        </div>
                        <form method="post">
                            <input type="hidden" name="course_id" value="<?php echo $course_id; ?>">
                            <div class="form-group">
                                <label for="section_id">Select Section</label>
                                <select id="section_id" name="section_id" required>
                                    <option value="">Select a section</option>
                                    <?php foreach ($sections as $section): ?>
                                        <option value="<?php echo $section['id']; ?>"><?php echo $section['title']; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="question">Your Question</label>
                                <textarea id="question" name="question" required></textarea>
                            </div>
                            <div class="form-actions">
                                <button type="button" class="btn" onclick="closeModal('questionModal')">Cancel</button>
                                <button type="submit" name="ask_question" class="btn btn-primary">Submit Question</button>
                            </div>
                        </form>
                    </div>
                </div>
                
                <?php } ?>
                
            <?php elseif ($page === 'section' && isset($_GET['id'])): ?>
                <?php
                $section_id = $_GET['id'];
                $stmt = $pdo->prepare("
                    SELECT s.*, c.title as course_title, c.id as course_id 
                    FROM course_sections s 
                    JOIN courses c ON s.course_id = c.id 
                    WHERE s.id = :section_id
                ");
                $stmt->execute(['section_id' => $section_id]);
                $section = $stmt->fetch();
                
                if (!$section) {
                    echo "<p>Section not found.</p>";
                } else {
                    $materials = getSectionMaterials($pdo, $section_id);
                    $quiz = getSectionQuiz($pdo, $section_id);
                    
                    // Check if user is enrolled
                    $is_enrolled = isEnrolled($pdo, $user['id'], $section['course_id']);
                    
                    if (!$is_enrolled && $user['role'] === 'student') {
                        echo "<p>You are not enrolled in this course.</p>";
                    } else {
                        // Get enrollment ID for progress tracking
                        $enrollment_id = null;
                        if ($user['role'] === 'student') {
                            $stmt = $pdo->prepare("SELECT id FROM enrollments WHERE user_id = :user_id AND course_id = :course_id");
                            $stmt->execute(['user_id' => $user['id'], 'course_id' => $section['course_id']]);
                            $enrollment = $stmt->fetch();
                            $enrollment_id = $enrollment ? $enrollment['id'] : null;
                        }
                    }
                ?>
                <h1 class="page-title">
                    <i class="fas fa-book"></i>
                    <?php echo $section['course_title']; ?> - <?php echo $section['title']; ?>
                </h1>
                
                <div class="card">
                    <div style="margin-bottom: 1.5rem;">
                        <p><?php echo $section['description']; ?></p>
                    </div>
                    
                    <h3>Learning Materials</h3>
                    <?php if (count($materials) > 0): ?>
                        <?php foreach ($materials as $material): ?>
                            <div class="material-item">
                                <div class="material-title">
                                    <i class="fas 
                                        <?php 
                                        switch($material['type']) {
                                            case 'pdf': echo 'fa-file-pdf'; break;
                                            case 'video': echo 'fa-video'; break;
                                            case 'link': echo 'fa-link'; break;
                                            default: echo 'fa-file-alt';
                                        }
                                        ?>
                                    "></i>
                                    <?php echo $material['title']; ?>
                                </div>
                                
                                <?php if ($material['type'] === 'text'): ?>
                                    <div><?php echo $material['content']; ?></div>
                                <?php elseif ($material['type'] === 'pdf' && $material['file_path']): ?>
                                    <div>
                                        <a href="<?php echo $material['file_path']; ?>" target="_blank" class="btn btn-primary btn-sm">
                                            <i class="fas fa-download"></i> Download PDF
                                        </a>
                                    </div>
                                <?php elseif ($material['type'] === 'video'): ?>
                                    <div>
                                        <video controls style="max-width: 100%;">
                                            <source src="<?php echo $material['content']; ?>" type="video/mp4">
                                            Your browser does not support the video tag.
                                        </video>
                                    </div>
                                <?php elseif ($material['type'] === 'link'): ?>
                                    <div>
                                        <a href="<?php echo $material['content']; ?>" target="_blank" class="btn btn-primary btn-sm">
                                            <i class="fas fa-external-link-alt"></i> Open Link
                                        </a>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p>No materials available for this section yet.</p>
                    <?php endif; ?>
                    
                    <?php if ($quiz): ?>
                        <h3>Quiz</h3>
                        <div class="material-item">
                            <div class="material-title">
                                <i class="fas fa-question-circle"></i>
                                <?php echo $quiz['title']; ?>
                            </div>
                            <p><?php echo $quiz['description']; ?></p>
                            <p>Time Limit: <?php echo $quiz['time_limit']; ?> minutes | Pass Percentage: <?php echo $quiz['pass_percentage']; ?>%</p>
                            <a href="?page=quiz&id=<?php echo $quiz['id']; ?>" class="btn btn-primary">Take Quiz</a>
                        </div>
                    <?php endif; ?>
                    
                    <?php if ($user['role'] === 'student' && $enrollment_id && !$quiz): ?>
                        <div style="margin-top: 2rem; text-align: center;">
                            <a href="?action=complete_section&section_id=<?php echo $section_id; ?>" class="btn btn-success">
                                <i class="fas fa-check"></i> Mark as Completed
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
                
                <?php } ?>
                
            <?php elseif ($page === 'quiz' && isset($_GET['id'])): ?>
                <?php
                $quiz_id = $_GET['id'];
                $quiz = $pdo->prepare("SELECT * FROM quizzes WHERE id = :quiz_id");
                $quiz->execute(['quiz_id' => $quiz_id]);
                $quiz = $quiz->fetch();
                
                if (!$quiz) {
                    echo "<p>Quiz not found.</p>";
                } else {
                    $questions = getQuizQuestions($pdo, $quiz_id);
                    
                    // Get section and course info
                    $stmt = $pdo->prepare("
                        SELECT s.*, c.title as course_title, c.id as course_id 
                        FROM course_sections s 
                        JOIN courses c ON s.course_id = c.id 
                        WHERE s.id = :section_id
                    ");
                    $stmt->execute(['section_id' => $quiz['section_id']]);
                    $section = $stmt->fetch();
                    
                    // Check if user is enrolled
                    $is_enrolled = isEnrolled($pdo, $user['id'], $section['course_id']);
                    
                    if (!$is_enrolled && $user['role'] === 'student') {
                        echo "<p>You are not enrolled in this course.</p>";
                    } else {
                ?>
                <h1 class="page-title">
                    <i class="fas fa-question-circle"></i>
                    <?php echo $quiz['title']; ?>
                </h1>
                
                <div class="card">
                    <div style="margin-bottom: 1.5rem;">
                        <p><?php echo $quiz['description']; ?></p>
                        <div style="font-size: 0.9rem; color: var(--gray); margin-top: 10px;">
                            Time Limit: <?php echo $quiz['time_limit']; ?> minutes | 
                            Pass Percentage: <?php echo $quiz['pass_percentage']; ?>% | 
                            Max Attempts: <?php echo $quiz['max_attempts']; ?>
                        </div>
                    </div>
                    
                    <?php if (count($questions) > 0): ?>
                        <form method="post" class="quiz-container">
                            <input type="hidden" name="quiz_id" value="<?php echo $quiz_id; ?>">
                            
                            <?php foreach ($questions as $index => $question): ?>
                                <div class="quiz-question">
                                    <h4>Question <?php echo $index + 1; ?> (<?php echo $question['points']; ?> points)</h4>
                                    <p><?php echo $question['question']; ?></p>
                                    
                                    <div class="quiz-options">
                                        <label class="quiz-option">
                                            <input type="radio" name="answers[<?php echo $question['id']; ?>]" value="1" required>
                                            <?php echo $question['option1']; ?>
                                        </label>
                                        
                                        <label class="quiz-option">
                                            <input type="radio" name="answers[<?php echo $question['id']; ?>]" value="2">
                                            <?php echo $question['option2']; ?>
                                        </label>
                                        
                                        <?php if (!empty($question['option3'])): ?>
                                            <label class="quiz-option">
                                                <input type="radio" name="answers[<?php echo $question['id']; ?>]" value="3">
                                                <?php echo $question['option3']; ?>
                                            </label>
                                        <?php endif; ?>
                                        
                                        <?php if (!empty($question['option4'])): ?>
                                            <label class="quiz-option">
                                                <input type="radio" name="answers[<?php echo $question['id']; ?>]" value="4">
                                                <?php echo $question['option4']; ?>
                                            </label>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                            
                            <div class="form-actions">
                                <button type="submit" name="submit_quiz" class="btn btn-primary">Submit Quiz</button>
                            </div>
                        </form>
                    <?php else: ?>
                        <p>No questions available for this quiz yet.</p>
                    <?php endif; ?>
                </div>
                
                <?php 
                    } 
                }
                ?>
                
            <?php elseif ($page === 'certificates' && $user['role'] === 'student'): ?>
                <h1 class="page-title">
                    <i class="fas fa-certificate"></i>
                    My Certificates
                </h1>
                
                <div class="card">
                    <?php
                    $stmt = $pdo->prepare("
                        SELECT c.*, cr.title as course_title, cr.description as course_description 
                        FROM certificates c 
                        JOIN courses cr ON c.course_id = cr.id 
                        WHERE c.user_id = :user_id 
                        ORDER BY c.issue_date DESC
                    ");
                    $stmt->execute(['user_id' => $user['id']]);
                    $certificates = $stmt->fetchAll();
                    
                    if (count($certificates) > 0): 
                        foreach ($certificates as $certificate): 
                    ?>
                        <div class="certificate">
                            <div class="certificate-title">Certificate of Completion</div>
                            <div class="certificate-subtitle">This certifies that</div>
                            <div class="certificate-body">
                                <h2><?php echo $user['name']; ?></h2>
                                <p>has successfully completed the course</p>
                                <h3><?php echo $certificate['course_title']; ?></h3>
                                <p>on <?php echo date('F j, Y', strtotime($certificate['issue_date'])); ?></p>
                            </div>
                            <div class="certificate-footer">
                                <div class="certificate-signature">
                                    <p>Instructor Signature</p>
                                </div>
                                <div class="certificate-signature">
                                    <p>Certificate ID: <?php echo $certificate['certificate_code']; ?></p>
                                </div>
                            </div>
                        </div>
                    <?php 
                        endforeach;
                    else: 
                    ?>
                        <p>You haven't earned any certificates yet. Complete a course to receive your first certificate!</p>
                    <?php endif; ?>
                </div>
                
            <?php elseif ($page === 'instructor_courses' && $user['role'] === 'instructor'): ?>
                <h1 class="page-title">
                    <i class="fas fa-book"></i>
                    My Courses
                </h1>
                
                <div class="card">
                    <div class="card-header">
                        <h2 class="card-title">My Courses</h2>
                        <a href="?page=create_course" class="btn btn-primary">Create New Course</a>
                    </div>
                    
                    <ul class="course-list">
                        <?php 
                        $my_courses = getCourses($pdo, null, $user['id']);
                        if (count($my_courses) > 0): 
                            foreach ($my_courses as $course): 
                        ?>
                        <li class="course-item">
                            <div class="course-info">
                                <div class="course-icon">
                                    <i class="fas fa-book"></i>
                                </div>
                                <div>
                                    <div class="course-title"><?php echo $course['title']; ?></div>
                                    <div class="course-desc"><?php echo $course['description']; ?></div>
                                    <div>
                                        <span class="status-badge status-<?php echo $course['status']; ?>">
                                            <?php echo ucfirst($course['status']); ?>
                                        </span>
                                    </div>
                                </div>
                            </div>
                            <div>
                                <a href="?page=edit_course&id=<?php echo $course['id']; ?>" class="btn btn-primary btn-sm">Edit</a>
                                <?php if ($course['status'] === 'draft'): ?>
                                    <form method="post" style="display: inline-block;">
                                        <input type="hidden" name="course_id" value="<?php echo $course['id']; ?>">
                                        <button type="submit" name="submit_course" class="btn btn-success btn-sm">Submit for Approval</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </li>
                        <?php 
                            endforeach;
                        else: 
                        ?>
                        <li style="padding: 2rem; text-align: center;">
                            <p>You haven't created any courses yet.</p>
                            <a href="?page=create_course" class="btn btn-primary" style="margin-top: 1rem;">Create Your First Course</a>
                        </li>
                        <?php endif; ?>
                    </ul>
                </div>
                
            <?php elseif ($page === 'create_course' && $user['role'] === 'instructor'): ?>
                <h1 class="page-title">
                    <i class="fas fa-plus"></i>
                    Create New Course
                </h1>
                
                <div class="card">
                    <div class="form-container">
                        <form method="post">
                            <input type="hidden" name="create_course" value="1">
                            <div class="form-group">
                                <label for="title">Course Title</label>
                                <input type="text" id="title" name="title" required>
                            </div>
                            
                            <div class="form-group">
                                <label for="description">Course Description</label>
                                <textarea id="description" name="description" required></textarea>
                            </div>
                            
                            <div class="form-group">
                                <label for="duration">Duration</label>
                                <input type="text" id="duration" name="duration" placeholder="e.g., 6 weeks" required>
                            </div>
                            
                            <div class="form-group">
                                <label for="level">Level</label>
                                <select id="level" name="level" required>
                                    <option value="beginner">Beginner</option>
                                    <option value="intermediate">Intermediate</option>
                                    <option value="advanced">Advanced</option>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label for="category">Category</label>
                                <input type="text" id="category" name="category" required>
                            </div>
                            
                            <div class="form-group">
                                <label for="price">Price (N)</label>
                                <input type="number" id="price" name="price" min="0" step="0.01" value="0" required>
                            </div>
                            
                            <div class="form-actions">
                                <button type="button" class="btn" onclick="history.back()">Cancel</button>
                                <button type="submit" class="btn btn-primary">Create Course</button>
                            </div>
                        </form>
                    </div>
                </div>
                
            <?php elseif ($page === 'edit_course' && isset($_GET['id']) && $user['role'] === 'instructor'): ?>
                <?php
                $course_id = $_GET['id'];
                $course = getCourse($pdo, $course_id);
                
                if (!$course || $course['instructor_id'] != $user['id']) {
                    echo "<p>Course not found or you don't have permission to edit it.</p>";
                } else {
                    $sections = getCourseSections($pdo, $course_id);
                ?>
                <h1 class="page-title">
                    <i class="fas fa-edit"></i>
                    Edit Course: <?php echo $course['title']; ?>
                </h1>
                
                <div class="card">
                    <div class="card-header">
                        <h2 class="card-title">Course Sections</h2>
                        <button onclick="openAddSectionModal()" class="btn btn-primary">Add Section</button>
                    </div>
                    
                    <ul class="lesson-list">
                        <?php if (count($sections) > 0): ?>
                            <?php foreach ($sections as $section): ?>
                                <li class="lesson-item">
                                    <div class="lesson-info">
                                        <div class="lesson-icon">
                                            <i class="fas fa-book"></i>
                                        </div>
                                        <div>
                                            <div class="course-title"><?php echo $section['title']; ?></div>
                                            <div class="course-desc"><?php echo $section['description']; ?></div>
                                        </div>
                                    </div>
                                    <div>
                                        <a href="?page=edit_section&id=<?php echo $section['id']; ?>" class="btn btn-primary btn-sm">Edit</a>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <li style="padding: 2rem; text-align: center;">
                                <p>No sections added yet. Add your first section to start building your course.</p>
                            </li>
                        <?php endif; ?>
                    </ul>
                    
                    <?php if ($course['status'] === 'draft'): ?>
                        <div style="margin-top: 2rem; text-align: center;">
                            <form method="post">
                                <input type="hidden" name="course_id" value="<?php echo $course_id; ?>">
                                <button type="submit" name="submit_course" class="btn btn-success">
                                    <i class="fas fa-paper-plane"></i> Submit for Approval
                                </button>
                            </form>
                        </div>
                    <?php endif; ?>
                </div>
                
                <!-- Add Section Modal -->
                <div class="modal" id="addSectionModal">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h2 class="modal-title">Add Section</h2>
                            <span class="close-modal" onclick="closeModal('addSectionModal')">&times;</span>
                        </div>
                        <form method="post">
                            <input type="hidden" name="course_id" value="<?php echo $course_id; ?>">
                            <div class="form-group">
                                <label for="title">Section Title</label>
                                <input type="text" id="title" name="title" required>
                            </div>
                            <div class="form-group">
                                <label for="description">Section Description</label>
                                <textarea id="description" name="description" required></textarea>
                            </div>
                            <div class="form-actions">
                                <button type="button" class="btn" onclick="closeModal('addSectionModal')">Cancel</button>
                                <button type="submit" name="add_section" class="btn btn-primary">Add Section</button>
                            </div>
                        </form>
                    </div>
                </div>
                
                <?php } ?>
                
            <?php elseif ($page === 'edit_section' && isset($_GET['id']) && $user['role'] === 'instructor'): ?>
                <?php
                $section_id = $_GET['id'];
                $stmt = $pdo->prepare("
                    SELECT s.*, c.title as course_title, c.id as course_id, c.instructor_id 
                    FROM course_sections s 
                    JOIN courses c ON s.course_id = c.id 
                    WHERE s.id = :section_id
                ");
                $stmt->execute(['section_id' => $section_id]);
                $section = $stmt->fetch();
                
                if (!$section || $section['instructor_id'] != $user['id']) {
                    echo "<p>Section not found or you don't have permission to edit it.</p>";
                } else {
                    $materials = getSectionMaterials($pdo, $section_id);
                    $quiz = getSectionQuiz($pdo, $section_id);
                ?>
                <h1 class="page-title">
                    <i class="fas fa-edit"></i>
                    Edit Section: <?php echo $section['title']; ?>
                </h1>
                
                <div class="card">
                    <div class="card-header">
                        <h2 class="card-title">Section Materials</h2>
                        <button onclick="openAddMaterialModal()" class="btn btn-primary">Add Material</button>
                    </div>
                    
                    <ul class="lesson-list">
                        <?php if (count($materials) > 0): ?>
                            <?php foreach ($materials as $material): ?>
                                <li class="lesson-item">
                                    <div class="lesson-info">
                                        <div class="lesson-icon">
                                            <i class="fas 
                                                <?php 
                                                switch($material['type']) {
                                                    case 'pdf': echo 'fa-file-pdf'; break;
                                                    case 'video': echo 'fa-video'; break;
                                                    case 'link': echo 'fa-link'; break;
                                                    default: echo 'fa-file-alt';
                                                }
                                                ?>
                                            "></i>
                                        </div>
                                        <div>
                                            <div class="course-title"><?php echo $material['title']; ?></div>
                                            <div class="course-desc">Type: <?php echo ucfirst($material['type']); ?></div>
                                        </div>
                                    </div>
                                    <div>
                                        <a href="?page=edit_material&id=<?php echo $material['id']; ?>" class="btn btn-primary btn-sm">Edit</a>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <li style="padding: 2rem; text-align: center;">
                                <p>No materials added yet. Add your first material to this section.</p>
                            </li>
                        <?php endif; ?>
                    </ul>
                    
                    <div class="card-header" style="margin-top: 2rem;">
                        <h2 class="card-title">Section Quiz</h2>
                        <?php if (!$quiz): ?>
                            <button onclick="openAddQuizModal()" class="btn btn-primary">Add Quiz</button>
                        <?php else: ?>
                            <a href="?page=edit_quiz&id=<?php echo $quiz['id']; ?>" class="btn btn-primary">Edit Quiz</a>
                        <?php endif; ?>
                    </div>
                    
                    <?php if ($quiz): ?>
                        <div class="material-item">
                            <div class="material-title">
                                <i class="fas fa-question-circle"></i>
                                <?php echo $quiz['title']; ?>
                            </div>
                            <p><?php echo $quiz['description']; ?></p>
                            <p>Pass Percentage: <?php echo $quiz['pass_percentage']; ?>% | Time Limit: <?php echo $quiz['time_limit']; ?> minutes</p>
                        </div>
                    <?php else: ?>
                        <p style="padding: 1rem;">No quiz added yet. Add a quiz to test your students' knowledge.</p>
                    <?php endif; ?>
                </div>
                
                <!-- Add Material Modal -->
                <div class="modal" id="addMaterialModal">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h2 class="modal-title">Add Material</h2>
                            <span class="close-modal" onclick="closeModal('addMaterialModal')">&times;</span>
                        </div>
                        <form method="post" enctype="multipart/form-data">
                            <input type="hidden" name="section_id" value="<?php echo $section_id; ?>">
                            <div class="form-group">
                                <label for="title">Material Title</label>
                                <input type="text" id="title" name="title" required>
                            </div>
                            <div class="form-group">
                                <label for="type">Material Type</label>
                                <select id="type" name="type" required onchange="toggleMaterialFields()">
                                    <option value="text">Text</option>
                                    <option value="pdf">PDF</option>
                                    <option value="video">Video</option>
                                    <option value="link">Link</option>
                                </select>
                            </div>
                            <div class="form-group" id="textField">
                                <label for="content">Content</label>
                                <textarea id="content" name="content"></textarea>
                            </div>
                            <div class="form-group" id="pdfField" style="display: none;">
                                <label for="file">PDF File</label>
                                <input type="file" id="file" name="file" accept=".pdf">
                            </div>
                            <div class="form-group" id="videoField" style="display: none;">
                                <label for="videoContent">Video URL</label>
                                <input type="url" id="videoContent" name="content">
                            </div>
                            <div class="form-group" id="linkField" style="display: none;">
                                <label for="linkContent">Link URL</label>
                                <input type="url" id="linkContent" name="content">
                            </div>
                            <div class="form-actions">
                                <button type="button" class="btn" onclick="closeModal('addMaterialModal')">Cancel</button>
                                <button type="submit" name="add_material" class="btn btn-primary">Add Material</button>
                            </div>
                        </form>
                    </div>
                </div>
                
                <!-- Add Quiz Modal -->
                <div class="modal" id="addQuizModal">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h2 class="modal-title">Add Quiz</h2>
                            <span class="close-modal" onclick="closeModal('addQuizModal')">&times;</span>
                        </div>
                        <form method="post">
                            <input type="hidden" name="section_id" value="<?php echo $section_id; ?>">
                            <div class="form-group">
                                <label for="title">Quiz Title</label>
                                <input type="text" id="title" name="title" required>
                            </div>
                            <div class="form-group">
                                <label for="description">Quiz Description</label>
                                <textarea id="description" name="description" required></textarea>
                            </div>
                            <div class="form-group">
                                <label for="pass_percentage">Pass Percentage (%)</label>
                                <input type="number" id="pass_percentage" name="pass_percentage" min="1" max="100" value="70" required>
                            </div>
                            <div class="form-group">
                                <label for="time_limit">Time Limit (minutes, 0 for no limit)</label>
                                <input type="number" id="time_limit" name="time_limit" min="0" value="0" required>
                            </div>
                            <div class="form-group">
                                <label for="max_attempts">Maximum Attempts</label>
                                <input type="number" id="max_attempts" name="max_attempts" min="1" value="1" required>
                            </div>
                            <div class="form-actions">
                                <button type="button" class="btn" onclick="closeModal('addQuizModal')">Cancel</button>
                                <button type="submit" name="add_quiz" class="btn btn-primary">Add Quiz</button>
                            </div>
                        </form>
                    </div>
                </div>
                
                <script>
                    function toggleMaterialFields() {
                        var type = document.getElementById('type').value;
                        document.getElementById('textField').style.display = type === 'text' ? 'block' : 'none';
                        document.getElementById('pdfField').style.display = type === 'pdf' ? 'block' : 'none';
                        document.getElementById('videoField').style.display = type === 'video' ? 'block' : 'none';
                        document.getElementById('linkField').style.display = type === 'link' ? 'block' : 'none';
                    }
                </script>
                
                <?php } ?>
                
            <?php elseif ($page === 'edit_quiz' && isset($_GET['id']) && $user['role'] === 'instructor'): ?>
                <?php
                $quiz_id = $_GET['id'];
                $quiz = $pdo->prepare("
                    SELECT q.*, s.course_id, c.instructor_id 
                    FROM quizzes q 
                    JOIN course_sections s ON q.section_id = s.id 
                    JOIN courses c ON s.course_id = c.id 
                    WHERE q.id = :quiz_id
                ");
                $quiz->execute(['quiz_id' => $quiz_id]);
                $quiz = $quiz->fetch();
                
                if (!$quiz || $quiz['instructor_id'] != $user['id']) {
                    echo "<p>Quiz not found or you don't have permission to edit it.</p>";
                } else {
                    $questions = getQuizQuestions($pdo, $quiz_id);
                ?>
                <h1 class="page-title">
                    <i class="fas fa-edit"></i>
                    Edit Quiz: <?php echo $quiz['title']; ?>
                </h1>
                
                <div class="card">
                    <div class="card-header">
                        <h2 class="card-title">Quiz Questions</h2>
                        <button onclick="openAddQuestionModal()" class="btn btn-primary">Add Question</button>
                    </div>
                    
                    <?php if (count($questions) > 0): ?>
                        <?php foreach ($questions as $index => $question): ?>
                            <div class="quiz-question">
                                <h4>Question <?php echo $index + 1; ?> (<?php echo $question['points']; ?> points)</h4>
                                <p><?php echo $question['question']; ?></p>
                                
                                <div class="quiz-options">
                                    <div class="quiz-option">
                                        <strong>1.</strong> <?php echo $question['option1']; ?>
                                        <?php if ($question['correct_option'] == 1): ?>
                                            <span style="color: var(--success); margin-left: 10px;"><i class="fas fa-check"></i> Correct</span>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <div class="quiz-option">
                                        <strong>2.</strong> <?php echo $question['option2']; ?>
                                        <?php if ($question['correct_option'] == 2): ?>
                                            <span style="color: var(--success); margin-left: 10px;"><i class="fas fa-check"></i> Correct</span>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <?php if (!empty($question['option3'])): ?>
                                        <div class="quiz-option">
                                            <strong>3.</strong> <?php echo $question['option3']; ?>
                                            <?php if ($question['correct_option'] == 3): ?>
                                                <span style="color: var(--success); margin-left: 10px;"><i class="fas fa-check"></i> Correct</span>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <?php if (!empty($question['option4'])): ?>
                                        <div class="quiz-option">
                                            <strong>4.</strong> <?php echo $question['option4']; ?>
                                            <?php if ($question['correct_option'] == 4): ?>
                                                <span style="color: var(--success); margin-left: 10px;"><i class="fas fa-check"></i> Correct</span>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                
                                <div style="margin-top: 1rem;">
                                    <a href="?page=edit_question&id=<?php echo $question['id']; ?>" class="btn btn-primary btn-sm">Edit</a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p style="padding: 1rem;">No questions added yet. Add questions to your quiz.</p>
                    <?php endif; ?>
                </div>
                
                <!-- Add Question Modal -->
                <div class="modal" id="addQuestionModal">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h2 class="modal-title">Add Question</h2>
                            <span class="close-modal" onclick="closeModal('addQuestionModal')">&times;</span>
                        </div>
                        <form method="post">
                            <input type="hidden" name="quiz_id" value="<?php echo $quiz_id; ?>">
                            <div class="form-group">
                                <label for="question">Question</label>
                                <textarea id="question" name="question" required></textarea>
                            </div>
                            <div class="form-group">
                                <label for="option1">Option 1 (Correct Answer)</label>
                                <input type="text" id="option1" name="option1" required>
                            </div>
                            <div class="form-group">
                                <label for="option2">Option 2</label>
                                <input type="text" id="option2" name="option2" required>
                            </div>
                            <div class="form-group">
                                <label for="option3">Option 3 (Optional)</label>
                                <input type="text" id="option3" name="option3">
                            </div>
                            <div class="form-group">
                                <label for="option4">Option 4 (Optional)</label>
                                <input type="text" id="option4" name="option4">
                            </div>
                            <div class="form-group">
                                <label for="points">Points</label>
                                <input type="number" id="points" name="points" min="1" value="1" required>
                            </div>
                            <div class="form-actions">
                                <button type="button" class="btn" onclick="closeModal('addQuestionModal')">Cancel</button>
                                <button type="submit" name="add_question" class="btn btn-primary">Add Question</button>
                            </div>
                        </form>
                    </div>
                </div>
                
                <?php } ?>
                
            <?php elseif ($page === 'instructor_questions' && $user['role'] === 'instructor'): ?>
                <h1 class="page-title">
                    <i class="fas fa-question-circle"></i>
                    Student Questions
                </h1>
                
                <div class="card">
                    <ul class="course-list">
                        <?php 
                        $questions = getStudentQuestions($pdo, null, false);
                        $my_questions = [];
                        
                        foreach ($questions as $question) {
                            // Check if this question is for one of my courses
                            $stmt = $pdo->prepare("SELECT instructor_id FROM courses WHERE id = :course_id");
                            $stmt->execute(['course_id' => $question['course_id']]);
                            $course = $stmt->fetch();
                            
                            if ($course && $course['instructor_id'] == $user['id']) {
                                $my_questions[] = $question;
                            }
                        }
                        
                        if (count($my_questions) > 0): 
                            foreach ($my_questions as $question): 
                        ?>
                        <li class="course-item">
                            <div class="course-info">
                                <div class="course-icon">
                                    <i class="fas fa-question-circle"></i>
                                </div>
                                <div>
                                    <div class="course-title"><?php echo $question['course_title']; ?> - <?php echo $question['section_title']; ?></div>
                                    <div class="course-desc">
                                        <strong>Student:</strong> <?php echo $question['student_name']; ?><br>
                                        <strong>Question:</strong> <?php echo $question['question']; ?>
                                    </div>
                                    <div style="font-size: 0.8rem; color: var(--gray); margin-top: 5px;">
                                        Asked on: <?php echo date('M j, Y g:i A', strtotime($question['asked_at'])); ?>
                                    </div>
                                </div>
                            </div>
                            <button onclick="openAnswerModal(<?php echo $question['id']; ?>)" class="btn btn-primary">Answer</button>
                        </li>
                        <?php 
                            endforeach;
                        else: 
                        ?>
                        <li style="padding: 2rem; text-align: center;">
                            <p>No questions from students yet.</p>
                        </li>
                        <?php endif; ?>
                    </ul>
                </div>
                
                <!-- Answer Question Modal -->
                <div class="modal" id="answerModal">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h2 class="modal-title">Answer Question</h2>
                            <span class="close-modal" onclick="closeModal('answerModal')">&times;</span>
                        </div>
                        <form method="post">
                            <input type="hidden" name="question_id" id="answerQuestionId">
                            <div class="form-group">
                                <label for="answer">Your Answer</label>
                                <textarea id="answer" name="answer" required></textarea>
                            </div>
                            <div class="form-actions">
                                <button type="button" class="btn" onclick="closeModal('answerModal')">Cancel</button>
                                <button type="submit" name="answer_question" class="btn btn-primary">Submit Answer</button>
                            </div>
                        </form>
                    </div>
                </div>
                
            <?php elseif ($page === 'admin_courses' && ($user['role'] === 'admin' || $user['role'] === 'superadmin')): ?>
                <h1 class="page-title">
                    <i class="fas fa-book"></i>
                    Course Approval
                </h1>
                
                <div class="card">
                    <ul class="course-list">
                        <?php 
                        $courses = getCourses($pdo, 'pending');
                        if (count($courses) > 0): 
                            foreach ($courses as $course): 
                        ?>
                        <li class="course-item">
                            <div class="course-info">
                                <div class="course-icon">
                                    <i class="fas fa-book"></i>
                                </div>
                                <div>
                                    <div class="course-title"><?php echo $course['title']; ?></div>
                                    <div class="course-desc"><?php echo $course['description']; ?></div>
                                    <div>Instructor: <?php echo $course['instructor_name']; ?></div>
                                    <div style="font-size: 0.8rem; color: var(--gray); margin-top: 5px;">
                                        Created on: <?php echo date('M j, Y', strtotime($course['created_at'])); ?>
                                    </div>
                                </div>
                            </div>
                            <div>
                                <form method="post" style="display: inline-block;">
                                    <input type="hidden" name="course_id" value="<?php echo $course['id']; ?>">
                                    <button type="submit" name="approve_course" class="btn btn-success btn-sm">Approve</button>
                                </form>
                                <button onclick="openRejectModal(<?php echo $course['id']; ?>)" class="btn btn-danger btn-sm">Reject</button>
                            </div>
                        </li>
                        <?php 
                            endforeach;
                        else: 
                        ?>
                        <li style="padding: 2rem; text-align: center;">
                            <p>No courses pending approval.</p>
                        </li>
                        <?php endif; ?>
                    </ul>
                </div>
                
                <!-- Reject Course Modal -->
                <div class="modal" id="rejectModal">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h2 class="modal-title">Reject Course</h2>
                            <span class="close-modal" onclick="closeModal('rejectModal')">&times;</span>
                        </div>
                        <form method="post">
                            <input type="hidden" name="course_id" id="rejectCourseId">
                            <div class="form-group">
                                <label for="reason">Reason for rejection</label>
                                <textarea id="reason" name="reason" required></textarea>
                            </div>
                            <div class="form-actions">
                                <button type="button" class="btn" onclick="closeModal('rejectModal')">Cancel</button>
                                <button type="submit" name="reject_course" class="btn btn-danger">Reject Course</button>
                            </div>
                        </form>
                    </div>
                </div>
                
            <?php elseif ($page === 'manage_users' && ($user['role'] === 'admin' || $user['role'] === 'superadmin')): ?>
                <h1 class="page-title">
                    <i class="fas fa-users"></i>
                    Manage Users
                </h1>
                
                <div class="card">
                    <ul class="course-list">
                        <?php 
                        $stmt = $pdo->prepare("SELECT * FROM users ORDER BY created_at DESC");
                        $stmt->execute();
                        $users = $stmt->fetchAll();
                        
                        if (count($users) > 0): 
                            foreach ($users as $user_item): 
                        ?>
                        <li class="course-item">
                            <div class="course-info">
                                <div class="course-icon">
                                    <i class="fas fa-user"></i>
                                </div>
                                <div>
                                    <div class="course-title"><?php echo $user_item['name']; ?></div>
                                    <div class="course-desc">
                                        Username: <?php echo $user_item['username']; ?> | 
                                        Email: <?php echo $user_item['email']; ?> | 
                                        Role: <?php echo ucfirst($user_item['role']); ?>
                                    </div>
                                    <div style="font-size: 0.8rem; color: var(--gray); margin-top: 5px;">
                                        Joined on: <?php echo date('M j, Y', strtotime($user_item['created_at'])); ?>
                                    </div>
                                </div>
                            </div>
                            <?php if ($user_item['id'] != $user['id'] && $user['role'] === 'superadmin'): ?>
                                <div>
                                    <form method="post" style="display: inline-block;">
                                        <input type="hidden" name="user_id" value="<?php echo $user_item['id']; ?>">
                                        <button type="submit" name="delete_user" class="btn btn-danger btn-sm">Delete</button>
                                    </form>
                                </div>
                            <?php endif; ?>
                        </li>
                        <?php 
                            endforeach;
                        else: 
                        ?>
                        <li style="padding: 2rem; text-align: center;">
                            <p>No users found.</p>
                        </li>
                        <?php endif; ?>
                    </ul>
                </div>
                
            <?php elseif ($page === 'profile'): ?>
                <h1 class="page-title">
                    <i class="fas fa-user"></i>
                    My Profile
                </h1>
                
                <div class="card">
                    <div class="form-container">
                        <form method="post">
                            <input type="hidden" name="update_profile" value="1">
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
                                <button type="submit" class="btn btn-primary">Save Changes</button>
                            </div>
                        </form>
                    </div>
                </div>
                
                <?php if ($user['role'] === 'instructor'): ?>
                    <div class="card" style="margin-top: 2rem;">
                        <div class="card-header">
                            <h2 class="card-title">Certificate Template</h2>
                        </div>
                        <div class="form-container">
                            <form method="post" enctype="multipart/form-data">
                                <input type="hidden" name="upload_certificate" value="1">
                                <div class="form-group">
                                    <label for="certificate_template">Upload Certificate Template (PDF)</label>
                                    <input type="file" id="certificate_template" name="certificate_template" accept=".pdf">
                                </div>
                                <div class="form-actions">
                                    <button type="submit" class="btn btn-primary">Upload Template</button>
                                </div>
                            </form>
                        </div>
                    </div>
                <?php endif; ?>
                
            <?php else: ?>
                <h1 class="page-title">
                    <i class="fas fa-home"></i>
                    Dashboard
                </h1>
                <p>Select an option from the sidebar to get started.</p>
            <?php endif; ?>
        </main>
    </div>
    
    <script>
        // Toggle notifications
        function toggleNotifications() {
            var container = document.getElementById('notificationContainer');
            if (container.style.display === 'block') {
                container.style.display = 'none';
            } else {
                container.style.display = 'block';
            }
        }
        
        // Mark notification as read
        function markNotificationRead(notificationId) {
            window.location.href = '?action=mark_notification_read&notification_id=' + notificationId;
        }
        
        // Open modals
        function openQuestionModal() {
            document.getElementById('questionModal').style.display = 'flex';
        }
        
        function openAddSectionModal() {
            document.getElementById('addSectionModal').style.display = 'flex';
        }
        
        function openAddMaterialModal() {
            document.getElementById('addMaterialModal').style.display = 'flex';
        }
        
        function openAddQuizModal() {
            document.getElementById('addQuizModal').style.display = 'flex';
        }
        
        function openAddQuestionModal() {
            document.getElementById('addQuestionModal').style.display = 'flex';
        }
        
        function openAnswerModal(questionId) {
            document.getElementById('answerQuestionId').value = questionId;
            document.getElementById('answerModal').style.display = 'flex';
        }
        
        function openRejectModal(courseId) {
            document.getElementById('rejectCourseId').value = courseId;
            document.getElementById('rejectModal').style.display = 'flex';
        }
        
        // Close modals
        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }
        
        // Close modals if clicked outside
        window.addEventListener('click', function(event) {
            var modals = document.getElementsByClassName('modal');
            for (var i = 0; i < modals.length; i++) {
                if (event.target === modals[i]) {
                    modals[i].style.display = 'none';
                }
            }
            
            var notificationContainer = document.getElementById('notificationContainer');
            if (event.target !== notificationContainer && !notificationContainer.contains(event.target) && 
                event.target !== document.querySelector('.notification-badge') && !document.querySelector('.notification-badge').contains(event.target)) {
                notificationContainer.style.display = 'none';
            }
        });
    </script>
    
    <?php endif; ?>
</body>
</html>
