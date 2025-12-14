<?php
session_start();
header("Content-Type: application/json");

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "teacher") {
    echo json_encode(["status" => "forbidden"]);
    exit;
}

require_once "db.php";

$data = json_decode(file_get_contents("php://input"), true);

$quiz_id = intval($data["quiz_id"]);
$question = trim($data["question"]);
$type = $data["type"];
$xp = intval($data["xp"]);

if (!$quiz_id || $question === "") {
    echo json_encode(["status" => "error", "message" => "Missing fields"]);
    exit;
}

$correct = "";
$a = $b = $c = $d = null;

if ($type === "mcq") {
    $a = $data["a"];
    $b = $data["b"];
    $c = $data["c"];
    $d = $data["d"];
    $correct = strtoupper($data["correct_mcq"]);
}

if ($type === "tf") {
    $correct = $data["correct_tf"];
}

if ($type === "text") {
    $correct = $data["correct_text"];
}

$stmt = $conn->prepare("
    INSERT INTO lernix_exercises
    (quiz_id, question, type, option_a, option_b, option_c, option_d, correct_answer, xp)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
");

$stmt->bind_param(
    "isssssssi",
    $quiz_id,
    $question,
    $type,
    $a,
    $b,
    $c,
    $d,
    $correct,
    $xp
);

$stmt->execute();

echo json_encode(["status" => "success"]);
