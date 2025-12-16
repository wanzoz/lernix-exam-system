document.addEventListener("DOMContentLoaded", loadMaterials);

function loadMaterials() {
    fetch("api/get_materials.php")
        .then(res => res.json())
        .then(data => {
            const container = document.getElementById("materials-container");
            container.innerHTML = "";

            if (data.status === "not_logged_in") {
                window.location.href = "index.html";
                return;
            }

            if (!data.materials || data.materials.length === 0) {
                container.innerHTML = "<p>No materials available.</p>";
                return;
            }

            data.materials.forEach(mat => {
                const card = document.createElement("div");
                card.className = "material-card";
                card.innerHTML = `
                    <i class="fas fa-book"></i>
                    <h4>${mat.title}</h4>
                    <p>${mat.content.substring(0, 100)}...</p>
                `;

                card.addEventListener("click", () => {
                    window.location.href = "api/view_material.php?id=" + mat.id;
                });

                container.appendChild(card);
            });
        })
        .catch(err => {
            console.error("Material load error:", err);
            document.getElementById("materials-container").innerHTML =
                "<p>Failed to load materials.</p>";
        });
}
