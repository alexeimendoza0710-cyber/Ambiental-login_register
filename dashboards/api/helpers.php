<?php

function currentUserId(mysqli $conn): int {
    if (!empty($_SESSION['user_id'])) {
        return intval($_SESSION['user_id']);
    }

    $email = $_SESSION['email'] ?? '';
    if (!$email) {
        return 0;
    }

    $stmt = $conn->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $id = intval($row['id'] ?? 0);
    if ($id) {
        $_SESSION['user_id'] = $id;
    }

    return $id;
}

function tableExists(mysqli $conn, string $table): bool {
    $schema = $conn->query("SELECT DATABASE() db")->fetch_assoc()['db'] ?? '';
    $stmt = $conn->prepare("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? LIMIT 1");
    $stmt->bind_param("ss", $schema, $table);
    $stmt->execute();
    return (bool) $stmt->get_result()->fetch_row();
}

function columnExists(mysqli $conn, string $table, string $column): bool {
    $schema = $conn->query("SELECT DATABASE() db")->fetch_assoc()['db'] ?? '';
    $stmt = $conn->prepare("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1");
    $stmt->bind_param("sss", $schema, $table, $column);
    $stmt->execute();
    return (bool) $stmt->get_result()->fetch_assoc();
}

function columnType(mysqli $conn, string $table, string $column): string {
    $schema = $conn->query("SELECT DATABASE() db")->fetch_assoc()['db'] ?? '';
    $stmt = $conn->prepare("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1");
    $stmt->bind_param("sss", $schema, $table, $column);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    return strtolower((string) ($row['COLUMN_TYPE'] ?? ''));
}

function ensureEnumValues(mysqli $conn, string $table, string $column, string $definition): void {
    $schema = $conn->query("SELECT DATABASE() db")->fetch_assoc()['db'] ?? '';
    $stmt = $conn->prepare("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1");
    $stmt->bind_param("sss", $schema, $table, $column);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();

    $currentType = strtolower((string) ($row['COLUMN_TYPE'] ?? ''));
    $expectedType = strtolower(trim(preg_replace('/\s+default\s+.+$/i', '', $definition)));

    if (!$row || $currentType === $expectedType) {
        return;
    }

    $conn->query("ALTER TABLE `$table` MODIFY `$column` $definition");
}

function ensureLearningSchema(mysqli $conn): void {
    if (tableExists($conn, 'materials')) {
        if (!columnExists($conn, 'materials', 'module_name')) {
            $conn->query("ALTER TABLE materials ADD module_name VARCHAR(120) DEFAULT 'General' AFTER description");
        }
        if (!columnExists($conn, 'materials', 'file_path')) {
            $conn->query("ALTER TABLE materials ADD file_path VARCHAR(500) DEFAULT NULL AFTER module_name");
        }
        if (!columnExists($conn, 'materials', 'file_type')) {
            $conn->query("ALTER TABLE materials ADD file_type ENUM('pdf','image','video','link','document') DEFAULT 'document' AFTER file_path");
        }
        if (!columnExists($conn, 'materials', 'external_url')) {
            $conn->query("ALTER TABLE materials ADD external_url VARCHAR(500) DEFAULT NULL AFTER file_type");
        }
        if (!columnExists($conn, 'materials', 'file_size')) {
            $conn->query("ALTER TABLE materials ADD file_size INT DEFAULT 0 AFTER external_url");
        }
    }

    $conn->query("CREATE TABLE IF NOT EXISTS evaluations (
        id INT AUTO_INCREMENT PRIMARY KEY,
        class_id INT NOT NULL,
        docent_id INT NOT NULL,
        title VARCHAR(255) NOT NULL,
        description TEXT,
        time_limit INT DEFAULT 30,
        status ENUM('draft','active','finished') DEFAULT 'draft',
        grades_published TINYINT(1) DEFAULT 0,
        started_at DATETIME DEFAULT NULL,
        finished_at DATETIME DEFAULT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
        FOREIGN KEY (docent_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $conn->query("CREATE TABLE IF NOT EXISTS questions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        evaluation_id INT NOT NULL,
        question_text TEXT NOT NULL,
        question_type ENUM('multiple','truefalse','written','file') DEFAULT 'multiple',
        points INT DEFAULT 1,
        order_num INT DEFAULT 0,
        image_path VARCHAR(500) DEFAULT NULL,
        FOREIGN KEY (evaluation_id) REFERENCES evaluations(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    ensureEnumValues($conn, 'questions', 'question_type', "ENUM('multiple','truefalse','written','file') DEFAULT 'multiple'");

    $conn->query("CREATE TABLE IF NOT EXISTS question_options (
        id INT AUTO_INCREMENT PRIMARY KEY,
        question_id INT NOT NULL,
        option_text VARCHAR(500) NOT NULL,
        is_correct TINYINT(1) DEFAULT 0,
        FOREIGN KEY (question_id) REFERENCES questions(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $conn->query("CREATE TABLE IF NOT EXISTS evaluation_sessions (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    if (!columnExists($conn, 'evaluation_sessions', 'grading_status')) {
        $conn->query("ALTER TABLE evaluation_sessions ADD grading_status ENUM('graded','pending_manual') DEFAULT 'graded' AFTER earned_points");
    }
    if (columnExists($conn, 'evaluation_sessions', 'total_points') && columnType($conn, 'evaluation_sessions', 'total_points') !== 'decimal(6,2)') {
        $conn->query("ALTER TABLE evaluation_sessions MODIFY total_points DECIMAL(6,2) DEFAULT 0.00");
    }
    if (columnExists($conn, 'evaluation_sessions', 'earned_points') && columnType($conn, 'evaluation_sessions', 'earned_points') !== 'decimal(6,2)') {
        $conn->query("ALTER TABLE evaluation_sessions MODIFY earned_points DECIMAL(6,2) DEFAULT 0.00");
    }
    $conn->query("UPDATE evaluation_sessions SET score = ROUND((earned_points / total_points) * 5, 1) WHERE total_points > 0 AND score > 5");

    $conn->query("CREATE TABLE IF NOT EXISTS student_answers (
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
        time_taken INT DEFAULT 0,
        is_correct TINYINT(1) DEFAULT 0,
        UNIQUE KEY uq_session_question (session_id, question_id),
        FOREIGN KEY (session_id) REFERENCES evaluation_sessions(id) ON DELETE CASCADE,
        FOREIGN KEY (question_id) REFERENCES questions(id) ON DELETE CASCADE,
        FOREIGN KEY (selected_option_id) REFERENCES question_options(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    if (!columnExists($conn, 'student_answers', 'answer_text')) {
        $conn->query("ALTER TABLE student_answers ADD answer_text TEXT DEFAULT NULL AFTER selected_option_id");
    }
    if (!columnExists($conn, 'student_answers', 'file_path')) {
        $conn->query("ALTER TABLE student_answers ADD file_path VARCHAR(500) DEFAULT NULL AFTER answer_text");
    }
    if (!columnExists($conn, 'student_answers', 'file_name')) {
        $conn->query("ALTER TABLE student_answers ADD file_name VARCHAR(255) DEFAULT NULL AFTER file_path");
    }
    if (!columnExists($conn, 'student_answers', 'points_awarded')) {
        $conn->query("ALTER TABLE student_answers ADD points_awarded DECIMAL(6,2) DEFAULT NULL AFTER file_name");
    }
    if (!columnExists($conn, 'student_answers', 'feedback')) {
        $conn->query("ALTER TABLE student_answers ADD feedback TEXT DEFAULT NULL AFTER points_awarded");
    }
    if (!columnExists($conn, 'student_answers', 'graded_at')) {
        $conn->query("ALTER TABLE student_answers ADD graded_at DATETIME DEFAULT NULL AFTER feedback");
    }
    $conn->query("
        UPDATE student_answers sa
        JOIN questions q ON q.id = sa.question_id
        SET sa.points_awarded = CASE WHEN sa.is_correct = 1 THEN q.points ELSE 0 END
        WHERE q.question_type IN ('multiple','truefalse') AND sa.points_awarded IS NULL
    ");
}

function jsonInput(): array {
    $payload = json_decode(file_get_contents('php://input'), true);
    return is_array($payload) ? $payload : [];
}

function classifyResource(?string $filePath, ?string $externalUrl, string $fallback = 'document'): string {
    $source = $filePath ?: $externalUrl ?: '';
    $extension = strtolower(pathinfo(parse_url($source, PHP_URL_PATH) ?? '', PATHINFO_EXTENSION));

    if ($externalUrl && preg_match('/(youtube\.com|youtu\.be|vimeo\.com)/i', $externalUrl)) {
        return 'video';
    }
    if ($extension === 'pdf') return 'pdf';
    if (in_array($extension, ['jpg','jpeg','png','gif','webp','svg'], true)) return 'image';
    if (in_array($extension, ['mp4','webm','ogg','mov'], true)) return 'video';
    if ($externalUrl && !$filePath) return 'link';

    return in_array($fallback, ['pdf','image','video','link','document'], true) ? $fallback : 'document';
}

function youtubeEmbedUrl(string $url): string {
    $id = '';
    $parts = parse_url($url);
    $host = strtolower($parts['host'] ?? '');

    if (str_contains($host, 'youtu.be')) {
        $id = trim($parts['path'] ?? '', '/');
    } elseif (str_contains($host, 'youtube.com')) {
        parse_str($parts['query'] ?? '', $query);
        $id = $query['v'] ?? '';
        if (!$id && str_contains($parts['path'] ?? '', '/embed/')) {
            $id = basename($parts['path']);
        }
    }

    return $id ? "https://www.youtube.com/embed/" . rawurlencode($id) : '';
}

function publicMaterialUrl(?string $filePath): string {
    if (!$filePath) return '';
    if (preg_match('/^https?:\/\//i', $filePath) || str_starts_with($filePath, '../')) {
        return $filePath;
    }
    return '../' . ltrim($filePath, '/');
}

function materialPayload(array $material): array {
    $filePath = $material['file_path'] ?? '';
    $externalUrl = $material['external_url'] ?? '';
    $fileType = $material['file_type'] ?? classifyResource($filePath, $externalUrl);
    $youtube = $externalUrl ? youtubeEmbedUrl($externalUrl) : '';

    $material['module_name'] = ($material['module_name'] ?? '') ?: 'General';
    $material['file_type'] = $fileType;
    $material['view_url'] = $filePath ? publicMaterialUrl($filePath) : $externalUrl;
    $material['embed_url'] = $youtube;
    $material['embed_type'] = $youtube ? 'youtube' : $fileType;
    return $material;
}

function colombianGrade(float $earnedPoints, float $totalPoints): float {
    if ($totalPoints <= 0) {
        return 0.0;
    }

    return round(max(0, min(5, ($earnedPoints / $totalPoints) * 5)), 1);
}

function formatColombianGrade($value): string {
    if ($value === null || $value === '') {
        return 'Pendiente';
    }

    return number_format((float) $value, 1, ',', '');
}

function publicSubmissionUrl(?string $filePath): string {
    if (!$filePath) return '';
    if (preg_match('/^https?:\/\//i', $filePath) || str_starts_with($filePath, '../')) {
        return $filePath;
    }
    return '../' . ltrim($filePath, '/');
}

function fetchClassEvaluations(mysqli $conn, int $classId, int $docentId = 0, int $studentId = 0): array {
    $where = "e.class_id = ?";
    $types = "i";
    $params = [$classId];

    if ($docentId > 0) {
        $where .= " AND e.docent_id = ?";
        $types .= "i";
        $params[] = $docentId;
    } else {
        $where .= " AND e.status IN ('active','finished')";
    }

    $sql = "
        SELECT e.*,
          (SELECT COUNT(*) FROM questions q WHERE q.evaluation_id = e.id) AS question_count,
          (SELECT COALESCE(SUM(q.points),0) FROM questions q WHERE q.evaluation_id = e.id) AS total_points,
          (SELECT COUNT(*) FROM questions q WHERE q.evaluation_id = e.id AND q.question_type IN ('written','file')) AS manual_question_count,
          (SELECT COUNT(*) FROM evaluation_sessions es WHERE es.evaluation_id = e.id) AS participant_count,
          (SELECT COUNT(*) FROM evaluation_sessions es WHERE es.evaluation_id = e.id AND es.status = 'finished') AS completed_count,
          (SELECT COUNT(*) FROM evaluation_sessions es WHERE es.evaluation_id = e.id AND es.status = 'finished' AND es.grading_status = 'pending_manual') AS pending_grade_count
        FROM evaluations e
        WHERE $where
        ORDER BY FIELD(e.status, 'active', 'draft', 'finished'), e.created_at DESC
    ";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    if ($studentId > 0 && $rows) {
        $sessionStmt = $conn->prepare("SELECT id, score, earned_points, total_points, grading_status, status, finished_at FROM evaluation_sessions WHERE evaluation_id = ? AND student_id = ? LIMIT 1");
        foreach ($rows as &$row) {
            $evalId = intval($row['id']);
            $sessionStmt->bind_param("ii", $evalId, $studentId);
            $sessionStmt->execute();
            $row['session'] = $sessionStmt->get_result()->fetch_assoc() ?: null;
        }
    }

    return $rows;
}
