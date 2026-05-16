<?php
require_once '../../../auth.php';
requireRole('student');
require_once '../../../config.php';
require_once __DIR__ . '/../helpers.php';

header('Content-Type: application/json');
ensureLearningSchema($conn);

$data = jsonInput();
$student_id = currentUserId($conn);
$code = strtoupper(trim($data['invite_code'] ?? ''));

if ($code === '') {
    echo json_encode(['success'=>false,'message'=>'Escribe un codigo de clase']); exit;
}

$stmt = $conn->prepare("
    SELECT c.id, c.name, c.subject, u.name AS docent_name
    FROM classes c
    JOIN users u ON u.id = c.docent_id
    WHERE UPPER(c.invite_code) = ?
    LIMIT 1
");
$stmt->bind_param("s", $code);
$stmt->execute();
$class = $stmt->get_result()->fetch_assoc();

if (!$class) {
    echo json_encode(['success'=>false,'message'=>'No encontramos una clase con ese codigo']); exit;
}

$class_id = intval($class['id']);
$stmt = $conn->prepare("SELECT id, status FROM class_members WHERE class_id = ? AND student_id = ? LIMIT 1");
$stmt->bind_param("ii", $class_id, $student_id);
$stmt->execute();
$existing = $stmt->get_result()->fetch_assoc();

if ($existing) {
    if ($existing['status'] === 'rejected') {
        $member_id = intval($existing['id']);
        $stmt = $conn->prepare("UPDATE class_members SET status = 'pending', joined_at = NOW() WHERE id = ?");
        $stmt->bind_param("i", $member_id);
        $stmt->execute();
        $existing['status'] = 'pending';
    }

    echo json_encode([
        'success'=>true,
        'status'=>$existing['status'],
        'message'=>$existing['status'] === 'accepted' ? 'Ya haces parte de esta clase' : 'Tu solicitud esta pendiente',
        'class'=>$class
    ]);
    exit;
}

$stmt = $conn->prepare("INSERT INTO class_members (class_id, student_id, status) VALUES (?, ?, 'pending')");
$stmt->bind_param("ii", $class_id, $student_id);
$stmt->execute();

echo json_encode([
    'success'=>true,
    'status'=>'pending',
    'message'=>'Solicitud enviada. El docente debe aprobar tu ingreso.',
    'class'=>$class
]);
