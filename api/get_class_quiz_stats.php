<?php
session_start();
header("Content-Type: application/json; charset=utf-8");
ini_set("display_errors", "0");
error_reporting(E_ALL);

try {
    if (!isset($_SESSION["user_id"])) {
        echo json_encode(["status" => "not_logged_in"], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $role = strtolower(trim((string)($_SESSION["role"] ?? "")));
    if ($role !== "teacher" && $role !== "admin") {
        http_response_code(403);
        echo json_encode(["status" => "forbidden"], JSON_UNESCAPED_UNICODE);
        exit;
    }

    require_once __DIR__ . "/db.php";
    require_once __DIR__ . "/_quiz_schema.php";

    $classId = intval($_GET["class_id"] ?? 0);
    if ($classId <= 0) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Missing class_id"], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Teacher ownership check (same policy as get_students_by_class.php)
    if ($role === "teacher") {
        try {
            $stmtOwn = $conn->prepare("SELECT teacher_id FROM classes WHERE id = ? LIMIT 1");
            $stmtOwn->bind_param("i", $classId);
            $stmtOwn->execute();
            $row = $stmtOwn->get_result()->fetch_assoc();
            if ($row) {
                $teacher_id = $row["teacher_id"] ?? null;
                $teacher_id_int = $teacher_id === null ? 0 : intval($teacher_id);
                $me = intval($_SESSION["user_id"]);
                if ($teacher_id_int !== 0 && $teacher_id_int !== $me) {
                    http_response_code(403);
                    echo json_encode(["status" => "forbidden"], JSON_UNESCAPED_UNICODE);
                    exit;
                }
            }
        } catch (Throwable $e) {
            // ignore
        }
    }

    $resultsTable = quizdb_pick_table($conn, ["quiz_results", "lernix_quiz_results"]);
    if (!$resultsTable) {
        echo json_encode(["status" => "success", "avg_score" => null, "attempts" => 0, "distinct_quizzes" => 0], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $rCols = quizdb_columns($conn, $resultsTable);
    $rUserCol = quizdb_pick_column($rCols, ["user_id", "student_id"]);
    $rQuizCol = quizdb_pick_column($rCols, ["quiz_id", "quizId"]);
    $rScoreCol = quizdb_pick_column($rCols, ["score", "result_score"]);

    $usersTable = quizdb_pick_table($conn, ["users"]);
    if (!$usersTable) {
        http_response_code(500);
        echo json_encode(["status" => "error", "message" => "Users table not found"], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $uCols = quizdb_columns($conn, $usersTable);
    $uIdCol = quizdb_pick_column($uCols, ["id"]);
    $uClassCol = quizdb_pick_column($uCols, ["class_id", "class"]);

    if (!$rUserCol || !$rQuizCol || !$uIdCol || !$uClassCol) {
        http_response_code(500);
        echo json_encode(["status" => "error", "message" => "Schema mismatch"], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $scoreExpr = $rScoreCol ? "AVG(r.`$rScoreCol`)" : "NULL";
    $sql = "SELECT
                $scoreExpr AS avg_score,
                COUNT(*) AS attempts,
                COUNT(DISTINCT r.`$rQuizCol`) AS distinct_quizzes
            FROM `$resultsTable` r
            JOIN `$usersTable` u ON u.`$uIdCol` = r.`$rUserCol`
            WHERE u.`$uClassCol` = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $classId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc() ?: [];

    $avg = $row["avg_score"] ?? null;
    $avgScore = $avg === null ? null : floatval($avg);

    echo json_encode([
        "status" => "success",
        "avg_score" => $avgScore,
        "attempts" => intval($row["attempts"] ?? 0),
        "distinct_quizzes" => intval($row["distinct_quizzes"] ?? 0)
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Server error", "debug" => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}

