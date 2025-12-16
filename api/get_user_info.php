<?php
session_start();
header('Content-Type: application/json');

// --- 1. DATABAS-UPPKOPPLING (Antag att detta är inkluderat) ---
// Du måste inkludera din databasanslutning här.
// Exempel: require_once 'db_config.php';
// Observera: Sökvägen måste vara relativ från DÄR denna fil ligger (api/db_config.php)
require_once 'databas_anslutning.php'; 


// --- 2. KONTROLLERA INLOGGNING ---
// Vi antar att du lagrar inloggnings-ID:t (t.ex. teacher_id) i sessionen
if (!isset($_SESSION['teacher_id'])) {
    // Om ingen session finns, returnera ett felmeddelande eller bara tomt data
    echo json_encode(["status" => "error", "message" => "Användaren är inte inloggad"]);
    exit();
}

$teacher_id = $_SESSION['teacher_id'];

// --- 3. HÄMTA ANVÄNDARNAMN FRÅN DATABASEN ---
try {
    // Exempel på SQL-query: Justera tabell- och kolumnnamn efter din databas
    $stmt = $pdo->prepare("SELECT username FROM teachers WHERE id = ?");
    $stmt->execute([$teacher_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($user) {
        // Skicka tillbaka framgångsrikt svar med användarnamn
        echo json_encode([
            "status" => "success",
            "username" => $user['username']
        ]);
    } else {
        // Kunde inte hitta användare trots att ID fanns i sessionen (bör inte hända)
        echo json_encode(["status" => "error", "message" => "Användare hittades ej i databasen"]);
    }
} catch (PDOException $e) {
    // Returnera ett serverfel om databasfrågan misslyckas
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Databasfel: " . $e->getMessage()]);
}

?>