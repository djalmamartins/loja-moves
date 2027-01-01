/* Conjunto que o cliente monta. O servidor confere tudo de novo; aqui a tela só acompanha as escolhas. */
(() => {
    const $ = (selector, root = document) => root.querySelector(selector);
    const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];
    const money = (cents) => (cents / 100).toLocaleString("pt-BR", { style: "currency", currency: "BRL" });
    const list = (names) => names.length > 1 ? `${names.slice(0, -1).join(", ")} e ${names.at(-1)}` : names[0];

    $$("[data-combo]").forEach((form) => {
        const slots = $$("[data-slot]", form).map((box) => ({ box, id: box.dataset.slot, label: box.dataset.label, note: $("[data-slot-error]", box), field: $("[data-variant]", box), line: $(`[data-chosen="${box.dataset.slot}"]`, form) }));
        const panels = new Map($$("[data-options]", form).map((panel) => [panel, { variants: JSON.parse(panel.dataset.variants), photos: JSON.parse(panel.dataset.photos) }]));

        /* O que está escolhido numa parte: a peça, a variação e o que falta. */
        const read = (slot) => {
            const piece = $("[name^=picked]:checked", slot.box);
            if (!piece) return { problem: `Falta escolher uma peça em ${slot.label}.` };
            const panel = $(`[data-options="${piece.value}"]`, slot.box), data = panels.get(panel), radios = $$("[data-option]", panel);
            const options = Object.fromEntries(radios.filter((radio) => radio.checked).map((radio) => [radio.dataset.option, radio.value]));
            const missing = [...new Set(radios.map((radio) => radio.dataset.option))].filter((name) => !(name in options));
            const fits = (variant, wanted) => Object.entries(wanted).every(([name, value]) => variant.options[name] === value);
            const variant = missing.length ? null : data.variants.find((item) => fits(item, options));
            let problem = "";
            if (missing.length) problem = `Falta escolher ${list(missing.map((name) => name.toLocaleLowerCase("pt-BR")))} de ${piece.dataset.name}.`;
            else if (!variant) problem = `${piece.dataset.name} não existe nessa combinação. Escolha outra.`;
            else if (variant.available < 1) problem = `${piece.dataset.name} esgotou nessa opção. Escolha outra.`;
            return { piece, panel, data, radios, options, variant, problem, fits };
        };

        const paint = () => {
            let full = 0, whole = true;
            slots.forEach((slot) => {
                const state = read(slot), { piece, panel, data, radios, options, variant, fits } = state;
                $$("[data-options]", slot.box).forEach((other) => { other.hidden = other !== panel || !$("fieldset", other) && !$("a", other); });
                slot.field.value = variant?.id ?? "";
                slot.line.classList.toggle("is-empty", !piece);
                if (!piece) { whole = false; return; }
                radios.forEach((radio) => {
                    const possible = data.variants.some((item) => item.available > 0 && fits(item, { ...options, [radio.dataset.option]: radio.value }));
                    radio.closest(".choice").classList.toggle("is-out", !possible);
                });
                const cents = variant?.cents ?? Number(piece.dataset.cents);
                full += cents;
                $("[data-chosen-name]", slot.line).textContent = piece.dataset.name;
                $("[data-chosen-options]", slot.line).textContent = Object.values(options).join(" / ");
                $("[data-chosen-price]", slot.line).textContent = money(cents);
                const photo = $("img", piece.closest("label")), color = Object.values(options).map((value) => data.photos[value]).find(Boolean);
                if (photo) {
                    if (color && photo.getAttribute("src") !== color) { photo.removeAttribute("srcset"); photo.src = color; }
                    $(".combo__thumb", slot.line).replaceChildren(Object.assign(new Image(), { src: photo.src, alt: "" }));
                } else $(".combo__thumb", slot.line).replaceChildren();
            });
            const cut = whole ? Math.round(full * Number(form.dataset.percent) / 100) : 0;
            $("[data-combo-full]", form).textContent = money(full);
            if ($("[data-combo-cut]", form)) $("[data-combo-cut]", form).textContent = cut ? `-${money(cut)}` : money(0);
            $("[data-combo-price]", form).textContent = money(full - cut);
        };

        form.addEventListener("change", (event) => {
            const slot = slots.find(({ box }) => box.contains(event.target));
            paint();
            $("[data-form-error]", form).textContent = "";
            if (!slot) return;
            // Uma combinação sem estoque avisa na hora; o que ainda falta escolher só é cobrado no fim.
            const state = read(slot);
            slot.note.textContent = Object.keys(state.options || {}).length && !state.problem.startsWith("Falta") ? state.problem : "";
        });

        /* Na captura, antes do envio comum da loja. */
        form.addEventListener("submit", (event) => {
            const wrong = slots.map((slot) => ({ slot, state: read(slot) })).filter(({ state }) => state.problem);
            slots.forEach((slot) => { slot.note.textContent = wrong.find((item) => item.slot === slot)?.state.problem || ""; });
            $("[data-form-error]", form).textContent = wrong.map(({ state }) => state.problem).join(" ");
            if (!wrong.length) return;
            event.preventDefault();
            event.stopImmediatePropagation();
            const { slot, state } = wrong[0];
            const empty = state.radios?.find((radio) => !(radio.dataset.option in state.options)) || state.radios?.find((radio) => !radio.closest("[hidden]")) || $("[name^=picked]", slot.box);
            slot.note.scrollIntoView({ block: "center", behavior: matchMedia("(prefers-reduced-motion: reduce)").matches ? "auto" : "smooth" });
            empty.focus({ preventScroll: true });
        }, true);
        paint();
        // No celular, a peça que já veio marcada pode estar fora da parte visível da fileira.
        $$("[name^=picked]:checked", form).forEach((input) => { const item = input.closest("li"), row = item.parentElement; row.scrollLeft = item.offsetLeft - row.offsetLeft; });
    });
})();
