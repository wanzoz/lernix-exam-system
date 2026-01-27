<?php
session_start();
header("Content-Type: application/json; charset=utf-8");
ini_set("display_errors", "0");
error_reporting(E_ALL);

require_once __DIR__ . "/db.php";
require_once __DIR__ . "/_quiz_schema.php";

try {
    $role = strtolower(trim((string)($_SESSION["role"] ?? "")));
    if (!isset($_SESSION["user_id"]) || ($role !== "teacher" && $role !== "admin")) {
        http_response_code(401);
        echo json_encode(["status" => "forbidden", "message" => "Not logged in as teacher"], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $data = json_decode(file_get_contents("php://input"), true);
    if (!is_array($data)) $data = [];

    $quiz_id = intval($data["quiz_id"] ?? $data["id"] ?? 0);
    $title = trim($data["title"] ?? "");
    $description = trim($data["description"] ?? "");
    $class_id = intval($data["class_id"] ?? 0);
    $questions = $data["questions"] ?? [];

    if ($quiz_id <= 0) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Missing quiz_id"], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($title === "") {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Missing title"], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (!is_array($questions)) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Invalid questions"], JSON_UNESCAPED_UNICODE);
        exit;
    }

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

    if (!$idCol || !$titleCol) {
        http_response_code(500);
        echo json_encode(["status" => "error", "message" => "Quiz schema missing id/title"], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Verify quiz exists + ownership if possible
    $select = ["`$idCol` AS id"];
    if ($teacherCol) $select[] = "`$teacherCol` AS teacher_id";
    if ($classCol) $select[] = "`$classCol` AS class_id";
    $stmtGet = $conn->prepare("SELECT " . implode(", ", $select) . " FROM `$quizTable` WHERE `$idCol` = ? LIMIT 1");
    $stmtGet->bind_param("i", $quiz_id);
    $stmtGet->execute();
    $existing = $stmtGet->get_result()->fetch_assoc();

    if (!$existing) {
        http_response_code(404);
        echo json_encode(["status" => "error", "message" => "Quiz not found"], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($role === "teacher" && $teacherCol) {
        $owner = intval($existing["teacher_id"] ?? 0);
        $me = intval($_SESSION["user_id"]);
        // If owner column is set, enforce it. If it's 0/NULL, allow.
        if ($owner !== 0 && $owner !== $me) {
            http_response_code(403);
            echo json_encode(["status" => "forbidden", "message" => "Quiz does not belong to this teacher"], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    // Update quiz meta (only columns that exist)
    $set = [];
    $types = "";
    $vals = [];

    $set[] = "`$titleCol` = ?";
    $types .= "s";
    $vals[] = $title;

    if ($descCol) {
        $set[] = "`$descCol` = ?";
        $types .= "s";
        $vals[] = $description;
    }

    if ($classCol) {
        $nullable = quizdb_is_nullable($quizCols[$classCol]);
        if ($class_id > 0) {
            $set[] = "`$classCol` = ?";
            $types .= "i";
            $vals[] = $class_id;
        } elseif (!$nullable) {
            http_response_code(400);
            echo json_encode(["status" => "error", "message" => "Missing class_id"], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    $vals[] = $quiz_id;
    $types .= "i";

    $sqlUp = "UPDATE `$quizTable` SET " . implode(", ", $set) . " WHERE `$idCol` = ? LIMIT 1";
    $stmtUp = $conn->prepare($sqlUp);
    $stmtUp->bind_param($types, ...$vals);
    $stmtUp->execute();

    // Replace questions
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

    // Transaction for safety
    $conn->begin_transaction();
    try {
        $stmtDel = $conn->prepare("DELETE FROM `$qqTable` WHERE `$fkCol` = ?");
        $stmtDel->bind_param("i", $quiz_id);
        $stmtDel->execute();

        $stmtIns = $conn->prepare("INSERT INTO `$qqTable` (`$fkCol`, `$qCol`, `$aCol`) VALUES (?, ?, ?)");
        foreach ($questions as $q) {
            if (!is_array($q)) continue;
            $questionText = trim($q["question"] ?? "");
            if ($questionText === "") continue;

            $payload = [
                "type" => $q["type"] ?? "text",
                "correct_answer" => $q["correct_answer"] ?? null,
                "options" => $q["options"] ?? null,
                "items" => $q["items"] ?? null,
                "pairs" => $q["pairs"] ?? null
            ];
            $answerJson = json_encode($payload, JSON_UNESCAPED_UNICODE);
            $stmtIns->bind_param("iss", $quiz_id, $questionText, $answerJson);
            $stmtIns->execute();
        }

        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }

    echo json_encode(["status" => "success", "quiz_id" => $quiz_id], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    if ($conn && $conn->errno) {
        // ignore
    }
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}

