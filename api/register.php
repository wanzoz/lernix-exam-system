<?php
include "db.php";

$username = trim($_POST['username'] ?? '');
$email = trim($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';
$role = $_POST['role'] ?? 'student';
$class_id = $_POST['class_id'] ?? null;

// 1. Check required fields
if (!$username || !$email || !$password) {
    echo json_encode(["success" => false, "error" => "Missing fields"]);
    exit;
}

// 2. Check if email already exists
$check = $conn->prepare("SELECT id FROM users WHERE email = ?");
$check->bind_param("s", $email);
$check->execute();
$check->store_result();

if ($check->num_rows > 0) {
    echo json_encode(["success" => false, "error" => "Email already registered"]);
    exit;
}

// 3. Hash password
$hashed_password = password_hash($password, PASSWORD_DEFAULT);

// 4. Insert user
$sql = "INSERT INTO users (username, email, password, role, class_id) VALUES (?, ?, ?, ?, ?)";
$stmt = $conn->prepare($sql);
$stmt->bind_param("ssssi", $username, $email, $hashed_password, $role, $class_id);

if ($stmt->execute()) {
    echo json_encode(["success" => true]);
} else {
    echo json_encode(["success" => false, "error" => $stmt->error]);
}
?>
