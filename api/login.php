<?php
include "db.php";

$email = trim($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';

if (!$email || !$password) {
    echo json_encode(["success" => false, "error" => "Missing login fields"]);
    exit;
}

$sql = "SELECT * FROM users WHERE email = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("s", $email);
$stmt->execute();
$result = $stmt->get_result();

$user = $result->fetch_assoc();

if (!$user) {
    echo json_encode(["success" => false, "error" => "User not found"]);
    exit;
}

if (!password_verify($password, $user["password"])) {
    echo json_encode(["success" => false, "error" => "Wrong password"]);
    exit;
}

// Success
echo json_encode([
    "success" => true,
    "user" => [
        "id" => $user["id"],
        "username" => $user["username"],
        "email" => $user["email"],
        "role" => $user["role"],
        "class_id" => $user["class_id"],
        "xp" => $user["xp"],
        "level" => $user["level"]
    ]
]);
$_SESSION['user_id'] = $user['id'];
$_SESSION['role'] = $user['role']; // student or teacher
$_SESSION['class_id'] = $user['class_id'];
?>
