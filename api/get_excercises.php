<?php
session_start();
header("Content-Type: application/json");

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "teacher") {
    echo json_encode([]);
    exit;
}

require_once "db.php";

$stmt = $conn->prepare("
    SELECT id, type, title
    FROM exercises
    WHERE created_by = ?
    ORDER BY id DESC
");
$stmt->bind_param("i", $_SESSION["user_id"]);
$stmt->execute();

$res = $stmt->get_result();
$out = [];

while ($row = $res->fetch_assoc()) {
    $out[] = $row;
}

echo json_encode($out);
