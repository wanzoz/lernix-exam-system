<?php
session_start();
require_once "db.php";

if (!isset($_SESSION['user_id'])) {
    echo json_encode(["status" => "not_logged_in"]);
    exit;
}

$userId = $_SESSION['user_id'];

$stmt = $conn->prepare("
    SELECT e.title AS exercise_title, r.score
    FROM results r
    JOIN exercises e ON r.exercise_id = e.id
    WHERE r.user_id = ?
    ORDER BY r.id DESC
");
$stmt->bind_param("i", $userId);
$stmt->execute();

$res = $stmt->get_result();
$results = [];

while ($row = $res->fetch_assoc()) {
    $results[] = $row;
}

echo json_encode([
    "status" => "success",
    "results" => $results
]);
