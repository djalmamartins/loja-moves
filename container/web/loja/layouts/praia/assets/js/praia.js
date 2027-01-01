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
            header.dispatchEvent(new Event("menu:fit"));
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

        /* Arte do topo clara atrás do menu: as letras passam a escuras. Mede a faixa do cabeçalho na própria foto, quando ela carrega. */
        const arts = header.classList.contains("is-over") ? $$(".hero__slide--whole") : [];
        const measure = (slide) => {
            const img = slide.querySelector("img");
            if (!img?.complete || !img.naturalWidth) return;
            const canvas = document.createElement("canvas"), width = canvas.width = 64, height = canvas.height = 10, pen = canvas.getContext("2d");
            try {
                pen.drawImage(img, img.naturalWidth * .18, 0, img.naturalWidth * .64, img.naturalHeight * .15, 0, 0, width, height);
                const data = pen.getImageData(0, 0, width, height).data, light = [];
                for (let i = 0; i < data.length; i += 4) light.push((.2126 * data[i] + .7152 * data[i + 1] + .0722 * data[i + 2]) / 255);
                light.sort((a, b) => a - b);
                // Clara quase por inteiro: um céu com folhas ou cabelo na frente continua com letra branca.
                slide.classList.toggle("hero__slide--bright", light[Math.floor(light.length * .1)] > .6);
            } catch { slide.classList.add("hero__slide--unread"); /* Foto de outro endereço não pode ser medida: letra branca, com o alto da foto escurecido. */ }
        };
        // Na troca há dois banners à vista: vale o que está chegando, e a cor muda junto com ele.
        const ink = () => header.classList.toggle("is-bright", Boolean($$(".hero__slide").find((slide) => (slide.matches(".is-carousel *") ? slide.matches(".is-current") : !slide.hidden))?.classList.contains("hero__slide--bright")));
        arts.forEach((slide) => {
            const check = () => { measure(slide); ink(); };
            slide.querySelector("img")?.addEventListener("load", check);
            check();
        });
        if (arts.length) $$(".hero__slide").forEach((slide) => new MutationObserver(ink).observe(slide, { attributes: true, attributeFilter: ["class"] }));
    }

    const top = document.querySelector("[data-top]");
    addEventListener("scroll", () => { top.hidden = scrollY < 600; }, { passive: true });
    top.addEventListener("click", () => scrollTo({ top: 0, behavior }));
})();
