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
        echo json_encode(["status" => "forbidden", "message" => "Only teachers/admin can manage students"], JSON_UNESCAPED_UNICODE);
        exit;
    }

    require_once __DIR__ . "/db.php";
    require_once __DIR__ . "/_quiz_schema.php";

    $data = json_decode(file_get_contents("php://input"), true);
    if (!is_array($data)) $data = [];

    $classId = intval($data["class_id"] ?? 0);
    $studentId = intval($data["student_id"] ?? 0);

    if ($classId <= 0 || $studentId <= 0) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Missing class_id or student_id"], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Teacher ownership check (same policy as get_students_by_class.php)
    if ($role === "teacher") {
        try {
            $stmtOwn = $conn->prepare("SELECT teacher_id FROM classes WHERE id = ? LIMIT 1");
            $stmtOwn->bind_param("i", $classId);
            $stmtOwn->execute();
            $row = $stmtOwn->get_result()->fetch_assoc();

            if (!$row) {
                http_response_code(404);
                echo json_encode(["status" => "error", "message" => "Class not found"], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $teacher_id = $row["teacher_id"] ?? null;
            $teacher_id_int = $teacher_id === null ? 0 : intval($teacher_id);
            $me = intval($_SESSION["user_id"]);

            // Allow if unassigned (0/NULL) or owned by this teacher
            if ($teacher_id_int !== 0 && $teacher_id_int !== $me) {
                http_response_code(403);
                echo json_encode(["status" => "forbidden", "message" => "Class does not belong to this teacher"], JSON_UNESCAPED_UNICODE);
                exit;
            }
        } catch (Throwable $e) {
            // If schema doesn't have teacher_id, don't block.
        }
    }

    $usersTable = quizdb_pick_table($conn, ["users"]);
    if (!$usersTable) {
        http_response_code(500);
        echo json_encode(["status" => "error", "message" => "Users table not found"], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $uCols = quizdb_columns($conn, $usersTable);
    $idCol = quizdb_pick_column($uCols, ["id"]);
    $roleCol = quizdb_pick_column($uCols, ["role"]);
    $classCol = quizdb_pick_column($uCols, ["class_id", "class"]);

    if (!$idCol || !$classCol) {
        http_response_code(500);
        echo json_encode(["status" => "error", "message" => "Users schema mismatch (id/class_id)"], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Verify student is in this class (and is a student if role column exists)
    if ($roleCol) {
        $stmtCheck = $conn->prepare("SELECT `$idCol` AS id FROM `$usersTable` WHERE `$idCol` = ? AND `$classCol` = ? AND LOWER(`$roleCol`) = 'student' LIMIT 1");
        $stmtCheck->bind_param("ii", $studentId, $classId);
    } else {
        $stmtCheck = $conn->prepare("SELECT `$idCol` AS id FROM `$usersTable` WHERE `$idCol` = ? AND `$classCol` = ? LIMIT 1");
        $stmtCheck->bind_param("ii", $studentId, $classId);
    }
    $stmtCheck->execute();
    $exists = $stmtCheck->get_result()->fetch_assoc();
    if (!$exists) {
        http_response_code(404);
        echo json_encode(["status" => "error", "message" => "Student not found in this class"], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Set class column to NULL if nullable, else 0
    $nullable = false;
    if (isset($uCols[$classCol])) {
        $nullable = quizdb_is_nullable($uCols[$classCol]);
    }

    if ($nullable) {
        $stmtUp = $conn->prepare("UPDATE `$usersTable` SET `$classCol` = NULL WHERE `$idCol` = ? LIMIT 1");
        $stmtUp->bind_param("i", $studentId);
    } else {
        $zero = 0;
        $stmtUp = $conn->prepare("UPDATE `$usersTable` SET `$classCol` = ? WHERE `$idCol` = ? LIMIT 1");
        $stmtUp->bind_param("ii", $zero, $studentId);
    }
    $stmtUp->execute();

    // Best-effort: also remove from a pivot table if it exists.
    try {
        $pivot = quizdb_pick_table($conn, ["class_students", "lernix_class_students"]);
        if ($pivot) {
            $pCols = quizdb_columns($conn, $pivot);
            $pClassCol = quizdb_pick_column($pCols, ["class_id", "class"]);
            $pStudentCol = quizdb_pick_column($pCols, ["student_id", "user_id"]);
            if ($pClassCol && $pStudentCol) {
                $stmtDel = $conn->prepare("DELETE FROM `$pivot` WHERE `$pClassCol` = ? AND `$pStudentCol` = ?");
                $stmtDel->bind_param("ii", $classId, $studentId);
                $stmtDel->execute();
            }
        }
    } catch (Throwable $e) {
        // ignore
    }

    echo json_encode(["status" => "success"], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Server error", "debug" => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}

