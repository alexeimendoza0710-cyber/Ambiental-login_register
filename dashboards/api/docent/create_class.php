<?php
require_once '../../../auth.php';
requireRole('docent');
require_once '../../../config.php';
require_once __DIR__ . '/../helpers.php';

header('Content-Type: application/json');
$data = jsonInput();

$docent_id = currentUserId($conn);
$name = trim($data['name'] ?? '');
$subject = trim($data['subject'] ?? '');
$desc = trim($data['description'] ?? '');
$color = $data['cover_color'] ?? '#3B82F6';

if (!$name) { echo json_encode(['success'=>false,'message'=>'Nombre requerido']); exit; }

// Generate unique 6 char invite code
$invite_code = strtoupper(substr(md5(uniqid(rand(), true)), 0, 6));

$stmt = $conn->prepare("INSERT INTO classes (docent_id, name, description, subject, invite_code, cover_color) VALUES (?, ?, ?, ?, ?, ?)");
$stmt->bind_param("isssss", $docent_id, $name, $desc, $subject, $invite_code, $color);

if($stmt->execute()) {
    echo json_encode(['success'=>true,'message'=>'Clase creada','id'=>$conn->insert_id]);
} else {
    echo json_encode(['success'=>false,'message'=>'Error en DB']);
}
