<?php
require_once '../../../auth.php';
requireRole('student');
require_once '../../../config.php';
require_once __DIR__ . '/../helpers.php';

header('Content-Type: application/json');
ensureLearningSchema($conn);

$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
$isJson = stripos($contentType, 'application/json') !== false;
$data = $isJson ? jsonInput() : $_POST;

$student_id = currentUserId($conn);
$evaluation_id = intval($data['evaluation_id'] ?? 0);
$answers = $data['answers'] ?? [];
$textAnswers = $data['text_answers'] ?? [];

if (!$evaluation_id || !is_array($answers) || !is_array($textAnswers)) {
    echo json_encode(['success'=>false,'message'=>'Respuesta invalida']); exit;
}

$stmt = $conn->prepare("
    SELECT e.id, e.status
    FROM evaluations e
    JOIN class_members cm ON cm.class_id = e.class_id AND cm.student_id = ? AND cm.status = 'accepted'
    WHERE e.id = ? AND e.status = 'active'
    LIMIT 1
");
$stmt->bind_param("ii", $student_id, $evaluation_id);
$stmt->execute();
if (!$stmt->get_result()->fetch_assoc()) {
    echo json_encode(['success'=>false,'message'=>'Actividad no disponible']); exit;
}

$stmt = $conn->prepare("SELECT id, status FROM evaluation_sessions WHERE evaluation_id = ? AND student_id = ? LIMIT 1");
$stmt->bind_param("ii", $evaluation_id, $student_id);
$stmt->execute();
$session = $stmt->get_result()->fetch_assoc();

if ($session && $session['status'] === 'finished') {
    echo json_encode(['success'=>false,'message'=>'Ya respondiste esta actividad']); exit;
}

$stmt = $conn->prepare("SELECT id, points, question_type FROM questions WHERE evaluation_id = ? ORDER BY order_num ASC, id ASC");
$stmt->bind_param("i", $evaluation_id);
$stmt->execute();
$questions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

if (!$questions) {
    echo json_encode(['success'=>false,'message'=>'La actividad no tiene preguntas']); exit;
}

$uploadRoot = realpath(__DIR__ . '/../../../') . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'evaluation_submissions';
if (!is_dir($uploadRoot)) {
    mkdir($uploadRoot, 0775, true);
}

$allowedExtensions = ['pdf','doc','docx','ppt','pptx','xls','xlsx','txt','jpg','jpeg','png','webp','zip','rar'];
$maxBytes = 20 * 1024 * 1024;
$totalPoints = 0;
$earnedPoints = 0.0;
$pendingManual = false;
$evaluated = [];

$optionStmt = $conn->prepare("SELECT id, is_correct FROM question_options WHERE question_id = ? AND id = ? LIMIT 1");
foreach ($questions as $question) {
    $questionId = intval($question['id']);
    $points = intval($question['points']);
    $type = $question['question_type'] ?? 'multiple';
    $totalPoints += $points;

    $selectedId = null;
    $answerText = null;
    $filePath = null;
    $fileName = null;
    $isCorrect = 0;
    $pointsAwarded = null;

    if ($type === 'multiple' || $type === 'truefalse') {
        $selectedId = intval($answers[$questionId] ?? 0);
        if (!$selectedId) {
            echo json_encode(['success'=>false,'message'=>'Responde todas las preguntas de opcion multiple']); exit;
        }

        $optionStmt->bind_param("ii", $questionId, $selectedId);
        $optionStmt->execute();
        $option = $optionStmt->get_result()->fetch_assoc();
        if (!$option) {
            echo json_encode(['success'=>false,'message'=>'Una respuesta seleccionada no es valida']); exit;
        }

        if (intval($option['is_correct']) === 1) {
            $isCorrect = 1;
            $pointsAwarded = $points;
            $earnedPoints += $points;
        } else {
            $pointsAwarded = 0;
        }
    } elseif ($type === 'written') {
        $answerText = trim($textAnswers[$questionId] ?? '');
        if ($answerText === '') {
            echo json_encode(['success'=>false,'message'=>'Completa las respuestas escritas']); exit;
        }
        $pendingManual = true;
    } elseif ($type === 'file') {
        $fileKey = 'file_' . $questionId;
        $file = $_FILES[$fileKey] ?? null;
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            echo json_encode(['success'=>false,'message'=>'Sube los archivos solicitados']); exit;
        }

        if (($file['size'] ?? 0) > $maxBytes) {
            echo json_encode(['success'=>false,'message'=>'Cada archivo debe pesar maximo 20 MB']); exit;
        }

        $originalName = basename($file['name'] ?? 'entrega');
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if (!in_array($extension, $allowedExtensions, true)) {
            echo json_encode(['success'=>false,'message'=>'Tipo de archivo no permitido']); exit;
        }

        $safeBase = preg_replace('/[^a-zA-Z0-9._-]+/', '_', pathinfo($originalName, PATHINFO_FILENAME));
        $storedName = 'eval_' . $evaluation_id . '_q_' . $questionId . '_student_' . $student_id . '_' . bin2hex(random_bytes(4)) . '_' . $safeBase . '.' . $extension;
        $targetPath = $uploadRoot . DIRECTORY_SEPARATOR . $storedName;

        if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
            echo json_encode(['success'=>false,'message'=>'No se pudo guardar el archivo']); exit;
        }

        $filePath = 'uploads/evaluation_submissions/' . $storedName;
        $fileName = $originalName;
        $pendingManual = true;
    }

    $evaluated[] = [
        'question_id' => $questionId,
        'selected_id' => $selectedId,
        'answer_text' => $answerText,
        'file_path' => $filePath,
        'file_name' => $fileName,
        'is_correct' => $isCorrect,
        'points_awarded' => $pointsAwarded
    ];
}

$score = colombianGrade($earnedPoints, $totalPoints);
$gradingStatus = $pendingManual ? 'pending_manual' : 'graded';

try {
    $conn->begin_transaction();

    if (!$session) {
        $stmt = $conn->prepare("INSERT INTO evaluation_sessions (evaluation_id, student_id, status, started_at) VALUES (?, ?, 'active', NOW())");
        $stmt->bind_param("ii", $evaluation_id, $student_id);
        $stmt->execute();
        $sessionId = $conn->insert_id;
    } else {
        $sessionId = intval($session['id']);
    }

    $answerStmt = $conn->prepare("
        INSERT INTO student_answers (session_id, question_id, selected_option_id, answer_text, file_path, file_name, points_awarded, is_correct)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            selected_option_id = VALUES(selected_option_id),
            answer_text = VALUES(answer_text),
            file_path = VALUES(file_path),
            file_name = VALUES(file_name),
            points_awarded = VALUES(points_awarded),
            is_correct = VALUES(is_correct),
            feedback = NULL,
            graded_at = NULL,
            answered_at = NOW()
    ");

    foreach ($evaluated as $answer) {
        $questionId = $answer['question_id'];
        $selectedId = $answer['selected_id'];
        $answerText = $answer['answer_text'];
        $filePath = $answer['file_path'];
        $fileName = $answer['file_name'];
        $pointsAwarded = $answer['points_awarded'];
        $isCorrect = $answer['is_correct'];
        $answerStmt->bind_param("iiisssdi", $sessionId, $questionId, $selectedId, $answerText, $filePath, $fileName, $pointsAwarded, $isCorrect);
        $answerStmt->execute();
    }

    $stmt = $conn->prepare("UPDATE evaluation_sessions SET score = ?, total_points = ?, earned_points = ?, grading_status = ?, status = 'finished', finished_at = NOW() WHERE id = ?");
    $stmt->bind_param("dddsi", $score, $totalPoints, $earnedPoints, $gradingStatus, $sessionId);
    $stmt->execute();

    $conn->commit();
    echo json_encode([
        'success'=>true,
        'score'=>$score,
        'earned_points'=>$earnedPoints,
        'total_points'=>$totalPoints,
        'grading_status'=>$gradingStatus
    ]);
} catch (Throwable $error) {
    $conn->rollback();
    echo json_encode(['success'=>false,'message'=>'No se pudo guardar la actividad']);
}
