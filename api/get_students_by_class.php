<?php
session_start();
require_once "db.php";

if (!isset($_SESSION['user_id'])) {
    echo json_encode(["status" => "not_logged_in"]);
    exit;
}

$classId = intval($_GET['class_id'] ?? 0);

$stmt = $conn->prepare("
    SELECT u.username
    FROM users u
    JOIN class_students cs ON cs.user_id = u.id
    WHERE cs.class_id = ?
");
$stmt->bind_param("i", $classId);
$stmt->execute();

$res = $stmt->get_result();
$students = [];

while ($row = $res->fetch_assoc()) {
    $students[] = $row;
}

echo json_encode([
    "status" => "success",
    "students" => $students
]);
