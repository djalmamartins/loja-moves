/* Layout Moda praia: pontos dos carrosséis, fileira de vídeos e volta ao topo. As setas das vitrines são de loja.js. */
(() => {
    const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];
    const calm = matchMedia("(prefers-reduced-motion: reduce)").matches, behavior = calm ? "auto" : "smooth";

    $$(".praia-row .grid--row").forEach((row) => {
        const dots = document.createElement("div");
        dots.className = "praia-dots";
        row.parentElement.append(dots);
        const mark = () => {
            const end = row.scrollWidth - row.clientWidth, last = dots.children.length - 1;
            const here = end > 0 ? Math.round((row.scrollLeft / end) * last) : 0;
            [...dots.children].forEach((dot, i) => (i === here ? dot.setAttribute("aria-current", "true") : dot.removeAttribute("aria-current")));
        };
        const build = () => {
            // Os poucos pixels de sobra do arredondamento não são uma página.
            const pages = row.scrollWidth - row.clientWidth > 4 ? Math.ceil((row.scrollWidth - 4) / row.clientWidth) : 0;
            dots.hidden = pages < 2;
            if (dots.children.length !== pages) {
                dots.replaceChildren(...Array.from({ length: pages }, (_, i) => {
                    const dot = document.createElement("button");
                    dot.type = "button";
                    dot.setAttribute("aria-label", `Parte ${i + 1} de ${pages}`);
                    dot.addEventListener("click", () => row.scrollTo({ left: ((row.scrollWidth - row.clientWidth) * i) / (pages - 1), behavior }));
                    return dot;
                }));
            }
            mark();
        };
        row.addEventListener("scroll", mark, { passive: true });
        new ResizeObserver(build).observe(row);
    });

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
