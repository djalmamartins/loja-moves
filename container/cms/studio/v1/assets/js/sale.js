// Venda pela conversa.
(function () {
    const element = function (tag, text, parent, className) {
        const node = document.createElement(tag);
        if (text) node.textContent = text;
        if (className) node.className = className;
        parent?.append(node);
        return node;
    };
    const photo = function (path, parent) {
        const node = element(path ? "img" : "span", "", parent, "sale-photo");
        if (path) { node.src = path; node.alt = ""; }
    };

    // Link pronto: copiar e abrir a conversa com o texto como está na tela.
    const share = document.querySelector("[data-share]");
    if (share) {
        const from = function (name) { return share.querySelector('[data-copy-from="' + name + '"]'); };
        share.addEventListener("click", async function (event) {
            const button = event.target.closest("[data-copy]");
            if (!button) return;
            const source = from(button.dataset.copy);
            try { await navigator.clipboard.writeText(source.value); } catch (error) { source.select(); document.execCommand("copy"); }
            button.dataset.label ||= button.textContent;
            button.textContent = "Copiado";
            setTimeout(function () { button.textContent = button.dataset.label; }, 2500);
        });
        const whatsapp = share.querySelector("[data-whatsapp]");
        whatsapp.addEventListener("click", function () { whatsapp.href = whatsapp.dataset.whatsapp + "?text=" + encodeURIComponent(from("text").value); });
    }

    const form = document.querySelector("[data-sale]");
    if (!form) return;
    const $ = function (selector) { return form.querySelector(selector); };
    const field = function (name) { return form.elements[name]; };
    const wanted = new Map();
    const list = $("[data-items]");
    const problem = $("[data-problem]");
    const go = $("[data-go]");

    // O que aparece depende de duas escolhas: como o cliente paga e como recebe.
    const show = function () {
        const paid = field("mode").value === "paid";
        form.querySelectorAll("[data-for]").forEach(function (node) { node.hidden = (node.dataset.for === "paid") !== paid; });
        const current = form.querySelector("[name=delivery]:checked");
        if (!current || current.closest("[data-for]")?.hidden) form.querySelector("[name=delivery][value=" + (paid ? "handed" : "choose") + "]").checked = true;
        const delivery = field("delivery").value;
        form.querySelectorAll("[data-when]").forEach(function (node) { node.hidden = node.dataset.when !== delivery; });
        $("[data-address]").hidden = delivery === "pickup" || delivery === "handed";
        go.textContent = paid ? "Registrar venda" : "Gerar link";
    };

    // Contas: sempre as do servidor, as mesmas do fechamento da loja.
    let timer = 0;
    let turn = 0;
    const draw = function (sum) {
        const box = $("[data-sum]");
        box.replaceChildren();
        const row = function (label, value, className) { element("dt", label, box, className); element("dd", value, box, className); };
        row("Subtotal", sum.subtotal || "R$ 0,00");
        (sum.discounts || []).forEach(function (line) { row(line[0], line[1]); });
        if (!sum.empty) row("Entrega", sum.freight);
        row("Total", sum.total || "R$ 0,00", "total");
        if (sum.pix) row("Pagando no Pix", sum.pix, "pix");
        if (sum.gift) row("Brinde", sum.gift);
        const lines = new Map((sum.lines || []).map(function (line) { return [line.id, line]; }));
        let bad = sum.problem || "";
        wanted.forEach(function (item, id) {
            const line = lines.get(id);
            item.total.textContent = line ? line.total : "";
            item.warning.textContent = line ? line.problem : "não está mais à venda";
            item.warning.hidden = !item.warning.textContent;
            bad ||= item.warning.textContent && item.name + ": " + item.warning.textContent + ".";
        });
        problem.textContent = bad;
        problem.hidden = !bad;
        const quotes = $("[data-quotes]");
        const before = form.querySelector("[name=quote]:checked")?.value;
        quotes.replaceChildren();
        (sum.quotes || []).forEach(function (quote) {
            const label = element("label", "", quotes, "studio-check");
            const radio = element("input", "", label);
            Object.assign(radio, {type: "radio", name: "quote", value: quote.id, checked: quote.id === before});
            const text = element("span", quote.label, label);
            element("small", quote.deadline, text);
            element("b", quote.price, label);
        });
        if (!(sum.quotes || []).length) element("p", wanted.size ? "Informe o CEP para ver as opções." : "Escolha os produtos antes de calcular.", quotes, "loja-help");
        // Uma opção só, ou nenhuma escolhida ainda: a mais barata vem marcada.
        if ((sum.quotes || []).length && !form.querySelector("[name=quote]:checked")) { quotes.querySelector("input").checked = true; count(); }
    };
    const count = function () {
        clearTimeout(timer);
        timer = setTimeout(async function () {
            const mine = ++turn;
            try {
                const response = await fetch(form.dataset.preview, {method: "POST", body: new FormData(form), headers: {"X-Requested-With": "XMLHttpRequest", Accept: "application/json"}});
                const sum = await response.json();
                if (mine !== turn) return;
                if (sum.message) {
                    const holder = document.createElement("template");
                    holder.innerHTML = sum.message;
                    problem.textContent = holder.content.textContent.trim();
                    problem.hidden = false;
                } else draw(sum);
            } catch (error) {
                if (mine !== turn) return;
                problem.textContent = "Sem resposta do servidor. Os valores podem estar desatualizados.";
                problem.hidden = false;
            }
        }, 250);
    };

    const add = function (piece) {
        const known = wanted.get(piece.id);
        if (known) { known.input.value = Number(known.input.value) + (piece.quantity || 1); count(); return; }
        const row = element("li", "", list);
        photo(piece.image, row);
        const text = element("div", "", row);
        element("strong", piece.name, text);
        element("small", piece.detail, text);
        const warning = element("small", "", text, "bad");
        warning.hidden = true;
        const input = element("input", "", row, "studio-input");
        Object.assign(input, {type: "number", min: "1", max: "999", value: piece.quantity || 1, name: "items[" + piece.id + "]"});
        input.setAttribute("aria-label", "Quantidade de " + piece.name + " " + piece.detail);
        const total = element("output", "", row);
        const remove = element("button", "×", row, "studio-btn icon sm ghost");
        remove.type = "button";
        remove.setAttribute("aria-label", "Tirar " + piece.name);
        remove.addEventListener("click", function () { wanted.delete(piece.id); row.remove(); $("[data-no-items]").hidden = wanted.size > 0; count(); });
        wanted.set(piece.id, {name: piece.name, input: input, total: total, warning: warning});
        $("[data-no-items]").hidden = true;
        count();
    };

    // Conjunto: uma escolha por parte. A opção em comum, como a cor, vale para todas.
    const assemble = function (set) {
        const box = $("[data-set]");
        box.replaceChildren();
        element("strong", set.name, box);
        const parts = element("div", "", box, "sale-set__parts");
        const selects = set.parts.map(function (part) {
            const label = element("label", part.label, parts, "studio-field studio-label");
            return element("select", "", label, "studio-select");
        });
        const fill = function (match, keep) {
            selects.forEach(function (select, i) {
                if (select === keep) return;
                const before = select.value;
                select.replaceChildren(new Option("Escolha", ""));
                set.parts[i].options.forEach(function (option) { if (!match || !option.match || option.match === match) select.add(new Option(option.text + " · " + option.price, option.id)); });
                if (Array.from(select.options).some(function (option) { return option.value === before; })) select.value = before;
            });
        };
        fill("", null);
        const chosen = function (i) { return set.parts[i].options.find(function (option) { return String(option.id) === selects[i].value; }); };
        selects.forEach(function (select, i) { select.addEventListener("change", function () { fill(chosen(i)?.match || "", chosen(i)?.match ? select : null); }); });
        const actions = element("div", "", box, "loja-actions");
        const put = element("button", "Pôr no pedido", actions, "studio-btn");
        put.type = "button";
        put.addEventListener("click", function () {
            const empty = selects.find(function (select) { return !select.value; });
            if (empty) { empty.focus(); return; }
            selects.forEach(function (select, i) { add(chosen(i)); });
            box.hidden = true;
        });
        const close = element("button", "Cancelar", actions, "studio-btn ghost");
        close.type = "button";
        close.addEventListener("click", function () { box.hidden = true; });
        box.hidden = false;
        selects[0]?.focus();
    };

    // Buscas de produto e de cliente, iguais por fora.
    const finder = function (input, found, address, line, pick) {
        if (!input) return;
        let wait = 0;
        let step = 0;
        const close = function () { found.hidden = true; found.replaceChildren(); };
        const look = async function (enter) {
            const text = input.value.trim();
            const mine = ++step;
            if (text.length < 2) { close(); return; }
            let rows = null;
            try { rows = await (await fetch(address() + encodeURIComponent(text), {headers: {Accept: "application/json"}})).json(); } catch (error) { rows = null; }
            if (mine !== step) return;
            const exact = (rows || []).filter(function (row) { return row.exact && row.free > 0; });
            // O leitor de código de barras digita e aperta Enter.
            if (enter && exact.length === 1) { pick(exact[0]); input.value = ""; close(); return; }
            found.replaceChildren();
            (rows || []).forEach(function (row) {
                const button = element("button", "", element("li", "", found));
                button.type = "button";
                line(row, button);
                button.addEventListener("click", function () { pick(row); input.value = ""; close(); });
            });
            if (!rows || !rows.length) element("p", rows ? "Nada encontrado." : "Sem resposta do servidor. Tente de novo.", element("li", "", found));
            found.hidden = false;
        };
        input.addEventListener("input", function (event) { event.stopPropagation(); clearTimeout(wait); wait = setTimeout(look, 250); });
        input.addEventListener("keydown", function (event) {
            if (event.key === "Enter") { event.preventDefault(); clearTimeout(wait); look(true); }
            if (event.key === "Escape") close();
        });
        document.addEventListener("click", function (event) { if (!found.parentNode.contains(event.target)) close(); });
    };
    finder($("[data-find-product]"), $("[data-product-list]"), function () { return form.dataset.products + "?account=" + field("account").value + "&q="; }, function (row, button) {
        photo(row.image, button);
        const text = element("span", "", button);
        element("strong", row.name, text);
        element("small", row.detail, text);
        const side = element("span", "", button);
        element("strong", row.price, side);
        if (!row.parts) { element("small", row.free > 0 ? row.free + (row.free === 1 ? " livre" : " livres") : "sem estoque", side); button.disabled = row.free < 1; }
    }, function (row) { row.parts ? assemble(row) : add(row); });
    const personal = ["name", "phone", "email", "document", "zipcode", "street", "number", "complement", "district", "city"];
    const use = function (customer) {
        personal.forEach(function (name) { field(name).value = customer[name] || ""; });
        field("account").value = customer.account || 0;
        $("[data-account]").hidden = !customer.account;
        count();
    };
    finder($("[data-find-customer]"), $("[data-customer-list]"), function () { return form.dataset.customers + "?q="; }, function (row, button) {
        button.className = "plain";
        const text = element("span", "", button);
        element("strong", row.name, text);
        element("small", [row.email, row.phone, row.city].filter(Boolean).join(" · "), text);
    }, use);
    $("[data-forget]").addEventListener("click", function () { use({}); });

    // Endereço pelo CEP, sem apagar o que já foi escrito.
    let asked = "";
    field("zipcode").addEventListener("input", async function () {
        const zipcode = field("zipcode").value.replace(/\D/g, "");
        if (zipcode.length !== 8 || zipcode === asked) return;
        asked = zipcode;
        try {
            const found = await (await fetch(form.dataset.cep + "/" + zipcode)).json();
            if (asked === zipcode && found.city) ["street", "district", "city"].forEach(function (name) { if (found[name]) field(name).value = found[name]; });
        } catch (error) { /* a pessoa preenche à mão */ }
    });

    const counted = ["discount", "discount_kind", "zipcode", "agreed_price", "received", "mode", "delivery", "quote"];
    form.addEventListener("input", function (event) { if (counted.includes(event.target.name) || event.target.name.startsWith("items[")) count(); });
    form.addEventListener("change", show);
    JSON.parse(form.dataset.start).forEach(add);
    show();
})();
