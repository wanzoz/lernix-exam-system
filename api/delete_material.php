<?php
include 'db.php';

$id = $_POST['id'] ?? 0;

if (!$id) {
    http_response_code(400);
    exit;
}

$stmt = $conn->prepare("DELETE FROM materials WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
