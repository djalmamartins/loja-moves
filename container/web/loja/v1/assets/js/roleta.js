/* Roleta e cadastro de contatos. O sorteio é do servidor; aqui só se mostra o resultado. */
const calm = matchMedia("(prefers-reduced-motion: reduce)").matches;
const OFFLINE = "Sem resposta da loja. Confira sua conexão e tente de novo.";

/* Envia, mostra o erro ao lado do botão e chama done com a resposta boa. */
const wire = (form, done) => form.addEventListener("submit", async (event) => {
    event.preventDefault();
    if (form.dataset.busy) return;
    const note = form.querySelector("[data-wheel-error]"), button = form.querySelector("button");
    form.dataset.busy = "1";
    button.classList.add("is-busy");
    note.textContent = "";
    try {
        const answer = await (await fetch(form.action, { method: "POST", body: new FormData(form), headers: { "X-Requested-With": "XMLHttpRequest" } })).json();
        if (answer.message) note.textContent = answer.message; else await done(answer);
    } catch {
        note.textContent = OFFLINE;
    }
    delete form.dataset.busy;
    button.classList.remove("is-busy");
});

const turn = (box, prize) => new Promise((resolve) => {
    const disc = box.querySelector(".wheel__disc"), slice = box.querySelector(`[data-slice="${prize}"]`);
    if (!disc || !slice) { resolve(); return; }
    disc.style.setProperty("--turn", `${(calm ? 0 : 1800) + 360 - Number(slice.dataset.angle)}deg`);
    if (calm) { resolve(); return; }
    disc.classList.add("is-turning");
    disc.scrollIntoView({ block: "nearest", behavior: "smooth" });
    setTimeout(resolve, 4400);
});

const wheel = (box) => {
    const at = (name) => box.querySelector(`[data-wheel-${name}]`);
    wire(at("form"), async ({ won }) => {
        await turn(box, won.prize);
        at("said").textContent = won.wins ? at("said").dataset.text : "";
        at("label").textContent = won.label;
        at("terms").textContent = won.wins ? `${won.text} Use até ${won.until}.` : "";
        at("coupon").textContent = won.code;
        at("code").hidden = at("how").hidden = !won.wins;
        at("ask").hidden = true;
        at("result").hidden = false;
        at("result").focus();
        box.dispatchEvent(new CustomEvent("roleta:fim", { bubbles: true }));
    });
    at("copy").addEventListener("click", async ({ target }) => {
        try { await navigator.clipboard.writeText(at("coupon").textContent); target.textContent = "Copiado"; } catch { getSelection().selectAllChildren(at("coupon")); }
    });
};

document.querySelectorAll("[data-capture]").forEach((section) => {
    section.querySelectorAll("[data-wheel]").forEach(wheel);
    const form = section.querySelector("[data-capture-form]");
    if (form) wire(form, () => {
        section.querySelector("[data-capture-ask]").hidden = true;
        const done = section.querySelector("[data-capture-done]");
        done.hidden = false;
        done.focus();
    });
});

/* Pop-up: espera a vez, abre uma vez e respeita quem fechou. */
const setup = document.getElementById("roleta");
const memory = { get: (store, key) => { try { return store.getItem(key); } catch { return null; } }, set: (store, key, value) => { try { store.setItem(key, value); } catch { /* navegador sem armazenamento: só não lembra */ } } };
if (setup && !document.querySelector("[data-capture]")) {
    const { url, css, id, trigger, delay, again } = setup.dataset, KEY = `loja:roleta:${id}`;
    // Uma vez por dia vale pelo dia do calendário: quem viu ontem à noite vê de novo hoje.
    const until = () => { const day = new Date(); day.setHours(0, 0, 0, 0); day.setDate(day.getDate() + Number(again)); return Math.max(day.getTime(), 1); };
    const rest = () => memory.set(localStorage, KEY, String(until()));
    // Em toda visita, aparece uma vez e espera a próxima.
    const seen = () => memory.set(sessionStorage, `${KEY}:vista`, "1");
    let opened = false, tab = null;
    const styles = () => new Promise((resolve) => {
        const link = Object.assign(document.createElement("link"), { rel: "stylesheet", href: css });
        link.onload = link.onerror = resolve;
        document.head.append(link);
    });
    let styled = null;
    const open = async () => {
        if (opened) return;
        opened = true;
        styled ??= styles();
        const [response] = await Promise.all([fetch(url).catch(() => null), styled]);
        if (!response || response.status !== 200) { opened = false; tab?.remove(); return; }
        const dialog = document.createElement("dialog");
        dialog.className = "wheel-dialog";
        dialog.innerHTML = `<button class="wheel-dialog__close" type="button" aria-label="Fechar">×</button>${await response.text()}`;
        dialog.setAttribute("aria-labelledby", `roleta-${id}-titulo`);
        document.body.append(dialog);
        const box = dialog.querySelector("[data-wheel]");
        dialog.style.cssText = box.getAttribute("style") || "";
        wheel(box);
        dialog.querySelector(".wheel-dialog__close").addEventListener("click", () => dialog.close());
        let outside = false;
        dialog.addEventListener("pointerdown", (event) => { outside = event.target === dialog; });
        dialog.addEventListener("click", (event) => { if (outside && event.target === dialog) dialog.close(); });
        dialog.addEventListener("close", () => { dialog.remove(); opened = false; });
        // Quem já girou não vê de novo nesta página.
        box.addEventListener("roleta:fim", () => { tab?.remove(); rest(); seen(); });
        // O foco começa no quadro: o leitor de tela lê o título e o Tab vai ao botão de fechar.
        dialog.tabIndex = -1;
        dialog.showModal();
        // Conta quando aparece, e não só ao fechar: quem muda de página com ela aberta também já viu.
        if (trigger !== "button") { rest(); seen(); }
        dialog.focus();
    };
    // Não entra por cima do aviso de cookies, de um menu aberto nem de quem está digitando.
    const busy = () => document.hidden || document.querySelector(".consent:not([hidden]),dialog[open],.menu.is-open,[aria-expanded=true][aria-controls]") || document.activeElement?.matches("input,textarea,select");
    const soon = () => { if (busy()) setTimeout(soon, 1500); else open(); };
    if (Number(memory.get(localStorage, KEY) || 0) < Date.now() && !memory.get(sessionStorage, `${KEY}:vista`)) {
        if (trigger === "button") {
            styled = styles();
            styled.then(() => {
                tab = setup.content.firstElementChild.cloneNode(true);
                tab.querySelector("[data-wheel-open]").addEventListener("click", open);
                tab.querySelector(".wheel-tab__close").addEventListener("click", () => { rest(); seen(); tab.remove(); });
                document.body.append(tab);
            });
        } else if (trigger === "scroll") {
            const look = () => { if (scrollY + innerHeight / 2 > document.documentElement.scrollHeight / 2) { removeEventListener("scroll", look); soon(); } };
            addEventListener("scroll", look, { passive: true });
        } else if (trigger === "exit" && matchMedia("(hover:hover)").matches) {
            const look = (event) => { if (event.clientY <= 0 && !event.relatedTarget) { document.removeEventListener("mouseout", look); soon(); } };
            document.addEventListener("mouseout", look);
        } else {
            // Conta desde a primeira página da visita, para quem navega rápido também ver. Sem mouse, a saída vira tempo.
            const start = Number(memory.get(sessionStorage, KEY)) || Date.now();
            memory.set(sessionStorage, KEY, String(start));
            setTimeout(soon, Math.max(1500, start + Number(delay) * 1000 - Date.now()));
        }
    }
}
