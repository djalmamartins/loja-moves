/* Vídeos em pé. Na página, só os que estão à vista carregam e tocam, sem som. O toque abre a tela cheia, também no mudo. */
(() => {
    const $ = (selector, root = document) => root.querySelector(selector);
    const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];
    const calm = matchMedia("(prefers-reduced-motion: reduce)"), wide = matchMedia("(min-width:901px)");
    // Com dois vídeos, cada um aparece dos dois lados do outro: o carrossel precisa de uma cópia de cada.
    $$("[data-reels-show]").forEach((show) => {
        const items = $$("[data-reel-item]", show);
        if (items.length === 2) items.forEach((item) => { const copy = item.cloneNode(true); copy.dataset.copy = ""; item.parentElement.append(copy); });
    });
    const frames = $$("[data-reel-frame]");
    const icon = (path) => `<svg aria-hidden="true" viewBox="0 0 24 24">${path}</svg>`;
    const SOUND = icon('<path d="M4 9.5v5h3.5L12 18.5v-13L7.5 9.5z"/><path d="M15.5 9a4 4 0 0 1 0 6M18 6.500a8 8 0 0 1 0 11"/>'), MUTE = icon('<path d="M4 9.5v5h3.5L12 18.5v-13L7.5 9.5z"/><path d="m16 9.500 5 5m0-5-5 5"/>');
    const PAUSE = icon('<path d="M7 5h4v14H7zM13 5h4v14h-4z"/>'), PLAY = icon('<path d="M8 5v14l11-7z"/>');

    /* Números, só com a opção ligada: um vídeo aberto por mais de 2 segundos e cada toque num produto. */
    const seen = new Set();
    const tell = (frame, product) => {
        if (!frame.dataset.reelNumber || window.frameElement) return;
        const data = new FormData();
        data.set("reel", frame.dataset.reelNumber);
        if (product) data.set("product", product);
        navigator.sendBeacon(`${document.body.dataset.base}/reels/numeros`, data);
    };
    frames.forEach((frame) => $("[data-reel-product]", frame.closest("[data-reel-item]"))?.addEventListener("click", () => tell(frame, frame.dataset.reelMain)));

    /* Na página. Tudo começa no mudo; o som liberado vale só para aquele vídeo, enquanto ele toca. */
    const near = new Set();
    let allowed = !calm.matches && !navigator.connection?.saveData, open = false, loud = null;
    const paintFrame = (frame, on) => {
        const pause = $("[data-reel-pause]", frame), sound = $("[data-reel-sound]", frame), playing = frame.classList.contains("is-playing");
        pause.hidden = !on;
        pause.innerHTML = allowed ? PAUSE : PLAY;
        pause.setAttribute("aria-label", allowed ? "Pausar os vídeos" : "Tocar os vídeos");
        sound.hidden = !on || !playing || "silent" in frame.dataset;
        sound.innerHTML = loud === frame ? SOUND : MUTE;
        sound.setAttribute("aria-label", loud === frame ? "Desligar o som" : "Ligar o som");
    };
    const rest = (frame) => {
        const video = $("video", frame);
        if (video) { video.pause(); video.muted = true; }
        if (loud === frame) loud = null;
        frame.classList.remove("is-playing");
    };
    const play = (frame) => {
        let video = $("video", frame);
        if (!video) {
            video = Object.assign(document.createElement("video"), { muted: true, loop: true, playsInline: true, disablePictureInPicture: true, src: frame.dataset.src, tabIndex: -1 });
            video.setAttribute("aria-hidden", "true");
            video.addEventListener("playing", () => { if (video.paused) return; frame.classList.add("is-playing"); paintFrame(frame, true); });
            // Não carregou: a capa continua no lugar e o vídeo não é pedido de novo.
            video.addEventListener("error", () => { frame.dataset.broken = "1"; rest(frame); paintFrame(frame, false); video.remove(); });
            $("img", frame).after(video);
        }
        if (video.paused) video.play().catch(() => {});
    };
    const choose = () => {
        const middle = document.documentElement.clientWidth / 2;
        const far = (frame) => { const box = frame.getBoundingClientRect(); return Math.abs(box.left + box.width / 2 - middle); };
        // No carrossel só o do centro toca; na página de vídeos, os mais perto do meio.
        const turn = (frame) => { const item = frame.closest("[data-reels-show] [data-reel-item]"); return !frame.dataset.broken && (!item || item.classList.contains("is-active")); };
        const chosen = open || document.hidden ? [] : [...near].filter(turn).sort((a, b) => far(a) - far(b)).slice(0, wide.matches ? 3 : 1);
        frames.forEach((frame) => {
            const on = chosen.includes(frame);
            if (on && allowed) play(frame); else rest(frame);
            paintFrame(frame, on);
        });
    };
    let waiting;
    const soon = () => { clearTimeout(waiting); waiting = setTimeout(choose, 120); };
    const watch = new IntersectionObserver((entries) => {
        entries.forEach((entry) => near[entry.intersectionRatio >= 0.5 ? "add" : "delete"](entry.target));
        soon();
    }, { threshold: 0.5 });
    frames.forEach((frame) => {
        watch.observe(frame);
        $("[data-reel-pause]", frame).addEventListener("click", () => { allowed = !allowed; choose(); });
        $("[data-reel-sound]", frame).addEventListener("click", () => {
            loud = loud === frame ? null : frame;
            frames.forEach((one) => { const video = $("video", one); if (video) video.muted = one !== loud; if (one.classList.contains("is-playing")) paintFrame(one, true); });
        });
        $("[data-reel-open]", frame).addEventListener("click", () => show(frame));
    });
    $$("[data-reel-open-theme]").forEach((button) => button.addEventListener("click", () => show($(`[data-reel-theme="${button.dataset.reelOpenTheme}"] [data-reel-frame]`, button.closest("section")), button)));
    calm.addEventListener("change", () => { allowed = !calm.matches; choose(); });
    wide.addEventListener("change", choose);
    document.addEventListener("visibilitychange", choose);

    /* Carrossel: a posição é um número que anda sem fim. Cada vídeo fica à distância dele até ela, dando a volta. */
    $$("[data-reels-show]").forEach((root) => {
        const stage = $(".reels-show__stage", root), items = $$("[data-reel-item]", stage), total = items.length, real = items.filter((item) => !("copy" in item.dataset)).length;
        const arrows = $$("[data-step]", root), dots = $("[data-dots]", root), now = $("[data-now]", root), SMALL = 0.86;
        const players = items.map((item) => $("[data-player]", item));
        const pace = Number(root.dataset.pace) || 0;
        const turn = (value, size) => ((value % size) + size) % size;
        let at = 0, place = 0, goal = 0, width = 0, step = 1, moving = 0, held = null, dragged = false, auto = pace > 0 && real > 1, over = false, seenNow = false, spent = 0;
        const paint = () => items.forEach((item, i) => {
            let away = turn(i - place, total);
            if (away > total / 2) away -= total;
            const size = Math.abs(away), close = Math.min(size, 1);
            // Quem dá a volta some de um lado e aparece do outro.
            const clear = total < 2 ? 1 : Math.max(0, Math.min(1, (total / 2 - size) * 2));
            item.style.transform = `translateX(${away * step + Math.sign(away) * close * width * (1 - SMALL) / 2}px)`;
            item.style.opacity = clear;
            item.style.visibility = clear ? "" : "hidden";
            item.style.zIndex = size < 0.5 ? 1 : 0;
            item.style.setProperty("--size", 1 - (1 - SMALL) * close);
        });
        const measure = () => {
            width = items[0].offsetWidth;
            step = width * SMALL + parseFloat(getComputedStyle(stage).columnGap);
            paint();
        };
        const mark = () => {
            items.forEach((item, i) => {
                const on = i === at;
                item.classList.toggle("is-active", on);
                $$("button,a", item).forEach((target) => { target.tabIndex = on ? 0 : -1; });
                // Vídeo do YouTube ou do Vimeo que saiu do centro para de tocar.
                const other = $(".reel > iframe", item);
                if (!on && other) other.replaceWith(players[i]);
            });
            $$("button", dots).forEach((dot, i) => dot.toggleAttribute("aria-current", i === at % real));
            spent = 0;
            soon();
        };
        const settle = (target, said = true) => {
            cancelAnimationFrame(moving);
            const from = place, start = performance.now(), length = calm.matches ? 0 : 420;
            goal = target;
            at = turn(target, total);
            mark();
            if (said) now.textContent = `Vídeo ${(at % real) + 1} de ${real}`;
            const walk = (time) => {
                const part = length ? Math.min(1, Math.max(0, (time - start) / length)) : 1;
                place = from + (target - from) * (1 - (1 - part) ** 3);
                paint();
                if (part < 1) moving = requestAnimationFrame(walk); else { place = goal = at; paint(); }
            };
            walk(start);
        };
        const pass = (by, said) => settle(goal + by, said);
        // Pelo lado mais curto.
        const visit = (index) => { let by = turn(index - at, total); if (by > total / 2) by -= total; settle(goal + by); };
        root.classList.add("is-on");
        if (real > 1) {
            arrows.forEach((arrow) => { arrow.hidden = false; arrow.addEventListener("click", () => pass(Number(arrow.dataset.step))); });
            dots.hidden = false;
            dots.append(...Array.from({ length: real }, (_, i) => { const dot = document.createElement("button"); dot.type = "button"; dot.setAttribute("aria-label", `Ir para o vídeo ${i + 1}`); dot.addEventListener("click", () => visit(i)); return dot; }));
            root.addEventListener("keydown", (event) => {
                const by = { ArrowRight: 1, ArrowLeft: -1 }[event.key];
                if (!by || event.target.closest("iframe")) return;
                event.preventDefault();
                const inside = event.target.closest("[data-reel-item]");
                pass(by);
                // O foco acompanha o vídeo que foi para o centro.
                if (inside) $(".reel button", items[at])?.focus({ preventScroll: true });
            });
            stage.addEventListener("pointerdown", (event) => {
                dragged = false;
                if (event.button || !event.isPrimary) return;
                cancelAnimationFrame(moving);
                held = { x: event.clientX, place, id: event.pointerId };
            });
            stage.addEventListener("pointermove", (event) => {
                if (event.pointerId !== held?.id) return;
                const moved = event.clientX - held.x;
                if (!dragged && Math.abs(moved) < 8) return;
                if (!dragged) { dragged = true; stage.setPointerCapture(held.id); root.classList.add("is-held"); }
                place = held.place - moved / step;
                paint();
            });
            const drop = (event) => {
                if (event.pointerId !== held?.id) return;
                const begin = Math.round(held.place), way = place - held.place;
                held = null;
                root.classList.remove("is-held");
                // Um arraste curto já passa um vídeo; um longo passa quantos andou. Um toque só termina o que estava andando.
                if (dragged && event.type === "pointerup" && Math.abs(way) > 0.12) settle(begin + Math.sign(way) * Math.max(1, Math.round(Math.abs(way))));
                else if (place !== at) settle(goal, false);
            };
            ["pointerup", "pointercancel"].forEach((name) => stage.addEventListener(name, drop));
            stage.addEventListener("dragstart", (event) => event.preventDefault());
            // Antes de qualquer outro clique: o que foi arraste não abre nada, e o vídeo do lado vem para o centro.
            stage.addEventListener("click", (event) => {
                const index = items.indexOf(event.target.closest("[data-reel-item]"));
                const aside = index >= 0 && index !== at && !event.target.closest("[data-reel-product]");
                if (!dragged && !aside) return;
                event.preventDefault();
                event.stopPropagation();
                if (!dragged) visit(index);
                dragged = false;
            }, true);
            let wheel = 0;
            stage.addEventListener("wheel", (event) => {
                if (Math.abs(event.deltaX) <= Math.abs(event.deltaY)) return;
                event.preventDefault();
                if (Math.abs(event.deltaX) < 12 || Date.now() < wheel) return;
                wheel = Date.now() + 600;
                auto = false;
                pass(Math.sign(event.deltaX));
            }, { passive: false });
        }
        // O navegador rola a área ao focar um link do lado; ela não rola.
        stage.addEventListener("scroll", () => { stage.scrollLeft = 0; });
        new ResizeObserver(measure).observe(stage);
        measure();
        mark();
        if (!auto) return;
        /* Passar sozinho: para de vez quando a pessoa mexe, e espera enquanto o mouse está em cima. */
        ["pointerdown", "keydown", "focusin"].forEach((name) => root.addEventListener(name, () => { auto = false; }, true));
        root.addEventListener("pointerenter", ({ pointerType }) => { over = pointerType === "mouse"; });
        root.addEventListener("pointerleave", () => { over = false; });
        new IntersectionObserver(([entry]) => { seenNow = entry.intersectionRatio >= 0.5; }, { threshold: 0.5 }).observe(stage);
        const clock = setInterval(() => {
            if (!auto) { clearInterval(clock); return; }
            if (!seenNow || over || open || !allowed || calm.matches || document.hidden || window.frameElement) return;
            spent += 0.2;
            const video = $("video", items[at]);
            if (spent >= pace || (spent > 1 && video?.duration && video.duration - video.currentTime < 0.35)) pass(1, false);
        }, 200);
    });

    /* Tela cheia: um vídeo só, que troca de endereço. Assim o celular mantém o som que a pessoa liberou. */
    let viewer, theme = "", list = [], at = 0, opener, sound = false;
    const build = () => {
        viewer = document.createElement("dialog");
        viewer.className = "reels-viewer";
        viewer.setAttribute("aria-label", "Vídeos da loja");
        viewer.innerHTML = `<div class="reels-viewer__stage"><img alt=""><video playsinline loop></video><button class="reels-viewer__toggle" type="button">${icon('<path fill="currentColor" d="M8 5v14l11-7z"/>')}</button>
            <div class="reels-viewer__bar"><span class="reels-viewer__count" aria-live="polite"></span><button class="reels-viewer__sound" type="button" data-do="sound"></button><button type="button" data-do="close" aria-label="Fechar">${icon('<path d="M6 6l12 12M18 6 6 18"/>')}</button></div>
            <div class="reels-viewer__foot"><p></p><a class="reels-viewer__product" hidden></a><button class="reels-viewer__more" type="button" hidden></button><div class="reels-viewer__progress"><i></i></div></div>
            <form class="reels-buy" hidden></form></div>
            <div class="reels-viewer__steps"><button type="button" data-do="previous" aria-label="Vídeo anterior">${icon('<path d="m6 15 6-6 6 6"/>')}</button><button type="button" data-do="next" aria-label="Próximo vídeo">${icon('<path d="m6 9 6 6 6-6"/>')}</button></div>`;
        document.body.append(viewer);
        const video = $("video", viewer), toggle = $(".reels-viewer__toggle", viewer), bar = $(".reels-viewer__progress i", viewer);
        const paint = () => { toggle.setAttribute("aria-label", video.paused ? "Tocar" : "Pausar"); viewer.classList.toggle("is-paused", video.paused); };
        video.addEventListener("playing", () => { viewer.classList.add("is-playing"); paint(); });
        video.addEventListener("pause", () => { paint(); });
        video.addEventListener("timeupdate", () => { if (viewer.open && video.currentTime > 2 && !seen.has(list[at].dataset.src)) { seen.add(list[at].dataset.src); tell(list[at]); } bar.style.transform = `scaleX(${video.duration ? video.currentTime / video.duration : 0})`; });
        video.addEventListener("error", () => {
            if (!viewer.open || !video.getAttribute("src")) return;
            viewer.classList.remove("is-playing", "is-paused");
            $(".reels-viewer__foot p", viewer).textContent = "Este vídeo não carregou.";
        });
        toggle.addEventListener("click", () => { if (video.paused) start(); else video.pause(); });
        viewer.addEventListener("click", ({ target }) => {
            const action = target.closest("[data-do]")?.dataset.do;
            const link = target.closest(".reels-viewer__product");
            if (link && list[at].dataset.buy) return;
            if (action === "close-buy") leaveBuy();
            else if (action === "close" || target === viewer) viewer.close();
            else if (action === "sound") { sound = video.muted; video.muted = !sound; paintSound(); }
            else if (action) go(action === "next" ? 1 : -1);
        });
        $(".reels-viewer__product", viewer).addEventListener("click", (event) => {
            tell(list[at], list[at].dataset.reelMain);
            if (!list[at].dataset.buy) return;
            event.preventDefault();
            trigger = event.currentTarget;
            openBuy(list[at].dataset.buy, event.currentTarget.href);
        });
        $(".reels-viewer__more", viewer).addEventListener("click", (event) => { trigger = event.currentTarget; openList(); });
        $(".reels-buy", viewer).addEventListener("submit", buy);
        // Esc fecha primeiro a compra, depois o vídeo.
        viewer.addEventListener("cancel", (event) => { if (!$(".reels-buy", viewer).hidden) { event.preventDefault(); leaveBuy(); } });
        viewer.addEventListener("keydown", (event) => {
            if (event.target.closest(".reels-buy")) return;
            const step = { ArrowDown: 1, ArrowRight: 1, ArrowUp: -1, ArrowLeft: -1 }[event.key];
            if (!step) return;
            event.preventDefault();
            go(step);
        });
        // Arrastar para cima passa ao próximo; a roda do mouse também, um vídeo por vez.
        let from = null, wheel = 0;
        viewer.addEventListener("touchstart", ({ touches, target }) => { from = touches.length === 1 && !target.closest(".reels-buy") ? [touches[0].clientX, touches[0].clientY] : null; }, { passive: true });
        viewer.addEventListener("touchend", (event) => {
            if (!from) return;
            const x = event.changedTouches[0].clientX - from[0], y = event.changedTouches[0].clientY - from[1];
            from = null;
            if (Math.abs(y) < 50 || Math.abs(y) < Math.abs(x)) return;
            go(y < 0 ? 1 : -1);
        });
        viewer.addEventListener("wheel", (event) => {
            if (event.target.closest(".reels-buy")) return;
            event.preventDefault();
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
        button.hidden = "silent" in list[at].dataset;
        button.classList.toggle("is-muted", muted);
        button.innerHTML = muted ? `${MUTE}Ligar o som` : SOUND;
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
        $("img", stage).src = $("img", frame).currentSrc || $("img", frame).src;
        // O nome do produto já está no cartão dele.
        $(".reels-viewer__foot p", viewer).textContent = link?.textContent.includes(frame.dataset.title) ? "" : frame.dataset.title;
        $(".reels-viewer__count", viewer).textContent = [theme, list.length > 1 ? `${at + 1} de ${list.length}` : ""].filter(Boolean).join(", ");
        $(".reels-viewer__steps", viewer).hidden = list.length < 2;
        $(".reels-viewer__progress i", viewer).style.transform = "";
        closeBuy(false);
        product.hidden = !link;
        product.replaceChildren();
        if (link) {
            product.href = link.href;
            product.append(...[...link.children].map((child) => child.cloneNode(true)), Object.assign(document.createElement("em"), { textContent: frame.dataset.buy ? "Comprar" : "Ver produto" }));
        }
        const more = $(".reels-viewer__more", viewer), many = products();
        more.hidden = many.length < 2;
        more.textContent = `Ver os ${many.length} produtos do vídeo`;
        stage.classList.remove("is-next", "is-previous");
        if (step) { void stage.offsetWidth; stage.classList.add(step > 0 ? "is-next" : "is-previous"); }
        video.muted = !sound;
        video.src = frame.dataset.src;
        paintSound();
        start();
    };
    /* Compra: as opções vêm do servidor na hora, com o preço e o estoque de agora. */
    const make = (tag, props = {}, ...children) => { const element = Object.assign(document.createElement(tag), props); element.append(...children); return element; };
    const cart = `${document.body.dataset.base}/carrinho`;
    const products = () => JSON.parse(list[at].dataset.products || "[]");
    const closer = (label) => {
        const button = make("button", { type: "button", innerHTML: icon('<path d="M6 6l12 12M18 6 6 18"/>') });
        button.dataset.do = "close-buy";
        button.setAttribute("aria-label", label);
        return button;
    };
    // De onde a folha foi aberta, e se ela volta para a lista de produtos.
    let asked = 0, trigger = null, listed = false;
    const closeBuy = (focus = true) => {
        const sheet = $(".reels-buy", viewer);
        asked++;
        if (sheet.hidden) return;
        sheet.hidden = true;
        listed = false;
        if (focus) trigger.focus();
    };
    const leaveBuy = () => { if (listed) openList(); else closeBuy(); };
    const openList = () => {
        const sheet = $(".reels-buy", viewer);
        asked++;
        listed = false;
        sheet.onchange = null;
        sheet.replaceChildren(make("header", {}, make("b", { textContent: "Produtos do vídeo" }), closer("Voltar ao vídeo")), make("ul", {}, ...products().map((product) => {
            const row = make("a", { href: product.url }, product.image ? make("img", { src: product.image, alt: "", width: 56, height: 56 }) : "", make("span", {}, product.name, product.price ? make("b", { textContent: product.price }) : ""), make("em", { textContent: product.buy ? "Comprar" : "Ver" }));
            row.addEventListener("click", (event) => {
                tell(list[at], product.id);
                if (!product.buy) return;
                event.preventDefault();
                openBuy(product.buy, product.url, true);
            });
            return make("li", {}, row);
        })));
        sheet.hidden = false;
        sheet.scrollTop = 0;
        $("header button", sheet).focus();
    };
    const openBuy = async (address, page, fromList = false) => {
        const sheet = $(".reels-buy", viewer), mine = ++asked;
        let data;
        try { data = await (await fetch(address)).json(); } catch { /* a página do produto resolve */ }
        if (mine !== asked || !viewer.open) return;
        if (!data?.variants) { location.href = page; return; }
        const start = data.variants.find((variant) => variant.id === data.chosen);
        const price = make("b"), stock = make("p", { className: "reels-buy__stock" }), add = make("button", { className: "reels-buy__add" }), id = make("input", { type: "hidden", name: "variant_id" });
        stock.setAttribute("role", "status");
        const fields = data.choices.map(({ name, values }) => make("fieldset", {}, make("legend", { textContent: name }), ...values.map((value) => make("label", {}, Object.assign(make("input", { type: "radio", name: `op[${name}]`, value }), { checked: start.options[name] === value }), make("span", { textContent: value })))));
        const close = closer(fromList ? "Voltar aos produtos" : "Voltar ao vídeo");
        listed = fromList;
        const paint = () => {
            const options = Object.fromEntries(data.choices.map(({ name }) => [name, sheet.elements[`op[${name}]`].value ?? ""]));
            const fits = (variant, wanted) => Object.entries(wanted).every(([name, value]) => variant.options[name] === value);
            const variant = data.variants.find((one) => fits(one, options)), left = variant?.available ?? 0;
            $$("input[type=radio]", sheet).forEach((input) => input.parentElement.classList.toggle("is-out", !data.variants.some((one) => one.available > 0 && fits(one, { ...options, [input.name.slice(3, -1)]: input.value }))));
            id.value = variant?.id ?? "";
            price.textContent = variant?.price ?? "";
            add.disabled = left < 1;
            add.textContent = left ? "Colocar no carrinho" : "Esgotado";
            stock.textContent = !variant ? "Essa combinação não existe. Escolha outra." : left > 0 && left <= 3 ? (left === 1 ? "Última unidade." : `Últimas ${left} unidades.`) : "";
        };
        sheet.replaceChildren(make("header", {}, make("a", { href: data.url, textContent: data.name }), price, close), ...fields, stock, add, id, make("input", { type: "hidden", name: "csrf", value: data.csrf }), make("input", { type: "hidden", name: "quantity", value: data.quantity }));
        sheet.onchange = paint;
        sheet.hidden = false;
        paint();
        close.focus();
    };
    const buy = async (event) => {
        event.preventDefault();
        const sheet = event.currentTarget, add = $(".reels-buy__add", sheet), note = $(".reels-buy__stock", sheet), mine = asked;
        if (add.disabled) return;
        add.disabled = true;
        try {
            const data = await (await fetch(`${cart}/adicionar`, { method: "POST", body: new FormData(sheet), headers: { "X-Requested-With": "XMLHttpRequest" } })).json();
            if (data.added) {
                $$("[data-cart-count]").forEach((badge) => { badge.textContent = data.count; badge.hidden = false; });
                if (data.event) document.dispatchEvent(new CustomEvent("loja:evento", { detail: data.event }));
                if (mine === asked) { note.replaceChildren("Está no carrinho. ", make("a", { href: cart, textContent: "Ver carrinho" })); add.textContent = "Colocar mais um"; }
            } else if (mine === asked) note.textContent = data.message || "Não foi possível colocar no carrinho.";
        } catch { if (mine === asked) note.textContent = "Sem resposta da loja. Confira sua conexão e tente de novo."; }
        add.disabled = false;
    };
    const go = (step) => {
        if (list.length < 2) return;
        at = (at + step + list.length) % list.length;
        load(step);
    };
    const show = (frame, button) => {
        // Na prévia do painel, o clique escolhe a seção.
        if (window.frameElement) return;
        if (!viewer) build();
        // O mesmo vídeo está na fileira e na bolinha: cada uma anda só nos seus.
        const group = frame.closest("[data-reel-theme]");
        theme = group?.dataset.name ?? "";
        list = $$("[data-reel-frame]", group ?? frame.closest("section")).filter((one) => (group || !one.closest("[data-reel-theme]")) && !one.closest("[data-copy]"));
        at = Math.max(0, list.findIndex((one) => one.dataset.src === frame.dataset.src));
        // Sempre abre no mudo. O som liberado segue de um vídeo ao outro até fechar.
        sound = false;
        opener = button ?? $("[data-reel-open]", frame);
        open = true;
        choose();
        document.documentElement.classList.add("is-locked");
        viewer.showModal();
        load(0);
    };
})();
