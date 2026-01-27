<?php
session_start();
header("Content-Type: application/json; charset=utf-8");
require_once "db.php";

// Avoid HTML error output breaking fetch JSON parsing
ini_set("display_errors", "0");
error_reporting(E_ALL);

$role = strtolower(trim((string)($_SESSION['role'] ?? "")));
if (!isset($_SESSION['user_id']) || ($role !== 'teacher' && $role !== 'admin')) {
    echo json_encode(["status" => "not_logged_in"]);
    exit;
}

$teacherId = intval($_SESSION['user_id']);

function fetchClasses(mysqli $conn, int $teacherId, bool $filterByTeacher, bool $withRegistrationCode): ?array {
    try {
        if ($withRegistrationCode) {
            $sql = $filterByTeacher
                ? "SELECT id, name, registration_code FROM classes WHERE teacher_id = ? ORDER BY name ASC"
                : "SELECT id, name, registration_code FROM classes ORDER BY name ASC";
        } else {
            $sql = $filterByTeacher
                ? "SELECT id, name FROM classes WHERE teacher_id = ? ORDER BY name ASC"
                : "SELECT id, name FROM classes ORDER BY name ASC";
        }

        $stmt = $conn->prepare($sql);
        if ($filterByTeacher) {
            $stmt->bind_param("i", $teacherId);
        }
        $stmt->execute();

        $out = [];
        if ($withRegistrationCode) {
            $id = 0; $name = ""; $code = "";
            $stmt->bind_result($id, $name, $code);
            while ($stmt->fetch()) {
                $out[] = [
                    "id" => $id,
                    "name" => $name,
                    "registration_code" => $code
                ];
            }
        } else {
            $id = 0; $name = "";
            $stmt->bind_result($id, $name);
            while ($stmt->fetch()) {
                $out[] = [
                    "id" => $id,
                    "name" => $name,
                    "registration_code" => ""
                ];
            }
        }

        return $out;
    } catch (Throwable $e) {
        return null;
    }
}

// Try teacher-owned classes first; if empty, fall back to "all classes".
$classes = fetchClasses($conn, $teacherId, true, true);
if ($classes === null) {
    $classes = fetchClasses($conn, $teacherId, true, false);
}
if (!is_array($classes) || count($classes) === 0) {
    $classes = fetchClasses($conn, $teacherId, false, true);
}
if ($classes === null) {
    $classes = fetchClasses($conn, $teacherId, false, false);
}

if (!is_array($classes)) {
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Failed to load classes"]);
    exit;
}

echo json_encode([
    "status" => "success",
    "classes" => $classes
], JSON_UNESCAPED_UNICODE);
