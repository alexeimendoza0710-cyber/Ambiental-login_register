<?php
require_once '../../../auth.php';
requireRole('docent');
require_once '../../../config.php';
require_once __DIR__ . '/../helpers.php';

header('Content-Type: application/json');
ensureLearningSchema($conn);

$data = jsonInput();
$docent_id = currentUserId($conn);
$evaluation_id = intval($data['id'] ?? 0);

if (!$evaluation_id) {
    echo json_encode(['success'=>false,'message'=>'Actividad invalida']); exit;
}

$stmt = $conn->prepare("
    SELECT e.*, c.name AS class_name, c.subject AS class_subject, c.id AS class_id
    FROM evaluations e
    JOIN classes c ON c.id = e.class_id
    WHERE e.id = ? AND e.docent_id = ?
    LIMIT 1
");
$stmt->bind_param("ii", $evaluation_id, $docent_id);
$stmt->execute();
$evaluation = $stmt->get_result()->fetch_assoc();

if (!$evaluation) {
    echo json_encode(['success'=>false,'message'=>'No tienes permisos sobre esta actividad']); exit;
}

$stmt = $conn->prepare("SELECT id, question_text, question_type, points, order_num FROM questions WHERE evaluation_id = ? ORDER BY order_num ASC, id ASC");
$stmt->bind_param("i", $evaluation_id);
$stmt->execute();
$questions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$optionStmt = $conn->prepare("SELECT id, option_text, is_correct FROM question_options WHERE question_id = ? ORDER BY id ASC");
foreach ($questions as &$question) {
    $questionId = intval($question['id']);
    $optionStmt->bind_param("i", $questionId);
    $optionStmt->execute();
    $question['options'] = $optionStmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

$stmt = $conn->prepare("
    SELECT u.id AS student_id, u.name, u.email,
      es.id AS session_id, es.status AS session_status, es.score, es.earned_points, es.total_points,
      es.grading_status, es.finished_at
    FROM class_members cm
    JOIN users u ON u.id = cm.student_id
    LEFT JOIN evaluation_sessions es ON es.evaluation_id = ? AND es.student_id = u.id
    WHERE cm.class_id = ? AND cm.status = 'accepted'
    ORDER BY u.name ASC
");
$classId = intval($evaluation['class_id']);
$stmt->bind_param("ii", $evaluation_id, $classId);
$stmt->execute();
$submissions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$answerStmt = $conn->prepare("
    SELECT sa.*, q.question_text, q.question_type, q.points, q.order_num,
      qo.option_text AS selected_option,
      correct.option_text AS correct_option
    FROM student_answers sa
    JOIN questions q ON q.id = sa.question_id
    LEFT JOIN question_options qo ON qo.id = sa.selected_option_id
    LEFT JOIN question_options correct ON correct.question_id = q.id AND correct.is_correct = 1
    WHERE sa.session_id = ?
    ORDER BY q.order_num ASC, q.id ASC
");

foreach ($submissions as &$submission) {
    $submission['answers'] = [];
    if (!$submission['session_id']) {
        continue;
    }

    $sessionId = intval($submission['session_id']);
    $answerStmt->bind_param("i", $sessionId);
    $answerStmt->execute();
    $answers = $answerStmt->get_result()->fetch_all(MYSQLI_ASSOC);

    foreach ($answers as &$answer) {
        $answer['file_url'] = publicSubmissionUrl($answer['file_path'] ?? '');
    }

    $submission['answers'] = $answers;
}

echo json_encode([
    'success'=>true,
    'evaluation'=>$evaluation,
    'questions'=>$questions,
    'submissions'=>$submissions
]);
