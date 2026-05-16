<?php
require_once '../../../auth.php';
requireRole('admin');
require_once '../../../config.php';

header('Content-Type: application/json');
$data = json_decode(file_get_contents('php://input'), true);
$id = intval($data['id'] ?? 0);

if (!$id) { echo json_encode(['success'=>false,'message'=>'ID requerido']); exit; }

// Protect self-deletion
$stmt = $conn->prepare("SELECT email FROM users WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

if ($user && $user['email'] === $_SESSION['email']) {
    echo json_encode(['success'=>false,'message'=>'No puedes eliminarte a ti mismo']);
    exit;
}

$stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();

echo json_encode(['success'=>true,'message'=>'Usuario eliminado']);
