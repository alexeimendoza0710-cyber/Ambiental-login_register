<?php
require_once '../../../auth.php';
requireLogin();
require_once '../../../config.php';
require_once '../helpers.php';

header('Content-Type: application/json');

$data = jsonInput();
$userId = currentUserId($conn);

if (!$userId) {
    echo json_encode(['success' => false, 'message' => 'Sesion no valida']);
    exit;
}

$name = trim($data['name'] ?? '');
$email = trim($data['email'] ?? '');
$currentPassword = (string) ($data['current_password'] ?? '');
$newPassword = (string) ($data['new_password'] ?? '');
$confirmPassword = (string) ($data['confirm_password'] ?? '');

if ($name === '' || $email === '') {
    echo json_encode(['success' => false, 'message' => 'Nombre y correo son obligatorios']);
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['success' => false, 'message' => 'Correo no valido']);
    exit;
}

$stmt = $conn->prepare('SELECT id, name, email, password FROM users WHERE id = ? LIMIT 1');
$stmt->bind_param('i', $userId);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

if (!$user) {
    echo json_encode(['success' => false, 'message' => 'Usuario no encontrado']);
    exit;
}

$stmt = $conn->prepare('SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1');
$stmt->bind_param('si', $email, $userId);
$stmt->execute();
if ($stmt->get_result()->fetch_assoc()) {
    echo json_encode(['success' => false, 'message' => 'Ese correo ya esta en uso']);
    exit;
}

$fields = ['name = ?', 'email = ?'];
$types = 'ss';
$params = [$name, $email];

if ($newPassword !== '' || $confirmPassword !== '' || $currentPassword !== '') {
    if ($newPassword === '' || $confirmPassword === '' || $currentPassword === '') {
        echo json_encode(['success' => false, 'message' => 'Completa la contrasena actual y la nueva']);
        exit;
    }

    if (strlen($newPassword) < 6) {
        echo json_encode(['success' => false, 'message' => 'La nueva contrasena debe tener minimo 6 caracteres']);
        exit;
    }

    if ($newPassword !== $confirmPassword) {
        echo json_encode(['success' => false, 'message' => 'Las contrasenas nuevas no coinciden']);
        exit;
    }

    $storedPassword = (string) ($user['password'] ?? '');
    $passwordIsValid = password_verify($currentPassword, $storedPassword)
        || hash_equals($storedPassword, $currentPassword);

    if (!$passwordIsValid) {
        echo json_encode(['success' => false, 'message' => 'La contrasena actual no es correcta']);
        exit;
    }

    $fields[] = 'password = ?';
    $types .= 's';
    $params[] = password_hash($newPassword, PASSWORD_DEFAULT);
}

$types .= 'i';
$params[] = $userId;
$sql = 'UPDATE users SET ' . implode(', ', $fields) . ' WHERE id = ?';
$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();

$_SESSION['name'] = $name;
$_SESSION['email'] = $email;

echo json_encode([
    'success' => true,
    'message' => 'Cuenta actualizada correctamente',
    'user' => [
        'name' => $name,
        'email' => $email,
        'initial' => strtoupper(substr($name, 0, 1)),
    ],
]);
