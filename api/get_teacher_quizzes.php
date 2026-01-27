<?php
session_start();
header("Content-Type: application/json; charset=utf-8");
require_once __DIR__ . "/db.php";
require_once __DIR__ . "/_quiz_schema.php";

$role = strtolower(trim((string)($_SESSION["role"] ?? "")));
if (!isset($_SESSION["user_id"]) || ($role !== "teacher" && $role !== "admin")) {
    http_response_code(401);
    echo json_encode(["status" => "forbidden", "message" => "Not logged in as teacher"]);
    exit;
}

$class_id = intval($_GET["class_id"] ?? 0);
if ($class_id <= 0) {
    echo json_encode(["status" => "error", "message" => "Missing class_id"]);
    exit;
}

$quizTable = quizdb_pick_table($conn, ["lernix_quizzes", "quizzes"]);
if (!$quizTable) {
    echo json_encode(["status" => "success", "quizzes" => []]);
    exit;
}

$cols = quizdb_columns($conn, $quizTable);
$idCol = quizdb_pick_column($cols, ["id", "quiz_id"]);
$titleCol = quizdb_pick_column($cols, ["title", "quiz_title", "name"]);
$descCol = quizdb_pick_column($cols, ["description", "desc", "details"]);
$classCol = quizdb_pick_column($cols, ["class_id", "class"]);
$createdCol = quizdb_pick_column($cols, ["created_at", "created"]);

if (!$idCol || !$titleCol) {
    echo json_encode(["status" => "success", "quizzes" => []]);
    exit;
}

$selectFields = [
    "`$idCol` AS id",
    "`$titleCol` AS title"
];
if ($descCol) $selectFields[] = "`$descCol` AS description";
if ($createdCol) $selectFields[] = "`$createdCol` AS created_at";

if ($classCol) {
    $sql = "SELECT " . implode(", ", $selectFields) . " FROM `$quizTable` WHERE `$classCol` = ? ORDER BY " . ($createdCol ? "`$createdCol`" : "`$idCol`") . " DESC";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $class_id);
} else {
    $sql = "SELECT " . implode(", ", $selectFields) . " FROM `$quizTable` ORDER BY " . ($createdCol ? "`$createdCol`" : "`$idCol`") . " DESC";
    $stmt = $conn->prepare($sql);
}

$stmt->execute();
$res = $stmt->get_result();
$quizzes = [];
while ($row = $res->fetch_assoc()) {
    if (!isset($row["description"])) $row["description"] = "";
    if (!isset($row["created_at"])) $row["created_at"] = null;
    $quizzes[] = $row;
}

echo json_encode([
    "status" => "success",
    "quizzes" => $quizzes
]);

