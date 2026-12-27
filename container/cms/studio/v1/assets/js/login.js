document.querySelectorAll("form").forEach((form) => form.addEventListener("submit", async (event) => {
    event.preventDefault();
    const load = document.querySelector(".ajax_load");
    const answer = document.querySelector(".ajax_response");
    load.style.display = "flex";
    try {
        const response = await fetch(form.action, { method: "POST", body: new FormData(form), headers: { "X-Requested-With": "XMLHttpRequest" } });
        const data = await response.json();
        if (data.redirect) {
            window.location.href = data.redirect;
            return;
        }
        answer.innerHTML = data.message || "";
    } catch {
        answer.textContent = "Não foi possível entrar agora. Tente de novo.";
    }
    load.style.display = "none";
}));

document.querySelector("[data-show-password]")?.addEventListener("click", (event) => {
    const input = document.getElementById("password");
    const show = input.type === "password";
    input.type = show ? "text" : "password";
    event.currentTarget.textContent = show ? "Ocultar" : "Mostrar";
    event.currentTarget.setAttribute("aria-pressed", String(show));
});
