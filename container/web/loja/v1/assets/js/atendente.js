/* Atendente da loja: abre a janela, mostra a conversa e envia as mensagens. O texto que chega é sempre tratado como texto. */
const root = document.querySelector("[data-attendant]"), url = root.dataset.attendant;
const at = (selector) => root.querySelector(selector);
const open = at(".attendant__open"), box = at(".attendant__box"), talk = at(".attendant__talk"), status = at(".attendant__status");
const message = at("[data-message]"), text = message.elements.message, person = at(".attendant__person"), contact = at("[data-person]");
const OFFLINE = "Sem resposta da loja. Confira sua conexão e tente de novo.";
let csrf = "", busy = false, ready = null;

const make = (tag, className, content = "") => Object.assign(document.createElement(tag), { className, textContent: content });
const say = (content = "") => { status.textContent = content; };
const down = () => { talk.scrollTop = talk.scrollHeight; };

const add = ({ author, text: content, cards = [] }) => {
    talk.append(make("p", author === "customer" ? "attendant__mine" : "attendant__said", content));
    if (!cards.length) return;
    const list = make("ul", "attendant__cards");
    cards.forEach((card) => {
        const item = document.createElement("li"), link = document.createElement("a"), words = document.createElement("span");
        link.href = card.url;
        if (card.image) link.append(Object.assign(new Image(64, 64), { src: card.image, alt: "" }));
        words.append(make("strong", "", card.name), make("span", "", card.price));
        link.append(words);
        item.append(link);
        list.append(item);
    });
    talk.append(list);
};

const post = async (address, fields) => {
    const data = new FormData();
    Object.entries({ ...fields, csrf }).forEach(([name, value]) => data.set(name, value));
    const answer = await fetch(address, { method: "POST", body: data, headers: { "X-Requested-With": "XMLHttpRequest" } }).then((response) => response.json()).catch(() => ({ message: OFFLINE }));
    if (answer.message) throw new Error(answer.message);
    return answer;
};

const load = () => ready ??= fetch(url, { headers: { Accept: "application/json" } }).then((response) => response.json()).then((state) => {
    if (!state.csrf) throw new Error(state.message || OFFLINE);
    csrf = state.csrf;
    at("[data-demo]").hidden = state.real;
    const link = at("[data-whatsapp]");
    link.hidden = !state.whatsapp;
    if (state.whatsapp) link.href = state.whatsapp;
    else contact.querySelector("p").textContent = "Deixe o seu contato, e a loja responde.";
    state.messages.forEach(add);
    if (state.waiting) say("A loja já tem o seu contato e vai responder.");
    else person.hidden = !state.person;
}).catch((error) => { ready = null; say(error.message === "Failed to fetch" ? OFFLINE : error.message); });

const show = async (on) => {
    box.hidden = !on;
    root.classList.toggle("is-open", on);
    open.setAttribute("aria-expanded", String(on));
    try { on ? sessionStorage.setItem("atendente", "1") : sessionStorage.removeItem("atendente"); } catch { /* sem armazenamento, a janela só não reabre sozinha */ }
    if (!on) { open.focus(); return; }
    await load();
    down();
    if (matchMedia("(min-width: 700px)").matches) text.focus();
};

open.addEventListener("click", () => show(box.hidden));
at("[data-close]").addEventListener("click", () => show(false));
box.addEventListener("keydown", (event) => { if (event.key === "Escape") show(false); });
at("[data-ask]").addEventListener("click", () => { person.hidden = !person.hidden; if (!person.hidden) { person.scrollIntoView({ block: "nearest" }); contact.elements.name.focus(); } down(); });

const grow = () => { text.style.height = "auto"; text.style.height = `${Math.min(text.scrollHeight + 2, 120)}px`; };
text.addEventListener("input", grow);
text.addEventListener("keydown", (event) => { if (event.key === "Enter" && !event.shiftKey && !event.isComposing) { event.preventDefault(); message.requestSubmit(); } });

message.addEventListener("submit", async (event) => {
    event.preventDefault();
    const typed = text.value.trim();
    if (!typed || busy) return;
    busy = true;
    say();
    add({ author: "customer", text: typed });
    text.value = "";
    grow();
    const wait = make("p", "attendant__said attendant__wait", "Escrevendo…");
    talk.append(wait);
    down();
    try {
        await load();
        const answer = await post(url, { message: typed });
        wait.remove();
        add({ author: "assistant", ...answer });
        if (answer.person) person.hidden = false;
    } catch (error) {
        wait.remove();
        say(error.message);
        text.value = typed;
        grow();
        talk.querySelector(".attendant__mine:last-of-type")?.remove();
    }
    down();
    busy = false;
});

contact.addEventListener("submit", async (event) => {
    event.preventDefault();
    try {
        await load();
        say((await post(`${url}/pessoa`, { name: contact.elements.name.value, contact: contact.elements.contact.value })).success);
        person.hidden = true;
    } catch (error) { say(error.message); }
});

// O aviso de cookies também mora embaixo: enquanto ele está na tela, o botão sobe.
const consent = document.querySelector(".consent");
if (consent) {
    const lift = () => root.style.setProperty("--lift", consent.hidden ? "0px" : `${consent.offsetHeight + 14}px`);
    new MutationObserver(lift).observe(consent, { attributes: true, attributeFilter: ["hidden"] });
    addEventListener("resize", lift);
    lift();
}
document.body.classList.add("has-attendant");
open.hidden = false;
try { if (sessionStorage.getItem("atendente") && matchMedia("(min-width: 700px)").matches) { box.hidden = false; root.classList.add("is-open"); open.setAttribute("aria-expanded", "true"); load().then(down); } } catch { /* idem */ }
