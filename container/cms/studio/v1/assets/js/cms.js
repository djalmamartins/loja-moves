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
                if (image.classList.contains("is-empty") || !image.naturalWidth || (place === "home" && "staged" in banner.dataset)) return;
                const shape = image.naturalWidth / image.naturalHeight, whole = free && place === "home" && !mobile && !banner.elements.show_text.checked;
                const wide = shape / (width / (whole ? Math.max(free[0], Math.min(free[1], 1920 / shape)) : height)), cut = Math.round(100 * (wide > 1 ? 1 - 1 / wide : 1 - wide));
                if (cut <= 4) return;
                note.hidden = false;
                note.textContent = "A loja vai cortar cerca de " + cut + "% desta imagem, " + (wide > 1 ? "nos lados" : "em cima e embaixo") + ". Para aparecer inteira aqui, use " + width + " × " + height + " pixels.";
            });
        };
        /* Ponto de foco: um clique na foto marca; as setas do teclado ajustam. Guarda "x y" em %. */
        banner.querySelectorAll("[data-focus-for]").forEach(function (input) {
            const image = document.getElementById(input.dataset.focusFor), pad = document.createElement("button");
            pad.type = "button";
            pad.className = "cms-focus";
            pad.innerHTML = "<i></i>";
            image.after(pad);
            const spot = function () { return input.value ? input.value.split(" ").map(Number) : [50, 50]; };
            const paint = function () {
                // A foto aparece inteira dentro da moldura: a marca conta só a parte com foto.
                const home = banner.elements.place.value === "home", size = Math.min(image.clientWidth / image.naturalWidth, image.clientHeight / image.naturalHeight) || 0, at = spot();
                pad.hidden = !home || !size || image.classList.contains("is-empty");
                pad.style.width = image.naturalWidth * size + "px";
                pad.style.height = image.naturalHeight * size + "px";
                pad.style.left = image.offsetLeft + (image.clientWidth - image.naturalWidth * size) / 2 + "px";
                pad.style.top = image.offsetTop + (image.clientHeight - image.naturalHeight * size) / 2 + "px";
                pad.firstChild.style.left = at[0] + "%";
                pad.firstChild.style.top = at[1] + "%";
                pad.classList.toggle("is-set", input.value !== "");
                pad.setAttribute("aria-label", "Ponto que não pode ser cortado: " + at[0] + "% da largura, " + at[1] + "% da altura. Use as setas para ajustar.");
            };
            const mark = function (x, y) {
                input.value = [x, y].map(function (value) { return Math.max(0, Math.min(100, Math.round(value))); }).join(" ");
                paint();
            };
            pad.addEventListener("click", function (event) {
                if (!event.detail) return;
                const box = pad.getBoundingClientRect();
                mark(100 * (event.clientX - box.left) / box.width, 100 * (event.clientY - box.top) / box.height);
            });
            pad.addEventListener("keydown", function (event) {
                const step = { ArrowLeft: [-2, 0], ArrowRight: [2, 0], ArrowUp: [0, -2], ArrowDown: [0, 2] }[event.key];
                if (!step) return;
                event.preventDefault();
                mark(spot()[0] + step[0], spot()[1] + step[1]);
            });
            let source = image.src;
            image.addEventListener("load", function () { if (image.src !== source) { source = image.src; input.value = ""; } paint(); });
            banner.addEventListener("change", paint);
            new ResizeObserver(paint).observe(image);
        });
        banner.addEventListener("change", check);
        banner.querySelectorAll("[data-picture] img").forEach(function (image) { image.addEventListener("load", check); });
        check();
    }
});
