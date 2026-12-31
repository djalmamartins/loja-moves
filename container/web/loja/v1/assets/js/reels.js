/* Vídeos em pé. Na página, só os que estão à vista carregam e tocam, sem som. O toque abre a tela cheia, com som. */
(() => {
    const $ = (selector, root = document) => root.querySelector(selector);
    const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];
    const calm = matchMedia("(prefers-reduced-motion: reduce)"), wide = matchMedia("(min-width:901px)");
    const frames = $$("[data-reel-frame]");
    if (!frames.length) return;

    /* Na página */
    const near = new Set();
    let stopped = Boolean(navigator.connection?.saveData), open = false;
    const still = () => calm.matches || stopped;
    const rest = (frame) => {
        $("video", frame)?.pause();
        frame.classList.remove("is-playing");
        $("[data-reel-pause]", frame).hidden = true;
    };
    const play = (frame) => {
        let video = $("video", frame);
        if (!video) {
            video = Object.assign(document.createElement("video"), { muted: true, loop: true, playsInline: true, disablePictureInPicture: true, src: frame.dataset.src, tabIndex: -1 });
            video.setAttribute("aria-hidden", "true");
            video.addEventListener("playing", () => { if (video.paused) return; frame.classList.add("is-playing"); $("[data-reel-pause]", frame).hidden = false; });
            // Não carregou: a capa continua no lugar e o vídeo não é pedido de novo.
            video.addEventListener("error", () => { frame.dataset.broken = "1"; rest(frame); video.remove(); });
            $("img", frame).after(video);
        }
        if (video.paused) video.play().catch(() => {});
    };
    const choose = () => {
        const middle = document.documentElement.clientWidth / 2;
        const far = (frame) => { const box = frame.getBoundingClientRect(); return Math.abs(box.left + box.width / 2 - middle); };
        const chosen = open || still() || document.hidden ? [] : [...near].filter((frame) => !frame.dataset.broken).sort((a, b) => far(a) - far(b)).slice(0, wide.matches ? 3 : 1);
        frames.forEach((frame) => (chosen.includes(frame) ? play(frame) : rest(frame)));
    };
    let waiting;
    const soon = () => { clearTimeout(waiting); waiting = setTimeout(choose, 120); };
    const watch = new IntersectionObserver((entries) => {
        entries.forEach((entry) => near[entry.intersectionRatio >= 0.5 ? "add" : "delete"](entry.target));
        soon();
    }, { threshold: 0.5 });
    frames.forEach((frame) => {
        watch.observe(frame);
        $("[data-reel-pause]", frame).addEventListener("click", () => { stopped = true; choose(); $("[data-reel-open]", frame).focus(); });
        $("[data-reel-open]", frame).addEventListener("click", () => show(frame));
    });
    $$("[data-reels],[data-reels-row]").forEach((row) => row.addEventListener("scroll", soon, { passive: true }));
    [calm, wide].forEach((query) => query.addEventListener("change", choose));
    document.addEventListener("visibilitychange", choose);

    $$("[data-reels-row]").forEach((row) => {
        const arrows = $("[data-reels-arrows]", row.closest("section")), buttons = $$("button", arrows);
        const update = () => {
            const end = row.scrollWidth - row.clientWidth;
            arrows.hidden = end <= 4;
            buttons[0].disabled = row.scrollLeft <= 4;
            buttons[1].disabled = row.scrollLeft >= end - 4;
        };
        buttons.forEach((button) => button.addEventListener("click", () => row.scrollBy({ left: Number(button.dataset.step) * row.clientWidth * 0.8, behavior: calm.matches ? "auto" : "smooth" })));
        row.addEventListener("scroll", update, { passive: true });
        new ResizeObserver(update).observe(row);
    });

    /* Tela cheia: um vídeo só, que troca de endereço. Assim o celular mantém o som liberado pelo primeiro toque. */
    const icon = (path) => `<svg aria-hidden="true" viewBox="0 0 24 24">${path}</svg>`;
    const SOUND = icon('<path d="M4 9.5v5h3.5L12 18.5v-13L7.5 9.5z"/><path d="M15.5 9a4 4 0 0 1 0 6M18 6.500a8 8 0 0 1 0 11"/>'), MUTE = icon('<path d="M4 9.5v5h3.5L12 18.5v-13L7.5 9.5z"/><path d="m16 9.500 5 5m0-5-5 5"/>');
    let viewer, list = [], at = 0, opener, sound = true;
    const build = () => {
        viewer = document.createElement("dialog");
        viewer.className = "reels-viewer";
        viewer.setAttribute("aria-label", "Vídeos da loja");
        viewer.innerHTML = `<div class="reels-viewer__stage"><img alt=""><video playsinline></video><button class="reels-viewer__toggle" type="button">${icon('<path fill="currentColor" d="M8 5v14l11-7z"/>')}</button>
            <div class="reels-viewer__bar"><span class="reels-viewer__count" aria-live="polite"></span><button type="button" data-do="sound"></button><button type="button" data-do="close" aria-label="Fechar">${icon('<path d="M6 6l12 12M18 6 6 18"/>')}</button></div>
            <div class="reels-viewer__foot"><p></p><a class="reels-viewer__product" hidden></a><div class="reels-viewer__progress"><i></i></div></div></div>
            <div class="reels-viewer__steps"><button type="button" data-do="previous" aria-label="Vídeo anterior">${icon('<path d="m6 15 6-6 6 6"/>')}</button><button type="button" data-do="next" aria-label="Próximo vídeo">${icon('<path d="m6 9 6 6 6-6"/>')}</button></div>`;
        document.body.append(viewer);
        const video = $("video", viewer), toggle = $(".reels-viewer__toggle", viewer), bar = $(".reels-viewer__progress i", viewer);
        const paint = () => { toggle.setAttribute("aria-label", video.paused ? "Tocar" : "Pausar"); viewer.classList.toggle("is-paused", video.paused); };
        video.addEventListener("playing", () => { viewer.classList.add("is-playing"); paint(); });
        video.addEventListener("pause", () => { if (!video.ended) paint(); });
        video.addEventListener("timeupdate", () => { bar.style.transform = `scaleX(${video.duration ? video.currentTime / video.duration : 0})`; });
        video.addEventListener("ended", () => go(1));
        video.addEventListener("error", () => {
            if (!viewer.open || !video.getAttribute("src")) return;
            viewer.classList.remove("is-playing", "is-paused");
            $(".reels-viewer__foot p", viewer).textContent = "Este vídeo não carregou.";
        });
        toggle.addEventListener("click", () => { if (video.paused) start(); else video.pause(); });
        viewer.addEventListener("click", ({ target }) => {
            const action = target.closest("[data-do]")?.dataset.do;
            if (action === "close" || target === viewer) viewer.close();
            else if (action === "sound") { sound = video.muted; video.muted = !sound; paintSound(); }
            else if (action) go(action === "next" ? 1 : -1);
        });
        viewer.addEventListener("keydown", (event) => {
            const step = { ArrowDown: 1, ArrowRight: 1, ArrowUp: -1, ArrowLeft: -1 }[event.key];
            if (!step) return;
            if (event.cancelable) event.preventDefault();
            go(step);
        });
        // Arrastar para cima passa ao próximo; a roda do mouse também, um vídeo por vez.
        let from = null, wheel = 0;
        viewer.addEventListener("touchstart", ({ touches }) => { from = touches.length === 1 ? [touches[0].clientX, touches[0].clientY] : null; }, { passive: true });
        viewer.addEventListener("touchend", (event) => {
            if (!from) return;
            const x = event.changedTouches[0].clientX - from[0], y = event.changedTouches[0].clientY - from[1];
            from = null;
            if (Math.abs(y) < 50 || Math.abs(y) < Math.abs(x)) return;
            if (event.cancelable) event.preventDefault();
            go(y < 0 ? 1 : -1);
        });
        viewer.addEventListener("wheel", (event) => {
            if (event.cancelable) event.preventDefault();
            if (Math.abs(event.deltaY) < 12 || Date.now() < wheel) return;
            wheel = Date.now() + 700;
            go(event.deltaY > 0 ? 1 : -1);
        }, { passive: false });
        viewer.addEventListener("close", () => {
            video.pause();
            video.removeAttribute("src");
            video.load();
            document.documentElement.classList.remove("is-locked");
            open = false;
            choose();
            opener.focus({ preventScroll: true });
        });
    };
    const paintSound = () => {
        const muted = $("video", viewer).muted, button = $("[data-do=sound]", viewer);
        button.innerHTML = muted ? MUTE : SOUND;
        button.setAttribute("aria-label", muted ? "Ligar o som" : "Desligar o som");
    };
    const start = async () => {
        const video = $("video", viewer), src = video.src;
        try { await video.play(); } catch (error) {
            // O navegador não deixou tocar com som: toca sem, e o botão mostra isso.
            if (error.name !== "NotAllowedError" || video.src !== src || video.muted) { if (video.src === src && video.paused && !video.error) viewer.classList.add("is-paused"); return; }
            video.muted = true;
            paintSound();
            video.play().catch(() => viewer.classList.add("is-paused"));
        }
    };
    const load = (step) => {
        const frame = list[at], video = $("video", viewer), stage = $(".reels-viewer__stage", viewer), product = $(".reels-viewer__product", viewer);
        const link = $("[data-reel-product]", frame.closest("[data-reel-item]"));
        viewer.classList.remove("is-playing", "is-paused");
        $("img", stage).src = $("img", frame).src;
        // O nome do produto já está no cartão dele.
        $(".reels-viewer__foot p", viewer).textContent = link?.textContent.includes(frame.dataset.title) ? "" : frame.dataset.title;
        $(".reels-viewer__count", viewer).textContent = list.length > 1 ? `${at + 1} de ${list.length}` : "";
        $(".reels-viewer__steps", viewer).hidden = list.length < 2;
        $(".reels-viewer__progress i", viewer).style.transform = "";
        product.hidden = !link;
        product.replaceChildren();
        if (link) {
            product.href = link.href;
            product.append(...[...link.children].map((child) => child.cloneNode(true)), Object.assign(document.createElement("em"), { textContent: "Ver produto" }));
        }
        stage.classList.remove("is-next", "is-previous");
        if (step) { void stage.offsetWidth; stage.classList.add(step > 0 ? "is-next" : "is-previous"); }
        video.loop = list.length < 2;
        video.muted = !sound;
        video.src = frame.dataset.src;
        paintSound();
        start();
    };
    const go = (step) => {
        if (list.length < 2) return;
        at = (at + step + list.length) % list.length;
        load(step);
    };
    const show = (frame) => {
        // Na prévia do painel, o clique escolhe a seção.
        if (window.frameElement) return;
        if (!viewer) build();
        list = $$("[data-reel-frame]", frame.closest("section"));
        at = list.indexOf(frame);
        opener = $("[data-reel-open]", frame);
        open = true;
        choose();
        document.documentElement.classList.add("is-locked");
        viewer.showModal();
        load(0);
    };
})();
