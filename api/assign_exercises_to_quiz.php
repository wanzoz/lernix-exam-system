<?php
session_start();
header("Content-Type: application/json");

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "teacher") {
    echo json_encode(["status" => "forbidden"]);
    exit;
}

require_once "db.php";

$data = json_decode(file_get_contents("php://input"), true);

$quiz_id = intval($data["quiz_id"]);
$exercise_ids = $data["exercise_ids"] ?? [];

foreach ($exercise_ids as $eid) {
    $stmt = $conn->prepare("
        INSERT INTO quiz_exercises (quiz_id, exercise_id)
        VALUES (?, ?)
    ");
    $stmt->bind_param("ii", $quiz_id, $eid);
    $stmt->execute();
}

echo json_encode(["status" => "success"]);
