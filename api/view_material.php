<!DOCTYPE html>
<html lang="sv">
<head>
<meta charset="UTF-8">
<title>View Material</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<style>
body {
    font-family: Arial, sans-serif;
    background: #f4f6ff;
    padding: 20px;
}
.container {
    max-width: 800px;
    margin: auto;
    background: white;
    padding: 25px;
    border-radius: 8px;
}
h1 {
    margin-top: 0;
}
.back-btn {
    margin-bottom: 20px;
    display: inline-block;
    color: #4A5CFF;
    cursor: pointer;
}
</style>
</head>
<body>

<div class="container">
    <div class="back-btn" onclick="history.back()">← Back</div>
    <h1 id="title">Loading...</h1>
    <div id="content"></div>
</div>

<script>
const params = new URLSearchParams(window.location.search);
const id = params.get("id");

fetch(`../api/get_material.php?id=${id}`)
    .then(res => res.json())
    .then(m => {
        document.getElementById("title").textContent = m.title;
        document.getElementById("content").innerHTML = m.content;
    });
</script>

</body>
</html>
