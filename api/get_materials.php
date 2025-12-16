<?php
session_start();
header("Content-Type: application/json");

if (!isset($_SESSION['user_id'])) {
    echo json_encode(["status" => "not_logged_in"]);
    exit;
}

require_once "db.php";

// 🔥 RÄTT TABELLNAMN: materials
$sql = "SELECT id, title, content FROM materials ORDER BY id DESC";
$result = $conn->query($sql);

if (!$result) {
    echo json_encode([
        "status" => "error",
        "message" => $conn->error
    ]);
    exit;
}

$materials = [];

while ($row = $result->fetch_assoc()) {
    $materials[] = $row;
}

echo json_encode([
    "status" => "success",
    "materials" => $materials
]);
