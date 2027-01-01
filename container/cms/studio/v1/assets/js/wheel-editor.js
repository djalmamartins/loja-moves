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
            // Cor que o lojista não escolheu acompanha as outras.
            Object.entries(answer.look || {}).forEach(function (pair) {
                const code = form.querySelector('[data-wheel-hex="' + pair[0] + '"]');
                if (code && code.value.trim() === "") form.querySelector('[data-wheel-color="' + pair[0] + '"]').value = pair[1];
            });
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
    form.addEventListener("input", function (event) {
        const input = event.target;
        if (input.dataset.wheelColor) form.querySelector('[data-wheel-hex="' + input.dataset.wheelColor + '"]').value = input.value;
        if (input.dataset.wheelHex && /^#[0-9a-f]{6}$/i.test(input.value.trim())) form.querySelector('[data-wheel-color="' + input.dataset.wheelHex + '"]').value = input.value.trim();
        later();
    });
    const plain = document.querySelector("[data-wheel-plain]");
    if (plain) plain.addEventListener("click", function () {
        form.querySelectorAll("[data-wheel-hex]").forEach(function (code) { code.value = ""; });
        later();
    });
    const picture = document.getElementById("roleta-imagem"), clear = document.querySelector("[data-wheel-nopicture]");
    if (picture && clear) {
        clear.addEventListener("click", function () {
            const photo = document.getElementById("roleta-imagem-foto"), file = form.querySelector('[name="image_file"]');
            picture.value = file.value = "";
            photo.removeAttribute("src");
            photo.classList.add("is-empty");
            clear.hidden = true;
            later();
        });
        form.addEventListener("change", function () { clear.hidden = !picture.value && !form.querySelector('[name="image_file"]').value; });
    }
    // Giro de teste: só mexe na prévia. Sai com as mesmas chances das regras.
    const attempt = document.querySelector("[data-wheel-try]");
    if (attempt) attempt.addEventListener("click", function () {
        const page = frame.contentDocument, box = page && page.querySelector("[data-wheel]");
        if (!box) return;
        const at = function (name) { return box.querySelector("[data-wheel-" + name + "]"); };
        const show = function (on) { at("ask").hidden = on; at("result").hidden = !on; };
        const names = box.querySelectorAll(".wheel__rules dt"), slices = box.querySelectorAll("[data-slice]"), disc = box.querySelector(".wheel__disc");
        const chances = Array.from(box.querySelectorAll(".wheel__rules dd")).map(function (item) { return parseFloat(item.textContent.replace(",", ".")) || 1; });
        let point = Math.random() * chances.reduce(function (add, chance) { return add + chance; }, 0), won = 0;
        while (won < chances.length - 1 && (point -= chances[won]) > 0) won++;
        show(false);
        attempt.disabled = true;
        if (disc) {
            disc.classList.remove("is-turning");
            disc.style.setProperty("--turn", "0deg");
            void disc.offsetWidth;
            disc.classList.add("is-turning");
            disc.style.setProperty("--turn", 2160 - Number(slices[won].dataset.angle) + "deg");
        }
        setTimeout(function () {
            attempt.disabled = false;
            if (frame.contentDocument !== page) return;
            const terms = names[won].querySelector("small").textContent, wins = terms !== "Sem desconto.";
            at("said").textContent = wins ? at("said").dataset.text : "";
            at("label").textContent = wins ? names[won].firstChild.textContent : form.elements.lose.value;
            at("terms").textContent = wins ? terms : "";
            at("coupon").textContent = "TESTE";
            at("code").hidden = at("how").hidden = !wins;
            show(true);
        }, disc ? 4400 : 0);
    });
    form.addEventListener("rows:change", later);
    sum();
    refresh();
});
