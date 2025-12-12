<?php
session_start();
header("Content-Type: application/json");

if (!isset($_SESSION['user_id'])) {
    echo json_encode(["status" => "not_logged_in"]);
    exit;
}

require_once "db.php";

$user_id = $_SESSION['user_id'];

// OBS: materials är kopplat till klasser, inte individuella elever
$stmt = $conn->prepare("
    SELECT m.id, m.title, m.description, m.file_url, m.material_type, m.created_at
    FROM lernix_materials m
    JOIN lernix_users u ON m.class_id = u.class_id
    WHERE u.id = ?
    ORDER BY m.created_at DESC
");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

$materials = [];
while ($row = $result->fetch_assoc()) {
    $materials[] = $row;
}

echo json_encode([
    "status" => "success",
    "materials" => $materials
]);
