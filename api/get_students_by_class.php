<?php
header('Content-Type: application/json');
include 'db.php';

$class_id = $_GET['class_id'] ?? 0;

if ($class_id == 0) {
    echo json_encode([]);
    exit;
}

$stmt = $conn->prepare("
    SELECT username, xp, level, created_at 
    FROM users 
    WHERE role = 'student' AND class_id = ?
");
$stmt->bind_param("i", $class_id);
$stmt->execute();
$result = $stmt->get_result();

$students = [];
while ($row = $result->fetch_assoc()) {
    $students[] = $row;
}

echo json_encode($students);
