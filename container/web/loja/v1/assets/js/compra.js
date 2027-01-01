/* Compra rápida das coleções: o botão Comprar abre uma folha só com o que falta escolher. Sem JavaScript, ele leva para a página da peça. */
(() => {
    const $ = (selector, root = document) => root.querySelector(selector);
    const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];
    const base = document.body.dataset.base, cart = `${base}/carrinho`;
    const money = (cents) => (cents / 100).toLocaleString("pt-BR", { style: "currency", currency: "BRL" });
    const make = (tag, props = {}, ...children) => { const element = Object.assign(document.createElement(tag), props); element.append(...children); return element; };

    /* Nas vitrines, o botão entra embaixo de cada cartão que dá para comprar, em qualquer layout. */
    const shelves = $$("[data-quick-shelf]").map((mark) => { let next = mark.nextElementSibling; while (next && !$(".card", next)) next = next.nextElementSibling; return next; }).filter(Boolean);
    shelves.forEach((shelf) => shelf.classList.add("quick-shelf"));
    shelves.flatMap((shelf) => $$(".card:not(.card--out)", shelf)).forEach((card) => {
        const link = $("a[href]", card), name = $("strong", card)?.textContent ?? "";
        const button = make("a", { className: "button quick-buy", href: link.href, textContent: "Comprar" });
        button.dataset.quick = link.href.slice(base.length);
        button.setAttribute("aria-label", `Comprar ${name}`);
        card.append(button);
    });

    let box, asked = 0;
    const build = () => {
        box = make("dialog", { className: "quick" });
        box.append(make("form"));
        box.addEventListener("click", (event) => { if (event.target === box || event.target.closest("[data-close]")) box.close(); });
        box.addEventListener("close", () => { asked++; document.documentElement.classList.remove("is-locked"); });
        document.body.append(box);
    };

    const open = async (button) => {
        const mine = ++asked;
        let data;
        button.classList.add("is-busy");
        try { data = await (await fetch(`${base}/compra-rapida?item=${encodeURIComponent(button.dataset.quick)}`)).json(); } catch { /* a página da peça resolve */ }
        button.classList.remove("is-busy");
        if (mine !== asked) return;
        if (!data?.pieces) { location.href = button.href; return; }
        if (!box) build();
        draw(data);
        document.documentElement.classList.add("is-locked");
        box.showModal();
    };

    const group = (name, values, field) => make("fieldset", {}, make("legend", { textContent: name }), make("div", {}, ...values.map((value) => make("label", {}, Object.assign(make("input", { type: "radio", name: field, value }), { checked: values.length === 1 }), make("span", { textContent: value })))));

    const draw = (data) => {
        const form = make("form", { action: data.action, method: "post", noValidate: true });
        const price = make("b"), note = make("p", { className: "quick__note" }), add = make("button", { className: "button quick__add", textContent: "Colocar no carrinho" });
        note.setAttribute("role", "status");
        const close = make("button", { type: "button", className: "quick__close", innerHTML: '<svg aria-hidden="true" viewBox="0 0 24 24"><path d="M6 6l12 12M18 6 6 18"/></svg>' });
        close.dataset.close = "";
        close.setAttribute("aria-label", "Fechar");
        const title = make("a", { href: data.url, textContent: data.name });
        box.setAttribute("aria-label", `Comprar ${data.name}`);
        const fields = data.match ? [group(data.match.name, data.match.values, "quick-match")] : [];
        // Os campos de escolha têm nome próprio, que o carrinho ignora: o que ele lê são os números das variações.
        const pieces = data.pieces.map((piece, i) => {
            const input = make("input", { type: "hidden", name: piece.input });
            const sets = piece.choices.map(({ name, values }) => group(data.pieces.length > 1 ? `${name}, ${piece.label.toLowerCase()}` : name, values, `quick-${i}-${name}`));
            fields.push(...sets, input);
            return { ...piece, input, index: i };
        });
        const hidden = Object.entries({ ...data.hidden, csrf: data.csrf }).map(([name, value]) => make("input", { type: "hidden", name, value }));
        const chosen = (name) => form.elements[name]?.value ?? "";
        const fits = (variant, wanted) => Object.entries(wanted).every(([name, value]) => value === "" || !(name in variant.options) || variant.options[name] === value);
        const wanted = (piece) => Object.fromEntries([...piece.choices.map(({ name }) => [name, chosen(`quick-${piece.index}-${name}`)]), ...(data.match ? [[data.match.name, chosen("quick-match")]] : [])]);
        const paint = () => {
            let total = 0, apart = false;
            const missing = [];
            pieces.forEach((piece) => {
                const want = wanted(piece), able = piece.variants.filter((one) => fits(one, want)), left = able.filter((one) => one.available > 0);
                piece.choices.forEach(({ name, values }) => $$(`input[name="${CSS.escape(`quick-${piece.index}-${name}`)}"]`, form).forEach((radio, n) => radio.parentElement.classList.toggle("is-out", !piece.variants.some((one) => one.available > 0 && fits(one, { ...want, [name]: values[n] })))));
                const open = Object.entries(want).filter(([name, value]) => value === "" && piece.variants.some((one) => name in one.options)).map(([name]) => name.toLowerCase());
                const variant = open.length ? null : left[0];
                piece.input.value = variant?.id ?? "";
                if (open.length) missing.push(piece.label ? `${open.join(" e ")} (${piece.label.toLowerCase()})` : open.join(" e "));
                else if (!variant) missing.push("");
                const prices = (left.length ? left : able).map((one) => one.cents);
                total += prices.length ? Math.min(...prices) : 0;
                apart = apart || new Set(prices).size > 1;
            });
            price.textContent = `${apart ? "a partir de " : ""}${money(total - Math.round(total * data.percent / 100))}`;
            form.dataset.missing = missing.includes("") ? "Essa combinação esgotou. Escolha outra." : missing.length ? `Falta escolher ${missing.join(" e ")}.` : "";
        };
        form.append(make("header", {}, data.image ? make("img", { src: data.image, alt: "" }) : "", make("div", {}, title, data.note ? make("small", { textContent: data.note }) : "", price), close), ...fields, ...hidden, note, add);
        form.addEventListener("change", () => { note.textContent = ""; paint(); });
        form.addEventListener("submit", async (event) => {
            event.preventDefault();
            if (form.dataset.missing) { note.textContent = form.dataset.missing; return; }
            add.disabled = true;
            try {
                const answer = await (await fetch(form.action, { method: "POST", body: new FormData(form), headers: { "X-Requested-With": "XMLHttpRequest" } })).json();
                if (answer.added) {
                    $$("[data-cart-count]").forEach((badge) => { badge.textContent = answer.count; badge.hidden = false; });
                    if (answer.event) document.dispatchEvent(new CustomEvent("loja:evento", { detail: answer.event }));
                    const keep = make("button", { type: "button", className: "button button--line", textContent: "Continuar vendo" });
                    keep.dataset.close = "";
                    const go = make("a", { className: "button", href: cart, textContent: "Ver carrinho" });
                    form.replaceChildren(form.firstChild, make("p", { className: "quick__done", textContent: "Está no carrinho." }), make("div", { className: "quick__next" }, go, keep));
                    go.focus();
                    return;
                }
                note.textContent = answer.message || "Não foi possível colocar no carrinho.";
            } catch { note.textContent = "Sem resposta da loja. Confira sua conexão e tente de novo."; }
            add.disabled = false;
        });
        box.replaceChildren(form);
        paint();
    };

    document.addEventListener("click", (event) => {
        const button = event.target.closest("[data-quick]");
        // Na prévia do painel, o clique escolhe a seção.
        if (!button || window.frameElement || event.metaKey || event.ctrlKey || event.shiftKey) return;
        event.preventDefault();
        open(button);
    });
})();
