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
        }
        // Escolher na biblioteca descarta o arquivo que estava para ser enviado.
        if (input.type === "hidden") input.closest("[data-picture]")?.querySelectorAll("[data-picture-file]").forEach(function (file) { file.value = ""; });
    });

    /* Banner: avisa quanto da imagem a loja vai cortar no lugar escolhido. A conta é a mesma de Banners::cut. */
    const banner = document.querySelector(".cms-banner[data-measures]");
    if (banner) {
        const measures = JSON.parse(banner.dataset.measures), free = JSON.parse(banner.dataset.free);
        const check = function () {
            const place = banner.elements.place.value;
            banner.querySelectorAll("[data-cut]").forEach(function (note) {
                const mobile = Number(note.dataset.cut), image = note.parentElement.querySelector("[data-picture] img"), [width, height] = measures[place][mobile];
                note.hidden = true;
                if (image.classList.contains("is-empty") || !image.naturalWidth) return;
                const shape = image.naturalWidth / image.naturalHeight, whole = free && place === "home" && !mobile && !banner.elements.show_text.checked;
                const wide = shape / (width / (whole ? Math.max(free[0], Math.min(free[1], 1920 / shape)) : height)), cut = Math.round(100 * (wide > 1 ? 1 - 1 / wide : 1 - wide));
                if (cut <= 4) return;
                note.hidden = false;
                note.textContent = "A loja vai cortar cerca de " + cut + "% desta imagem, " + (wide > 1 ? "nos lados" : "em cima e embaixo") + ". Para aparecer inteira aqui, use " + width + " × " + height + " pixels.";
            });
        };
        banner.addEventListener("change", check);
        banner.querySelectorAll("[data-picture] img").forEach(function (image) { image.addEventListener("load", check); });
        check();
    }
});
