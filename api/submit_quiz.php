<?php
session_start();
header("Content-Type: application/json; charset=utf-8");
ini_set("display_errors", "0");
error_reporting(E_ALL);

try {
    if (!isset($_SESSION["user_id"])) {
        echo json_encode(["status" => "not_logged_in"]);
        exit;
    }

    $role = strtolower(trim((string)($_SESSION["role"] ?? "")));
    if ($role !== "student") {
        http_response_code(403);
        echo json_encode(["status" => "forbidden", "message" => "Only students can submit quizzes"]);
        exit;
    }

    require_once __DIR__ . "/db.php";
    require_once __DIR__ . "/_quiz_schema.php";

    $data = json_decode(file_get_contents("php://input"), true);
    if (!is_array($data)) $data = [];

    $quiz_id = intval($data["quiz_id"] ?? $data["id"] ?? $data["quizId"] ?? 0);
    $answers = $data["answers"] ?? null;

    if ($quiz_id <= 0 || !is_array($answers)) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Missing quiz_id or answers"]);
        exit;
    }

    $user_id = intval($_SESSION["user_id"]);

    // Ensure results table exists (for lock + history)
    // Keep it simple and compatible with older code that expects quiz_results.
    $conn->query("
        CREATE TABLE IF NOT EXISTS `quiz_results` (
            `id` INT NOT NULL AUTO_INCREMENT,
            `user_id` INT NOT NULL,
            `quiz_id` INT NOT NULL,
            `score` INT NULL,
            `correct_count` INT NULL,
            `total_questions` INT NULL,
            `xp_gained` INT NULL,
            `applied` TINYINT(1) NOT NULL DEFAULT 0,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_user_quiz` (`user_id`, `quiz_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    // Backfill column if table existed before this version.
    try {
        $conn->query("ALTER TABLE `quiz_results` ADD COLUMN `applied` TINYINT(1) NOT NULL DEFAULT 0");
    } catch (Throwable $e) {
        // ignore if already exists or no permission
    }

    // Lock check: has this student already submitted this quiz?
    $resultsTable = quizdb_pick_table($conn, ["quiz_results", "lernix_quiz_results"]);
    if ($resultsTable) {
        $rCols = quizdb_columns($conn, $resultsTable);
        $rUserCol = quizdb_pick_column($rCols, ["user_id", "student_id"]);
        $rQuizCol = quizdb_pick_column($rCols, ["quiz_id", "quizId"]);

        if ($rUserCol && $rQuizCol) {
            $stmtLock = $conn->prepare("SELECT 1 FROM `$resultsTable` WHERE `$rUserCol` = ? AND `$rQuizCol` = ? LIMIT 1");
            $stmtLock->bind_param("ii", $user_id, $quiz_id);
            $stmtLock->execute();
            $exists = $stmtLock->get_result()->fetch_assoc();
            if ($exists) {
                echo json_encode(["status" => "locked", "message" => "Quiz already completed"]);
                exit;
            }
        }
    }

    // Fetch questions + correct payloads
    $qqTable = quizdb_pick_table($conn, ["lernix_quiz_questions", "quiz_questions"]);
    if (!$qqTable) {
        http_response_code(404);
        echo json_encode(["status" => "error", "message" => "Quiz questions table not found"]);
        exit;
    }

    $qqCols = quizdb_columns($conn, $qqTable);
    $fkCol = quizdb_pick_column($qqCols, ["quiz_id", "quizId"]);
    $aCol = quizdb_pick_column($qqCols, ["answer", "answer_json", "payload"]);

    if (!$fkCol || !$aCol) {
        http_response_code(500);
        echo json_encode(["status" => "error", "message" => "Quiz questions schema mismatch"]);
        exit;
    }

    // Use stable ordering if id exists; otherwise no ORDER BY.
    $idCol = quizdb_pick_column($qqCols, ["id", "question_id"]);
    $sqlQ = "SELECT `$aCol` AS answer FROM `$qqTable` WHERE `$fkCol` = ?";
    if ($idCol) $sqlQ .= " ORDER BY `$idCol` ASC";
    $stmtQ = $conn->prepare($sqlQ);
    $stmtQ->bind_param("i", $quiz_id);
    $stmtQ->execute();
    $resQ = $stmtQ->get_result();

    $payloads = [];
    while ($row = $resQ->fetch_assoc()) {
        $p = json_decode($row["answer"] ?? "", true);
        if (!is_array($p)) $p = [];
        $payloads[] = $p;
    }

    $total = count($payloads);
    if ($total <= 0) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Quiz has no questions"]);
        exit;
    }

    $correctCount = 0;

    $normBoolStr = function ($v): string {
        if (is_bool($v)) return $v ? "true" : "false";
        $s = strtolower(trim((string)$v));
        if ($s === "1") return "true";
        if ($s === "0") return "false";
        if ($s === "yes") return "true";
        if ($s === "no") return "false";
        return $s;
    };

    for ($i = 0; $i < $total; $i++) {
        $p = $payloads[$i];
        $type = (string)($p["type"] ?? "text");
        $ua = $answers[$i] ?? null;

        $isCorrect = false;

        if ($type === "mcq") {
            $ca = strtoupper(trim((string)($p["correct_answer"] ?? "")));
            $uaKey = strtoupper(trim((string)$ua));
            $isCorrect = ($ca !== "" && $uaKey !== "" && $uaKey === $ca);
        } elseif ($type === "tf") {
            $ca = $normBoolStr($p["correct_answer"] ?? "");
            $uaKey = $normBoolStr($ua);
            $isCorrect = ($ca !== "" && $uaKey !== "" && $uaKey === $ca);
        } elseif ($type === "text") {
            $ca = strtolower(trim((string)($p["correct_answer"] ?? "")));
            $uaText = strtolower(trim((string)$ua));
            $isCorrect = ($ca !== "" && $uaText !== "" && $uaText === $ca);
        } elseif ($type === "ordering") {
            $items = $p["items"] ?? [];
            if (!is_array($items)) $items = [];
            $correctOrder = [];
            foreach ($items as $it) {
                $t = trim((string)$it);
                if ($t !== "") $correctOrder[] = $t;
            }

            $userOrder = [];
            if (is_array($ua)) {
                foreach ($ua as $it) {
                    if (is_array($it) && isset($it["text"])) {
                        $t = trim((string)$it["text"]);
                        if ($t !== "") $userOrder[] = $t;
                    } else {
                        $t = trim((string)$it);
                        if ($t !== "") $userOrder[] = $t;
                    }
                }
            }

            if (count($correctOrder) > 0 && count($userOrder) === count($correctOrder)) {
                $isCorrect = true;
                for ($k = 0; $k < count($correctOrder); $k++) {
                    if ($userOrder[$k] !== $correctOrder[$k]) {
                        $isCorrect = false;
                        break;
                    }
                }
            }
        } elseif ($type === "matching") {
            $pairs = $p["pairs"] ?? [];
            if (!is_array($pairs)) $pairs = [];

            $map = [];
            foreach ($pairs as $pair) {
                if (!is_array($pair)) continue;
                $l = trim((string)($pair["left"] ?? ""));
                $r = trim((string)($pair["right"] ?? ""));
                if ($l !== "" && $r !== "") $map[$l] = $r;
            }

            $submitted = [];
            // Accept either:
            // - array of {left, right}
            // - UI object: { matches: [{leftIndex,rightIndex}], leftItems: [...], rightItems: [...] }
            if (is_array($ua) && isset($ua["matches"]) && isset($ua["leftItems"]) && isset($ua["rightItems"])) {
                $matches = is_array($ua["matches"]) ? $ua["matches"] : [];
                $leftItems = is_array($ua["leftItems"]) ? $ua["leftItems"] : [];
                $rightItems = is_array($ua["rightItems"]) ? $ua["rightItems"] : [];

                foreach ($matches as $m) {
                    if (!is_array($m)) continue;
                    $li = intval($m["leftIndex"] ?? -1);
                    $ri = intval($m["rightIndex"] ?? -1);
                    if ($li < 0 || $ri < 0) continue;

                    $l = trim((string)($leftItems[$li]["left"] ?? ""));
                    $r = trim((string)($rightItems[$ri]["right"] ?? ""));
                    if ($l !== "" && $r !== "") $submitted[$l] = $r;
                }
            } elseif (is_array($ua)) {
                foreach ($ua as $pair) {
                    if (!is_array($pair)) continue;
                    $l = trim((string)($pair["left"] ?? ""));
                    $r = trim((string)($pair["right"] ?? ""));
                    if ($l !== "" && $r !== "") $submitted[$l] = $r;
                }
            }

            if (count($map) > 0 && count($submitted) === count($map)) {
                $isCorrect = true;
                foreach ($map as $l => $r) {
                    if (!isset($submitted[$l]) || $submitted[$l] !== $r) {
                        $isCorrect = false;
                        break;
                    }
                }
            }
        } else {
            // Unknown type => treat as incorrect.
            $isCorrect = false;
        }

        if ($isCorrect) $correctCount++;
    }

    $score = (int)round(($correctCount / $total) * 100);
    $xpGained = $correctCount * 10;

    // Insert result (best-effort, dynamic schema)
    if ($resultsTable) {
        $rCols = quizdb_columns($conn, $resultsTable);
        $rUserCol = quizdb_pick_column($rCols, ["user_id", "student_id"]);
        $rQuizCol = quizdb_pick_column($rCols, ["quiz_id", "quizId"]);
        $rScoreCol = quizdb_pick_column($rCols, ["score", "result_score"]);
        $rCorrectCol = quizdb_pick_column($rCols, ["correct_count", "correct"]);
        $rTotalCol = quizdb_pick_column($rCols, ["total_questions", "total"]);
        $rXpCol = quizdb_pick_column($rCols, ["xp_gained", "xp", "xp_earned"]);
        $rAppliedCol = quizdb_pick_column($rCols, ["applied", "is_applied"]);

        if ($rUserCol && $rQuizCol) {
            $cols = [$rUserCol, $rQuizCol];
            $vals = [$user_id, $quiz_id];
            $types = "ii";

            if ($rScoreCol) { $cols[] = $rScoreCol; $vals[] = $score; $types .= "i"; }
            if ($rCorrectCol) { $cols[] = $rCorrectCol; $vals[] = $correctCount; $types .= "i"; }
            if ($rTotalCol) { $cols[] = $rTotalCol; $vals[] = $total; $types .= "i"; }
            if ($rXpCol) { $cols[] = $rXpCol; $vals[] = $xpGained; $types .= "i"; }
            if ($rAppliedCol) { $cols[] = $rAppliedCol; $vals[] = 0; $types .= "i"; }

            $placeholders = implode(", ", array_fill(0, count($cols), "?"));
            $sqlIns = "INSERT INTO `$resultsTable` (`" . implode("`, `", $cols) . "`) VALUES ($placeholders)";
            $stmtIns = $conn->prepare($sqlIns);
            $stmtIns->bind_param($types, ...$vals);
            $ok = $stmtIns->execute();

            if (!$ok) {
                // If unique key hit, treat as locked.
                if (stripos((string)$stmtIns->error, "duplicate") !== false) {
                    echo json_encode(["status" => "locked", "message" => "Quiz already completed"]);
                    exit;
                }
            }
        }
    }

    // Update user XP (+ optional level)
    $uCols = quizdb_columns($conn, "users");
    $xpCol = quizdb_pick_column($uCols, ["xp", "total_xp", "xp_total", "totalXp", "xpPoints", "xp_points"]);
    $levelCol = quizdb_pick_column($uCols, ["level", "lvl"]);

    if ($xpCol) {
        if ($levelCol) {
            $sqlUp = "UPDATE `users` SET `$xpCol` = `$xpCol` + ?, `$levelCol` = FLOOR((`$xpCol` + ?) / 100) + 1 WHERE id = ?";
            $stmtUp = $conn->prepare($sqlUp);
            $stmtUp->bind_param("iii", $xpGained, $xpGained, $user_id);
            $stmtUp->execute();
        } else {
            $sqlUp = "UPDATE `users` SET `$xpCol` = `$xpCol` + ? WHERE id = ?";
            $stmtUp = $conn->prepare($sqlUp);
            $stmtUp->bind_param("ii", $xpGained, $user_id);
            $stmtUp->execute();
        }

        // Mark this quiz result as applied (prevents double counting).
        try {
            $rCols2 = quizdb_columns($conn, "quiz_results");
            $appliedCol = quizdb_pick_column($rCols2, ["applied", "is_applied"]);
            if ($appliedCol) {
                $stmtA = $conn->prepare("UPDATE `quiz_results` SET `$appliedCol` = 1 WHERE `user_id` = ? AND `quiz_id` = ?");
                $stmtA->bind_param("ii", $user_id, $quiz_id);
                $stmtA->execute();
            }
        } catch (Throwable $e) {
            // ignore
        }
    } else {
        // If we can't find an XP column, don't pretend success: results will still exist but dashboard XP won't move.
        echo json_encode([
            "status" => "error",
            "message" => "Could not update user XP (xp column not found)"
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Keep session in sync (some pages might read from session elsewhere)
    if (isset($_SESSION["xp"]) && $xpGained > 0) {
        $_SESSION["xp"] = intval($_SESSION["xp"]) + $xpGained;
    }
    if (isset($_SESSION["level"])) {
        // We'll refresh below from DB if possible.
    }

    // Return updated xp/level so UI can confirm
    $newXp = null;
    $newLevel = null;
    try {
        $uCols2 = quizdb_columns($conn, "users");
        $xpCol2 = quizdb_pick_column($uCols2, ["xp", "total_xp", "xp_total", "xp_points", "xpPoints", "totalXp"]);
        $levelCol2 = quizdb_pick_column($uCols2, ["level", "lvl"]);

        $sel = [];
        $sel[] = ($xpCol2 ? "`$xpCol2`" : "NULL") . " AS xp";
        $sel[] = ($levelCol2 ? "`$levelCol2`" : "NULL") . " AS level";

        $stmtU = $conn->prepare("SELECT " . implode(", ", $sel) . " FROM users WHERE id = ? LIMIT 1");
        $stmtU->bind_param("i", $user_id);
        $stmtU->execute();
        $u = $stmtU->get_result()->fetch_assoc();
        if ($u) {
            if (isset($u["xp"])) $newXp = intval($u["xp"]);
            if (isset($u["level"])) $newLevel = intval($u["level"]);
        }
    } catch (Throwable $e) {
        // ignore
    }

    if ($newXp !== null) $_SESSION["xp"] = $newXp;
    if ($newLevel !== null) $_SESSION["level"] = $newLevel;

    echo json_encode([
        "status" => "success",
        "correct" => $correctCount,
        "total" => $total,
        "score" => $score,
        "xp_gained" => $xpGained,
        "user_xp" => $newXp,
        "user_level" => $newLevel
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "Server error",
        "debug" => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}

