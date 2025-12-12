// =============================
// LOAD QUIZ ON PAGE LOAD
// =============================
document.addEventListener("DOMContentLoaded", () => {
    const urlParams = new URLSearchParams(window.location.search);
    const quizId = urlParams.get("id");
    if (!quizId) return;

    loadQuiz(quizId);
});

let currentQuestionIndex = 0;
let quizData = null;
let userAnswers = [];

// =============================
// FETCH QUIZ DATA
// =============================
function loadQuiz(id) {
    fetch("get_exercises.php")
        .then(res => res.json())
        .then(data => {
            if (data.status !== "success") {
                alert("Kunde inte ladda quiz.");
                return;
            }

            // Hitta rätt quiz
            quizData = data.exercises.find(q => q.id == id);

            if (!quizData) {
                document.getElementById("quiz-container").innerHTML = "<p>Quiz hittades inte.</p>";
                return;
            }

            // Om frågan är lagrad som "en enda fråga" hanterar vi det enkelt
            renderQuestion();
        });
}

// =============================
// RENDER CURRENT QUESTION
// =============================
function renderQuestion() {
    const q = quizData;
    const box = document.getElementById("quiz-container");

    box.innerHTML = `
        <div class="quiz-box fade">
            <h2>${q.title}</h2>
            <p>${q.description}</p>

            <div id="question-area"></div>

            <button id="submit-answer-btn" class="submit-btn">Svara</button>
        </div>
    `;

    renderByType(q);

    document.getElementById("submit-answer-btn").onclick = () => checkAnswer(q);
}

// =============================
// RENDER QUESTION BY TYPE
// =============================
function renderByType(q) {
    const area = document.getElementById("question-area");

    switch (q.type) {
        case "mcq":
            renderMCQ(q, area);
            break;

        case "truefalse":
            renderTrueFalse(q, area);
            break;

        case "fill":
            renderFill(q, area);
            break;

        case "text":
            renderText(q, area);
            break;

        case "match":
            renderMatch(q, area);
            break;

        default:
            area.innerHTML = "<p>Okänd frågetyp.</p>";
    }
}

// =============================
// RENDER: MULTIPLE CHOICE
// =============================
function renderMCQ(q, area) {
    area.innerHTML = q.options.map((opt, i) => `
        <div class="quiz-option">
            <input type="radio" name="mcq" value="${opt}">
            ${opt}
        </div>
    `).join("");
}

// =============================
// RENDER: TRUE / FALSE
// =============================
function renderTrueFalse(q, area) {
    area.innerHTML = `
        <div class="quiz-option"><input type="radio" name="tf" value="true"> Sant</div>
        <div class="quiz-option"><input type="radio" name="tf" value="false"> Falskt</div>
    `;
}

// =============================
// RENDER: FILL-IN
// =============================
function renderFill(q, area) {
    area.innerHTML = `
        <input id="fill-input" type="text" placeholder="Skriv ditt svar..." class="fill-box">
    `;
}

// =============================
// RENDER: TEXT (SHORT ANSWER)
// =============================
function renderText(q, area) {
    area.innerHTML = `
        <textarea id="text-answer" class="text-box" placeholder="Skriv ditt svar..."></textarea>
    `;
}

// =============================
// RENDER: MATCHING (EASY VERSION)
// =============================
function renderMatch(q, area) {
    let left = q.options.left || [];
    let right = q.options.right || [];

    area.innerHTML = `
        <p>Dra rätt svar till rätt ord (förenklad version).</p>
        <div style="display:flex; gap:20px;">
            
            <div>
                <h4>Vänster</h4>
                ${left.map((l, i) => `
                    <div class="match-left" data-index="${i}">${l}</div>
                `).join("")}
            </div>

            <div>
                <h4>Höger</h4>
                ${right.map(r => `
                    <select class="match-select">
                        <option value="">Välj...</option>
                        ${right.map(rr => `<option value="${rr}">${rr}</option>`).join("")}
                    </select>
                `).join("")}
            </div>

        </div>
    `;
}

// =============================
// CHECK ANSWER BY TYPE
// =============================
function checkAnswer(q) {
    let answer = null;

    switch (q.type) {
        case "mcq":
            let r = document.querySelector("input[name='mcq']:checked");
            if (!r) return alert("Välj ett alternativ.");
            answer = r.value;
            break;

        case "truefalse":
            let tf = document.querySelector("input[name='tf']:checked");
            if (!tf) return alert("Välj sant eller falskt.");
            answer = tf.value;
            break;

        case "fill":
            answer = document.getElementById("fill-input").value.trim();
            if (!answer) return alert("Fyll i ett svar.");
            break;

        case "text":
            answer = document.getElementById("text-answer").value.trim();
            if (!answer) return alert("Skriv ett svar.");
            break;

        case "match":
            let selects = [...document.querySelectorAll(".match-select")];
            answer = selects.map(s => s.value);
            break;
    }

    sendResult(q.id, answer);
}

// =============================
// SEND RESULT TO PHP
// =============================
function sendResult(exerciseId, answer) {
    fetch("save_quiz.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
            exercise_id: exerciseId,
            answer: answer
        })
    })
    .then(res => res.json())
    .then(d => {
        if (d.status === "success") {
            alert("Svar skickat!");
            window.location.href = "dashboard.html";
        } else {
            alert("Fel: " + d.message);
        }
    });
}
