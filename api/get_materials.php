<?php
session_start();
require_once "db.php";

if (!isset($_SESSION['user_id'])) {
    echo json_encode([
        "status" => "not_logged_in"
    ]);
    exit;
}

$sql = "SELECT id, title, content FROM materials ORDER BY id DESC";
$result = $conn->query($sql);

$materials = [];

while ($row = $result->fetch_assoc()) {
    $materials[] = [
        "id" => $row["id"],
        "title" => $row["title"],
        // kort preview (för kortet)
        "preview" => mb_substr(strip_tags($row["content"]), 0, 100) . "..."
    ];
}

echo json_encode([
    "status" => "success",
    "materials" => $materials
]);
