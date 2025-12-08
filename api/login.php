<?php
session_start();
include 'db.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    $username = $input['username'] ?? '';
    $password = $input['password'] ?? '';

    if (empty($username) || empty($password)) {
        echo json_encode(["error" => "Användarnamn och lösenord krävs."]);
        exit;
    }

    // Använd prepared statements för att förhindra SQL-injektion
    $stmt = $conn->prepare("SELECT id, username, password, role, class_id, xp, level FROM users WHERE username = ?");
    
    if (!$stmt) {
        echo json_encode(["error" => "Databasfel: " . $conn->error]);
        exit;
    }

    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 1) {
        $user = $result->fetch_assoc();
        
        // Verifiera lösenordet
        if (password_verify($password, $user['password'])) {
            // Inloggning lyckades - spara användardata i sessionen
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['class_id'] = $user['class_id'];
            $_SESSION['xp'] = $user['xp'];
            $_SESSION['level'] = $user['level'];

            // Skicka tillbaka användardata (exkludera lösenordet)
            unset($user['password']);
            echo json_encode([
                "message" => "Inloggning lyckades",
                "user" => $user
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
