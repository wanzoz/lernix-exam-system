<?php
session_start();
header("Content-Type: application/json; charset=utf-8");
ini_set("display_errors", "0");
error_reporting(E_ALL);
require_once __DIR__ . "/db.php";

if (!isset($_SESSION['user_id'])) {
    echo json_encode(["status" => "not_logged_in"]);
    exit;
}

$classId = intval($_GET['class_id'] ?? 0);
if ($classId <= 0) {
    echo json_encode(["status" => "error", "message" => "Missing class_id"]);
    exit;
}

// If teacher: ensure they own this class
$role = strtolower(trim((string)($_SESSION["role"] ?? "")));
if ($role === "teacher" || $role === "admin") {
    try {
        // Allow if class is unassigned (teacher_id NULL/0) or belongs to this teacher
        $stmtOwn = $conn->prepare("SELECT teacher_id FROM classes WHERE id = ? LIMIT 1");
        $stmtOwn->bind_param("i", $classId);
        $stmtOwn->execute();
        $row = $stmtOwn->get_result()->fetch_assoc();

        if (!$row) {
            echo json_encode(["status" => "forbidden", "message" => "Class not found"]);
            exit;
        }

        $teacher_id = $row["teacher_id"] ?? null;
        $teacher_id_int = $teacher_id === null ? 0 : intval($teacher_id);
        $me = intval($_SESSION["user_id"]);

        if ($teacher_id_int !== 0 && $teacher_id_int !== $me) {
            echo json_encode(["status" => "forbidden", "message" => "Class does not belong to this teacher"]);
            exit;
        }
    } catch (Throwable $e) {
        // If schema doesn't have teacher_id, don't block loading students.
    }
}

$stmt = $conn->prepare("
    SELECT u.id, u.username, u.xp, u.level
    FROM users u
    WHERE u.class_id = ? AND u.role = 'student'
    ORDER BY u.username ASC
");
$stmt->bind_param("i", $classId);
$stmt->execute();

$res = $stmt->get_result();
$students = [];

while ($row = $res->fetch_assoc()) {
    $students[] = $row;
}

echo json_encode([
    "status" => "success",
    "students" => $students
]);
