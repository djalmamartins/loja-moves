const toggle = (button, open) => button.setAttribute("aria-expanded", String(open));
const menu = document.querySelector("[data-menu]");
menu?.addEventListener("click", () => toggle(menu, menu.getAttribute("aria-expanded") !== "true"));

// O menu grande abre ao passar o mouse, no computador, e pelo botão em qualquer aparelho.
const mega = document.querySelector("[data-mega]");
if (mega) {
    const button = mega.querySelector("button");
    let timer;
    const show = (open) => { clearTimeout(timer); mega.toggleAttribute("data-open", open); toggle(button, open); };
    const mouse = matchMedia("(hover: hover) and (min-width: 1001px)");
    mega.addEventListener("pointerenter", () => { if (mouse.matches) { clearTimeout(timer); timer = setTimeout(show, 90, true); } });
    mega.addEventListener("pointerleave", () => { if (mouse.matches) { clearTimeout(timer); timer = setTimeout(show, 180, false); } });
    button.addEventListener("click", () => show(!mega.hasAttribute("data-open")));
    mega.addEventListener("focusout", (event) => { if (event.relatedTarget && !mega.contains(event.relatedTarget)) show(false); });
    mega.addEventListener("click", (event) => { if (event.target.closest(".mega__box a")) { show(false); if (menu) toggle(menu, false); } });
    document.addEventListener("keydown", (event) => { if (event.key === "Escape" && mega.hasAttribute("data-open")) { show(false); button.focus(); } });
    document.addEventListener("click", (event) => { if (!mega.contains(event.target)) show(false); });
}

// "Eu vendo": troca a loja à mostra e leva a escolha para o botão.
const hero = document.querySelector("[data-hero]");
if (hero) {
    const stage = hero.querySelector(".hero__stage");
    const picks = [...hero.querySelectorAll("[data-pick]")];
    const [wide, phone] = stage ? stage.querySelectorAll("img") : [];
    const load = (src) => new Promise((done) => { const image = new Image(); image.onload = image.onerror = done; image.src = src; });
    let last;
    picks.forEach((pick) => pick.addEventListener("click", async (event) => {
        if (event.metaKey || event.ctrlKey || event.shiftKey) return;
        event.preventDefault();
        last = pick;
        const { pick: slug, cover, phone: small, hue } = pick.dataset;
        picks.forEach((item) => item === pick ? item.setAttribute("aria-current", "true") : item.removeAttribute("aria-current"));
        hero.querySelector("[data-start]").href = `/comecar?layout=${slug}`;
        hero.querySelector("[data-look]").href = `/layouts/${slug}`;
        stage.dataset.busy = "";
        await Promise.all([load(cover), load(small), new Promise((done) => setTimeout(done, 200))]);
        if (last !== pick) return;
        hero.style.setProperty("--hue", hue);
        wide.src = cover;
        wide.alt = `Loja de exemplo no computador, layout ${pick.textContent}`;
        phone.src = small;
        delete stage.dataset.busy;
    }));
}

// Busca e filtro das listas de layouts e de integrações.
const plain = (text) => text.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase();
document.querySelectorAll("[data-filter]").forEach((area) => {
    const finder = area.querySelector(".finder");
    const search = finder.querySelector("[type=search]");
    const items = [...area.querySelectorAll("[data-words]")].map((node) => ({ node, words: plain(node.dataset.words) }));
    const count = area.querySelector("[data-count]");
    const show = () => {
        const group = finder.querySelector("[type=radio]:checked").value;
        // "pneus" acha "pneu", e o contrário também.
        const asked = plain(search.value).split(/\s+/).filter(Boolean).map((word) => word.length > 3 ? word.replace(/s$/, "") : word);
        let total = 0;
        items.forEach(({ node, words }) => {
            node.hidden = !((!group || node.dataset.group === group) && asked.every((word) => words.includes(word)));
            total += node.hidden ? 0 : 1;
        });
        count.textContent = `${total} ${total === 1 ? count.dataset.one : count.dataset.many}`;
        count.hidden = total === 0;
        area.querySelector("[data-none]").hidden = total > 0;
    };
    finder.hidden = false;
    finder.addEventListener("input", show);
    show();
});
