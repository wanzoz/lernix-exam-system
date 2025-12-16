<?php
// require 'db_connect.php'; // Antag att du har din DB-anslutning här
header('Content-Type: application/json');
$response = ['status' => 'error', 'message' => 'Invalid request'];

// 1. Kontrollera HTTP-metod och inkommande data
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Ta emot JSON-data från frontend
    $input = file_get_contents('php://input');
    $data = json_decode($input, true);

    // Byt ut dessa mot riktiga session- eller token-variabler
    $user_id = 123; // Exempel: Hämta studentens ID från sessionen
    $quiz_id = $data['quiz_id'] ?? null;
    $answers = $data['answers'] ?? []; // Array av svar: [{"exercise_id": 1, "answer": "B"}, ...]

    if (!$quiz_id || empty($answers)) {
        $response['message'] = 'Missing quiz ID or answers.';
        echo json_encode($response);
        exit;
    }

    // --- Simulerad Poängberäkning ---
    $total_exercises = count($answers);
    $correct_answers = 0;
    
    // I en riktig applikation skulle du hämta de korrekta svaren från databasen
    // Här simulerar vi bara för att visa flödet:
    
    // Föreställ dig en funktion som gör detta:
    // $correct_map = get_correct_answers_for_quiz($quiz_id); 
    
    foreach ($answers as $answer) {
        $ex_id = $answer['exercise_id'];
        $user_ans = $answer['answer'];
        
        // Simulerad logik: Om användarens svar är 'correct' räknas det som rätt
        if ($user_ans === 'correct_answer_value') { 
            $correct_answers++;
        }
    }

    $score_percentage = ($total_exercises > 0) ? round(($correct_answers / $total_exercises) * 100) : 0;
    $xp_gained = $correct_answers * 5; // Exempel: 5 XP per rätt svar

    // --- Databaslagring (Simulerad) ---

    /*
    // Steg A: Spara quiz-resultatet
    $stmt_result = $pdo->prepare("INSERT INTO quiz_results (user_id, quiz_id, score, xp_gained) VALUES (?, ?, ?, ?)");
    $stmt_result->execute([$user_id, $quiz_id, $score_percentage, $xp_gained]);
    
    // Steg B: Uppdatera användarens totala XP
    $stmt_user = $pdo->prepare("UPDATE users SET total_xp = total_xp + ? WHERE id = ?");
    $stmt_user->execute([$xp_gained, $user_id]);
    */

    $response = [
        'status' => 'success',
        'message' => 'Quiz submitted successfully!',
        'score' => $score_percentage,
        'xp_gained' => $xp_gained
    ];

}

echo json_encode($response);
?>