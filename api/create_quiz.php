<?php
session_start();
header("Content-Type: application/json; charset=utf-8");
require_once __DIR__ . "/db.php";
require_once __DIR__ . "/_quiz_schema.php";

// Prevent PHP HTML errors from breaking fetch JSON parsing
ini_set("display_errors", "0");
error_reporting(E_ALL);

try {
    // Require teacher session (otherwise it will "create" but teacher can't list)
    $role = strtolower(trim((string)($_SESSION["role"] ?? "")));
    if (!isset($_SESSION["user_id"]) || ($role !== "teacher" && $role !== "admin")) {
        http_response_code(401);
        echo json_encode(["status" => "forbidden", "message" => "Not logged in as teacher"], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $data = json_decode(file_get_contents("php://input"), true);
    if (!is_array($data)) $data = [];

    $title = trim($data["title"] ?? "");
    $description = trim($data["description"] ?? "");
    $class_id = intval($data["class_id"] ?? 0);
    $questions = $data["questions"] ?? [];

    if ($title === "") {
        echo json_encode(["status" => "error", "message" => "Missing title"]);
        exit;
    }

    if (!is_array($questions)) {
        echo json_encode(["status" => "error", "message" => "Invalid questions"]);
        exit;
    }

    // Detect quiz table + columns
    $quizTable = quizdb_pick_table($conn, ["lernix_quizzes", "quizzes"]);
    if (!$quizTable) {
        http_response_code(500);
        echo json_encode(["status" => "error", "message" => "No quiz table found"], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $quizCols = quizdb_columns($conn, $quizTable);
    $idCol = quizdb_pick_column($quizCols, ["id", "quiz_id"]);
    $titleCol = quizdb_pick_column($quizCols, ["title", "quiz_title", "name"]);
    $descCol = quizdb_pick_column($quizCols, ["description", "desc", "details"]);
    $classCol = quizdb_pick_column($quizCols, ["class_id", "class"]);
    $teacherCol = quizdb_pick_column($quizCols, ["teacher_id", "created_by", "owner_id"]);

    if (!$titleCol) {
        http_response_code(500);
        echo json_encode(["status" => "error", "message" => "Quiz table missing title column"], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Build INSERT dynamically using existing columns
    $fields = [$titleCol];
    $types = "s";
    $values = [$title];

    if ($descCol) {
        $fields[] = $descCol;
        $types .= "s";
        $values[] = $description;
    }

    if ($classCol) {
        $nullable = quizdb_is_nullable($quizCols[$classCol]);
        if ($class_id > 0) {
            $fields[] = $classCol;
            $types .= "i";
            $values[] = $class_id;
        } elseif (!$nullable) {
            echo json_encode(["status" => "error", "message" => "Missing class_id"]);
            exit;
        }
    }

    if ($teacherCol && isset($_SESSION["user_id"])) {
        $fields[] = $teacherCol;
        $types .= "i";
        $values[] = intval($_SESSION["user_id"]);
    }

    $placeholders = implode(",", array_fill(0, count($fields), "?"));
    $sql = "INSERT INTO `$quizTable` (" . implode(",", array_map(fn($f) => "`$f`", $fields)) . ") VALUES ($placeholders)";

    $stmtQuiz = $conn->prepare($sql);
    $stmtQuiz->bind_param($types, ...$values);
    $stmtQuiz->execute();
    $quiz_id = $conn->insert_id;

    if (!$quiz_id || $quiz_id <= 0) {
        http_response_code(500);
        echo json_encode(["status" => "error", "message" => "Failed to create quiz"], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Detect quiz questions table + columns
    $qqTable = quizdb_pick_table($conn, ["lernix_quiz_questions", "quiz_questions"]);
    if (!$qqTable) {
        http_response_code(500);
        echo json_encode(["status" => "error", "message" => "No quiz questions table found"], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $qqCols = quizdb_columns($conn, $qqTable);
    $fkCol = quizdb_pick_column($qqCols, ["quiz_id", "quizId"]);
    $qCol = quizdb_pick_column($qqCols, ["question", "question_text", "text"]);
    $aCol = quizdb_pick_column($qqCols, ["answer", "answer_json", "payload"]);

    if (!$fkCol || !$qCol || !$aCol) {
        http_response_code(500);
        echo json_encode([
            "status" => "error",
            "message" => "Quiz question table missing required columns",
            "debug" => ["table" => $qqTable, "fk" => $fkCol, "q" => $qCol, "a" => $aCol]
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $stmt = $conn->prepare("INSERT INTO `$qqTable` (`$fkCol`, `$qCol`, `$aCol`) VALUES (?, ?, ?)");

    foreach ($questions as $q) {
        if (!is_array($q)) continue;
        $questionText = trim($q["question"] ?? "");
        if ($questionText === "") continue;

        // Store full question payload as JSON in `answer`
        $payload = [
            "type" => $q["type"] ?? "text",
            "correct_answer" => $q["correct_answer"] ?? null,
            "options" => $q["options"] ?? null,
            "items" => $q["items"] ?? null,
            "pairs" => $q["pairs"] ?? null
        ];

        $answerJson = json_encode($payload, JSON_UNESCAPED_UNICODE);
        $stmt->bind_param("iss", $quiz_id, $questionText, $answerJson);
        $stmt->execute();
    }

    echo json_encode([
        "status" => "success",
        "quiz_id" => $quiz_id,
        "quiz_table" => $quizTable,
        "question_table" => $qqTable
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
