// Editor da roleta e da campanha de e-mail: prévia com o desenho da loja, avisos e, na roleta, a soma das chances.
document.addEventListener("DOMContentLoaded", function () {
    const form = document.querySelector("[data-wheel-editor]");
    if (!form) return;
    const total = document.querySelector("[data-wheel-total]");
    const frame = document.querySelector("[data-wheel-preview]");
    const notes = document.querySelector("[data-wheel-notes]");
    const list = document.querySelector("[data-wheel-list]");
    let timer = 0, turn = 0;

    const number = function (text) { return Math.round((parseFloat(text.trim().replace(",", ".")) || 0) * 100); };
    const sum = function () {
        if (!total) return;
        const all = Array.from(form.querySelectorAll("[data-prize-chance]")).reduce(function (add, input) { return add + number(input.value); }, 0);
        total.textContent = "Soma das chances: " + (all / 100).toLocaleString("pt-BR") + "%";
        total.classList.toggle("is-bad", all !== 10000);
    };
    const line = function (text, bad) {
        const item = document.createElement("li");
        item.textContent = text.charAt(0).toUpperCase() + text.slice(1);
        item.classList.toggle("is-bad", bad);
        return item;
    };
    const refresh = function () {
        const mine = ++turn, data = new FormData(form);
        data.set("action", "preview");
        data.delete("image_file");
        fetch(form.getAttribute("action"), {method: "POST", body: data, headers: {"X-Requested-With": "XMLHttpRequest", Accept: "application/json"}}).then(function (response) { return response.json(); }).then(function (answer) {
            if (mine !== turn || !answer.html) return;
            frame.srcdoc = answer.html;
            list.replaceChildren(...answer.problems.map(function (text) { return line(text, true); }), ...answer.warnings.map(function (text) { return line(text, false); }));
            notes.hidden = !list.children.length;
        }).catch(function () {});
    };
    const later = function () { sum(); clearTimeout(timer); timer = setTimeout(refresh, 500); };
    // A prévia mostra o quadro inteiro, sem barra de rolagem própria.
    frame.addEventListener("load", function () {
        const page = frame.contentDocument;
        if (page && page.body) frame.style.height = page.body.scrollHeight + 2 + "px";
    });
    form.addEventListener("input", later);
    form.addEventListener("rows:change", later);
    sum();
    refresh();
});
