/* Menu do topo sempre em uma linha no computador. Vai dentro da página, logo depois do cabeçalho, para não aparecer quebrado antes do ajuste.
   Se os itens cabem, nada muda. Se não cabem, primeiro apertam os espaços, depois a letra diminui um pouco; em último caso, ficam atrás do botão de menu. */
(() => {
    const header = document.querySelector(".site-header"), menu = document.querySelector("nav.menu,.mega .menu"), button = document.querySelector(".menu-button");
    if (!header || !menu || !button) return;
    const wide = matchMedia("(min-width:901px)"), mega = Boolean(menu.closest(".mega")), GAP = 12, FONT = 13;
    const items = [...menu.querySelectorAll(":scope>a,:scope>.menu__item,.mega__twin>*")];
    const close = () => { menu.classList.remove("is-open"); button.setAttribute("aria-expanded", "false"); };
    const fit = () => {
        const folded = header.classList.contains("is-folded");
        header.classList.remove("is-folded");
        menu.classList.remove("is-tight");
        menu.style.columnGap = "";
        let fold = false;
        if (wide.matches) {
            const shown = items.filter((item) => item.offsetWidth), style = getComputedStyle(menu), natural = parseFloat(style.columnGap) || 0;
            const room = menu.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
            const spare = () => (room - shown.reduce((sum, item) => sum + item.getBoundingClientRect().width, 0)) / Math.max(1, shown.length - 1);
            let gap = spare();
            if (gap < natural - .1) {
                let font = parseFloat(getComputedStyle(shown[0].querySelector("a,.menu__label") ?? shown[0]).fontSize);
                menu.classList.add("is-tight");
                menu.style.setProperty("--menu-font", `${font}px`);
                while (gap < GAP && font > FONT) {
                    font = Math.max(FONT, font - .5);
                    menu.style.setProperty("--menu-font", `${font}px`);
                    gap = spare();
                }
                const full = gap < GAP;
                // O menu grande já tem o botão Todas as categorias: se nem apertado couber, fica como era.
                fold = full && !mega;
                if (full) menu.classList.remove("is-tight");
                else menu.style.columnGap = `${Math.max(GAP, Math.min(natural, Math.floor(gap * 10) / 10 - .1))}px`;
            }
        }
        header.classList.toggle("is-folded", fold);
        // O painel começa na mesma linha do cabeçalho.
        if (fold) menu.style.setProperty("--menu-edge", `${button.closest(".wrap").getBoundingClientRect().left - header.getBoundingClientRect().left}px`);
        if (folded && !fold) close();
    };
    fit();
    let width = header.clientWidth;
    new ResizeObserver(() => { if (header.clientWidth !== width) { width = header.clientWidth; fit(); } }).observe(header);
    wide.addEventListener("change", fit);
    document.fonts?.ready.then(fit);
    // O logo só tem largura depois de carregar, e divide a linha com o menu.
    header.querySelectorAll(".site-logo img").forEach((img) => { if (!img.complete) img.addEventListener("load", fit, { once: true }); });
    // Um layout que muda o cabeçalho ao rolar avisa por aqui.
    header.addEventListener("menu:fit", fit);
    const open = () => header.classList.contains("is-folded") && menu.classList.contains("is-open");
    document.addEventListener("click", (event) => { if (open() && !event.target.closest("nav.menu,.menu-button")) close(); });
    document.addEventListener("keydown", (event) => { if (event.key === "Escape" && open()) { close(); button.focus(); } });
})();
