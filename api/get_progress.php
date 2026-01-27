<?php
session_start();
header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: 0");
ini_set("display_errors", "0");
error_reporting(E_ALL);

try {
    if (!isset($_SESSION['user_id'])) {
        echo json_encode(["status" => "not_logged_in"], JSON_UNESCAPED_UNICODE);
        exit;
    }

    require_once __DIR__ . "/db.php";
    require_once __DIR__ . "/_quiz_schema.php";

    $user_id = intval($_SESSION['user_id']);

    // 1. USER INFO
    $usersTable = quizdb_pick_table($conn, ["users"]);
    if (!$usersTable) {
        echo json_encode(["status" => "error", "message" => "Users table not found"], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $uCols = quizdb_columns($conn, $usersTable);
    $usernameCol = quizdb_pick_column($uCols, ["username", "user_name", "name"]);
    $xpCol = quizdb_pick_column($uCols, ["xp", "total_xp", "xp_total", "xp_points", "xpPoints", "totalXp"]);
    $levelCol = quizdb_pick_column($uCols, ["level", "lvl"]);
    $roleCol = quizdb_pick_column($uCols, ["role"]);
    $classCol = quizdb_pick_column($uCols, ["class_id", "class"]);

    $select = [];
    $select[] = ($usernameCol ? "`$usernameCol`" : "''") . " AS username";
    $select[] = ($xpCol ? "`$xpCol`" : "0") . " AS xp";
    $select[] = ($levelCol ? "`$levelCol`" : "1") . " AS level";
    $select[] = ($roleCol ? "`$roleCol`" : "''") . " AS role";
    $select[] = ($classCol ? "`$classCol`" : "0") . " AS class_id";

    $stmt = $conn->prepare("SELECT " . implode(", ", $select) . " FROM `$usersTable` WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();

    if (!$user) {
        echo json_encode(["status" => "error", "message" => "User not found"], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // --- One-time XP reconciliation (fix older submissions that didn't update users.xp) ---
    // We store quiz XP in quiz_results.xp_gained, and track whether it was applied to users.xp.
    try {
        // Ensure applied column exists
        $conn->query("ALTER TABLE `quiz_results` ADD COLUMN `applied` TINYINT(1) NOT NULL DEFAULT 0");
    } catch (Throwable $e) {
        // ignore (already exists / table missing)
    }

    try {
        $qt = quizdb_pick_table($conn, ["quiz_results"]);
        if ($qt) {
            $qCols = quizdb_columns($conn, $qt);
            $qUserCol = quizdb_pick_column($qCols, ["user_id", "student_id"]);
            $qXpCol = quizdb_pick_column($qCols, ["xp_gained", "xp", "xp_earned"]);
            $qAppliedCol = quizdb_pick_column($qCols, ["applied", "is_applied"]);

            if ($qUserCol && $qXpCol && $qAppliedCol && $xpCol) {
                $stmtSum = $conn->prepare("SELECT COALESCE(SUM(`$qXpCol`),0) AS s FROM `$qt` WHERE `$qUserCol` = ? AND (`$qAppliedCol` = 0 OR `$qAppliedCol` IS NULL)");
                $stmtSum->bind_param("i", $user_id);
                $stmtSum->execute();
                $rowSum = $stmtSum->get_result()->fetch_assoc();
                $unapplied = intval($rowSum["s"] ?? 0);

                if ($unapplied > 0) {
                    if ($levelCol) {
                        $stmtUp = $conn->prepare("UPDATE `$usersTable` SET `$xpCol` = `$xpCol` + ?, `$levelCol` = FLOOR((`$xpCol` + ?) / 100) + 1 WHERE id = ?");
                        $stmtUp->bind_param("iii", $unapplied, $unapplied, $user_id);
                        $stmtUp->execute();
                    } else {
                        $stmtUp = $conn->prepare("UPDATE `$usersTable` SET `$xpCol` = `$xpCol` + ? WHERE id = ?");
                        $stmtUp->bind_param("ii", $unapplied, $user_id);
                        $stmtUp->execute();
                    }

                    $stmtMark = $conn->prepare("UPDATE `$qt` SET `$qAppliedCol` = 1 WHERE `$qUserCol` = ? AND (`$qAppliedCol` = 0 OR `$qAppliedCol` IS NULL)");
                    $stmtMark->bind_param("i", $user_id);
                    $stmtMark->execute();

                    // Re-fetch user row after reconciliation
                    $stmt = $conn->prepare("SELECT " . implode(", ", $select) . " FROM `$usersTable` WHERE id = ?");
                    $stmt->bind_param("i", $user_id);
                    $stmt->execute();
                    $user = $stmt->get_result()->fetch_assoc() ?: $user;
                }
            }
        }
    } catch (Throwable $e) {
        // ignore reconciliation errors
    }

// 2. LATEST COMPLETED (exercises + quizzes)
$completed = [];

// Exercise results (support both new + legacy schemas)
try {
    $resTable = quizdb_pick_table($conn, ["results", "lernix_student_completed"]);
    $exTable = quizdb_pick_table($conn, ["exercises", "lernix_exercises"]);

    if ($resTable && $exTable) {
        $rCols = quizdb_columns($conn, $resTable);
        $rUserCol = quizdb_pick_column($rCols, ["user_id", "student_id"]);
        $rExCol = quizdb_pick_column($rCols, ["exercise_id"]);
        $rScoreCol = quizdb_pick_column($rCols, ["score"]);
        $rIdCol = quizdb_pick_column($rCols, ["id"]);
        $rCreatedCol = quizdb_pick_column($rCols, ["created_at", "created"]);

        $eCols = quizdb_columns($conn, $exTable);
        $eIdCol = quizdb_pick_column($eCols, ["id", "exercise_id"]);
        $eTitleCol = quizdb_pick_column($eCols, ["title", "name"]);

        if ($rUserCol && $rExCol && $rScoreCol && $eIdCol && $eTitleCol) {
            $sql = "SELECT
                        r.`$rScoreCol` AS score,
                        e.`$eTitleCol` AS exercise_title,
                        'exercise' AS kind,
                        " . ($rIdCol ? "r.`$rIdCol`" : "0") . " AS sort_id,
                        " . ($rCreatedCol ? "r.`$rCreatedCol`" : "NULL") . " AS created_at,
                        NULL AS xp_gained
                    FROM `$resTable` r
                    JOIN `$exTable` e ON r.`$rExCol` = e.`$eIdCol`
                    WHERE r.`$rUserCol` = ?
                    ORDER BY " . ($rCreatedCol ? "r.`$rCreatedCol`" : ($rIdCol ? "r.`$rIdCol`" : "r.`$rExCol`")) . " DESC
                    LIMIT 10";

            $stmt2 = $conn->prepare($sql);
            $stmt2->bind_param("i", $user_id);
            $stmt2->execute();
            $result2 = $stmt2->get_result();
            while ($row = $result2->fetch_assoc()) {
                $completed[] = $row;
            }
        }
    }
} catch (Throwable $e) {
    // If exercise tables don't exist in this DB, don't fail dashboard.
}

// Quiz results (if available)
try {
    $resultsTable = quizdb_pick_table($conn, ["quiz_results", "lernix_quiz_results"]);
    $quizTable1 = quizdb_pick_table($conn, ["lernix_quizzes"]);
    $quizTable2 = quizdb_pick_table($conn, ["quizzes"]);

    if ($resultsTable && ($quizTable1 || $quizTable2)) {
        $rCols = quizdb_columns($conn, $resultsTable);
        $rUserCol = quizdb_pick_column($rCols, ["user_id", "student_id"]);
        $rQuizCol = quizdb_pick_column($rCols, ["quiz_id", "quizId"]);
        $rScoreCol = quizdb_pick_column($rCols, ["score", "result_score"]);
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
            $select[] = ($rScoreCol ? "`r`.`$rScoreCol`" : "NULL") . " AS score";
            $select[] = "$titleExpr AS exercise_title";
            $select[] = "'quiz' AS kind";
            $select[] = ($rIdCol ? "`r`.`$rIdCol`" : "0") . " AS sort_id";
            $select[] = ($rCreatedCol ? "`r`.`$rCreatedCol`" : "NULL") . " AS created_at";
            $select[] = ($rXpCol ? "`r`.`$rXpCol`" : "NULL") . " AS xp_gained";

            $sqlQ = "SELECT " . implode(", ", $select) . "
                     FROM `$resultsTable` r";

            if ($quizTable1 && $q1IdCol && $q1TitleCol) {
                $sqlQ .= " LEFT JOIN `$quizTable1` q1 ON q1.`$q1IdCol` = r.`$rQuizCol`";
            }
            if ($quizTable2 && $q2IdCol && $q2TitleCol) {
                $sqlQ .= " LEFT JOIN `$quizTable2` q2 ON q2.`$q2IdCol` = r.`$rQuizCol`";
            }

            $sqlQ .= " WHERE r.`$rUserCol` = ?
                       ORDER BY " . ($rCreatedCol ? "r.`$rCreatedCol`" : ($rIdCol ? "r.`$rIdCol`" : "r.`$rQuizCol`")) . " DESC
                       LIMIT 10";

            $stmtQ = $conn->prepare($sqlQ);
            $stmtQ->bind_param("i", $user_id);
            $stmtQ->execute();
            $resQ = $stmtQ->get_result();
            while ($row = $resQ->fetch_assoc()) {
                $completed[] = $row;
            }
        }
    }
} catch (Throwable $e) {
    // ignore quiz results if schema mismatch
}

// Sort combined list: prefer created_at, fallback to sort_id
usort($completed, function ($a, $b) {
    $at = $a["created_at"] ?? null;
    $bt = $b["created_at"] ?? null;

    if ($at && $bt) return strcmp((string)$bt, (string)$at);
    if ($at && !$bt) return -1;
    if (!$at && $bt) return 1;

    return intval($b["sort_id"] ?? 0) <=> intval($a["sort_id"] ?? 0);
});

// Trim to latest 10 for dashboard
if (count($completed) > 10) $completed = array_slice($completed, 0, 10);

// Total completed count (not just latest 10)
$totalCompleted = 0;
try {
    $resTable = quizdb_pick_table($conn, ["results", "lernix_student_completed"]);
    if ($resTable) {
        $rCols = quizdb_columns($conn, $resTable);
        $rUserCol = quizdb_pick_column($rCols, ["user_id", "student_id"]);
        if ($rUserCol) {
            $stmtCount1 = $conn->prepare("SELECT COUNT(*) AS c FROM `$resTable` WHERE `$rUserCol` = ?");
            $stmtCount1->bind_param("i", $user_id);
            $stmtCount1->execute();
            $rowC1 = $stmtCount1->get_result()->fetch_assoc();
            $totalCompleted += intval($rowC1["c"] ?? 0);
        }
    }
} catch (Throwable $e) {
    // ignore
}
try {
    $resultsTable = quizdb_pick_table($conn, ["quiz_results", "lernix_quiz_results"]);
    if ($resultsTable) {
        $rCols = quizdb_columns($conn, $resultsTable);
        $rUserCol = quizdb_pick_column($rCols, ["user_id", "student_id"]);
        if ($rUserCol) {
            $stmtCount2 = $conn->prepare("SELECT COUNT(*) AS c FROM `$resultsTable` WHERE `$rUserCol` = ?");
            $stmtCount2->bind_param("i", $user_id);
            $stmtCount2->execute();
            $rowC2 = $stmtCount2->get_result()->fetch_assoc();
            $totalCompleted += intval($rowC2["c"] ?? 0);
        }
    }
} catch (Throwable $e) {
    // ignore
}

    echo json_encode([
        "status" => "success",
        "user" => [
            "username" => $user["username"],
            "xp"       => intval($user["xp"]),
            "level"    => intval($user["level"]),
            "role"     => $user["role"],
            "class_id" => intval($user["class_id"])
        ],
        "completed_count" => $totalCompleted,
        "completed" => $completed
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "Server error",
        "debug" => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
