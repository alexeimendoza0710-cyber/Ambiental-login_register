<?php
require_once '../../../auth.php';
requireRole('docent');
require_once '../../../config.php';
require_once __DIR__ . '/../helpers.php';

header('Content-Type: application/json');
$data = jsonInput();

$cm_id = intval($data['id'] ?? 0);
$status = $data['status'] ?? '';
$docent_id = currentUserId($conn);

if(!$cm_id || !in_array($status, ['accepted','rejected'])) {
    echo json_encode(['success'=>false]); exit;
}

$stmt = $conn->prepare("
    UPDATE class_members cm
    JOIN classes c ON c.id = cm.class_id
    SET cm.status = ?
    WHERE cm.id = ? AND c.docent_id = ?
");
$stmt->bind_param("sii", $status, $cm_id, $docent_id);
$stmt->execute();

echo json_encode(['success'=>$stmt->affected_rows > 0]);
