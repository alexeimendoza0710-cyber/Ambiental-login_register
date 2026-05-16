<?php
require_once '../../../auth.php';
requireRole('student');
require_once '../../../config.php';
require_once __DIR__ . '/../helpers.php';

header('Content-Type: application/json');
ensureLearningSchema($conn);

$data = jsonInput();
$student_id = currentUserId($conn);
$evaluation_id = intval($data['id'] ?? 0);

if (!$evaluation_id) {
    echo json_encode(['success'=>false,'message'=>'Actividad invalida']); exit;
}

$stmt = $conn->prepare("
    SELECT e.*, c.name AS class_name, c.id AS class_id
    FROM evaluations e
    JOIN classes c ON c.id = e.class_id
    JOIN class_members cm ON cm.class_id = c.id AND cm.student_id = ? AND cm.status = 'accepted'
    WHERE e.id = ? AND e.status IN ('active','finished')
    LIMIT 1
");
$stmt->bind_param("ii", $student_id, $evaluation_id);
$stmt->execute();
$evaluation = $stmt->get_result()->fetch_assoc();

if (!$evaluation) {
    echo json_encode(['success'=>false,'message'=>'Actividad no disponible']); exit;
}

$stmt = $conn->prepare("SELECT id, score, earned_points, total_points, grading_status, status, finished_at FROM evaluation_sessions WHERE evaluation_id = ? AND student_id = ? LIMIT 1");
$stmt->bind_param("ii", $evaluation_id, $student_id);
$stmt->execute();
$session = $stmt->get_result()->fetch_assoc();

if ($session && $session['status'] === 'finished') {
    $answers = [];
    $answerStmt = $conn->prepare("
        SELECT sa.*, q.question_text, q.question_type, q.points, qo.option_text AS selected_option
        FROM student_answers sa
        JOIN questions q ON q.id = sa.question_id
        LEFT JOIN question_options qo ON qo.id = sa.selected_option_id
        WHERE sa.session_id = ?
        ORDER BY q.order_num ASC, q.id ASC
    ");
    $sessionId = intval($session['id']);
    $answerStmt->bind_param("i", $sessionId);
    $answerStmt->execute();
    $answers = $answerStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    foreach ($answers as &$answer) {
        $answer['file_url'] = publicSubmissionUrl($answer['file_path'] ?? '');
    }

    echo json_encode([
        'success'=>true,
        'already_finished'=>true,
        'evaluation'=>$evaluation,
        'session'=>$session,
        'answers'=>$answers,
        'questions'=>[]
    ]);
    exit;
}

if ($evaluation['status'] !== 'active') {
    echo json_encode(['success'=>false,'message'=>'Esta actividad ya fue cerrada']); exit;
}

$stmt = $conn->prepare("SELECT id, question_text, question_type, points, order_num FROM questions WHERE evaluation_id = ? ORDER BY order_num ASC, id ASC");
$stmt->bind_param("i", $evaluation_id);
$stmt->execute();
$questions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$optionStmt = $conn->prepare("SELECT id, option_text FROM question_options WHERE question_id = ? ORDER BY id ASC");
foreach ($questions as &$question) {
    $question['options'] = [];
    if (($question['question_type'] ?? 'multiple') !== 'multiple') {
        continue;
    }

    $question_id = intval($question['id']);
    $optionStmt->bind_param("i", $question_id);
    $optionStmt->execute();
    $question['options'] = $optionStmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

echo json_encode([
    'success'=>true,
    'already_finished'=>false,
    'evaluation'=>$evaluation,
    'session'=>$session,
    'questions'=>$questions
]);
