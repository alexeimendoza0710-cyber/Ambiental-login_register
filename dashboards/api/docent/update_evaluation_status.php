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
$status = $data['status'] ?? '';

if (!$evaluation_id || !in_array($status, ['draft','active','finished'], true)) {
    echo json_encode(['success'=>false,'message'=>'Estado invalido']); exit;
}

$startedSql = $status === 'active' ? ", started_at = COALESCE(started_at, NOW())" : "";
$finishedSql = $status === 'finished' ? ", finished_at = NOW()" : "";

$stmt = $conn->prepare("
    UPDATE evaluations e
    JOIN classes c ON c.id = e.class_id
    SET e.status = ? $startedSql $finishedSql
    WHERE e.id = ? AND c.docent_id = ?
");
$stmt->bind_param("sii", $status, $evaluation_id, $docent_id);
$stmt->execute();

echo json_encode(['success'=>$stmt->affected_rows > 0]);
