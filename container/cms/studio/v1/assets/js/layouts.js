/* Loja virtual > Layouts: prévia de um layout com os produtos da loja. Os links navegam dentro da prévia. */
(function () {
    "use strict";
    /* Na lista, um layout sem capa aparece em miniatura, com a própria loja. */
    document.querySelectorAll(".layout-card__cover iframe").forEach(function (mini) {
        new ResizeObserver(function () { mini.style.transform = "scale(" + mini.parentNode.clientWidth / 1360 + ")"; }).observe(mini.parentNode);
    });

    /* Busca e grupos da lista. A busca ignora acentos e vale para o nome, os ramos e o grupo. */
    const search = document.querySelector("[data-layout-search]");
    if (search) {
        // Sem acento e no singular, para ração achar rações.
        const plain = function (text) { return text.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase().split(/[^a-z0-9]+/).filter(Boolean).map(function (word) { return word.length > 3 ? word.replace(/oes$/, "ao").replace(/s$/, "") : word; }); };
        const cards = Array.from(document.querySelectorAll("[data-layout-card]")), sections = Array.from(document.querySelectorAll("[data-layout-section]")), groups = Array.from(document.querySelectorAll("[data-layout-group]"));
        let group = "";
        const filter = function () {
            const words = plain(search.value);
            cards.forEach(function (card) { const text = plain(card.dataset.layoutCard); card.hidden = !words.every(function (word) { return text.some(function (other) { return other.startsWith(word); }); }); });
            sections.forEach(function (section) { section.hidden = (group !== "" && section.id !== group) || !section.querySelector("[data-layout-card]:not([hidden])"); });
            document.querySelector("[data-layout-none]").hidden = sections.some(function (section) { return !section.hidden; });
        };
        search.addEventListener("input", function () {
            // Quem escreve procura em todos os ramos.
            if (group !== "") { group = ""; groups.forEach(function (button) { button.setAttribute("aria-pressed", String(button.dataset.layoutGroup === "")); }); }
            filter();
        });
        groups.forEach(function (button) { button.addEventListener("click", function () { group = button.dataset.layoutGroup; search.value = ""; groups.forEach(function (other) { other.setAttribute("aria-pressed", String(other === button)); }); filter(); }); });
    }

    const holder = document.querySelector("[data-layout-stage]");
    if (!holder) return;
    const stage = holder.querySelector(".home-stage__view"), frame = stage.querySelector("iframe"), root = document.createElement("a");
    root.href = holder.dataset.layoutStage.replace(/\/painel\/site\/layouts\/previa\/.*/, "");
    const base = root.pathname.replace(/\/$/, "");
    const pages = Array.from(holder.querySelectorAll("[data-layout-page]")), devices = Array.from(holder.querySelectorAll("[data-layout-device]"));
    let width = matchMedia("(max-width:1024px)").matches ? 390 : 1360;

    const press = function (buttons, test) { buttons.forEach(function (button) { button.setAttribute("aria-pressed", String(test(button))); }); };
    const fit = function () {
        const scale = Math.min(1, stage.clientWidth / width);
        frame.style.width = width + "px";
        frame.style.height = stage.clientHeight / scale + "px";
        frame.style.transform = "scale(" + scale + ")";
        frame.style.left = Math.max(0, (stage.clientWidth - width * scale) / 2) + "px";
        press(devices, function (button) { return Number(button.dataset.layoutDevice) === width; });
    };
    const kind = function (path) { return path.split("/")[1] || ""; };
    const go = function (path) {
        frame.src = holder.dataset.layoutStage + "?pagina=" + encodeURIComponent(path);
        const list = ["categoria", "loja", "ofertas"], here = kind(path.split("?")[0]);
        press(pages, function (button) { const page = kind(button.dataset.layoutPage); return page === here || (list.includes(page) && list.includes(here)); });
    };
    frame.addEventListener("load", function () {
        const page = frame.contentDocument;
        if (!page) return;
        page.addEventListener("click", function (event) {
            const link = event.target.closest("a[href]");
            if (!link || link.getAttribute("href").startsWith("#")) return;
            event.preventDefault();
            if (link.origin !== location.origin) return;
            const path = link.pathname.slice(base.length) || "/";
            if (/^\/($|loja$|ofertas$|carrinho$|categoria\/|produto\/)/.test(path)) go(path + link.search);
        }, true);
        page.addEventListener("submit", function (event) {
            event.preventDefault();
            event.stopPropagation();
            // A busca é o único formulário que só lê.
            if (event.target.method === "get") go("/loja?" + new URLSearchParams(new FormData(event.target)));
        }, true);
    });
    pages.forEach(function (button) { button.addEventListener("click", function () { go(button.dataset.layoutPage); }); });
    devices.forEach(function (button) { button.addEventListener("click", function () { width = Number(button.dataset.layoutDevice); fit(); }); });
    new ResizeObserver(fit).observe(stage);
    fit();
    go("/");
})();
