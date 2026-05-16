<?php
require_once '../../../auth.php';
requireRole('admin');
require_once '../../../config.php';

header('Content-Type: application/json');

$rows = $conn->query("
    SELECT c.*, u.name as docent_name,
           (SELECT COUNT(*) FROM class_members cm WHERE cm.class_id = c.id AND cm.status='accepted') as member_count
    FROM classes c
    JOIN users u ON c.docent_id = u.id
    ORDER BY c.created_at DESC
")->fetch_all(MYSQLI_ASSOC);

echo json_encode(['success'=>true,'classes'=>$rows]);
