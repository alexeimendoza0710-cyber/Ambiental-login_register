<?php
require_once '../../../auth.php';
requireRole('docent');
require_once '../../../config.php';
require_once __DIR__ . '/../helpers.php';

header('Content-Type: application/json');
ensureLearningSchema($conn);

$data = jsonInput();
$docent_id = currentUserId($conn);
$answer_id = intval($data['answer_id'] ?? 0);
$points_awarded = $data['points_awarded'] ?? null;
$feedback = trim($data['feedback'] ?? '');

if (!$answer_id || !is_numeric($points_awarded)) {
    echo json_encode(['success'=>false,'message'=>'Calificacion invalida']); exit;
}

$points_awarded = round(floatval($points_awarded), 2);

$stmt = $conn->prepare("
    SELECT sa.id, sa.session_id, q.id AS question_id, q.points, q.question_type,
      es.evaluation_id
    FROM student_answers sa
    JOIN questions q ON q.id = sa.question_id
    JOIN evaluation_sessions es ON es.id = sa.session_id
    JOIN evaluations e ON e.id = es.evaluation_id
    WHERE sa.id = ? AND e.docent_id = ? AND q.question_type IN ('written','file')
    LIMIT 1
");
$stmt->bind_param("ii", $answer_id, $docent_id);
$stmt->execute();
$answer = $stmt->get_result()->fetch_assoc();

if (!$answer) {
    echo json_encode(['success'=>false,'message'=>'Respuesta no disponible para calificar']); exit;
}

$maxPoints = floatval($answer['points']);
if ($points_awarded < 0 || $points_awarded > $maxPoints) {
    echo json_encode(['success'=>false,'message'=>'La nota debe estar entre 0 y ' . $maxPoints . ' puntos']); exit;
}

$sessionId = intval($answer['session_id']);
$evaluationId = intval($answer['evaluation_id']);

try {
    $conn->begin_transaction();

    $stmt = $conn->prepare("UPDATE student_answers SET points_awarded = ?, feedback = ?, graded_at = NOW(), is_correct = ? WHERE id = ?");
    $isCorrect = $points_awarded >= $maxPoints ? 1 : 0;
    $stmt->bind_param("dsii", $points_awarded, $feedback, $isCorrect, $answer_id);
    $stmt->execute();

    $stmt = $conn->prepare("
        SELECT
          COALESCE(SUM(q.points), 0) AS total_points,
          COALESCE(SUM(COALESCE(sa.points_awarded, 0)), 0) AS earned_points,
          SUM(CASE WHEN q.question_type IN ('written','file') AND sa.points_awarded IS NULL THEN 1 ELSE 0 END) AS pending_manual
        FROM questions q
        LEFT JOIN student_answers sa ON sa.question_id = q.id AND sa.session_id = ?
        WHERE q.evaluation_id = ?
    ");
    $stmt->bind_param("ii", $sessionId, $evaluationId);
    $stmt->execute();
    $summary = $stmt->get_result()->fetch_assoc() ?: [];

    $totalPoints = floatval($summary['total_points'] ?? 0);
    $earnedPoints = floatval($summary['earned_points'] ?? 0);
    $pendingManual = intval($summary['pending_manual'] ?? 0);
    $score = colombianGrade($earnedPoints, $totalPoints);
    $gradingStatus = $pendingManual > 0 ? 'pending_manual' : 'graded';

    $stmt = $conn->prepare("UPDATE evaluation_sessions SET score = ?, total_points = ?, earned_points = ?, grading_status = ? WHERE id = ?");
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
    echo json_encode(['success'=>false,'message'=>'No se pudo guardar la calificacion']);
}
