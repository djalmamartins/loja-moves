/* Layout Moda praia: cabeçalho sobre a foto, busca, fileira de vídeos e volta ao topo. As setas das vitrines são de loja.js. */
(() => {
    const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];
    const calm = matchMedia("(prefers-reduced-motion: reduce)").matches, behavior = calm ? "auto" : "smooth";

    /* Cabeçalho: transparente sobre a foto do topo; ao rolar, vira uma barra de uma linha na cor da loja. As posições são do CSS: aqui cada peça desliza de onde está para onde vai. */
    const header = document.querySelector(".site-header:has(.praia-bar)"), search = document.querySelector("#busca"), opener = document.querySelector("[data-search]"), menu = document.querySelector("#menu");
    if (header) {
        const bar = header.querySelector(".praia-bar"), pieces = $$(".menu-button,.site-logo,.site-header__actions>*,.menu>*", bar);
        // O logo é medido pela imagem que aparece, porque no celular o link é maior que ela.
        const place = (piece) => { const box = (piece.querySelector(".site-logo__light") ?? piece).getBoundingClientRect(); return { x: box.left, y: box.top + box.height / 2, width: box.width }; };
        const early = "cubic-bezier(.2,.75,.25,1)", late = "cubic-bezier(.7,0,.25,1)", lasts = (easing) => ({ duration: 480, easing });
        let slides = [];
        const slim = (on) => {
            // Medido com o movimento em curso: se a pessoa volta no meio, cada peça parte de onde está.
            const from = pieces.map(place), height = bar.offsetHeight * new DOMMatrix(getComputedStyle(bar, "::before").transform).d;
            slides.forEach((slide) => slide.cancel());
            header.classList.toggle("is-slim", on);
            if (calm) return;
            // Na ida o logo sai da frente antes de o menu subir; na volta o menu desce antes de o logo chegar.
            slides = pieces.flatMap((piece, i) => {
                const to = place(piece), x = from[i].x - to.x, y = from[i].y - to.y;
                if (!from[i].width || !to.width) return [];
                if (piece === opener && Math.abs(x) > 60) return piece.animate({ opacity: [0, 0, 1] }, lasts("ease"));
                if (piece.matches(".site-logo")) return piece.animate({ transformOrigin: ["0 50%", "0 50%"], transform: [`translate(${x}px,${y}px) scale(${from[i].width / to.width})`, "none"] }, lasts(on ? early : late));
                return [piece.animate({ translate: [`${x}px 0`, "0 0"] }, lasts(early)), piece.animate({ transform: [`translateY(${y}px)`, "none"] }, lasts(on ? late : early))];
            });
            slides.push(bar.animate({ transform: [`scaleY(${height / bar.offsetHeight})`, "none"] }, { ...lasts(on ? late : early), pseudoElement: "::before" }));
        };
        const paint = () => {
            if (!header.classList.contains("is-over")) return;
            // Dois pontos, um para ir e outro para voltar: parado perto da troca, o cabeçalho não fica indo e vindo.
            const now = header.classList.contains("is-slim"), next = scrollY > (now ? 40 : 90);
            header.classList.toggle("is-solid", next || !search.hidden || Boolean(menu?.classList.contains("is-open")));
            if (next !== now) slim(next);
        };
        header.classList.add("is-live");
        opener.setAttribute("role", "button");
        opener.setAttribute("aria-controls", "busca");
        const toggle = (open) => { search.hidden = !open; opener.setAttribute("aria-expanded", String(open)); paint(); if (open) search.elements.q.focus(); };
        toggle(false);
        opener.addEventListener("click", (event) => { event.preventDefault(); toggle(search.hidden); });
        opener.addEventListener("keydown", (event) => { if (event.key === " ") { event.preventDefault(); toggle(search.hidden); } });
        search.addEventListener("keydown", (event) => { if (event.key === "Escape") { toggle(false); opener.focus(); } });
        if (menu) new MutationObserver(paint).observe(menu, { attributes: true, attributeFilter: ["class"] });
        addEventListener("scroll", paint, { passive: true });
    }

    $$("[data-reels]").forEach((row) => {
        const reels = $$(".praia-reel", row), arrows = $$("[data-reel]", row.closest("section"));
        let current = Math.floor(reels.length / 2), timer;
        const place = (index, how) => {
            current = Math.max(0, Math.min(reels.length - 1, index));
            // Poucos vídeos, que cabem na tela: ficam no centro, do mesmo tamanho e sem setas.
            const few = reels.length * 304 + 32 <= row.clientWidth || reels.length === 1;
            row.classList.toggle("is-few", few);
            reels.forEach((reel, i) => reel.classList.toggle("is-center", few || i === current));
            arrows.forEach((arrow) => { arrow.hidden = few; arrow.disabled = Number(arrow.dataset.reel) < 0 ? current === 0 : current === reels.length - 1; });
            if (few) return;
            // Pela medida final: a largura ainda está mudando enquanto a fileira anda.
            const style = getComputedStyle(row);
            row.scrollTo({ left: current * (parseFloat(style.getPropertyValue("--reel")) + parseFloat(style.columnGap)), behavior: how });
        };
        arrows.forEach((arrow) => arrow.addEventListener("click", () => place(current + Number(arrow.dataset.reel), behavior)));
        // Ao parar de arrastar, o vídeo mais perto do meio vira o maior.
        row.addEventListener("scroll", () => {
            clearTimeout(timer);
            timer = setTimeout(() => {
                const middle = row.scrollLeft + row.clientWidth / 2, far = (reel) => Math.abs(reel.offsetLeft + reel.offsetWidth / 2 - middle);
                const near = reels.reduce((best, reel, i) => (far(reel) < far(reels[best]) ? i : best), 0);
                if (near !== current) place(near, behavior);
            }, 140);
        }, { passive: true });
        new ResizeObserver(() => place(current, "auto")).observe(row);
    });

    const top = document.querySelector("[data-top]");
    addEventListener("scroll", () => { top.hidden = scrollY < 600; }, { passive: true });
    top.addEventListener("click", () => scrollTo({ top: 0, behavior }));
})();
