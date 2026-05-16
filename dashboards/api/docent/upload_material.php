<?php
require_once '../../../auth.php';
requireRole('docent');
require_once '../../../config.php';
require_once __DIR__ . '/../helpers.php';

header('Content-Type: application/json');
ensureLearningSchema($conn);

$isMultipart = str_contains(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data');
$data = $isMultipart ? $_POST : jsonInput();

$class_id = intval($data['class_id'] ?? 0);
$title = trim($data['title'] ?? '');
$desc = trim($data['description'] ?? '');
$module = trim($data['module_name'] ?? 'General');
$url = trim($data['external_url'] ?? '');
$requestedType = trim($data['resource_type'] ?? '');
$docent_id = currentUserId($conn);

if(!$class_id || !$title) {
    echo json_encode(['success'=>false,'message'=>'Faltan datos']); exit;
}

$stmt = $conn->prepare("SELECT id FROM classes WHERE id = ? AND docent_id = ? LIMIT 1");
$stmt->bind_param("ii", $class_id, $docent_id);
$stmt->execute();
if (!$stmt->get_result()->fetch_assoc()) {
    echo json_encode(['success'=>false,'message'=>'No tienes permisos sobre esta clase']); exit;
}

$filePath = null;
$fileSize = 0;
$fileType = $requestedType ?: 'document';

if ($isMultipart && !empty($_FILES['material_file']['name']) && $_FILES['material_file']['error'] !== UPLOAD_ERR_NO_FILE) {
    if ($_FILES['material_file']['error'] !== UPLOAD_ERR_OK) {
        echo json_encode(['success'=>false,'message'=>'No se pudo subir el archivo']); exit;
    }

    $original = $_FILES['material_file']['name'];
    $extension = strtolower(pathinfo($original, PATHINFO_EXTENSION));
    $allowed = ['pdf','jpg','jpeg','png','gif','webp','mp4','webm','ogg','mov','doc','docx','ppt','pptx','xls','xlsx','txt'];
    if (!in_array($extension, $allowed, true)) {
        echo json_encode(['success'=>false,'message'=>'Tipo de archivo no permitido']); exit;
    }

    $uploadDir = dirname(__DIR__, 3) . '/uploads/materials';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0775, true);
    }

    $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', pathinfo($original, PATHINFO_FILENAME));
    $fileName = 'class_' . $class_id . '_' . time() . '_' . bin2hex(random_bytes(4)) . '_' . $safeName . '.' . $extension;
    $target = $uploadDir . '/' . $fileName;

    if (!move_uploaded_file($_FILES['material_file']['tmp_name'], $target)) {
        echo json_encode(['success'=>false,'message'=>'No se pudo guardar el archivo']); exit;
    }

    $filePath = 'uploads/materials/' . $fileName;
    $fileSize = intval($_FILES['material_file']['size'] ?? 0);
    $fileType = classifyResource($filePath, null, $requestedType);
}

if (!$filePath && $url) {
    $fileType = classifyResource(null, $url, $requestedType ?: 'link');
}

if (!in_array($fileType, ['pdf','image','video','link','document'], true)) {
    $fileType = 'document';
}

if ($module === '') {
    $module = 'General';
}

$stmt = $conn->prepare("INSERT INTO materials (class_id, docent_id, title, description, module_name, file_path, file_type, external_url, file_size) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
$stmt->bind_param("iissssssi", $class_id, $docent_id, $title, $desc, $module, $filePath, $fileType, $url, $fileSize);

if($stmt->execute()) {
    echo json_encode(['success'=>true]);
} else {
    echo json_encode(['success'=>false,'message'=>'Error DB']);
}
