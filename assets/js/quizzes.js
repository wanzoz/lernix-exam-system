document.addEventListener("DOMContentLoaded", loadQuizzes);

function loadQuizzes() {
    fetch("get_exercises.php")
    .then(res => res.json())
    .then(data => {
        const container = document.getElementById("quiz-list");

        if (data.status !== "success") {
            container.innerHTML = "<p>Kunde inte ladda quiz.</p>";
            return;
        }

        container.innerHTML = "";

        data.exercises.forEach(q => {
            const div = document.createElement("div");
            div.className = "quiz-card";
            div.onclick = () => startQuiz(q.id);

            div.innerHTML = `
                <h3>${q.title}</h3>
                <p>${q.description}</p>
                <span class="quiz-type">${formatType(q.type)}</span>
            `;

            container.appendChild(div);
        });
    });
}

function startQuiz(id) {
    window.location.href = "take_quiz.html?id=" + id;
}

function formatType(t) {
    switch(t) {
        case "mcq": return "Flervalsfråga";
        case "truefalse": return "Sant / Falskt";
        case "fill": return "Fyll i luckan";
        case "text": return "Egen text";
        case "match": return "Matchningsfråga";
        default: return "Okänd typ";
    }
}
