<?php
session_start();
header("Content-Type: application/json");

if (!isset($_SESSION['user_id'])) {
    echo json_encode(["status" => "not_logged_in"]);
    exit;
}

require_once "db.php";

$user_id = $_SESSION['user_id'];

// Get student's class
$stmt = $conn->prepare("SELECT class_id FROM lernix_users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

$class_id = $user["class_id"];

// Get all quizzes assigned to this class
$stmt2 = $conn->prepare("
    SELECT id, title, description, created_at
    FROM lernix_quizzes
    WHERE class_id = ?
    ORDER BY created_at DESC
");
$stmt2->bind_param("i", $class_id);
$stmt2->execute();
$result = $stmt2->get_result();

$quizzes = [];
while ($row = $result->fetch_assoc()) {
    $quizzes[] = $row;
}

echo json_encode([
    "status" => "success",
    "quizzes" => $quizzes
]);
