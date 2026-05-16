<?php
require_once '../../../auth.php';
requireRole('docent');
require_once '../../../config.php';
require_once __DIR__ . '/../helpers.php';

header('Content-Type: application/json');
ensureLearningSchema($conn);

$data = jsonInput();
$class_id = intval($data['id'] ?? 0);
$docent_id = currentUserId($conn);

if (!$class_id) { echo json_encode(['success'=>false]); exit; }

// Get class info
$stmt = $conn->prepare("SELECT * FROM classes WHERE id = ? AND docent_id = ?");
$stmt->bind_param("ii", $class_id, $docent_id);
$stmt->execute();
$class = $stmt->get_result()->fetch_assoc();

if(!$class) { echo json_encode(['success'=>false]); exit; }

$stmt = $conn->prepare("SELECT * FROM materials WHERE class_id = ? ORDER BY module_name ASC, created_at DESC");
$stmt->bind_param("i", $class_id);
$stmt->execute();
$mats = array_map('materialPayload', $stmt->get_result()->fetch_all(MYSQLI_ASSOC));

// Get students
$students = $conn->query("
    SELECT cm.id, cm.status, u.name, u.email 
    FROM class_members cm 
    JOIN users u ON cm.student_id = u.id 
    WHERE cm.class_id = $class_id 
    ORDER BY cm.status DESC, u.name ASC
")->fetch_all(MYSQLI_ASSOC);

$evaluations = fetchClassEvaluations($conn, $class_id, $docent_id);

echo json_encode([
    'success' => true,
    'class' => $class,
    'materials' => $mats,
    'students' => $students,
    'evaluations' => $evaluations
]);
