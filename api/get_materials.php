<?php
session_start();
header("Content-Type: application/json");

require_once "db.php";

$id = intval($_GET["id"] ?? 0);

$stmt = $conn->prepare("SELECT id, title, content FROM materials WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();

$result = $stmt->get_result();
echo json_encode($result->fetch_assoc());
