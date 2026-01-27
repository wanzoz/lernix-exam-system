<?php
session_start();
header("Content-Type: application/json; charset=utf-8");
ini_set("display_errors", "0");
error_reporting(E_ALL);

if (!isset($_SESSION["user_id"])) {
    echo json_encode(["status" => "not_logged_in"]);
    exit;
}

require_once __DIR__ . "/db.php";
require_once __DIR__ . "/_quiz_schema.php";

$quiz_id = intval($_GET["id"] ?? $_GET["quiz_id"] ?? 0);
if ($quiz_id <= 0) {
    echo json_encode(["status" => "error", "message" => "Missing id"]);
    exit;
}

// Detect quiz table/columns
$quizTable = quizdb_pick_table($conn, ["lernix_quizzes", "quizzes"]);
if (!$quizTable) {
    echo json_encode(["status" => "error", "message" => "Quiz table not found"]);
    exit;
}

$cols = quizdb_columns($conn, $quizTable);
$idCol = quizdb_pick_column($cols, ["id", "quiz_id"]);
$titleCol = quizdb_pick_column($cols, ["title", "quiz_title", "name"]);
$descCol = quizdb_pick_column($cols, ["description", "desc", "details"]);
$classCol = quizdb_pick_column($cols, ["class_id", "class"]);
$createdCol = quizdb_pick_column($cols, ["created_at", "created"]);

if (!$idCol || !$titleCol) {
    echo json_encode(["status" => "error", "message" => "Quiz schema missing id/title"]);
    exit;
}

$selectFields = [
    "`$idCol` AS id",
    "`$titleCol` AS title"
];
if ($descCol) $selectFields[] = "`$descCol` AS description";
if ($classCol) $selectFields[] = "`$classCol` AS class_id";
if ($createdCol) $selectFields[] = "`$createdCol` AS created_at";

$stmt = $conn->prepare("SELECT " . implode(", ", $selectFields) . " FROM `$quizTable` WHERE `$idCol` = ? LIMIT 1");
$stmt->bind_param("i", $quiz_id);
$stmt->execute();
$quiz = $stmt->get_result()->fetch_assoc();

if (!$quiz) {
    echo json_encode(["status" => "error", "message" => "Quiz not found"]);
    exit;
}

// If student, ensure quiz belongs to their class
$role = strtolower(trim((string)($_SESSION["role"] ?? "")));
if ($role === "student") {
    $stmtC = $conn->prepare("SELECT class_id FROM users WHERE id = ? LIMIT 1");
    $stmtC->bind_param("i", $_SESSION["user_id"]);
    $stmtC->execute();
    $u = $stmtC->get_result()->fetch_assoc();
    $user_class_id = intval($u["class_id"] ?? 0);

    if ($classCol && ($user_class_id <= 0 || intval($quiz["class_id"] ?? 0) !== $user_class_id)) {
        http_response_code(403);
        echo json_encode(["status" => "forbidden", "message" => "Quiz not assigned to your class"]);
        exit;
    }
}

// Lock status (student): if already completed, frontend should block retake.
$locked = false;
if ($role === "student") {
    try {
        $resultsTable = quizdb_pick_table($conn, ["quiz_results", "lernix_quiz_results"]);
        if ($resultsTable) {
            $rCols = quizdb_columns($conn, $resultsTable);
            $rUserCol = quizdb_pick_column($rCols, ["user_id", "student_id"]);
            $rQuizCol = quizdb_pick_column($rCols, ["quiz_id", "quizId"]);
            if ($rUserCol && $rQuizCol) {
                $stmtL = $conn->prepare("SELECT 1 FROM `$resultsTable` WHERE `$rUserCol` = ? AND `$rQuizCol` = ? LIMIT 1");
                $uid = intval($_SESSION["user_id"]);
                $stmtL->bind_param("ii", $uid, $quiz_id);
                $stmtL->execute();
                $locked = (bool)$stmtL->get_result()->fetch_assoc();
            }
        }
    } catch (Throwable $e) {
        // If results table/schema doesn't exist, don't lock.
    }
}

// Fetch questions
$qqTable = quizdb_pick_table($conn, ["lernix_quiz_questions", "quiz_questions"]);
if (!$qqTable) {
    echo json_encode(["status" => "success", "quiz" => ["id" => $quiz["id"], "title" => $quiz["title"], "description" => ($quiz["description"] ?? ""), "created_at" => ($quiz["created_at"] ?? null), "questions" => []]], JSON_UNESCAPED_UNICODE);
    exit;
}

$qqCols = quizdb_columns($conn, $qqTable);
$fkCol = quizdb_pick_column($qqCols, ["quiz_id", "quizId"]);
$qCol = quizdb_pick_column($qqCols, ["question", "question_text", "text"]);
$aCol = quizdb_pick_column($qqCols, ["answer", "answer_json", "payload"]);

if (!$fkCol || !$qCol || !$aCol) {
    echo json_encode(["status" => "error", "message" => "Quiz questions schema mismatch"]);
    exit;
}

$stmtQ = $conn->prepare("SELECT `$qCol` AS question, `$aCol` AS answer FROM `$qqTable` WHERE `$fkCol` = ? ORDER BY id ASC");
$stmtQ->bind_param("i", $quiz_id);
$stmtQ->execute();
$resQ = $stmtQ->get_result();

$questions = [];
while ($row = $resQ->fetch_assoc()) {
    $payload = json_decode($row["answer"] ?? "", true);
    if (!is_array($payload)) $payload = [];

    $type = $payload["type"] ?? "text";
    $question = [
        "question_text" => $row["question"],
        "type" => $type
    ];

    if ($type === "mcq") {
        $opts = $payload["options"] ?? [];
        $question["options"] = [
            ["key" => "A", "text" => $opts["A"] ?? ""],
            ["key" => "B", "text" => $opts["B"] ?? ""],
            ["key" => "C", "text" => $opts["C"] ?? ""],
            ["key" => "D", "text" => $opts["D"] ?? ""]
        ];
        $question["correct_answer"] = $payload["correct_answer"] ?? null;
    } elseif ($type === "tf") {
        $question["correct_answer"] = $payload["correct_answer"] ?? null;
    } elseif ($type === "ordering") {
        // items are in correct order; add positions
        $items = $payload["items"] ?? [];
        $out = [];
        $pos = 1;
        foreach ($items as $it) {
            $t = trim((string)$it);
            if ($t === "") continue;
            $out[] = ["text" => $t, "position" => $pos];
            $pos++;
        }
        $question["options"] = $out;
    } elseif ($type === "matching") {
        $pairs = $payload["pairs"] ?? [];
        $out = [];
        foreach ($pairs as $p) {
            $l = trim((string)($p["left"] ?? ""));
            $r = trim((string)($p["right"] ?? ""));
            if ($l === "" || $r === "") continue;
            $out[] = ["left" => $l, "right" => $r];
        }
        $question["options"] = $out;
    } else {
        $question["correct_answer"] = $payload["correct_answer"] ?? null;
    }

    $questions[] = $question;
}

echo json_encode([
    "status" => "success",
    "quiz" => [
        "id" => $quiz["id"],
        "title" => $quiz["title"],
        "description" => ($quiz["description"] ?? ""),
        "created_at" => ($quiz["created_at"] ?? null),
        "locked" => $locked,
        "questions" => $questions
    ]
], JSON_UNESCAPED_UNICODE);

