/* Sugestão de tamanho. A conta é feita aqui: as medidas do corpo nunca são enviadas à loja nem a outros serviços.
   Os campos não têm nome nem formulário de propósito, para nenhum programa de medição conseguir recolher. */
(() => {
    const KEY = "loja:medidas";
    const near = (value) => Math.round(value * 100) / 100;

    /* Em quais tamanhos cai uma medida: [menor, maior]. Iguais, ela serve num só. -1 é abaixo da tabela e sizes.length, acima.
       Número único na tabela aceita a diferença definida pela loja, mas nunca mais de um terço do passo até o vizinho. */
    const place = ({ min, max }, value, slack) => {
        const last = min.length - 1;
        const room = (i, j) => min[i] !== max[i] ? 0 : Math.min(slack, j < 0 || j > last ? slack : Math.abs(min[j] - min[i]) / 3);
        const beside = (i, side) => i + side < 0 || i + side > last ? i - side : i + side;
        const fits = min.flatMap((_, i) => value >= near(min[i] - room(i, beside(i, -1))) && value <= near(max[i] + room(i, beside(i, 1))) ? [i] : []);
        if (fits.length) return [fits[0], fits.at(-1)];
        if (value < min[0]) return [-1, -1];
        if (value > max[last]) return [last + 1, last + 1];
        const next = min.findIndex((low) => low > value);
        return [next - 1, next];
    };

    /* Vale a medida que pede o tamanho maior. Se elas caem em tamanhos muito distantes, a loja não escolhe. */
    const suggest = (guide, values) => {
        const parts = guide.measures.filter(({ key }) => key in values).map((measure) => ({ measure, value: values[measure.key], at: place(measure, values[measure.key], guide.slack) }));
        if (!parts.length) return null;
        const low = Math.max(...parts.map(({ at }) => at[0])), high = Math.max(...parts.map(({ at }) => at[1])), least = Math.min(...parts.map(({ at }) => at[1]));
        const state = high >= guide.sizes.length ? "above" : high < 0 ? "below" : low - least > 1 ? "apart" : low === high ? "one" : "between";
        return { parts, state, sizes: state === "one" || state === "between" ? guide.sizes.slice(low, high + 1) : [] };
    };

    const el = (tag, props = {}, ...children) => {
        const node = Object.assign(document.createElement(tag), props);
        node.append(...children);
        return node;
    };
    const number = (value) => value.toLocaleString("pt-BR", { maximumFractionDigits: 2 });
    const list = (names, word = "e") => names.length > 1 ? `${names.slice(0, -1).join(", ")} ${word} ${names.at(-1)}` : names[0];
    const small = (text) => text.charAt(0).toLocaleLowerCase("pt-BR") + text.slice(1);
    const read = () => { try { return JSON.parse(localStorage.getItem(KEY)) || {}; } catch { return {}; } };
    const write = (values) => { try { if (values) localStorage.setItem(KEY, JSON.stringify(values)); else localStorage.removeItem(KEY); } catch { /* sem armazenamento, as medidas valem só nesta página */ } };
    let typed = read();
    let keep = Object.keys(typed).length > 0;

    const spot = ({ sizes }, [low, high]) => low < 0 ? `abaixo de ${sizes[0]}` : high >= sizes.length ? `acima de ${sizes.at(-1)}` : low === high ? sizes[low] : `entre ${sizes[low]} e ${sizes[high]}`;
    const explain = (guide, { state, sizes, parts }) => {
        if (state === "one") return ["Seu tamanho é ", el("strong", { textContent: sizes[0] }), "."];
        if (state === "between") return [`Você está entre ${list(sizes)}. Para ficar mais justo, ${sizes[0]}. Para ficar mais folgado, ${sizes.at(-1)}.`];
        if (state === "apart") return ["Suas medidas caem em tamanhos diferentes demais para indicar um só. Veja a tabela de medidas ou fale com a loja."];
        const out = parts.filter(({ at }) => state === "below" || at[0] >= guide.sizes.length).map(({ measure }) => small(measure.name));
        return [`Sua medida de ${list(out)} fica ${state === "below" ? `abaixo do menor tamanho da tabela (${guide.sizes[0]})` : `acima do maior tamanho da tabela (${guide.sizes.at(-1)})`}. Confira se mediu em centímetros.`];
    };

    const open = (button) => {
        const form = button.closest("form");
        // Só as peças à vista: no conjunto montado pelo cliente, cada parte mostra a peça escolhida nela.
        const pieces = [form, ...form.querySelectorAll("[data-fit]")].filter((box) => box.dataset.fit && !box.closest("[hidden]")).map((box) => ({ box, label: box.dataset.fitLabel || "", guide: JSON.parse(box.dataset.fit), picked: "" }));
        const measures = [...new Map(pieces.flatMap(({ guide }) => guide.measures).map((measure) => [measure.key, measure])).values()];
        const title = el("h2", { id: "tamanho-titulo", textContent: button.textContent.trim() });
        const error = el("p", { className: "field-error", role: "alert", id: "tamanho-erro" });
        const answer = el("div", { className: "fit__answer" });
        answer.setAttribute("aria-live", "polite");
        const inputs = measures.map((measure) => {
            const input = el("input", { type: "text", inputMode: "decimal", autocomplete: "off", maxLength: 6, value: measure.key in typed ? number(typed[measure.key]) : "", id: `medida-${measure.key.replaceAll(" ", "-")}` });
            input.setAttribute("aria-describedby", `${input.id}-como tamanho-erro`);
            return { measure, input };
        });
        const rows = inputs.map(({ measure, input }) => el("div", { className: "fit__row" },
            el("label", { htmlFor: input.id, textContent: measure.name }),
            el("span", { className: "fit__field" }, input, el("span", { textContent: "cm" })),
            el("p", { className: "hint", id: `${input.id}-como`, textContent: measure.how })));
        const remember = el("input", { type: "checkbox", checked: keep });
        const see = el("button", { type: "button", className: "button button--big", textContent: "Ver meu tamanho" });
        const close = el("button", { type: "button", className: "fit__close", textContent: "×" });
        close.setAttribute("aria-label", "Fechar");
        const dialog = el("dialog", { className: "fit" }, el("header", { className: "fit__head" }, title, close), el("div", { className: "fit__body" },
            el("p", { className: "fit__intro", textContent: measures.length > 1 ? "Meça o corpo com uma fita métrica. Quanto mais medidas, melhor a sugestão." : "Meça com uma fita métrica ou uma régua." }),
            ...rows, error,
            el("label", { className: "fit__keep" }, remember, el("span", {}, "Guardar neste aparelho para a próxima vez", el("small", { textContent: "As medidas não são enviadas à loja." }))),
            see, answer));
        dialog.setAttribute("aria-labelledby", title.id);

        const radio = (piece, size) => [...piece.box.querySelectorAll("[data-option]")].find((one) => one.dataset.option === piece.guide.option && one.value === size && !one.closest("[hidden]"));
        const use = el("button", { type: "button", className: "button button--big" });
        const paint = () => {
            const ready = pieces.filter(({ picked }) => picked);
            use.hidden = !pieces.some(({ choices }) => choices?.length);
            use.disabled = !ready.length;
            use.textContent = !ready.length ? "Escolha um tamanho" : ready.length > 1 ? "Usar estes tamanhos" : `Usar o tamanho ${ready[0].picked}`;
        };
        const show = () => {
            const values = {};
            let wrong = null;
            inputs.forEach(({ measure, input }) => {
                const text = input.value.trim().replace(",", "."), value = Number(text);
                const bad = text !== "" && !(value > 0 && value <= 300);
                if (bad) { input.setAttribute("aria-invalid", "true"); wrong ??= input; } else input.removeAttribute("aria-invalid");
                if (text !== "" && !bad) values[measure.key] = value;
            });
            const none = !Object.keys(values).length;
            error.textContent = wrong ? "Escreva a medida em centímetros, só com números." : none ? "Escreva pelo menos uma medida." : "";
            answer.replaceChildren();
            if (wrong || none) { (wrong || inputs[0].input).focus(); return; }
            // O que a pessoa apagou aqui sai também; medidas de outros produtos ficam.
            measures.forEach(({ key }) => { delete typed[key]; });
            Object.assign(typed, values);
            keep = remember.checked;
            write(keep ? typed : null);
            pieces.forEach((piece, n) => {
                const { guide, label } = piece, result = suggest(guide, values);
                piece.picked = "";
                piece.choices = [];
                const box = el("section", { className: "fit__result" });
                if (label) box.append(el("h3", { textContent: label }));
                answer.append(box);
                if (!result) { box.append(el("p", { textContent: `Falta a medida de ${list(guide.measures.map(({ name }) => small(name)), "ou")}.` })); return; }
                box.append(el("p", { className: "fit__say" }, ...explain(guide, result)));
                const sold = result.sizes.map((size) => radio(piece, size)).filter(Boolean), gone = result.sizes.filter((size) => !radio(piece, size));
                const out = sold.filter((one) => one.closest(".choice").classList.contains("is-out")).map((one) => one.value);
                piece.choices = sold.map((one) => one.value);
                if (result.state === "one") piece.picked = piece.choices[0] || "";
                if (result.state === "between" && sold.length) box.append(el("div", { className: "choices", role: "group", ariaLabel: `Tamanho${label ? `, ${label}` : ""}` }, ...sold.map((one) => {
                    const input = el("input", { type: "radio", value: one.value });
                    input.name = `tamanho-${n}`;
                    input.addEventListener("change", () => { piece.picked = one.value; paint(); });
                    return el("label", { className: "choice" }, input, one.value);
                })));
                if (gone.length) box.append(el("p", { className: "hint", textContent: `Esta peça não é vendida em ${list(gone)}.` }));
                if (out.length) box.append(el("p", { className: "hint", textContent: `${list(out)}: esgotado no momento. Você pode pedir para ser avisado.` }));
                if (result.parts.length > 1) box.append(el("dl", { className: "fit__why" }, ...result.parts.flatMap(({ measure, value, at }) => [el("dt", { textContent: `${measure.name}, ${number(value)} cm` }), el("dd", { textContent: spot(guide, at) })])));
                if (result.state === "one" && result.parts.some(({ at }) => at[1] < guide.sizes.indexOf(result.sizes[0]))) box.append(el("p", { className: "hint", textContent: "Indicamos pela medida maior, para a peça não apertar." }));
            });
            answer.append(use);
            see.classList.add("button--line");
            paint();
            answer.scrollIntoView({ block: "nearest", behavior: matchMedia("(prefers-reduced-motion: reduce)").matches ? "auto" : "smooth" });
        };

        see.addEventListener("click", show);
        inputs.forEach(({ input }) => {
            input.addEventListener("input", () => { answer.replaceChildren(); see.classList.remove("button--line"); error.textContent = ""; input.removeAttribute("aria-invalid"); });
            input.addEventListener("keydown", (event) => { if (event.key === "Enter") { event.preventDefault(); show(); } });
        });
        // Desmarcar apaga na hora o que estava guardado.
        remember.addEventListener("change", () => { keep = remember.checked; if (!keep) write(null); else if (Object.keys(typed).length) write(typed); });
        use.addEventListener("click", () => {
            pieces.filter(({ picked }) => picked).forEach((piece) => {
                const one = radio(piece, piece.picked);
                one.checked = true;
                one.dispatchEvent(new Event("change", { bubbles: true }));
            });
            dialog.close();
        });
        close.addEventListener("click", () => dialog.close());
        let outside = false;
        dialog.addEventListener("pointerdown", (event) => { outside = event.target === dialog; });
        dialog.addEventListener("click", (event) => { if (outside && event.target === dialog) dialog.close(); });
        dialog.addEventListener("close", () => { dialog.remove(); button.focus({ preventScroll: true }); });
        document.body.append(dialog);
        dialog.showModal();
        if (inputs.some(({ input }) => input.value)) show(); else inputs[0].input.focus();
    };

    document.querySelectorAll("[data-fit-open]").forEach((button) => {
        button.hidden = false;
        button.addEventListener("click", () => open(button));
    });
    // Para os testes da conta (tests/Browser).
    window.lojaTamanho = suggest;
})();
