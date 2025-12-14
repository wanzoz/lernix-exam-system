<?php
session_start();
header("Content-Type: application/json");

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "teacher") {
    echo json_encode(["status" => "forbidden"]);
    exit;
}

require_once "db.php";

$data = json_decode(file_get_contents("php://input"), true);

$title = trim($data["title"] ?? "");
$description = trim($data["description"] ?? "");
$class_id = intval($data["class_id"] ?? 0);

if ($title === "" || !$class_id) {
    echo json_encode(["status" => "error", "message" => "Missing fields"]);
    exit;
}

$stmt = $conn->prepare("
    INSERT INTO lernix_quizzes (title, description, class_id)
    VALUES (?, ?, ?)
");
$stmt->bind_param("ssi", $title, $description, $class_id);
$stmt->execute();

echo json_encode(["status" => "success"]);
