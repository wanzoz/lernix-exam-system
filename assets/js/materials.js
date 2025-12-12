document.addEventListener("DOMContentLoaded", () => {
    loadMaterials();
});

function loadMaterials() {
    fetch("api/get_materials.php")
        .then(res => res.json())
        .then(data => {
            if (data.status !== "success") {
                document.querySelector("#materials-container").innerHTML =
                    "<p class='empty'>Inga material tillgängliga.</p>";
                return;
            }

            renderMaterials(data.materials);
        })
        .catch(err => {
            console.error("Materials error:", err);
            document.querySelector("#materials-container").innerHTML =
                "<p class='empty'>Kunde inte ladda material.</p>";
        });
}

function renderMaterials(list) {
    const container = document.querySelector("#materials-container");
    container.innerHTML = "";

    list.forEach(item => {
        const card = document.createElement("div");
        card.className = "material-card";

        card.innerHTML = `
            <h3>${item.title}</h3>
            <p>${item.description || ""}</p>
            <button onclick="openMaterial('${item.file_url}')">Öppna</button>
        `;

        container.appendChild(card);
    });
}

function openMaterial(url) {
    window.open(url, "_blank");
}
