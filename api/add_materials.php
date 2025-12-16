<?php
session_start();
header("Content-Type: application/json");
require_once "db.php";

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "teacher") {
    echo json_encode(["status" => "forbidden"]);
    exit;
}

$data = json_decode(file_get_contents("php://input"), true);

$title = trim($data["title"] ?? "");
$content = trim($data["content"] ?? "");

if ($title === "" || $content === "") {
    echo json_encode(["status" => "error"]);
    exit;
}

$stmt = $conn->prepare("
    INSERT INTO lernix_materials (title, content)
    VALUES (?, ?)
");
$stmt->bind_param("ss", $title, $content);
$stmt->execute();

echo json_encode(["status" => "success"]);
