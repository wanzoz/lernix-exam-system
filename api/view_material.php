<?php
session_start();
require_once "db.php";

if (!isset($_SESSION['user_id'])) {
    header("Location: index.html");
    exit;
}

$id = intval($_GET['id'] ?? 0);

$stmt = $conn->prepare("SELECT title, content FROM materials WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$result = $stmt->get_result();
$material = $result->fetch_assoc();

if (!$material) {
    die("Material not found");
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title><?= htmlspecialchars($material['title']) ?></title>
    <style>
        body {
            font-family: Inter, sans-serif;
            background: #f0f2ff;
            padding: 30px;
        }
        .box {
            background: white;
            padding: 25px;
            border-radius: 12px;
            max-width: 900px;
            margin: auto;
        }
    </style>
</head>
<body>

<div class="box">
    <h2><?= htmlspecialchars($material['title']) ?></h2>
    <div><?= $material['content'] ?></div>
    <br>
    <button onclick="history.back()">⬅ Back</button>
</div>

</body>
</html>
