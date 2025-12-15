<?php
include 'db.php';

$title = $_POST['title'] ?? '';
$content = $_POST['content'] ?? '';

if (!$title || !$content) {
    die("Missing data");
}

$stmt = $conn->prepare(
    "INSERT INTO materials (title, content) VALUES (?, ?)"
);
$stmt->bind_param("ss", $title, $content);
$stmt->execute();

header("Location: teacher_dashboard.html");
