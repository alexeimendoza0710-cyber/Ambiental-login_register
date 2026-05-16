<?php
require_once '../../../auth.php';
requireRole('admin');
require_once '../../../config.php';

header('Content-Type: application/json');
$data = json_decode(file_get_contents('php://input'), true);

$id = intval($data['id'] ?? 0);
$name = trim($data['name'] ?? '');
$email = trim($data['email'] ?? '');
$role = $data['role'] ?? '';
$password = $data['password'] ?? '';

if (!$id) { echo json_encode(['success'=>false,'message'=>'ID requerido']); exit; }

// Build update query dynamically
$fields = [];
$types = '';
$params = [];

if ($name) { $fields[] = 'name = ?'; $types .= 's'; $params[] = $name; }
if ($email) { $fields[] = 'email = ?'; $types .= 's'; $params[] = $email; }
if ($role && in_array($role, ['admin','docent','student'])) { $fields[] = 'role = ?'; $types .= 's'; $params[] = $role; }
if ($password) { $fields[] = 'password = ?'; $types .= 's'; $params[] = password_hash($password, PASSWORD_BCRYPT); }

if (empty($fields)) { echo json_encode(['success'=>false,'message'=>'Sin cambios']); exit; }

$types .= 'i'; $params[] = $id;
$sql = "UPDATE users SET " . implode(', ', $fields) . " WHERE id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();

echo json_encode(['success'=>true,'message'=>'Usuario actualizado']);
