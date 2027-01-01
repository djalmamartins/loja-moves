/* Modelo completo: uma cor para todas as peças e um tamanho para cada uma. O servidor confere tudo de novo. */
(() => {
    const $ = (selector, root = document) => root.querySelector(selector);
    const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];
    const money = (cents) => (cents / 100).toLocaleString("pt-BR", { style: "currency", currency: "BRL" });
    const list = (names) => names.length > 1 ? `${names.slice(0, -1).join(", ")} e ${names.at(-1)}` : names[0];
    const form = $("[data-whole]");
    if (!form) return;
    const match = form.dataset.match, labels = JSON.parse(form.dataset.labels), thumbs = $$(".gallery__thumbs button"), shared = $$("input[data-match]", form);
    const pieces = $$("[data-piece]", form).map((box) => ({ box, label: box.dataset.label, href: box.dataset.href, alert: $(`[data-alert-piece="${box.dataset.piece}"]`), variants: JSON.parse(box.dataset.variants), radios: $$("[data-option]", box), field: $("[data-variant]", box), note: $("[data-piece-note]", box), price: $("[data-piece-price]", box) }));
    const value = () => shared.find((radio) => radio.checked)?.value;
    const color = (variant, wanted) => wanted === undefined || !(match in variant.options) || variant.options[match] === wanted;
    const fits = (variant, options) => Object.entries(options).every(([name, one]) => variant.options[name] === one);

    /* O que está escolhido numa peça: a variação e o que falta. */
    const read = (piece) => {
        const wanted = value(), variants = piece.variants.filter((variant) => color(variant, wanted));
        const options = Object.fromEntries(piece.radios.filter((radio) => radio.checked).map((radio) => [radio.dataset.option, radio.value]));
        const missing = [...new Set(piece.radios.map((radio) => radio.dataset.option))].filter((name) => !(name in options));
        const variant = missing.length ? undefined : variants.find((item) => fits(item, options));
        let problem = "";
        if (missing.length) problem = `Falta escolher ${list(missing.map((name) => name.toLocaleLowerCase("pt-BR")))}.`;
        else if (!variant || variant.available < 1) problem = "Esgotado nesta opção. Escolha outra ou peça o aviso.";
        return { variants, options, variant, missing, problem };
    };
    const say = (piece, text, wrong) => { piece.note.textContent = text; piece.note.classList.toggle("field-error", wrong); };

    const buy = $(".whole__buy", form), rest = $("[data-whole-rest]", form), apart = $(".whole__apart");
    /* Uma parte sem nada na cor escolhida: o conjunto não sai, mas a outra pode estar à venda separada. */
    const stock = () => {
        const wanted = value(), here = (piece) => piece.variants.filter((variant) => color(variant, wanted));
        const gone = pieces.filter((piece) => !here(piece).some((variant) => variant.available > 0)), left = pieces.filter((piece) => piece.href && !gone.includes(piece));
        buy.disabled = gone.length > 0;
        buy.textContent = gone.length ? "Esgotado" : buy.dataset.buy;
        rest.hidden = !gone.length;
        if (apart) apart.hidden = gone.length > 0 && left.length > 0;
        if (!gone.length) return;
        const where = wanted === undefined ? "" : ` em ${wanted}`;
        rest.replaceChildren(`${list(gone.map((piece) => piece.label))}: esgotado${where}. Escolha o tamanho que você quer e avisamos quando chegar.`);
        left.forEach((piece, i) => {
            const link = document.createElement("a"), variant = here(piece).find((item) => item.available > 0);
            link.href = `${piece.href}?sku=${encodeURIComponent(variant.sku)}`;
            link.textContent = piece.label;
            rest.append(i ? " · " : " Ainda à venda separado: ", link);
        });
    };

    const paint = () => {
        let full = 0;
        pieces.forEach((piece) => {
            const { variants, options, variant, missing, problem } = read(piece);
            piece.radios.forEach((radio) => {
                const possible = variants.some((item) => item.available > 0 && fits(item, { ...options, [radio.dataset.option]: radio.value }));
                radio.closest(".choice").classList.toggle("is-out", !possible);
            });
            piece.field.value = variant?.id ?? "";
            piece.alert.hidden = !variant || variant.available > 0;
            if (variant) {
                piece.alert.elements.variant_id.value = variant.id;
                $("[data-alert-name]", piece.alert).textContent = [piece.label, ...Object.values(variant.options)].join(", ");
            }
            const cents = (variant ?? variants.find((item) => item.available > 0) ?? variants[0] ?? piece.variants[0]).cents;
            piece.price.textContent = money(cents);
            full += cents;
            // O que ainda falta escolher só é cobrado na hora de levar.
            if (missing.length) say(piece, "", false);
            else if (problem) say(piece, problem, true);
            else say(piece, variant.available === 1 ? "Última unidade." : variant.available <= 3 ? `Últimas ${variant.available} unidades.` : "", false);
        });
        stock();
        if ($("[data-whole-full]", form)) $("[data-whole-full]", form).textContent = money(full);
        $("[data-whole-price]", form).textContent = money(full - Math.round(full * Number(form.dataset.percent) / 100));
        ["pix", "installments"].forEach((name) => {
            const line = $(`[data-whole-${name}]`, form);
            line.textContent = labels[full]?.[name] ?? "";
            line.hidden = !line.textContent;
        });
    };

    form.addEventListener("change", (event) => {
        $("[data-form-error]", form).textContent = "";
        paint();
        if (!event.target.matches("input[data-match]")) return;
        const wanted = value(), some = thumbs.some((button) => button.dataset.value === wanted);
        thumbs.forEach((button) => { button.hidden = some && Boolean(button.dataset.value) && button.dataset.value !== wanted; });
        thumbs.find((button) => button.dataset.value === wanted)?.click();
    });

    /* Na captura, antes do envio comum da loja. */
    form.addEventListener("submit", (event) => {
        const wrong = pieces.map((piece) => ({ piece, state: read(piece) })).filter(({ state }) => state.problem);
        if (!wrong.length) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        wrong.forEach(({ piece, state }) => say(piece, state.problem, true));
        $("[data-form-error]", form).textContent = wrong.map(({ piece, state }) => `${piece.label}: ${state.problem.charAt(0).toLocaleLowerCase("pt-BR")}${state.problem.slice(1)}`).join(" ");
        const { piece, state } = wrong[0], radio = piece.radios.find((one) => state.missing.includes(one.dataset.option)) || piece.radios.find((one) => !one.closest("[hidden]"));
        piece.box.scrollIntoView({ block: "center", behavior: matchMedia("(prefers-reduced-motion: reduce)").matches ? "auto" : "smooth" });
        radio?.focus({ preventScroll: true });
    }, true);
    paint();
})();
