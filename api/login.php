<?php
session_start();
header("Content-Type: application/json");
require_once "db.php";

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(["error" => "Endast POST-förfrågor tillåtna."]);
    exit;
}

$input = json_decode(file_get_contents("php://input"), true);
$username = trim($input['username'] ?? '');
$password = trim($input['password'] ?? '');

if ($username === '' || $password === '') {
    echo json_encode(["error" => "Användarnamn och lösenord krävs."]);
    exit;
}

$stmt = $conn->prepare(
    "SELECT id, username, password, role, class_id, xp, level, email 
     FROM users 
     WHERE username = ?"
);
$stmt->bind_param("s", $username);
$stmt->execute();
$stmt->store_result();

if ($stmt->num_rows !== 1) {
    echo json_encode(["error" => "Användaren hittades inte."]);
    exit;
}

$stmt->bind_result($id, $uname, $hash, $role, $class_id, $xp, $level, $email);
$stmt->fetch();

if (!password_verify($password, $hash)) {
    echo json_encode(["error" => "Ogiltigt lösenord."]);
    exit;
}

// Normalize role casing so API checks are consistent
$role = strtolower(trim((string)$role));

// ✅ LOGIN OK → SESSION
$_SESSION['user_id'] = $id;
$_SESSION['username'] = $uname;
$_SESSION['role'] = $role;
$_SESSION['class_id'] = $class_id;
$_SESSION['xp'] = $xp;
$_SESSION['level'] = $level;
$_SESSION['email'] = $email;

echo json_encode([
    "message" => "Inloggning lyckades",
    "user" => [
        "id" => $id,
        "username" => $uname,
        "role" => $role,
        "class_id" => $class_id,
        "xp" => $xp,
        "level" => $level,
        "email" => $email
    ]
]);

$stmt->close();
$conn->close();
