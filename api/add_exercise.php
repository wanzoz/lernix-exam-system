<?php
session_start();
header("Content-Type: application/json");

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "teacher") {
    echo json_encode(["status" => "forbidden"]);
    exit;
}

require_once "db.php";

$data = json_decode(file_get_contents("php://input"), true);

$title   = trim($data["title"] ?? "");
$content = trim($data["content"] ?? "");
$type    = $data["type"] ?? "";
$correct = $data["correct_answer"] ?? "";

// Kontrollera om alla fält är ifyllda
if ($title === "" || $content === "" || $type === "") {
    echo json_encode(["status" => "error", "message" => "Missing fields"]);
    exit;
}

// Specifik validering för varje övningstyp
if ($type === "mcq" && ($correct === "" || !in_array($correct, ["A", "B", "C", "D"]))) {
    echo json_encode(["status" => "error", "message" => "Correct answer for MCQ must be A, B, C, or D"]);
    exit;
}

if ($type === "tf" && ($correct !== "true" && $correct !== "false")) {
    echo json_encode(["status" => "error", "message" => "Correct answer for True/False must be true or false"]);
    exit;
}

if ($type === "text" && empty($correct)) {
    echo json_encode(["status" => "error", "message" => "Correct answer for Text-based exercises cannot be empty"]);
    exit;
}

$stmt = $conn->prepare("
    INSERT INTO exercises (type, title, content, correct_answer, created_by, options_json)
    VALUES (?, ?, ?, ?, ?, ?)
");

$stmt->bind_param(
    "sssssi", 
    $type,
    $title,
    $content,
    $correct,
    $_SESSION["user_id"],
    $options_json  // Include options_json if available (null for non-MCQ)
);

if ($stmt->execute()) {
    echo json_encode(["status" => "success", "message" => "Exercise added successfully"]);
} else {
    echo json_encode(["status" => "error", "message" => "Failed to add exercise"]);
}



$stmt->close();
?>
