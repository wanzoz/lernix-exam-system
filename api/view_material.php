<?php
session_start();
require_once "db.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: index.html");
    exit;
}

$id = intval($_GET["id"] ?? 0);

if (!$id) {
    echo "Invalid material ID";
    exit;
}

$stmt = $conn->prepare("SELECT title, content FROM materials WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo "Material not found";
    exit;
}

$material = $result->fetch_assoc();
?>
<!DOCTYPE html>
<html lang="sv">
<head>
    <meta charset="UTF-8">
    <title><?= htmlspecialchars($material["title"]) ?> | Lernix</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">

    <style>
        body {
            font-family: "Inter", sans-serif;
            margin: 0;
            background: #f0f2ff;
        }

        .topbar {
            background: #4A5CFF;
            padding: 16px;
            color: white;
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .topbar i {
            font-size: 22px;
            cursor: pointer;
        }

        .content {
            max-width: 900px;
            margin: 25px auto;
            padding: 25px;
            background: white;
            border-radius: 16px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }

        h1 {
            margin-top: 0;
            font-size: 26px;
        }

        .material-content {
            line-height: 1.7;
            color: #333;
        }

        @media (max-width: 600px) {
            .content {
                margin: 15px;
                padding: 20px;
            }
        }
    </style>
</head>
<body>

<div class="topbar">
    <i class="bi bi-arrow-left" onclick="history.back()"></i>
    <h3><?= htmlspecialchars($material["title"]) ?></h3>
</div>

<div class="content">
    <div class="material-content">
        <?= nl2br(htmlspecialchars($material["content"])) ?>
    </div>
</div>

</body>
</html>
