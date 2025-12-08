<?php
include 'db.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    $username = $input['username'] ?? '';
    $password = $input['password'] ?? '';
    $class_id = $input['class_id'] ?? '';

    if (empty($username) || empty($password) || empty($class_id)) {
        echo json_encode(["error" => "Alla fält är obligatoriska."]);
        exit;
    }

    // Kontrollera om användarnamn redan finns
    $stmt = $conn->prepare("SELECT id FROM users WHERE username = ?");
    if (!$stmt) {
        echo json_encode(["error" => "Databasfel: " . $conn->error]);
        exit;
    }
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        echo json_encode(["error" => "Användarnamnet är upptaget."]);
        $stmt->close();
        exit;
    }
    $stmt->close();

    // Hasha lösenordet
    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

    // Sätt standardvärden för role, xp, level
    $role = 'student';
    $xp = 0;
    $level = 1;

    // Infoga användaren i databasen
    $stmt = $conn->prepare("INSERT INTO users (username, password, role, class_id, xp, level) VALUES (?, ?, ?, ?, ?, ?)");
    if (!$stmt) {
        echo json_encode(["error" => "Databasfel: " . $conn->error]);
        exit;
    }
    $stmt->bind_param("sssiii", $username, $hashedPassword, $role, $class_id, $xp, $level);

    if ($stmt->execute()) {
        echo json_encode(["message" => "Användare registrerad framgångsrikt."]);
    } else {
        echo json_encode(["error" => "Registrering misslyckades: " . $stmt->error]);
    }

    $stmt->close();
} else {
    echo json_encode(["error" => "Endast POST-förfrågor tillåtna."]);
}

$conn->close();
?>
