<?php
require_once '../../../auth.php';
requireRole('docent');
require_once '../../../config.php';
require_once __DIR__ . '/../helpers.php';

header('Content-Type: application/json');
ensureLearningSchema($conn);

$data = jsonInput();
$docent_id = currentUserId($conn);
$class_id = intval($data['class_id'] ?? 0);
$title = trim($data['title'] ?? '');
$description = trim($data['description'] ?? '');
$time_limit = max(10, min(600, intval($data['time_limit'] ?? 30)));
$status = in_array(($data['status'] ?? 'draft'), ['draft','active'], true) ? $data['status'] : 'draft';
$questions = $data['questions'] ?? [];

if (!$class_id || $title === '' || !is_array($questions) || count($questions) < 1) {
    echo json_encode(['success'=>false,'message'=>'Completa el titulo y al menos una pregunta']); exit;
}

$stmt = $conn->prepare("SELECT id FROM classes WHERE id = ? AND docent_id = ? LIMIT 1");
$stmt->bind_param("ii", $class_id, $docent_id);
$stmt->execute();
if (!$stmt->get_result()->fetch_assoc()) {
    echo json_encode(['success'=>false,'message'=>'No tienes permisos sobre esta clase']); exit;
}

$cleanQuestions = [];
foreach ($questions as $index => $question) {
    $text = trim($question['text'] ?? '');
    $type = $question['type'] ?? 'multiple';
    $type = in_array($type, ['multiple', 'written', 'file'], true) ? $type : 'multiple';
    $points = max(1, intval($question['points'] ?? 1));
    $options = [];
    $correct = -1;

    if ($type === 'multiple') {
        $options = array_values(array_filter(array_map('trim', $question['options'] ?? []), fn($value) => $value !== ''));
        $correct = intval($question['correct_index'] ?? -1);
    }

    if ($text === '') {
        echo json_encode(['success'=>false,'message'=>"Revisa la pregunta " . ($index + 1)]); exit;
    }

    if ($type === 'multiple' && (count($options) < 2 || $correct < 0 || $correct >= count($options))) {
        echo json_encode(['success'=>false,'message'=>"La pregunta " . ($index + 1) . " necesita minimo dos opciones y una correcta"]); exit;
    }

    $cleanQuestions[] = [
        'text' => $text,
        'type' => $type,
        'points' => $points,
        'options' => $options,
        'correct' => $correct,
        'order' => $index + 1
    ];
}

try {
    $conn->begin_transaction();

    $started_at = $status === 'active' ? date('Y-m-d H:i:s') : null;
    $stmt = $conn->prepare("INSERT INTO evaluations (class_id, docent_id, title, description, time_limit, status, started_at) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("iississ", $class_id, $docent_id, $title, $description, $time_limit, $status, $started_at);
    $stmt->execute();
    $evaluation_id = $conn->insert_id;

    $questionStmt = $conn->prepare("INSERT INTO questions (evaluation_id, question_text, question_type, points, order_num) VALUES (?, ?, ?, ?, ?)");
    $optionStmt = $conn->prepare("INSERT INTO question_options (question_id, option_text, is_correct) VALUES (?, ?, ?)");

    foreach ($cleanQuestions as $question) {
        $questionText = $question['text'];
        $questionType = $question['type'];
        $questionPoints = $question['points'];
        $questionOrder = $question['order'];
        $questionStmt->bind_param("issii", $evaluation_id, $questionText, $questionType, $questionPoints, $questionOrder);
        $questionStmt->execute();
        $question_id = $conn->insert_id;

        if ($questionType !== 'multiple') {
            continue;
        }

        foreach ($question['options'] as $optionIndex => $optionText) {
            $isCorrect = $optionIndex === $question['correct'] ? 1 : 0;
            $optionStmt->bind_param("isi", $question_id, $optionText, $isCorrect);
            $optionStmt->execute();
        }
    }

    $conn->commit();
    echo json_encode(['success'=>true,'id'=>$evaluation_id]);
} catch (Throwable $error) {
    $conn->rollback();
    echo json_encode(['success'=>false,'message'=>'No se pudo crear la actividad']);
}
