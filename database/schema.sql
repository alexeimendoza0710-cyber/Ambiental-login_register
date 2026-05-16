-- ================================================================
-- EduAmbiental Platform — Database Schema
-- ================================================================

CREATE DATABASE IF NOT EXISTS platform_educating_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE platform_educating_db;

-- ----------------------------------------------------------------
-- USERS (may already exist, safe to run)
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    email VARCHAR(200) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin','docent','student') DEFAULT 'student',
    avatar VARCHAR(255) DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ----------------------------------------------------------------
-- CLASSES
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS classes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    docent_id INT NOT NULL,
    name VARCHAR(200) NOT NULL,
    description TEXT,
    subject VARCHAR(100),
    invite_code VARCHAR(12) NOT NULL UNIQUE,
    cover_color VARCHAR(7) DEFAULT '#3B82F6',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (docent_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ----------------------------------------------------------------
-- CLASS MEMBERS
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS class_members (
    id INT AUTO_INCREMENT PRIMARY KEY,
    class_id INT NOT NULL,
    student_id INT NOT NULL,
    status ENUM('pending','accepted','rejected') DEFAULT 'pending',
    joined_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_class_student (class_id, student_id),
    FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ----------------------------------------------------------------
-- MATERIALS
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS materials (
    id INT AUTO_INCREMENT PRIMARY KEY,
    class_id INT NOT NULL,
    docent_id INT NOT NULL,
    title VARCHAR(255) NOT NULL,
    description TEXT,
    module_name VARCHAR(120) DEFAULT 'General',
    file_path VARCHAR(500),
    file_type ENUM('pdf','image','video','link','document') DEFAULT 'document',
    external_url VARCHAR(500),
    file_size INT DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
    FOREIGN KEY (docent_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ----------------------------------------------------------------
-- EVALUATIONS
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS evaluations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    class_id INT NOT NULL,
    docent_id INT NOT NULL,
    title VARCHAR(255) NOT NULL,
    description TEXT,
    time_limit INT DEFAULT 30 COMMENT 'seconds per question',
    status ENUM('draft','active','finished') DEFAULT 'draft',
    grades_published TINYINT(1) DEFAULT 0,
    started_at DATETIME DEFAULT NULL,
    finished_at DATETIME DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
    FOREIGN KEY (docent_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ----------------------------------------------------------------
-- QUESTIONS
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS questions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    evaluation_id INT NOT NULL,
    question_text TEXT NOT NULL,
    question_type ENUM('multiple','truefalse','written','file') DEFAULT 'multiple',
    points INT DEFAULT 1,
    order_num INT DEFAULT 0,
    image_path VARCHAR(500) DEFAULT NULL,
    FOREIGN KEY (evaluation_id) REFERENCES evaluations(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ----------------------------------------------------------------
-- QUESTION OPTIONS
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS question_options (
    id INT AUTO_INCREMENT PRIMARY KEY,
    question_id INT NOT NULL,
    option_text VARCHAR(500) NOT NULL,
    is_correct TINYINT(1) DEFAULT 0,
    FOREIGN KEY (question_id) REFERENCES questions(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ----------------------------------------------------------------
-- EVALUATION SESSIONS (student participation)
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS evaluation_sessions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    evaluation_id INT NOT NULL,
    student_id INT NOT NULL,
    current_question INT DEFAULT 0,
    score DECIMAL(5,2) DEFAULT 0.00,
    total_points DECIMAL(6,2) DEFAULT 0.00,
    earned_points DECIMAL(6,2) DEFAULT 0.00,
    grading_status ENUM('graded','pending_manual') DEFAULT 'graded',
    status ENUM('waiting','active','finished') DEFAULT 'waiting',
    started_at DATETIME DEFAULT NULL,
    finished_at DATETIME DEFAULT NULL,
    UNIQUE KEY uq_eval_student (evaluation_id, student_id),
    FOREIGN KEY (evaluation_id) REFERENCES evaluations(id) ON DELETE CASCADE,
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ----------------------------------------------------------------
-- STUDENT ANSWERS
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS student_answers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    session_id INT NOT NULL,
    question_id INT NOT NULL,
    selected_option_id INT DEFAULT NULL,
    answer_text TEXT DEFAULT NULL,
    file_path VARCHAR(500) DEFAULT NULL,
    file_name VARCHAR(255) DEFAULT NULL,
    points_awarded DECIMAL(6,2) DEFAULT NULL,
    feedback TEXT DEFAULT NULL,
    graded_at DATETIME DEFAULT NULL,
    answered_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    time_taken INT DEFAULT 0 COMMENT 'seconds taken to answer',
    is_correct TINYINT(1) DEFAULT 0,
    UNIQUE KEY uq_session_question (session_id, question_id),
    FOREIGN KEY (session_id) REFERENCES evaluation_sessions(id) ON DELETE CASCADE,
    FOREIGN KEY (question_id) REFERENCES questions(id) ON DELETE CASCADE,
    FOREIGN KEY (selected_option_id) REFERENCES question_options(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ----------------------------------------------------------------
-- NOTIFICATIONS
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    title VARCHAR(255) NOT NULL,
    message TEXT,
    type ENUM('info','success','warning','error') DEFAULT 'info',
    is_read TINYINT(1) DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ----------------------------------------------------------------
-- SEED: Default Admin User
-- password: Admin123!
-- ----------------------------------------------------------------
INSERT IGNORE INTO users (name, email, password, role)
VALUES ('Administrador', 'admin@eduambiental.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin');
