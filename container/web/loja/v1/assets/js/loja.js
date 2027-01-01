(() => {
    const $ = (selector, root = document) => root.querySelector(selector);
    const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];
    const base = document.body.dataset.base;
    const money = (cents) => (cents / 100).toLocaleString("pt-BR", { style: "currency", currency: "BRL" });
    const OFFLINE = "Sem resposta da loja. Confira sua conexão e tente de novo.";

    /* Máscaras: só formatam; quem valida é o servidor. */
    const cut = (digits, sizes, marks) => {
        let out = "", at = 0;
        sizes.forEach((size, i) => {
            const part = digits.slice(at, at + size);
            if (part) out += (i ? marks[i - 1] : "") + part;
            at += size;
        });
        return out;
    };
    const masks = {
        cep: (d) => cut(d, [5, 3], ["-"]),
        phone: (d) => { const n = d.slice(0, 11); return n.length < 3 ? n : `(${n.slice(0, 2)}) ` + cut(n.slice(2), [n.length > 10 ? 5 : 4, 4], ["-"]); },
        // O CNPJ novo pode ter letras, menos nos dois últimos.
        document: (d) => (d.length > 11 || /[A-Z]/.test(d) ? cut(d, [2, 3, 3, 4, 2], [".", ".", "/", "-"]) : cut(d, [3, 3, 3, 2], [".", ".", "-"])),
    };
    $$("[data-mask]").forEach((input) => {
        const apply = () => { const kind = input.dataset.mask; input.value = masks[kind](kind === "document" ? input.value.toUpperCase().replace(/[^0-9A-Z]/g, "") : input.value.replace(/\D/g, "")); };
        input.addEventListener("input", apply);
        apply();
    });

    let timer;
    const toast = (text, link, products = [], goals = "") => {
        const box = $(".toast");
        box.replaceChildren(document.createTextNode(text));
        if (link) {
            const a = document.createElement("a");
            a.href = link[0];
            a.textContent = link[1];
            box.append(a);
        }
        // A barra de metas vem pronta do servidor, a mesma do carrinho.
        if (goals) box.append(document.createRange().createContextualFragment(goals));
        if (products.length) {
            const list = document.createElement("ul");
            products.forEach((product) => {
                const item = document.createElement("li"), a = document.createElement("a"), name = document.createElement("strong"), price = document.createElement("small");
                a.href = product.url;
                name.textContent = product.name;
                price.textContent = product.price;
                if (product.image) {
                    const photo = Object.assign(new Image(56, 56), { alt: "" });
                    photo.dataset.photo = "";
                    photo.src = product.image;
                    a.append(photo);
                }
                a.append(name, price);
                item.append(a);
                list.append(item);
            });
            box.append(Object.assign(document.createElement("p"), { textContent: "Combina com:" }), list);
        }
        box.hidden = false;
        clearTimeout(timer);
        timer = setTimeout(() => { box.hidden = true; }, 7000);
    };

    const send = async (form) => {
        const response = await fetch(form.action, { method: "POST", body: new FormData(form), headers: { "X-Requested-With": "XMLHttpRequest" } });
        return response.json();
    };

    const showErrors = (form, errors = {}) => {
        $$("[aria-invalid]", form).forEach((input) => input.removeAttribute("aria-invalid"));
        $$("[id^=erro-]", form).forEach((note) => { note.textContent = errors[note.id.slice(5)] || ""; });
        const names = Object.keys(errors);
        names.forEach((name) => form.elements[name]?.setAttribute?.("aria-invalid", "true"));
        const first = names.length && ($(`[name="${names[0]}"]`, form) || $(`#erro-${names[0]}`, form));
        if (first) {
            first.scrollIntoView({ block: "center" });
            first.focus?.({ preventScroll: true });
        }
        return names.length;
    };

    /* Formulários de ação: todos respondem JSON com redirect, reload, errors, message ou success. */
    $$("form[data-ajax]").forEach((form) => form.addEventListener("submit", async (event) => {
        event.preventDefault();
        if (form.dataset.busy) return;
        const button = $("button:not([type=button])", form), note = $("[data-form-error]", form);
        form.dataset.busy = "1";
        button?.classList.add("is-busy");
        if (note) note.textContent = "";
        let leaving = false;
        try {
            const data = await send(form);
            leaving = Boolean(data.redirect || data.reload);
            if (data.redirect) location.href = data.redirect;
            else if (data.reload) location.reload();
            else if (data.errors) { showErrors(form, data.errors); if (note) note.textContent = "Confira os campos marcados."; }
            else if (data.added) {
                $$("[data-cart-count]").forEach((badge) => { badge.textContent = data.count; badge.hidden = false; });
                if (data.event) document.dispatchEvent(new CustomEvent("loja:evento", { detail: data.event }));
                toast("Está no carrinho.", [`${base}/carrinho`, "Ver carrinho"], data.suggestions, data.goals);
            } else if (data.message) {
                showErrors(form);
                if (note) note.textContent = data.message; else toast(data.message);
                if ("reloadOnError" in form.dataset) setTimeout(() => location.reload(), 1800);
            } else if (data.success) {
                if ("reset" in form.dataset) form.reset();
                toast(data.success);
            }
        } catch {
            if (note) note.textContent = OFFLINE; else toast(OFFLINE);
        }
        if (!leaving) {
            delete form.dataset.busy;
            button?.classList.remove("is-busy");
        }
    }));
    document.addEventListener("input", ({ target }) => {
        target.removeAttribute("aria-invalid");
        const note = target.name && document.getElementById(`erro-${target.name}`);
        if (note) note.textContent = "";
    });
    $$("[data-autosubmit]").forEach((input) => input.addEventListener("change", () => input.form.requestSubmit()));

    const menuButton = $(".menu-button");
    const menu = $("#menu"), mega = $(".mega");
    menuButton?.addEventListener("click", () => {
        const open = menu.classList.toggle("is-open");
        menuButton.setAttribute("aria-expanded", String(open));
        // O menu grande cobre a página no celular: começa onde o cabeçalho termina e trava a rolagem de trás.
        if (!mega) return;
        mega.style.setProperty("--mega-top", `${Math.max(0, menuButton.closest("header").getBoundingClientRect().bottom)}px`);
        document.documentElement.classList.toggle("is-locked", open);
    });

    /* Menu grande. No computador, um painel com uma categoria por vez; no celular, sanfona. */
    if (mega) {
        const wide = matchMedia("(min-width:901px)"), toggle = $(".mega__toggle", mega), tabs = $$("button.mega__tab", mega);
        const set = (button, open) => {
            button.setAttribute("aria-expanded", String(open));
            document.getElementById(button.getAttribute("aria-controls")).classList.toggle("is-open", open);
        };
        const isOpen = (button) => button.getAttribute("aria-expanded") === "true";
        const choose = (chosen) => tabs.forEach((tab) => set(tab, tab === chosen));
        const openPanel = (open) => {
            if (!toggle || isOpen(toggle) === open) return;
            set(toggle, open);
            mega.classList.toggle("is-wide-open", open);
            if (open) choose(tabs.find((tab) => "current" in tab.dataset) || tabs[0]);
        };
        const closePhone = () => { if (menu.classList.contains("is-open")) menuButton?.click(); };
        toggle?.addEventListener("click", () => openPanel(!isOpen(toggle)));
        let waiting;
        tabs.forEach((tab, index) => {
            tab.addEventListener("click", () => { if (wide.matches) choose(tab); else { const open = !isOpen(tab); choose(open ? tab : null); if (open) tab.scrollIntoView({ block: "nearest" }); } });
            // A espera evita trocar de categoria quando o mouse só passa por cima a caminho das colunas.
            tab.addEventListener("pointerenter", (event) => { if (wide.matches && event.pointerType === "mouse") waiting = setTimeout(() => choose(tab), 150); });
            tab.addEventListener("pointerleave", () => clearTimeout(waiting));
            tab.addEventListener("keydown", (event) => {
                const step = { ArrowRight: 1, ArrowLeft: -1 }[event.key];
                if (!step || !wide.matches) return;
                event.preventDefault();
                const next = tabs[(index + step + tabs.length) % tabs.length];
                choose(next);
                next.focus();
            });
        });
        $$(".mega__column button", mega).forEach((button) => button.addEventListener("click", () => set(button, !isOpen(button))));
        document.addEventListener("click", (event) => { if (!event.target.closest(".mega__toggle,.mega__panel")) openPanel(false); });
        document.addEventListener("keydown", (event) => {
            if (event.key !== "Escape") return;
            if (toggle && isOpen(toggle)) { openPanel(false); toggle.focus(); } else if (menu.classList.contains("is-open")) { closePhone(); menuButton.focus(); }
        });
        mega.addEventListener("focusout", (event) => { if (wide.matches && event.relatedTarget && !event.relatedTarget.closest(".mega__toggle,.mega__panel")) openPanel(false); });
        // Virar o aparelho ou mudar a janela troca de modo: começa fechado.
        wide.addEventListener("change", () => { openPanel(false); closePhone(); choose(null); });
    }

    /* Submenus: abrem ao passar o mouse, pelo CSS, e pelo botão no toque e no teclado. */
    const submenus = $$(".menu__item");
    const openSubmenu = (chosen) => submenus.forEach((item) => {
        item.classList.toggle("is-open", item === chosen);
        $("button", item).setAttribute("aria-expanded", String(item === chosen));
    });
    submenus.forEach((item) => {
        // Perto da borda direita, a lista abre para o outro lado.
        const place = () => { item.classList.remove("is-end"); item.classList.toggle("is-end", $(".menu__sub", item).getBoundingClientRect().right > document.documentElement.clientWidth); };
        item.addEventListener("pointerenter", place);
        $("button", item).addEventListener("click", () => { openSubmenu(item.classList.contains("is-open") ? null : item); place(); });
    });
    if (submenus.length) {
        document.addEventListener("click", (event) => { if (!event.target.closest(".menu__item")) openSubmenu(null); });
        document.addEventListener("keydown", (event) => {
            const open = $(".menu__item.is-open");
            if (event.key !== "Escape" || !open) return;
            openSubmenu(null);
            $("button", open).focus();
        });
        $(".menu").addEventListener("focusout", (event) => { if (event.relatedTarget && !event.relatedTarget.closest(".menu__item.is-open")) openSubmenu(null); });
    }

    /* Destaques: um banner some enquanto o outro aparece. data-auto traz os segundos de cada um, escolhidos no painel; sem ele, só troca à mão. */
    const hero = $("[data-carousel]"), slides = hero ? $$(".hero__slide,[data-slide]", hero) : [];
    /* Altura do topo. Sem escolha no painel, manda a maior arte que já traz texto, que não pode ser cortada. Com data-stage, quem manda é o CSS, pela tela.
       Nos dois casos todos os banners ficam iguais, para a página não subir e descer na troca. */
    const words = (slide) => $$(".hero__text", slide), photos = (slide) => $$("img", slide);
    // Banner só de imagem costuma trazer frase na própria arte.
    const art = (slide) => !words(slide).length && photos(slide).length > 0;
    /* A foto desfocada, para pôr por cima ou por trás dela. Sai de uma cópia pequena: custa pouco até em celular simples. */
    const blurred = (name, width, height, draw) => {
        const box = Object.assign(document.createElement("span"), { className: name }), canvas = document.createElement("canvas");
        canvas.width = 96;
        canvas.height = Math.max(1, Math.round(96 * height / width));
        draw(canvas.getContext("2d"), canvas.width, canvas.height);
        box.append(canvas);
        return box;
    };
    /* Fundo da arte que não cobre o espaço todo (inteira, ou começando abaixo do menu): ela mesma no lugar dela, com as bordas esticadas até o fim. A borda nítida se dissolve nele, sem emenda. */
    const BLEED = 40;
    const backdrop = (slide) => {
        const img = photos(slide)[0];
        $(".hero__back", slide)?.remove();
        if (!img) return;
        img.style.maskImage = "";
        const framed = slide.classList.contains("is-framed"), wide = img.offsetWidth, high = img.offsetHeight, sky = framed ? 0 : img.offsetTop, foot = framed ? 0 : img.parentElement.offsetHeight - sky - high;
        if (!(framed || (hero.dataset.stage && ["below", "above"].includes(slide.dataset.fit) && (sky > 0 || foot > 0))) || !img.naturalWidth || !wide) return;
        const tall = img.parentElement.offsetHeight || high, size = Math[framed ? "min" : "max"](wide / img.naturalWidth, high / img.naturalHeight), width = img.naturalWidth * size, height = img.naturalHeight * size;
        const at = getComputedStyle(img).objectPosition.split(" ").map((value) => (value.endsWith("%") ? parseFloat(value) / 100 : .5)), left = (wide - width) * at[0], top = (high - height) * at[1];
        img.parentElement.prepend(blurred("hero__back", wide + 2 * BLEED, tall + 2 * BLEED, (pen, w, h) => {
            const scale = w / (wide + 2 * BLEED), spot = (value) => Math.round((value + BLEED) * scale), copy = pen.canvas;
            // O pedaço da arte que aparece de fato.
            const x = spot(Math.max(0, left)), y = spot(sky + Math.max(0, top)), aw = spot(Math.min(wide, left + width)) - x, ah = spot(sky + Math.min(high, top + height)) - y;
            // Sem recorte na origem: com srcset, a medida que o navegador informa não é a do arquivo.
            pen.save();
            pen.beginPath();
            pen.rect(x, y, aw, ah);
            pen.clip();
            pen.drawImage(img, (left + BLEED) * scale, (sky + top + BLEED) * scale, width * scale, height * scale);
            pen.restore();
            pen.imageSmoothingEnabled = false;
            pen.drawImage(copy, x, y + 1, aw, 1, x, 0, aw, y + 1);
            if (top > -1 && y > 0) {
                // No alto, só o primeiro fio da arte: um pouco mais abaixo já pode ser a cabeça da modelo, que não deve subir junto.
                pen.save();
                pen.beginPath();
                pen.rect(x, 0, aw, y + 1);
                pen.clip();
                pen.drawImage(img, (left + BLEED) * scale, 0, width * scale, (y + 1) / .004);
                pen.restore();
            }
            pen.drawImage(copy, x, y + ah - 2, aw, 1, x, y + ah - 1, aw, h - y - ah + 1);
            pen.drawImage(copy, x + 1, 0, 1, h, 0, 0, x + 1, h);
            pen.drawImage(copy, x + aw - 2, 0, 1, h, x + aw - 1, 0, w - x - aw + 1, h);
        }));
        if (!framed) { img.style.maskImage = `linear-gradient(${sky > 0 ? "transparent" : "#000"},#000 ${Math.round(high * .045)}px,#000 ${Math.round(high * .9)}px,${foot > 0 ? "transparent" : "#000"})`; return; }
        const beside = wide - width > high - height, start = beside ? left : top, length = beside ? width : height, end = (beside ? wide : high) - start - length;
        const near = Math.min(start, length * .06), far = Math.min(end, length * .06);
        if (near + far > 1) img.style.maskImage = `linear-gradient(${beside ? "to right" : "to bottom"},transparent ${start}px,#000 ${start + near}px,#000 ${start + length - far}px,transparent ${start + length}px)`;
    };
    let shown = slides[0];
    const level = () => {
        const staged = Boolean(hero.dataset.stage);
        if (staged) hero.style.setProperty("--above", `${hero.getBoundingClientRect().top + scrollY}px`);
        hero.classList.remove("is-level");
        hero.classList.add("is-read");
        slides.forEach((slide) => { slide.classList.remove("is-framed"); slide.hidden = true; });
        const heights = slides.map((slide) => {
            slide.hidden = false;
            // Com altura escolhida, aqui só interessa o mínimo para o texto caber.
            let height = staged ? 0 : slide.offsetHeight;
            if (!art(slide) && (staged || slides.some(art))) {
                slide.classList.add("is-free");
                height = staged ? slide.offsetHeight : Math.min(height, slide.offsetHeight);
                slide.classList.remove("is-free");
            }
            slide.hidden = true;
            return height;
        });
        const stage = Math.max(...heights);
        hero.style.setProperty("--level", `${stage}px`);
        hero.classList.add("is-level");
        slides.forEach((slide, i) => {
            const fit = slide.dataset.fit, whole = staged ? fit === "whole" || (fit !== "cover" && art(slide)) : art(slide) && heights[i] < stage - 2;
            if (!whole && !["below", "above"].includes(fit)) return;
            slide.classList.toggle("is-framed", whole);
            slide.hidden = false;
            backdrop(slide);
            slide.hidden = true;
        });
        shown.hidden = false;
    };
    if (slides.length > 1 || hero?.dataset.stage) {
        const size = () => `${hero.offsetWidth} ${hero.dataset.stage ? hero.offsetHeight : 0}`;
        let last;
        const relevel = (force) => { if (hero.classList.contains("is-changing") || (force !== true && size() === last)) return; level(); last = size(); };
        relevel(true);
        addEventListener("resize", relevel);
        hero.addEventListener("settled", relevel);
        // A foto que chega depois, e a letra da loja, que pode mudar a altura do texto e a do cabeçalho.
        slides.forEach((slide) => photos(slide).forEach((img) => img.addEventListener("load", () => { const off = slide.hidden; slide.hidden = false; backdrop(slide); slide.hidden = off; })));
        document.fonts?.ready.then(() => relevel(true));
    }
    if (slides.length > 1) {
        const dots = $$(".hero__dots button", hero), calm = matchMedia("(prefers-reduced-motion: reduce)"), seconds = Number(hero.dataset.auto) || 0;
        const FADE = 1100;
        // Empilhados do mais antigo para o mais novo. Parado, só o que está à vista.
        // current é o escolhido; shown, o que já está na tela: diferem enquanto a foto do escolhido não chega.
        let current = 0, stack = [shown], turn = 0, moves = [], timer, paused = false, held = false, seen = true;
        const melt = (slide) => {
            const img = photos(slide)[0], made = $(".hero__melt", slide);
            if (made || !img.naturalWidth) return made;
            const box = blurred("hero__melt", img.naturalWidth, img.naturalHeight, (pen, w, h) => pen.drawImage(img, 0, 0, w, h)), fit = getComputedStyle(img);
            Object.assign(box.style, { left: `${img.offsetLeft}px`, top: `${img.offsetTop}px`, width: `${img.offsetWidth}px`, height: `${img.offsetHeight}px` });
            Object.assign(box.firstChild.style, { objectFit: fit.objectFit, objectPosition: fit.objectPosition });
            // Dentro da moldura da foto, para o escurecido que alguns layouts põem no alto continuar por cima.
            (slide.contains(img.offsetParent) ? img.offsetParent : slide).append(box);
            return box;
        };
        slides[0].classList.add("is-current");
        hero.classList.add("is-carousel");
        // A página abre só com a primeira foto; a seguinte vem antes da vez dela.
        const fetchPhotos = (slide) => photos(slide).forEach((img) => { img.loading = "eager"; });
        const ahead = () => fetchPhotos(slides[(current + 1) % slides.length]);
        document.readyState === "complete" ? ahead() : addEventListener("load", ahead, { once: true });
        // Foto que falha ou demora demais não prende a troca.
        const loaded = (slide) => { fetchPhotos(slide); return Promise.race([Promise.allSettled(photos(slide).map((img) => img.decode())), new Promise((done) => setTimeout(done, 4000))]); };
        const move = (node, frames, options) => { const made = node.animate(frames, { fill: "both", ...options }); moves.push(made); return made.finished; };
        const settle = () => {
            moves.forEach((made) => made.cancel());
            moves = [];
            stack = [shown];
            slides.forEach((slide) => { slide.hidden = slide !== shown; slide.inert = false; slide.classList.remove("is-under"); slide.style.removeProperty("z-index"); slide.style.removeProperty("height"); });
            $$(".hero__melt", hero).forEach((box) => box.remove());
            hero.classList.remove("is-changing");
            hero.dispatchEvent(new Event("settled"));
        };
        const swap = (next) => {
            const mine = ++turn, known = stack.includes(next), before = hero.offsetHeight;
            shown = next;
            slides.forEach((slide) => slide.classList.toggle("is-current", slide === next));
            if (calm.matches || !hero.animate) return settle();
            // Quem troca de novo no meio do caminho parte do ponto em que a imagem está, sem salto.
            const now = new Map(stack.flatMap((slide) => [slide, ...words(slide), ...$$(".hero__melt", slide)]).map((node) => [node, Number(getComputedStyle(node).opacity)]));
            const sizes = new Map(stack.map((slide) => [slide, slide.offsetHeight]));
            const zooms = new Map(stack.flatMap(photos).map((img) => [img, getComputedStyle(img).scale]));
            moves.forEach((made) => made.cancel());
            moves = [];
            if (!known) stack.push(next);
            hero.classList.add("is-changing");
            stack.forEach((slide, i) => {
                const under = slide !== next;
                slide.hidden = false;
                slide.inert = under;
                slide.classList.toggle("is-under", under);
                slide.style.zIndex = i;
                under ? slide.style.setProperty("height", `${sizes.get(slide)}px`) : slide.style.removeProperty("height");
            });
            const after = hero.offsetHeight, place = stack.indexOf(next), ends = [], soft = { duration: FADE, easing: "cubic-bezier(.45,.05,.35,1)" };
            const area = (slide) => ($(".hero__picture", slide) ?? slide).getBoundingClientRect(), target = area(next);
            // Arte com a frase na imagem: a que sai se desfaz num desfoque antes de a nova aparecer, para nunca haver duas frases legíveis.
            const melts = new Map(stack.filter((slide) => slide !== next && art(slide)).map((slide) => [slide, melt(slide)]));
            const late = !known && [...melts.values()].some(Boolean);
            stack.forEach((slide, i) => {
                const from = now.get(slide) ?? 0, box = area(slide), spare = i < place && (box.left < target.left - 1 || box.right > target.right + 1);
                // A de baixo fica inteira enquanto a nova a cobre: assim o fundo nunca aparece. Só some quando a foto está noutro lado da tela.
                ends.push(move(slide, { opacity: [from, slide === next ? 1 : i > place || spare ? 0 : from] }, late && slide === next ? { ...soft, delay: 260, duration: FADE - 200 } : soft));
                const veil = melts.get(slide) ?? $(".hero__melt", slide);
                if (veil) ends.push(move(veil, { opacity: [now.get(veil) ?? 0, slide === next ? 0 : 1] }, { duration: 420, easing: "ease-out" }));
                // O texto antigo sai antes de o novo entrar, para nunca haver dois por cima um do outro.
                words(slide).forEach((text) => ends.push(slide === next
                    ? move(text, { opacity: [now.get(text) ?? 0, 1], translate: [known ? "0 0" : "0 10px", "0 0"] }, { duration: 650, delay: 420, easing: "ease-out" })
                    : move(text, { opacity: [now.get(text), 0] }, { duration: 380, easing: "ease-out" })));
                photos(slide).forEach((img) => {
                    const start = zooms.get(img) ?? ($(".hero__back", slide) ? "1" : "1.045");
                    if (slide === next) ends.push(move(img, { scale: [start, "1"] }, { duration: FADE + 700, easing: "cubic-bezier(.2,.6,.2,1)" }));
                    else if (start !== "none" && start !== "1") move(img, { scale: [start, "1"] }, { duration: FADE, easing: "ease-out" });
                });
            });
            if (Math.abs(after - before) > 1) ends.push(move(hero, { height: [`${before}px`, `${after}px`] }, { duration: FADE * .8, easing: "ease-in-out" }));
            Promise.all(ends).then(() => { if (mine === turn) settle(); }, () => {});
        };
        const wait = () => {
            clearTimeout(timer);
            if (seconds && !paused && !held && seen && !document.hidden && !calm.matches) timer = setTimeout(() => show(current + 1), seconds * 1000);
        };
        const show = async (index) => {
            index = (index + slides.length) % slides.length;
            clearTimeout(timer);
            if (index === current) return wait();
            current = index;
            dots.forEach((dot, i) => (i === index ? dot.setAttribute("aria-current", "true") : dot.removeAttribute("aria-current")));
            await loaded(slides[index]);
            if (index !== current) return;
            swap(slides[index]);
            ahead();
            wait();
        };
        $$("[data-step]", hero).forEach((arrow) => arrow.addEventListener("click", () => show(current + Number(arrow.dataset.step))));
        dots.forEach((dot, i) => dot.addEventListener("click", () => show(i)));
        if (seconds) {
            const button = Object.assign(document.createElement("button"), { type: "button", className: "hero__pause" });
            const paint = () => {
                button.setAttribute("aria-label", paused ? "Passar os destaques sozinhos" : "Pausar os destaques");
                button.innerHTML = `<svg viewBox="0 0 12 12" aria-hidden="true"><path d="${paused ? "M3 1.5v9L10.5 6z" : "M2.5 1.5h2.5v9H2.5zM7 1.5h2.5v9H7z"}"/></svg>`;
            };
            button.addEventListener("click", () => { paused = !paused; paint(); wait(); });
            paint();
            $(".hero__dots", hero).append(button);
            // Espera quem está com o mouse num botão, com o teclado dentro dos destaques ou com o dedo na foto. O mouse só parado na foto não segura, porque ela ocupa a tela toda.
            const holders = { over: false, focus: false, press: false };
            const hold = (name, on) => { if (holders[name] === on) return; holders[name] = on; held = Object.values(holders).some(Boolean); wait(); };
            hero.addEventListener("pointerover", (event) => hold("over", event.pointerType === "mouse" && Boolean(event.target.closest("button,.button,.praia-outline"))));
            hero.addEventListener("pointerleave", () => hold("over", false));
            hero.addEventListener("focusin", (event) => hold("focus", event.target.matches(":focus-visible")));
            hero.addEventListener("focusout", (event) => { if (!hero.contains(event.relatedTarget)) hold("focus", false); });
            hero.addEventListener("pointerdown", () => hold("press", true));
            ["pointerup", "pointercancel"].forEach((name) => addEventListener(name, () => hold("press", false)));
            document.addEventListener("visibilitychange", wait);
            calm.addEventListener("change", () => { button.hidden = calm.matches; wait(); });
            button.hidden = calm.matches;
            new IntersectionObserver(([entry]) => { seen = entry.intersectionRatio >= .3; wait(); }, { threshold: [0, .3] }).observe(hero);
        }
        // Arrastar para o lado troca a imagem, com o dedo ou o mouse. O clique que termina o arraste não abre o link.
        let from = null, dragged = false;
        hero.addEventListener("dragstart", (event) => event.preventDefault());
        hero.addEventListener("pointerdown", (event) => { from = event.button ? null : [event.clientX, event.clientY]; dragged = false; });
        addEventListener("pointercancel", () => { from = null; });
        addEventListener("pointerup", (event) => {
            if (!from) return;
            const x = event.clientX - from[0], y = event.clientY - from[1];
            from = null;
            if (Math.abs(x) < 40 || Math.abs(x) < Math.abs(y) * 1.5) return;
            dragged = true;
            show(current + (x < 0 ? 1 : -1));
        });
        hero.addEventListener("click", (event) => { if (dragged) { event.preventDefault(); event.stopPropagation(); dragged = false; } }, true);
    }

    /* Vitrine em carrossel: rola com o dedo, o teclado ou as setas, que só aparecem quando há o que rolar. */
    $$(".grid--row").forEach((row) => {
        const arrows = $(".shelf__arrows", row.closest("section"));
        if (!arrows) return;
        const buttons = $$("[data-shelf]", arrows);
        const update = () => {
            const end = row.scrollWidth - row.clientWidth;
            arrows.hidden = end <= 4;
            buttons[0].disabled = row.scrollLeft <= 4;
            buttons[1].disabled = row.scrollLeft >= end - 4;
        };
        buttons.forEach((button) => button.addEventListener("click", () => row.scrollBy({ left: Number(button.dataset.shelf) * row.clientWidth, behavior: matchMedia("(prefers-reduced-motion: reduce)").matches ? "auto" : "smooth" })));
        row.addEventListener("scroll", update, { passive: true });
        new ResizeObserver(update).observe(row);
    });

    /* Vídeo: a página do YouTube ou do Vimeo só entra quando o cliente toca. */
    document.addEventListener("click", (event) => {
        const button = event.target.closest("[data-player]");
        if (!button) return;
        // Arquivo de vídeo toca aqui mesmo, no mudo e com os controles do navegador.
        if (/\.mp4(\?|$)/i.test(button.dataset.player)) {
            const video = Object.assign(document.createElement("video"), { src: button.dataset.player, controls: true, muted: true, playsInline: true, autoplay: true });
            video.setAttribute("aria-label", button.dataset.title);
            button.replaceWith(video);
            video.focus();
            return;
        }
        const frame = document.createElement("iframe");
        frame.src = button.dataset.player;
        frame.title = button.dataset.title;
        frame.allow = "autoplay; encrypted-media; fullscreen; picture-in-picture";
        frame.allowFullscreen = true;
        frame.referrerPolicy = "strict-origin-when-cross-origin";
        button.replaceWith(frame);
        frame.focus();
    });

    /* Favoritos ficam neste aparelho, sem precisar de conta. */
    const FAVORITES = "loja:favoritos";
    const favorites = () => { try { return JSON.parse(localStorage.getItem(FAVORITES)) || []; } catch { return []; } };
    const paintFavorites = () => {
        const ids = favorites();
        $$("[data-favorite]").forEach((button) => button.setAttribute("aria-pressed", String(ids.includes(Number(button.dataset.favorite)))));
        $$("[data-favorite-count]").forEach((badge) => { badge.textContent = ids.length; badge.hidden = !ids.length; });
    };
    const favoriteList = $("[data-favorites]");
    const emptyFavorites = () => { if (favoriteList) $("[data-favorites-empty]").hidden = favoriteList.children.length > 0; };
    document.addEventListener("click", (event) => {
        const button = event.target.closest("[data-favorite]");
        if (!button) return;
        const id = Number(button.dataset.favorite), ids = favorites(), had = ids.includes(id);
        try { localStorage.setItem(FAVORITES, JSON.stringify(had ? ids.filter((other) => other !== id) : [id, ...ids].slice(0, 60))); } catch { toast("Seu navegador não deixou guardar o favorito."); return; }
        if (had && favoriteList) button.closest(".card").remove();
        paintFavorites();
        emptyFavorites();
    });
    if (favoriteList) {
        const ids = favorites();
        (ids.length ? fetch(`${favoriteList.dataset.favorites}?ids=${ids.join(",")}`).then((response) => response.text()) : Promise.resolve("")).then((html) => {
            favoriteList.innerHTML = html;
            paintFavorites();
            emptyFavorites();
        }).catch(() => { favoriteList.textContent = OFFLINE; });
    }
    paintFavorites();

    /* Página do produto */
    const main = $("[data-gallery-main]");
    $$(".gallery__thumbs button").forEach((button, _, all) => button.addEventListener("click", () => {
        if (main.getAttribute("src") !== button.dataset.full) {
            main.srcset = button.dataset.fullSet ?? "";
            main.src = button.dataset.full;
        }
        all.forEach((other) => other.removeAttribute("aria-current"));
        button.setAttribute("aria-current", "true");
    }));
    /* As cores esgotadas ficam guardadas, para quem quer pedir o aviso de chegada. */
    $$("[data-more]").forEach((button) => button.addEventListener("click", () => {
        const kept = $$(".choice[hidden]", button.closest("fieldset"));
        kept.forEach((choice) => { choice.hidden = false; });
        $("input", kept[0]).focus();
        button.remove();
    }));
    const productForm = $("[data-product]");
    if (productForm) {
        const variants = JSON.parse($("#variants").textContent), radios = $$("[data-option]", productForm);
        const buy = $("[data-buy]", productForm), stock = $("[data-stock]", productForm), compare = $("[data-compare]", productForm);
        const picked = () => Object.fromEntries(radios.filter((r) => r.checked).map((r) => [r.dataset.option, r.value]));
        const matches = (variant, options) => Object.entries(options).every(([name, value]) => variant.options[name] === value);
        const refresh = () => {
            const options = picked(), variant = variants.find((v) => matches(v, options));
            radios.forEach((radio) => {
                const possible = variants.some((v) => v.available > 0 && matches(v, { ...options, [radio.dataset.option]: radio.value }));
                radio.closest(".choice").classList.toggle("is-out", !possible);
            });
            const available = variant?.available ?? 0;
            buy.disabled = available < 1;
            buy.textContent = available ? buy.dataset.buy || "Colocar no carrinho" : buy.dataset.none || "Esgotado";
            stock.textContent = !variant ? "Essa combinação não existe. Escolha outra." : !available ? "Esgotado nesta opção." : available === 1 ? "Última unidade." : available <= 3 ? `Últimas ${available} unidades.` : "";
            const alertMe = $("[data-alert]");
            if (alertMe) alertMe.hidden = !variant || available > 0;
            if (!variant) return;
            $$('[name="variant_id"]').forEach((input) => { input.value = variant.id; });
            $("[data-price]", productForm).textContent = variant.price;
            compare.textContent = variant.compare;
            compare.hidden = !variant.compare;
            ["pix", "installments"].forEach((name) => {
                const line = $(`[data-${name}]`, productForm);
                line.textContent = variant[name];
                line.hidden = !variant[name];
            });
            productForm.elements.quantity.max = Math.min(20, Math.max(1, available));
        };
        const thumbs = $$(".gallery__thumbs button");
        /* Foto marcada com uma cor só aparece com ela escolhida. Sem marca, aparece sempre. */
        const show = () => {
            const chosen = Object.values(picked()), some = thumbs.some((button) => button.dataset.value && chosen.includes(button.dataset.value));
            thumbs.forEach((button) => { button.hidden = some && Boolean(button.dataset.value) && !chosen.includes(button.dataset.value); });
        };
        radios.forEach((radio) => radio.addEventListener("change", () => {
            refresh();
            show();
            thumbs.find((button) => button.dataset.value === radio.value)?.click();
        }));
        const start = Object.values(picked());
        show();
        thumbs.find((button) => start.includes(button.dataset.value))?.click();
        refresh();
    }

    /* Kits: o preço acompanha a opção escolhida de cada peça. */
    $$("[data-kit]").forEach((form) => {
        const paint = () => {
            const full = $$("select", form).reduce((sum, select) => sum + Number(select.selectedOptions[0].dataset.cents), Number(form.dataset.fixed));
            const price = full - Math.round(full * Number(form.dataset.percent) / 100);
            $("[data-kit-full]", form).textContent = money(full);
            $("[data-kit-price]", form).textContent = money(price);
        };
        form.addEventListener("change", paint);
        paint();
    });

    /* Simulação de frete no produto e no carrinho */
    $$("form[data-freight]").forEach((form) => {
        const list = $(".freight__quotes", form);
        form.addEventListener("submit", async (event) => {
            event.preventDefault();
            list.textContent = "Consultando...";
            try {
                const data = await send(form);
                list.replaceChildren(...(data.quotes || []).map((quote) => {
                    const item = document.createElement("li"), name = document.createElement("span"), deadline = document.createElement("small"), price = document.createElement("strong");
                    name.textContent = quote.label;
                    deadline.textContent = quote.deadline;
                    name.append(deadline);
                    price.textContent = quote.price;
                    item.append(name, price);
                    return item;
                }));
                if (data.message) list.textContent = data.message;
            } catch {
                list.textContent = OFFLINE;
            }
        });
        if ("now" in form.dataset) form.requestSubmit();
    });

    /* Fechamento */
    const checkout = $("[data-checkout]");
    if (checkout) {
        const field = (name) => checkout.elements[name], box = $("[data-quotes]"), address = $("[data-address]");
        const subtotal = Number(checkout.dataset.subtotal);
        const places = ["street", "district", "city"].filter((name) => field(name));
        // Na venda pela conversa, a loja pode já ter definido a entrega.
        const fixed = "shipping" in checkout.dataset;
        // "typed" guarda o que a pessoa escreveu para o CEP atual, que a busca não pode apagar.
        const typed = new Set(places.filter((name) => field(name).value));
        places.forEach((name) => field(name).addEventListener("input", () => typed.add(name)));
        let asked = "", current = "";
        let freight = null;
        const sum = () => {
            const pix = /:pix$/.test($("[name=payment]:checked", checkout)?.value || "") ? Number(checkout.dataset.pix) : 0;
            // O vale que sobrou dos produtos paga a entrega.
            const covered = Math.min(freight || 0, Number(checkout.dataset.cover || 0));
            const cents = subtotal + (freight || 0) - covered - pix;
            if ($("[data-voucher-used]")) $("[data-voucher-used]").textContent = `-${money(Number(checkout.dataset.voucher) + covered)}`;
            $("[data-payment]")?.toggleAttribute("hidden", freight !== null && cents === 0);
            $$("[data-pix-row]").forEach((row) => { row.hidden = !pix; });
            $("[data-total]").textContent = money(cents);
            field("expected_total").value = cents;
        };
        const total = (cents) => {
            freight = cents;
            $("[data-shipping-price]").textContent = cents === null ? "a calcular" : cents ? money(cents) : "Grátis";
            sum();
        };
        $$("[name=payment]", checkout).forEach((input) => input.addEventListener("change", sum));
        sum();
        if (checkout.dataset.remember) {
            const remember = (values) => {
                const body = new FormData();
                Object.entries({ csrf: field("csrf").value, ...values }).forEach(([name, value]) => body.set(name, value));
                fetch(checkout.dataset.remember, { method: "POST", body, keepalive: true }).catch(() => {});
            };
            field("email").addEventListener("change", () => {
                if (field("email").validity.valid && field("email").value) remember({ email: field("email").value });
            });
            // O celular só vai para quem marcou o lembrete pelo WhatsApp, ou acabou de desmarcar.
            const accept = field("whatsapp_cart");
            const phone = () => remember({ phone: field("phone").value, whatsapp_cart: accept.checked ? "1" : "0" });
            accept?.addEventListener("change", phone);
            field("phone").addEventListener("change", () => accept?.checked && phone());
        }
        if (fixed) total(Number(checkout.dataset.shipping));
        const choose = (quote) => { total(quote.cents); address.hidden = quote.pickup; };
        const quotes = async () => {
            const zipcode = field("zipcode").value.replace(/\D/g, "");
            if (zipcode.length !== 8 || zipcode === asked) return;
            asked = zipcode;
            if (current && current !== zipcode) {
                places.forEach((name) => { field(name).value = ""; });
                typed.clear();
            }
            current = zipcode;
            $("#erro-zipcode").textContent = "";
            if (!fixed) {
                total(null);
                box.textContent = "Consultando prazos e preços...";
            }
            const body = new FormData();
            body.set("csrf", field("csrf").value);
            body.set("zipcode", zipcode);
            fetch(`${base}/cep/${zipcode}`).then((r) => r.json()).then((found) => {
                if (current !== zipcode || !found.city) return;
                places.forEach((name) => { if (!typed.has(name) || !field(name).value) field(name).value = found[name]; });
            }).catch(() => {});
            if (fixed) return;
            try {
                const data = await (await fetch(checkout.dataset.quotesUrl || `${base}/frete`, { method: "POST", body })).json();
                if (asked !== zipcode) return;
                if (!data.quotes) {
                    $("#erro-zipcode").textContent = data.message;
                    box.textContent = "Sem opções de entrega para esse CEP.";
                    asked = "";
                    return;
                }
                box.replaceChildren(...data.quotes.map((quote, i) => {
                    const label = document.createElement("label"), input = document.createElement("input"), text = document.createElement("span"), name = document.createElement("strong"), deadline = document.createElement("small"), price = document.createElement("b");
                    label.className = "option";
                    Object.assign(input, { type: "radio", name: "shipping", value: quote.id, checked: i === 0 });
                    input.addEventListener("change", () => choose(quote));
                    name.textContent = quote.label;
                    deadline.textContent = quote.deadline;
                    price.textContent = quote.price;
                    text.append(name, deadline);
                    label.append(input, text, price);
                    return label;
                }));
                choose(data.quotes[0]);
            } catch {
                box.textContent = OFFLINE;
                asked = "";
            }
        };
        if (field("zipcode")) {
            field("zipcode").addEventListener("input", quotes);
            quotes();
        }
    }

    /* Página do pedido: pergunta pelo pagamento, cada vez com mais intervalo. */
    const poll = $("[data-poll]");
    if (poll) {
        let wait = 5000;
        const ask = async () => {
            if (!document.hidden) {
                try {
                    const data = await (await fetch(poll.dataset.poll)).json();
                    if (data.status && data.status !== "pending") return location.replace(location.pathname);
                } catch { /* tenta de novo no próximo ciclo */ }
                wait = Math.min(60000, wait * 1.25);
            }
            setTimeout(ask, wait);
        };
        setTimeout(ask, wait);
    }
    $("[data-copy]")?.addEventListener("click", async (event) => {
        const source = $("[data-copy-source]");
        try { await navigator.clipboard.writeText(source.value); } catch { source.select(); document.execCommand("copy"); }
        const label = event.target.dataset.label ??= event.target.textContent;
        event.target.textContent = event.target.dataset.copy || "Código copiado";
        setTimeout(() => { event.target.textContent = label; }, 4000);
    });
})();
