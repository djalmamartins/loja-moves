// Telas de conteúdo do site: listas reordenáveis, imagens com prévia, menus e aparência.
document.addEventListener("DOMContentLoaded", function () {
    let next = Date.now();

    // Quem escuta a página (o editor da página inicial) sabe que a lista mudou.
    const changed = function (list) { list.dispatchEvent(new CustomEvent("rows:change", {bubbles: true})); };
    const refresh = function (list) {
        const limit = Number(list.dataset.limit || 0);
        const add = list.parentElement.querySelector(":scope > [data-row-add]");
        if (add && limit) add.disabled = list.children.length >= limit;
        Array.from(list.children).forEach(function (row, index, rows) {
            row.querySelectorAll("[data-row-move]").forEach(function (button) {
                if (button.closest("[data-row]") !== row) return;
                button.disabled = button.dataset.rowMove === "up" ? index === 0 : index === rows.length - 1;
            });
        });
    };
    document.querySelectorAll("[data-rows]").forEach(refresh);
    document.addEventListener("rows:refresh", function (event) { event.target.querySelectorAll("[data-rows]").forEach(refresh); refresh(event.target); });

    document.addEventListener("click", function (event) {
        const move = event.target.closest("[data-row-move]");
        const remove = event.target.closest("[data-row-remove]");
        const add = event.target.closest("[data-row-add]");
        if (move) {
            const row = move.closest("[data-row]");
            const up = move.dataset.rowMove === "up";
            const other = up ? row.previousElementSibling : row.nextElementSibling;
            if (!other) return;
            up ? other.before(row) : other.after(row);
            refresh(row.parentElement);
            changed(row.parentElement);
            (move.disabled ? row.querySelector("[data-row-move]:not(:disabled)") : move)?.focus();
            row.scrollIntoView({block: "nearest"});
        } else if (remove) {
            const row = remove.closest("[data-row]");
            const list = row.parentElement;
            const neighbour = row.nextElementSibling || row.previousElementSibling;
            row.remove();
            refresh(list);
            changed(list);
            (neighbour?.querySelector("input:not([type=hidden]),select") || list.parentElement.querySelector(":scope > [data-row-add]"))?.focus();
        } else if (add) {
            const template = add.previousElementSibling;
            const list = template.previousElementSibling;
            const holder = document.createElement("template");
            holder.innerHTML = template.innerHTML.replaceAll(add.dataset.rowAdd || "__i__", String(next++));
            list.append(holder.content);
            refresh(list);
            changed(list);
            list.lastElementChild.querySelector("input:not([type=hidden]):not([type=file]),select")?.focus();
        }
    });

    document.addEventListener("change", function (event) {
        const input = event.target;
        if (input.matches("[data-block-switch]")) input.closest("[data-row]").classList.toggle("is-off", !input.checked);
        if (input.matches("[data-menu-mode]")) document.querySelector("[data-menu-custom]").hidden = input.value !== "custom";
        if (input.matches("[data-picture-file]") && input.files[0]) {
            const image = input.closest("[data-picture]").querySelector("img");
            image.src = URL.createObjectURL(input.files[0]);
            image.classList.remove("is-empty");
            document.querySelectorAll('[data-brand-preview="' + image.dataset.brand + '"]').forEach(function (preview) { preview.src = image.src; });
        }
        // Escolher na biblioteca descarta o arquivo que estava para ser enviado.
        if (input.type === "hidden") input.closest("[data-picture]")?.querySelectorAll("[data-picture-file]").forEach(function (file) { file.value = ""; });
    });

    const form = document.querySelector("[data-appearance]");
    if (!form) return;
    const preview = form.querySelector(".cms-preview");
    const light = function (hex) {
        const [r, g, b] = [1, 3, 5].map(function (at) {
            const value = parseInt(hex.slice(at, at + 2), 16) / 255;
            return value <= 0.03928 ? value / 12.92 : Math.pow((value + 0.055) / 1.055, 2.4);
        });
        return 0.2126 * r + 0.7152 * g + 0.0722 * b;
    };
    const onWhite = function (hex) { return 1.05 / (light(hex) + 0.05); };
    const paint = function () {
        const value = function (name) { return form.querySelector('[data-hex="' + name + '"]').value; };
        [["primary", "--p", "--op"], ["accent", "--a", "--oa"], ["footer", "--f", null]].forEach(function ([name, variable, text]) {
            if (!/^#[0-9a-f]{6}$/i.test(value(name))) return;
            preview.style.setProperty(variable, value(name));
            if (text) preview.style.setProperty(text, onWhite(value(name)) >= 4.5 ? "#ffffff" : "#141218");
        });
        preview.style.setProperty("--r", form.querySelector("[data-radius]").value + "px");
        if (/^#[0-9a-f]{6}$/i.test(value("primary"))) form.querySelector("[data-contrast]").hidden = onWhite(value("primary")) >= 3;
    };
    form.addEventListener("input", function (event) {
        const input = event.target;
        if (input.dataset.color) form.querySelector('[data-hex="' + input.dataset.color + '"]').value = input.value;
        if (input.dataset.hex && /^#[0-9a-f]{6}$/i.test(input.value)) form.querySelector('[data-color="' + input.dataset.hex + '"]').value = input.value;
        paint();
    });
    paint();
});
