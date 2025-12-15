<?php
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$host = "localhost";
$user = "root";
$pass = "";
$dbname = "lernix";

// Skapa anslutning
$conn = new mysqli($host, $user, $pass, $dbname);

// Kontrollera anslutning och hantera fel på ett renare sätt
if ($conn->connect_error) {
    // Logga felet istället för att visa det direkt (bättre för produktion)
    error_log("Database connection failed: " . $conn->connect_error);
    // Returnera ett JSON-fel om det används i API-sammanhang
    if (isset($_SERVER['HTTP_ACCEPT']) && $_SERVER['HTTP_ACCEPT'] == 'application/json') {
        header('Content-Type: application/json');
        echo json_encode(["error" => "Database connection failed"]);
        exit;
    } else {
        die("Database connection failed. Please try again later.");
    }
}

// Ställ in teckenuppsättning till UTF-8 för att undvika problem med svenska tecken
$conn->set_charset("utf8mb4");
?>