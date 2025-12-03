async function registerUser() {
    let email = document.querySelector("#email").value;
    let password = document.querySelector("#password").value;

    let res = await fetch("/api/register.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ email, password })
    });

    let data = await res.json();
    console.log(data);
}
async function loginUser() {
    let email = document.querySelector("#email").value;
    let password = document.querySelector("#password").value;

    let res = await fetch("/api/login.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ email, password })
    });

    let data = await res.json();
    
    if(data.success){
        localStorage.setItem("user_id", data.user_id);
        window.location.href = "/dashboard/dashboard.html";
    }
}
async function loadUser() {
    let res = await fetch("/api/get_progress.php");
    let data = await res.json();

    if(data.success){
        console.log("Logged in user:", data.user);
    } else {
        window.location.href = "/index.html";
    }
}
