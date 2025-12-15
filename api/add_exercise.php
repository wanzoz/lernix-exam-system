<?php
session_start();
header("Content-Type: application/json");

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "teacher") {
    echo json_encode(["status" => "forbidden"]);
    exit;
}

require_once "db.php";

$data = json_decode(file_get_contents("php://input"), true);

$title   = trim($data["title"] ?? "");
$content = trim($data["content"] ?? "");
$type    = $data["type"] ?? "";
$correct = $data["correct_answer"] ?? "";

if ($title === "" || $content === "" || $type === "") {
    echo json_encode(["status" => "error", "message" => "Missing fields"]);
    exit;
}

$stmt = $conn->prepare("
    INSERT INTO exercises (type, title, content, correct_answer, created_by)
    VALUES (?, ?, ?, ?, ?)
");

$stmt->bind_param(
    "ssssi",
    $type,
    $title,
    $content,
    $correct,
    $_SESSION["user_id"]
);

$stmt->execute();

echo json_encode(["status" => "success"]);
