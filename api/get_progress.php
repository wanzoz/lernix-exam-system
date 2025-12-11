<?php
session_start();
header("Content-Type: application/json");

if (!isset($_SESSION['user_id'])) {
    echo json_encode(["status" => "not_logged_in"]);
    exit;
}

require_once "db.php";

$user_id = $_SESSION['user_id'];

// 1. USER INFO
$stmt = $conn->prepare("
    SELECT username, xp, level, role, class_id
    FROM lernix_users
    WHERE id = ?
");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

if (!$user) {
    echo json_encode(["status" => "error", "message" => "User not found"]);
    exit;
}

// 2. LATEST COMPLETED EXERCISES
$stmt2 = $conn->prepare("
    SELECT sc.score, sc.xp_earned, sc.completed_at,
           e.title AS exercise_title
    FROM lernix_student_completed sc
    JOIN lernix_exercises e ON sc.exercise_id = e.id
    WHERE sc.student_id = ?
    ORDER BY sc.completed_at DESC
    LIMIT 10
");
$stmt2->bind_param("i", $user_id);
$stmt2->execute();
$result2 = $stmt2->get_result();

$completed = [];
while ($row = $result2->fetch_assoc()) {
    $completed[] = $row;
}

echo json_encode([
    "status" => "success",
    "user" => [
        "username" => $user["username"],
        "xp"       => intval($user["xp"]),
        "level"    => intval($user["level"]),
        "role"     => $user["role"],
        "class_id" => intval($user["class_id"])
    ],
    "completed" => $completed
]);
