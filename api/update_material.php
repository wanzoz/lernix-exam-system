<?php
session_start();
header("Content-Type: application/json");

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "teacher") {
    echo json_encode(["status" => "forbidden"]);
    exit;
}

require_once "db.php";

$id = intval($_POST["id"] ?? 0);
$title = trim($_POST["title"] ?? "");
$content = trim($_POST["content"] ?? "");

if (!$id || !$title || !$content) {
    echo json_encode(["status" => "error"]);
    exit;
}

$stmt = $conn->prepare("
    UPDATE materials
    SET title = ?, content = ?
    WHERE id = ?
");
$stmt->bind_param("ssi", $title, $content, $id);
$stmt->execute();

echo json_encode(["status" => "success"]);
