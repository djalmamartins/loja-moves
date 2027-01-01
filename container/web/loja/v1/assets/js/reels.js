/* Vídeos em pé. Na página, só os que estão à vista carregam e tocam, sem som. O toque abre a tela cheia, com som. */
(() => {
    const $ = (selector, root = document) => root.querySelector(selector);
    const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];
    const calm = matchMedia("(prefers-reduced-motion: reduce)"), wide = matchMedia("(min-width:901px)");
    const frames = $$("[data-reel-frame]");
    if (!frames.length) return;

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
    $$("[data-reel-open-theme]").forEach((button) => button.addEventListener("click", () => show($(`[data-reel-theme="${button.dataset.reelOpenTheme}"] [data-reel-frame]`, button.closest("section")), button)));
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
    let viewer, theme = "", list = [], at = 0, opener, sound = true;
    const build = () => {
        viewer = document.createElement("dialog");
        viewer.className = "reels-viewer";
        viewer.setAttribute("aria-label", "Vídeos da loja");
        viewer.innerHTML = `<div class="reels-viewer__stage"><img alt=""><video playsinline loop></video><button class="reels-viewer__toggle" type="button">${icon('<path fill="currentColor" d="M8 5v14l11-7z"/>')}</button>
            <div class="reels-viewer__bar"><span class="reels-viewer__count" aria-live="polite"></span><button type="button" data-do="sound"></button><button type="button" data-do="close" aria-label="Fechar">${icon('<path d="M6 6l12 12M18 6 6 18"/>')}</button></div>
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
        list = $$("[data-reel-frame]", group ?? frame.closest("section")).filter((one) => group || !one.closest("[data-reel-theme]"));
        at = list.indexOf(frame);
        opener = button ?? $("[data-reel-open]", frame);
        open = true;
        choose();
        document.documentElement.classList.add("is-locked");
        viewer.showModal();
        load(0);
    };
})();
