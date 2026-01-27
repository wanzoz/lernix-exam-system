<?php
session_start();
header('Content-Type: application/json');

require_once "db.php";

if (!isset($_SESSION['user_id'])) {
    echo json_encode(["status" => "not_logged_in"]);
    exit;
}

$stmt = $conn->prepare("SELECT username, role FROM users WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $_SESSION["user_id"]);
$stmt->execute();
$u = $stmt->get_result()->fetch_assoc();

if (!$u) {
    echo json_encode(["status" => "error", "message" => "User not found"]);
    exit;
}

echo json_encode([
    "status" => "success",
    "username" => $u["username"],
    "role" => $u["role"]
]);

?>