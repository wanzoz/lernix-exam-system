<?php
session_start();
header("Content-Type: application/json");
require_once "db.php";

$data = json_decode(file_get_contents("php://input"), true);

$title = trim($data["title"]);
$questions = $data["questions"];

$conn->query("INSERT INTO lernix_quizzes (title) VALUES ('$title')");
$quiz_id = $conn->insert_id;

$stmt = $conn->prepare("
  INSERT INTO lernix_quiz_questions (quiz_id, question, answer)
  VALUES (?, ?, ?)
");

foreach ($questions as $q) {
    $stmt->bind_param("iss", $quiz_id, $q["question"], $q["answer"]);
    $stmt->execute();
}

echo json_encode(["status" => "success"]);
