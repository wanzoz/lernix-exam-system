<?php
session_start();
header("Content-Type: application/json");

if (!isset($_SESSION['user_id'])) {
    echo json_encode(["status" => "not_logged_in"]);
    exit;
}

require_once "db.php";

$data = json_decode(file_get_contents("php://input"), true);

$exercise_id = intval($data["exercise_id"] ?? 0);
$user_answer = $data["answer"] ?? null;
$user_id = $_SESSION["user_id"];

if (!$exercise_id || $user_answer === null) {
    echo json_encode(["status" => "error", "message" => "Invalid data"]);
    exit;
}

/* --------------------------------------------------
   1. FETCH CORRECT ANSWER
-------------------------------------------------- */
$stmt = $conn->prepare("
    SELECT correct_answer, xp_reward
    FROM lernix_exercises
    WHERE id = ?
");
$stmt->bind_param("i", $exercise_id);
$stmt->execute();
$exercise = $stmt->get_result()->fetch_assoc();

if (!$exercise) {
    echo json_encode(["status" => "error", "message" => "Exercise not found"]);
    exit;
}

$correct_answer = $exercise["correct_answer"];
$xp_reward = intval($exercise["xp_reward"]);

/* --------------------------------------------------
   2. CHECK ANSWER (simple comparison)
-------------------------------------------------- */
$is_correct = false;

if (is_array($user_answer)) {
    $is_correct = json_encode($user_answer) === json_encode(json_decode($correct_answer, true));
} else {
    $is_correct = strtolower(trim($user_answer)) === strtolower(trim($correct_answer));
}

$score = $is_correct ? 100 : 0;
$passed = $score >= 70;

/* --------------------------------------------------
   3. SAVE RESULT
-------------------------------------------------- */
$stmt2 = $conn->prepare("
    INSERT INTO lernix_student_completed
    (student_id, exercise_id, score, xp_earned)
    VALUES (?, ?, ?, ?)
");
$earned_xp = $passed ? $xp_reward : 0;
$stmt2->bind_param("iiii", $user_id, $exercise_id, $score, $earned_xp);
$stmt2->execute();

/* --------------------------------------------------
   4. UPDATE USER XP + LEVEL
-------------------------------------------------- */
if ($passed) {
    $stmt3 = $conn->prepare("
        UPDATE lernix_users
        SET xp = xp + ?
        WHERE id = ?
    ");
    $stmt3->bind_param("ii", $earned_xp, $user_id);
    $stmt3->execute();

    // LEVEL UP: every 100 XP
    $stmt4 = $conn->prepare("
        UPDATE lernix_users
        SET level = FLOOR(xp / 100) + 1
        WHERE id = ?
    ");
    $stmt4->bind_param("i", $user_id);
    $stmt4->execute();
}

/* --------------------------------------------------
   5. RETURN RESULT
-------------------------------------------------- */
echo json_encode([
    "status" => "success",
    "passed" => $passed,
    "score" => $score,
    "xp" => $earned_xp,
    "redirect" => "quiz_result.html?score=$score&passed=" . ($passed ? "1" : "0")
]);
