/* Layout Moda praia: cabeçalho sobre a foto, busca, fileira de vídeos e volta ao topo. As setas das vitrines são de loja.js. */
(() => {
    const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];
    const calm = matchMedia("(prefers-reduced-motion: reduce)").matches, behavior = calm ? "auto" : "smooth";

    /* Cabeçalho: transparente sobre a foto do topo e branco ao rolar ou com o menu ou a busca abertos. */
    const header = document.querySelector(".site-header:has(.praia-bar)"), search = document.querySelector("#busca"), opener = document.querySelector("[data-search]"), menu = document.querySelector("#menu");
    if (header) {
        const paint = () => header.classList.toggle("is-solid", header.getBoundingClientRect().top <= 0 && scrollY > 40 || !search.hidden || Boolean(menu?.classList.contains("is-open")));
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
            reels.forEach((reel, i) => reel.classList.toggle("is-center", i === current));
            arrows.forEach((arrow) => { arrow.hidden = reels.length < 2; arrow.disabled = Number(arrow.dataset.reel) < 0 ? current === 0 : current === reels.length - 1; });
            const reel = reels[current];
            row.scrollTo({ left: reel.offsetLeft + reel.offsetWidth / 2 - row.clientWidth / 2, behavior: how });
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

    /* Os vídeos da loja tocam sem som enquanto estão à vista. Um toque pausa ou volta a tocar. */
    const clips = $$(".praia-reel video"), stopped = new Set(calm ? clips : []);
    const watch = new IntersectionObserver((entries) => entries.forEach(({ target, isIntersecting }) => {
        if (isIntersecting && !stopped.has(target)) target.play().catch(() => {}); else target.pause();
    }), { threshold: 0.4 });
    clips.forEach((clip) => watch.observe(clip));
    $$("[data-clip]").forEach((button) => button.addEventListener("click", () => {
        const clip = button.previousElementSibling;
        if (clip.paused) { stopped.delete(clip); clip.play().catch(() => {}); } else { stopped.add(clip); clip.pause(); }
    }));

    const top = document.querySelector("[data-top]");
    addEventListener("scroll", () => { top.hidden = scrollY < 600; }, { passive: true });
    top.addEventListener("click", () => scrollTo({ top: 0, behavior }));
})();
