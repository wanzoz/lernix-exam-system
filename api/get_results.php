<?php
session_start();
header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: 0");
ini_set("display_errors", "0");
error_reporting(E_ALL);
require_once __DIR__ . "/db.php";
require_once __DIR__ . "/_quiz_schema.php";

try {
    if (!isset($_SESSION['user_id'])) {
        echo json_encode(["status" => "not_logged_in"], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $userId = intval($_SESSION['user_id']);

    $results = [];

    // --- Exercise results (support both schemas) ---
    try {
        $resTable = quizdb_pick_table($conn, ["results", "lernix_student_completed"]);
        $exTable = quizdb_pick_table($conn, ["exercises", "lernix_exercises"]);

        if ($resTable && $exTable) {
            $rCols = quizdb_columns($conn, $resTable);
            $rUserCol = quizdb_pick_column($rCols, ["user_id", "student_id"]);
            $rExCol = quizdb_pick_column($rCols, ["exercise_id"]);
            $rScoreCol = quizdb_pick_column($rCols, ["score"]);
            $rXpCol = quizdb_pick_column($rCols, ["xp_earned", "xp", "xp_gained"]);
            $rCreatedCol = quizdb_pick_column($rCols, ["created_at", "created"]);
            $rIdCol = quizdb_pick_column($rCols, ["id"]);

            $eCols = quizdb_columns($conn, $exTable);
            $eIdCol = quizdb_pick_column($eCols, ["id", "exercise_id"]);
            $eTitleCol = quizdb_pick_column($eCols, ["title", "name"]);

            if ($rUserCol && $rExCol && $rScoreCol && $eIdCol && $eTitleCol) {
                $sql = "SELECT
                            e.`$eTitleCol` AS title,
                            e.`$eTitleCol` AS exercise_title,
                            r.`$rScoreCol` AS score,
                            'exercise' AS kind,
                            " . ($rXpCol ? "r.`$rXpCol`" : "NULL") . " AS xp_gained,
                            NULL AS correct_count,
                            NULL AS total_questions,
                            " . ($rCreatedCol ? "r.`$rCreatedCol`" : "NULL") . " AS created_at,
                            " . ($rIdCol ? "r.`$rIdCol`" : "0") . " AS sort_id
                        FROM `$resTable` r
                        JOIN `$exTable` e ON r.`$rExCol` = e.`$eIdCol`
                        WHERE r.`$rUserCol` = ?";

                $order = $rCreatedCol ? "r.`$rCreatedCol`" : ($rIdCol ? "r.`$rIdCol`" : "r.`$rExCol`");
                $sql .= " ORDER BY $order DESC";

                $stmt = $conn->prepare($sql);
                $stmt->bind_param("i", $userId);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($row = $res->fetch_assoc()) {
                    $results[] = $row;
                }
            }
        }
    } catch (Throwable $e) {
        // ignore exercise results if schema mismatch
    }

    // --- Quiz results (detailed) ---
    try {
        $resultsTable = quizdb_pick_table($conn, ["quiz_results", "lernix_quiz_results"]);
        $quizTable1 = quizdb_pick_table($conn, ["lernix_quizzes"]);
        $quizTable2 = quizdb_pick_table($conn, ["quizzes"]);

        if ($resultsTable && ($quizTable1 || $quizTable2)) {
            $rCols = quizdb_columns($conn, $resultsTable);
            $rUserCol = quizdb_pick_column($rCols, ["user_id", "student_id"]);
            $rQuizCol = quizdb_pick_column($rCols, ["quiz_id", "quizId"]);
            $rScoreCol = quizdb_pick_column($rCols, ["score", "result_score"]);
            $rCorrectCol = quizdb_pick_column($rCols, ["correct_count", "correct"]);
            $rTotalCol = quizdb_pick_column($rCols, ["total_questions", "total"]);
            $rXpCol = quizdb_pick_column($rCols, ["xp_gained", "xp", "xp_earned"]);
            $rCreatedCol = quizdb_pick_column($rCols, ["created_at", "created"]);
            $rIdCol = quizdb_pick_column($rCols, ["id"]);

            $q1IdCol = null; $q1TitleCol = null;
            if ($quizTable1) {
                $q1Cols = quizdb_columns($conn, $quizTable1);
                $q1IdCol = quizdb_pick_column($q1Cols, ["id", "quiz_id"]);
                $q1TitleCol = quizdb_pick_column($q1Cols, ["title", "quiz_title", "quiz_name", "name"]);
            }
            $q2IdCol = null; $q2TitleCol = null;
            if ($quizTable2) {
                $q2Cols = quizdb_columns($conn, $quizTable2);
                $q2IdCol = quizdb_pick_column($q2Cols, ["id", "quiz_id"]);
                $q2TitleCol = quizdb_pick_column($q2Cols, ["title", "quiz_title", "quiz_name", "name"]);
            }

            if ($rUserCol && $rQuizCol) {
                $titleExprParts = [];
                if ($quizTable1 && $q1IdCol && $q1TitleCol) $titleExprParts[] = "q1.`$q1TitleCol`";
                if ($quizTable2 && $q2IdCol && $q2TitleCol) $titleExprParts[] = "q2.`$q2TitleCol`";
                $titleExpr = "COALESCE(" . implode(", ", array_merge($titleExprParts, ["CONCAT('Quiz #', r.`$rQuizCol`)"])) . ")";

                $select = [];
                $select[] = "$titleExpr AS title";
                $select[] = "$titleExpr AS exercise_title"; // backwards compatibility for existing UI
                $select[] = ($rScoreCol ? "r.`$rScoreCol`" : "NULL") . " AS score";
                $select[] = "'quiz' AS kind";
                $select[] = ($rXpCol ? "r.`$rXpCol`" : "NULL") . " AS xp_gained";
                $select[] = ($rCorrectCol ? "r.`$rCorrectCol`" : "NULL") . " AS correct_count";
                $select[] = ($rTotalCol ? "r.`$rTotalCol`" : "NULL") . " AS total_questions";
                $select[] = ($rCreatedCol ? "r.`$rCreatedCol`" : "NULL") . " AS created_at";
                $select[] = ($rIdCol ? "r.`$rIdCol`" : "0") . " AS sort_id";

                $sqlQ = "SELECT " . implode(", ", $select) . " FROM `$resultsTable` r";
                if ($quizTable1 && $q1IdCol && $q1TitleCol) {
                    $sqlQ .= " LEFT JOIN `$quizTable1` q1 ON q1.`$q1IdCol` = r.`$rQuizCol`";
                }
                if ($quizTable2 && $q2IdCol && $q2TitleCol) {
                    $sqlQ .= " LEFT JOIN `$quizTable2` q2 ON q2.`$q2IdCol` = r.`$rQuizCol`";
                }
                $sqlQ .= " WHERE r.`$rUserCol` = ?";

                $order = $rCreatedCol ? "r.`$rCreatedCol`" : ($rIdCol ? "r.`$rIdCol`" : "r.`$rQuizCol`");
                $sqlQ .= " ORDER BY $order DESC";

                $stmtQ = $conn->prepare($sqlQ);
                $stmtQ->bind_param("i", $userId);
                $stmtQ->execute();
                $resQ = $stmtQ->get_result();
                while ($row = $resQ->fetch_assoc()) {
                    $results[] = $row;
                }
            }
        }
    } catch (Throwable $e) {
        // ignore quiz results if schema mismatch
    }

    // Sort combined results by created_at (if present), else sort_id desc.
    usort($results, function ($a, $b) {
        $at = $a["created_at"] ?? null;
        $bt = $b["created_at"] ?? null;
        if ($at && $bt) return strcmp((string)$bt, (string)$at);
        if ($at && !$bt) return -1;
        if (!$at && $bt) return 1;
        return intval($b["sort_id"] ?? 0) <=> intval($a["sort_id"] ?? 0);
    });

    echo json_encode([
        "status" => "success",
        "results" => $results
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "Server error",
        "debug" => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
