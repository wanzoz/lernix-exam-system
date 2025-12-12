<?php
session_start();
header("Content-Type: application/json");

if (!isset($_SESSION['user_id'])) {
    echo json_encode(["status" => "not_logged_in"]);
    exit;
}

require_once "db.php";

$class_id = $_SESSION["class_id"];
$user_id = $_SESSION["user_id"];

// HÄMTA ALLA ÖVNINGAR SOM TILLHÖR ELEVENS KLASS
$stmt = $conn->prepare("
    SELECT e.id, e.title, e.description, e.type, e.options, e.correct_answer, e.created_at
    FROM lernix_exercises e
    WHERE e.class_id = ?
    ORDER BY e.created_at DESC
");
$stmt->bind_param("i", $class_id);
$stmt->execute();
$res = $stmt->get_result();

$exercises = [];

while ($row = $res->fetch_assoc()) {

    // Konvertera JSON-fält till arrays
    if (!empty($row["options"])) {
        $row["options"] = json_decode($row["options"], true);
    }

    $exercises[] = [
        "id" => intval($row["id"]),
        "title" => $row["title"],
        "description" => $row["description"],
        "type" => $row["type"],

        // MCQ / True False / Matching / Etc.
        "options" => $row["options"],

        // Fill-in / Text questions
        "correct_answer" => $row["correct_answer"]
    ];
}

echo json_encode([
    "status" => "success",
    "exercises" => $exercises
]);
