<?php
session_start();
header("Content-Type: application/json; charset=utf-8");
ini_set("display_errors", "0");
error_reporting(E_ALL);

if (!isset($_SESSION['user_id'])) {
    echo json_encode(["status" => "not_logged_in"]);
    exit;
}

require_once __DIR__ . "/db.php";
require_once __DIR__ . "/_quiz_schema.php";

$user_id = $_SESSION['user_id'];

// Get student's class
$stmt = $conn->prepare("SELECT class_id FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

$class_id = intval($user["class_id"] ?? 0);
if ($class_id <= 0) {
    echo json_encode(["status" => "success", "quizzes" => [], "completed_count" => 0, "total_count" => 0]);
    exit;
}

// Get all quizzes assigned to this class
$quizTable = quizdb_pick_table($conn, ["lernix_quizzes", "quizzes"]);
if (!$quizTable) {
    echo json_encode(["status" => "success", "quizzes" => [], "completed_count" => 0, "total_count" => 0]);
    exit;
}

$cols = quizdb_columns($conn, $quizTable);
$idCol = quizdb_pick_column($cols, ["id", "quiz_id"]);
$titleCol = quizdb_pick_column($cols, ["title", "quiz_title", "name"]);
$descCol = quizdb_pick_column($cols, ["description", "desc", "details"]);
$classCol = quizdb_pick_column($cols, ["class_id", "class"]);
$createdCol = quizdb_pick_column($cols, ["created_at", "created"]);

if (!$idCol || !$titleCol) {
    echo json_encode(["status" => "success", "quizzes" => [], "completed_count" => 0, "total_count" => 0]);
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
    $stmt2 = $conn->prepare($sql);
    $stmt2->bind_param("i", $class_id);
} else {
    // No class column -> return all quizzes
    $sql = "SELECT " . implode(", ", $selectFields) . " FROM `$quizTable` ORDER BY " . ($createdCol ? "`$createdCol`" : "`$idCol`") . " DESC";
    $stmt2 = $conn->prepare($sql);
}

$stmt2->execute();
$result = $stmt2->get_result();
$quizzes = [];
while ($row = $result->fetch_assoc()) {
    if (!isset($row["description"])) $row["description"] = "";
    if (!isset($row["created_at"])) $row["created_at"] = null;
    $quizzes[] = $row;
}

// Completed quizzes count for this student (intersection with returned quizzes)
$totalCount = count($quizzes);
$completedCount = 0;
try {
    $resultsTable = quizdb_pick_table($conn, ["quiz_results", "lernix_quiz_results"]);
    if ($resultsTable && $totalCount > 0) {
        $rCols = quizdb_columns($conn, $resultsTable);
        $rUserCol = quizdb_pick_column($rCols, ["user_id", "student_id"]);
        $rQuizCol = quizdb_pick_column($rCols, ["quiz_id", "quizId"]);

        if ($rUserCol && $rQuizCol) {
            $stmtR = $conn->prepare("SELECT `$rQuizCol` AS quiz_id FROM `$resultsTable` WHERE `$rUserCol` = ?");
            $stmtR->bind_param("i", $user_id);
            $stmtR->execute();
            $resR = $stmtR->get_result();
            $done = [];
            while ($r = $resR->fetch_assoc()) {
                $done[intval($r["quiz_id"] ?? 0)] = true;
            }

            foreach ($quizzes as $q) {
                $qid = intval($q["id"] ?? 0);
                if ($qid > 0 && isset($done[$qid])) $completedCount++;
            }
        }
    }
} catch (Throwable $e) {
    // ignore
}

echo json_encode([
    "status" => "success",
    "quizzes" => $quizzes,
    "completed_count" => $completedCount,
    "total_count" => $totalCount
]);
