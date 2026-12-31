const menu = document.querySelector("[data-menu]");
menu?.addEventListener("click", () => {
    const open = menu.getAttribute("aria-expanded") !== "true";
    menu.setAttribute("aria-expanded", String(open));
    menu.setAttribute("aria-label", open ? "Fechar menu" : "Abrir menu");
});

document.querySelectorAll("[data-ask]").forEach((button) => button.addEventListener("click", (event) => {
    if (!confirm(button.dataset.ask)) event.preventDefault();
}));

document.querySelectorAll("[data-copy]").forEach((copy) => copy.addEventListener("click", async (event) => {
    const button = event.currentTarget;
    const input = button.previousElementSibling;
    input.select();
    try {
        await navigator.clipboard.writeText(input.value);
    } catch {
        document.execCommand("copy");
    }
    button.textContent = "Copiado";
}));

// O nome curto e o endereço acompanham o nome até alguém mexer neles.
const form = document.querySelector("[data-new]");
if (form) {
    const { name, slug, host } = form.elements;
    const own = { slug: slug.value !== "", host: host.value !== "" };
    const fill = () => {
        if (!own.slug) slug.value = name.value.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase().replace(/[^a-z0-9]+/g, "-").replace(/^[^a-z]+|-+$/g, "").slice(0, 40).replace(/-+$/, "");
        if (!own.host && form.dataset.domain) host.value = slug.value ? `${slug.value}.${form.dataset.domain}` : "";
    };
    name.addEventListener("input", fill);
    slug.addEventListener("input", () => { own.slug = slug.value !== ""; fill(); });
    host.addEventListener("input", () => { own.host = host.value !== ""; });
}

// Enquanto há pedido andando, a página se atualiza quando algo muda. Quem está digitando não é interrompido.
const progress = document.querySelector("[data-progress]");
if (progress && /pending|running/.test(progress.dataset.progress)) {
    const timer = setInterval(async () => {
        try {
            const answer = await fetch(`/andamento?loja=${encodeURIComponent(progress.dataset.shop)}`, { redirect: "error" });
            const typing = document.activeElement?.matches("input, select") && document.activeElement.value !== "";
            if ((await answer.json()).mark !== progress.dataset.progress && !typing) {
                clearInterval(timer);
                location.reload();
            }
        } catch {
            clearInterval(timer);
        }
    }, 2000);
}
