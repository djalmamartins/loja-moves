// Separação, saída e etiquetas.
(function () {
    // Lista de pedidos: os botões de imprimir abrem o PDF dos marcados em outra aba.
    const list = document.querySelector("[data-dispatch]");
    if (list) {
        const boxes = Array.from(list.querySelectorAll('[name="ids[]"]'));
        const all = list.querySelector("[data-mark-all]");
        const note = list.querySelector("[data-chosen]");
        const first = note.textContent;
        const marked = function () { return boxes.filter(function (box) { return box.checked; }); };
        const show = function () {
            const count = marked().length;
            note.textContent = count ? count + (count === 1 ? " pedido marcado." : " pedidos marcados.") : first;
            list.querySelectorAll("[data-print],[data-confirm-submit]").forEach(function (button) { button.disabled = !count; });
            if (all) { all.checked = count === boxes.length; all.indeterminate = count > 0 && count < boxes.length; }
        };
        all?.addEventListener("change", function () { boxes.forEach(function (box) { box.checked = all.checked; }); show(); });
        list.addEventListener("change", show);
        list.addEventListener("click", function (event) {
            const button = event.target.closest("[data-print]");
            if (!button) return;
            const query = new URLSearchParams({ids: marked().map(function (box) { return box.value; }).join(",")});
            if (button.dataset.with) query.set(button.dataset.with, list.elements[button.dataset.with].value);
            window.open(button.dataset.print + "?" + query, "_blank", "noopener");
        });
        show();
    }

    // Conferência: uma leitura por vez, na ordem em que chegaram.
    const check = document.querySelector("[data-check]");
    if (check) {
        const answer = check.querySelector("[data-answer]");
        const scan = check.querySelector("[data-scan]");
        const state = check.querySelector("[data-state]");
        const csrf = check.querySelector('[name="csrf"]').value;
        let queue = Promise.resolve();
        const say = function (text, kind) { answer.textContent = text; answer.className = "dispatch-answer " + (kind || ""); };
        const draw = function (reply) {
            let total = 0;
            reply.items.forEach(function (item) {
                const row = check.querySelector('[data-item="' + item.id + '"]');
                total += item.checked;
                if (!row) return;
                row.querySelector("[data-value]").textContent = item.checked;
                row.classList.toggle("done", item.checked >= item.quantity);
            });
            check.querySelector("[data-counted]").textContent = total;
            state.textContent = reply.done ? "Conferência completa." : "A conferência ainda não terminou. Se registrar agora, a saída fica marcada como sem conferência.";
        };
        const send = function (fields) {
            queue = queue.then(async function () {
                const data = new FormData();
                data.set("csrf", csrf);
                Object.entries(fields).forEach(function ([name, value]) { data.set(name, value); });
                try {
                    const response = await fetch(check.dataset.check, {method: "POST", body: data, headers: {"X-Requested-With": "XMLHttpRequest", Accept: "application/json"}});
                    const reply = await response.json();
                    if (reply.items) draw(reply);
                    if (reply.message) {
                        const holder = document.createElement("template");
                        holder.innerHTML = reply.message;
                        say(holder.content.textContent.trim(), "bad");
                    } else if (reply.error) say(reply.error, "bad");
                    else if (reply.items) say((reply.counted ? reply.counted + " conferido. " : "") + (reply.done ? "Tudo conferido." : ""), "good");
                } catch (error) {
                    say("Sem resposta do servidor. A última leitura pode não ter contado: confira os números e tente de novo.", "bad");
                }
            });
        };
        scan.addEventListener("submit", function (event) {
            event.preventDefault();
            const input = scan.elements.code;
            if (input.value.trim()) send({action: "scan", code: input.value.trim()});
            input.value = "";
            input.focus();
        });
        check.addEventListener("click", function (event) {
            const step = event.target.closest("[data-step]");
            const every = event.target.closest("[data-check-all]");
            if (step) {
                const row = step.closest("[data-item]");
                const next = Number(row.querySelector("[data-value]").textContent) + Number(step.dataset.step);
                if (next < 0 || next > Number(row.dataset.quantity)) return;
                // O número muda já, para o próximo clique partir dele; a resposta confirma ou corrige.
                row.querySelector("[data-value]").textContent = next;
                send({action: "count", item: row.dataset.item, quantity: next});
            } else if (every) send({action: every.dataset.checkAll});
        });
        check.querySelector("[data-volumes]")?.addEventListener("change", function (event) { send({action: "volumes", volumes: event.target.value}); });
    }

    // Busca de peças: etiquetas de produto e saída avulsa.
    document.querySelectorAll("[data-picker]").forEach(function (picker) {
        const form = picker.closest("form");
        const search = picker.querySelector("[data-search]");
        const found = picker.querySelector("[data-found]");
        const picked = picker.querySelector("[data-picked]");
        const wanted = new Map();
        let timer = 0;
        let turn = 0;
        const element = function (tag, text, parent) { const node = document.createElement(tag); node.textContent = text; parent?.append(node); return node; };
        const total = function () {
            let sum = 0;
            picked.querySelectorAll("input").forEach(function (input) { sum += Math.max(0, Number(input.value) || 0); });
            picker.querySelector("[data-total]").textContent = sum;
            picker.querySelector("[data-none]").hidden = wanted.size > 0;
            if (form.elements.itens) form.elements.itens.value = Array.from(wanted.values()).filter(function (row) { return Number(row.input.value) > 0; }).map(function (row) { return row.piece.id + "x" + Number(row.input.value); }).join(",");
        };
        const add = function (piece, quantity) {
            const known = wanted.get(piece.id);
            if (known) { known.input.value = Number(known.input.value) + 1; total(); return; }
            const row = element("li", "", picked);
            const name = element("span", "", row);
            name.className = "dispatch-name";
            element("strong", piece.name, name);
            element("small", piece.detail + " · " + (picker.dataset.fill ? piece.stock + " em estoque" : piece.free + " livre(s)") + (picker.dataset.fill && piece.gtin === "invalid" ? " · código de barras inválido no cadastro, sai com o SKU" : ""), name);
            const input = element("input", "", row);
            input.className = "studio-input";
            input.type = "number"; input.min = "0"; input.max = picker.dataset.fill ? "3000" : String(piece.free);
            input.value = quantity ?? 1;
            input.setAttribute("aria-label", "Quantidade de " + piece.name + " " + piece.detail);
            if (picker.dataset.field) input.name = picker.dataset.field + "[" + piece.id + "]";
            const remove = element("button", "×", row);
            remove.type = "button"; remove.className = "studio-btn icon sm ghost";
            remove.setAttribute("aria-label", "Tirar " + piece.name + " da lista");
            remove.addEventListener("click", function () { wanted.delete(piece.id); row.remove(); total(); });
            wanted.set(piece.id, {piece: piece, input: input, row: row});
            total();
        };
        const close = function () { found.hidden = true; found.replaceChildren(); };
        const look = async function (enter) {
            const text = search.value.trim();
            const mine = ++turn;
            if (!text) { close(); return; }
            let pieces = [];
            try { pieces = await (await fetch(picker.dataset.picker + "?q=" + encodeURIComponent(text), {headers: {Accept: "application/json"}})).json(); } catch (error) { pieces = null; }
            if (mine !== turn) return;
            const exact = (pieces || []).filter(function (piece) { return piece.exact; });
            // O leitor digita o código e aperta Enter: a peça entra direto na lista.
            if (enter && exact.length === 1) { add(exact[0]); search.value = ""; close(); return; }
            found.replaceChildren();
            (pieces || []).forEach(function (piece) {
                const button = element("button", "", element("li", "", found));
                button.type = "button";
                const name = element("span", piece.name + " ", button);
                element("small", piece.detail, name);
                element("small", picker.dataset.fill ? piece.price : piece.free + " livre(s)", button);
                button.addEventListener("click", function () { add(piece); search.value = ""; close(); search.focus(); });
            });
            if (!pieces || !pieces.length) element("p", pieces ? "Nada encontrado." : "Sem resposta do servidor. Tente de novo.", element("li", "", found));
            found.hidden = false;
        };
        search.addEventListener("input", function () { clearTimeout(timer); timer = setTimeout(look, 250); });
        search.addEventListener("keydown", function (event) {
            if (event.key === "Enter") { event.preventDefault(); clearTimeout(timer); look(true); }
            if (event.key === "Escape") close();
        });
        document.addEventListener("click", function (event) { if (!event.target.closest(".dispatch-search")) close(); });
        picked.addEventListener("input", total);
        picker.querySelector("[data-clear]").addEventListener("click", function () { wanted.clear(); picked.replaceChildren(); total(); });
        picker.querySelector("[data-use-stock]")?.addEventListener("click", function () { wanted.forEach(function (row) { row.input.value = row.piece.stock; }); total(); });
        JSON.parse(picker.dataset.start || "[]").forEach(function (piece) { add(piece); });
        total();
    });

    // Etiquetas: começar no meio da folha só existe em folha, e lembra os ajustes desta impressora.
    const labels = document.querySelector("[data-labels]");
    if (labels) {
        const size = labels.elements.formato;
        const start = labels.elements.inicio;
        const saved = JSON.parse(localStorage.getItem("moveshop-etiquetas") || "{}");
        if (saved.formato && size.querySelector('[value="' + saved.formato + '"]')) size.value = saved.formato;
        ["direita", "baixo"].forEach(function (name) { if (saved[name]) labels.elements[name].value = saved[name]; });
        const fit = function () {
            const slots = Number(size.selectedOptions[0].dataset.slots);
            labels.querySelector("[data-sheet]").hidden = slots < 4;
            start.max = String(slots);
            if (slots < 4 || Number(start.value) > slots) start.value = "1";
        };
        size.addEventListener("change", fit);
        labels.addEventListener("submit", function (event) {
            if (!labels.elements.itens.value) { event.preventDefault(); labels.querySelector("[data-search]").focus(); return; }
            localStorage.setItem("moveshop-etiquetas", JSON.stringify({formato: size.value, direita: labels.elements.direita.value, baixo: labels.elements.baixo.value}));
        });
        fit();
    }
})();
