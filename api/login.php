<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
include 'db.php';
header('Content-Type: application/json');
session_start();

$_SESSION['user_id'] = $user['id'];
$_SESSION['role'] = $user['role'];
$_SESSION['class_id'] = $user['class_id'];


if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    $username = $input['username'] ?? '';
    $password = $input['password'] ?? '';

    if (empty($username) || empty($password)) {
        echo json_encode(["error" => "Användarnamn och lösenord krävs."]);
        exit;
    }

    // Använd prepared statements för att förhindra SQL-injektion
$stmt = $conn->prepare("SELECT id, username, password, role, class_id, xp, level, email FROM users WHERE username = ?");
$stmt->bind_param("s", $username);
$stmt->execute();
$stmt->store_result();

if ($stmt->num_rows === 1) {
    $stmt->bind_result($id, $uname, $hashedPassword, $role, $class_id, $xp, $level, $email);
    $stmt->fetch();

    if (password_verify($password, $hashedPassword)) {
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
    } else {
        echo json_encode(["error" => "Ogiltigt lösenord."]);
    }
} else {
    echo json_encode(["error" => "Användaren hittades inte."]);
}
$stmt->close();

} else {
    echo json_encode(["error" => "Endast POST-förfrågor tillåtna."]);
}

$conn->close();
?>
