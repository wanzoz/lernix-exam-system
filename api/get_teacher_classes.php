<?php
session_start();
require_once "db.php";

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'teacher') {
    echo json_encode(["status" => "not_logged_in"]);
    exit;
}

$teacherId = $_SESSION['user_id'];

$stmt = $conn->prepare("
    SELECT id, name, registration_code
    FROM classes
    WHERE teacher_id = ?
");
$stmt->bind_param("i", $teacherId);
$stmt->execute();

$res = $stmt->get_result();
$classes = [];

while ($row = $res->fetch_assoc()) {
    $classes[] = $row;
}

echo json_encode([
    "status" => "success",
    "classes" => $classes
]);
