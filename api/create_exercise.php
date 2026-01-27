<?php
// require 'db_connect.php'; // DB-anslutning
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid method']);
    exit;
}

$input = file_get_contents('php://input');
$data = json_decode($input, true);

// Validering
if (empty($data['question']) || empty($data['type']) || empty($data['correct_answer']) || empty($data['class_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Missing required fields (question, type, answer, class_id)']);
    exit;
}

$question = $data['question'];
$type = $data['type'];
$correct_answer = $data['correct_answer'];
$class_id = $data['class_id'];

// Collect options if exercise type is MCQ
$options = [];
if ($type === 'mcq') {
    if (!empty($data['option_a'])) $options['A'] = $data['option_a'];
    if (!empty($data['option_b'])) $options['B'] = $data['option_b'];
    if (!empty($data['option_c'])) $options['C'] = $data['option_c'];
    if (!empty($data['option_d'])) $options['D'] = $data['option_d'];
}

// Convert options to JSON if they exist
$options_json = !empty($options) ? json_encode($options) : null; // Null if no options


try {
    // --- Databaslagring (Simulerad) ---
    /*
    $stmt = $pdo->prepare("INSERT INTO exercises (class_id, question, type, options_json, correct_answer) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute([$class_id, $question, $type, $options_json, $correct_answer]);
    */

    echo json_encode([
        'status' => 'success',
        'message' => 'Exercise saved!',
        'id' => 999 // Simulerat ID
    ]);

} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $e->getMessage()]);
}
?>