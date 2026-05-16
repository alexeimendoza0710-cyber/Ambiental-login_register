<?php
require_once '../../../auth.php';
requireRole('student');
require_once '../../../config.php';
require_once __DIR__ . '/../helpers.php';

header('Content-Type: application/json');
ensureLearningSchema($conn);

$data = jsonInput();
$student_id = currentUserId($conn);
$class_id = intval($data['id'] ?? 0);

if (!$class_id) {
    echo json_encode(['success'=>false,'message'=>'Clase invalida']); exit;
}

$stmt = $conn->prepare("
    SELECT c.*, u.name AS docent_name, cm.status
    FROM class_members cm
    JOIN classes c ON c.id = cm.class_id
    JOIN users u ON u.id = c.docent_id
    WHERE cm.class_id = ? AND cm.student_id = ?
    LIMIT 1
");
$stmt->bind_param("ii", $class_id, $student_id);
$stmt->execute();
$class = $stmt->get_result()->fetch_assoc();

if (!$class || $class['status'] !== 'accepted') {
    echo json_encode(['success'=>false,'message'=>'Esta clase aun no esta disponible para ti']); exit;
}

$stmt = $conn->prepare("SELECT * FROM materials WHERE class_id = ? ORDER BY module_name ASC, created_at DESC");
$stmt->bind_param("i", $class_id);
$stmt->execute();
$materials = array_map('materialPayload', $stmt->get_result()->fetch_all(MYSQLI_ASSOC));

$evaluations = fetchClassEvaluations($conn, $class_id, 0, $student_id);

echo json_encode([
    'success'=>true,
    'class'=>$class,
    'materials'=>$materials,
    'evaluations'=>$evaluations
]);
