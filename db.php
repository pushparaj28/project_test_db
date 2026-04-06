<?php
// ============================================================
//  db.php — Database Connection & Auto-Setup
//  Change these values before hosting
// ============================================================

define('DB_HOST', 'localhost');
define('DB_USER', 'root');          // apna DB username
define('DB_PASS', '');              // apna DB password
define('DB_NAME', 'testportal');

// Email config (PHPMailer ya mail() ke liye)
define('MAIL_FROM',  'teacher@yourdomain.com');
define('MAIL_NAME',  'Pushpendra Sir - Test Portal');
define('ADMIN_PASS', 'admin123');   // Admin login password — ZAROOR BADLEIN!

function getDB() {
    static $pdo = null;
    if ($pdo) return $pdo;

    // Create DB if not exists
    $tmp = new PDO("mysql:host=".DB_HOST, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
    ]);
    $tmp->exec("CREATE DATABASE IF NOT EXISTS `".DB_NAME."` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

    $pdo = new PDO("mysql:host=".DB_HOST.";dbname=".DB_NAME.";charset=utf8mb4", DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);

    // Auto create tables
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS tests (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(255) NOT NULL,
            subject VARCHAR(100),
            description TEXT,
            duration_minutes INT DEFAULT 30,
            total_marks INT DEFAULT 0,
            pass_marks INT DEFAULT 0,
            is_active TINYINT DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );

        CREATE TABLE IF NOT EXISTS questions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            test_id INT NOT NULL,
            question_text TEXT NOT NULL,
            type ENUM('mcq','truefalse','short') DEFAULT 'mcq',
            option_a VARCHAR(500),
            option_b VARCHAR(500),
            option_c VARCHAR(500),
            option_d VARCHAR(500),
            correct_answer VARCHAR(500) NOT NULL,
            marks INT DEFAULT 1,
            sort_order INT DEFAULT 0,
            FOREIGN KEY (test_id) REFERENCES tests(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS students (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(150) NOT NULL,
            email VARCHAR(150) NOT NULL,
            class VARCHAR(50),
            roll_no VARCHAR(30),
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );

        CREATE TABLE IF NOT EXISTS test_invites (
            id INT AUTO_INCREMENT PRIMARY KEY,
            test_id INT NOT NULL,
            student_id INT NOT NULL,
            token VARCHAR(64) UNIQUE NOT NULL,
            sent_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            status ENUM('sent','attempted','completed') DEFAULT 'sent',
            FOREIGN KEY (test_id) REFERENCES tests(id) ON DELETE CASCADE,
            FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS attempts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            invite_id INT NOT NULL,
            started_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            submitted_at DATETIME,
            score INT DEFAULT 0,
            total_marks INT DEFAULT 0,
            percentage DECIMAL(5,2) DEFAULT 0,
            status ENUM('started','submitted') DEFAULT 'started',
            FOREIGN KEY (invite_id) REFERENCES test_invites(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS answers (
            id INT AUTO_INCREMENT PRIMARY KEY,
            attempt_id INT NOT NULL,
            question_id INT NOT NULL,
            given_answer TEXT,
            is_correct TINYINT DEFAULT 0,
            marks_obtained INT DEFAULT 0,
            FOREIGN KEY (attempt_id) REFERENCES attempts(id) ON DELETE CASCADE,
            FOREIGN KEY (question_id) REFERENCES questions(id) ON DELETE CASCADE
        );
    ");

    // Demo data if empty
    $count = $pdo->query("SELECT COUNT(*) FROM tests")->fetchColumn();
    if ($count == 0) {
        $pdo->exec("
            INSERT INTO tests (title, subject, description, duration_minutes, total_marks, pass_marks)
            VALUES ('Science Chapter 1 Test', 'Science', 'Basic Science questions for Class 8', 30, 10, 5);

            INSERT INTO questions (test_id, question_text, type, option_a, option_b, option_c, option_d, correct_answer, marks)
            VALUES
            (1, 'Paani ka rasayanic sutra kya hai?', 'mcq', 'H2O', 'CO2', 'O2', 'H2', 'A', 1),
            (1, 'Prithvi ki suryagaman ka samay kitna hai?', 'mcq', '24 ghante', '12 ghante', '365 din', '30 din', 'C', 1),
            (1, 'Sabse halka tatwa kaunsa hai?', 'mcq', 'Oxygen', 'Hydrogen', 'Nitrogen', 'Carbon', 'B', 1),
            (1, 'Ped paudhon mein sansleshan ki kriya kya kahlati hai?', 'mcq', 'Shwasan', 'Prakaash sansleshan', 'Paachan', 'Utsarjan', 'B', 1),
            (1, 'Kya Prithvi flat hai?', 'truefalse', NULL, NULL, NULL, NULL, 'false', 1),
            (1, 'Prithvi ki atm pardae ka sabse adhik tatwa kaunsa hai?', 'short', NULL, NULL, NULL, NULL, 'nitrogen', 2),
            (1, 'Manusy ke sharir mein haddiyaan kitni hain?', 'mcq', '206', '204', '208', '212', 'A', 1),
            (1, 'Rakt ka rang lal kyun hota hai?', 'mcq', 'Protein ki wajah se', 'Hemoglobin ki wajah se', 'Iron ki wajah se', 'Vitamin ki wajah se', 'B', 1);

            INSERT INTO students (name, email, class, roll_no) VALUES
            ('Rahul Sharma', 'rahul@example.com', 'Class 8A', 'R001'),
            ('Priya Verma', 'priya@example.com', 'Class 8A', 'R002'),
            ('Amit Kumar', 'amit@example.com', 'Class 8B', 'R003');
        ");
    }

    return $pdo;
}

function generateToken() {
    return bin2hex(random_bytes(32));
}

function sendTestEmail($studentEmail, $studentName, $testTitle, $token) {
    $link = (isset($_SERVER['HTTPS']) ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST']
          . dirname($_SERVER['PHP_SELF']) . '/index.php?token=' . $token;

    $subject = "📝 Test Invitation: " . $testTitle;
    $body = "
Pranam {$studentName} Ji,

Aapko ek online test dene ke liye invite kiya gaya hai.

📚 Test: {$testTitle}

🔗 Test link neeche hai — isko click karein aur test dein:
{$link}

⚠️  Dhyan dein:
- Ek baar start karne ke baad test band na karein
- Apna poora dhyan test mein lagayen
- Internet connection stable rakhen

Shubhkamnayein!
Pushpendra Sir
    ";

    $headers = "From: " . MAIL_NAME . " <" . MAIL_FROM . ">\r\n";
    $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";

    return mail($studentEmail, $subject, $body, $headers);
}
?>
