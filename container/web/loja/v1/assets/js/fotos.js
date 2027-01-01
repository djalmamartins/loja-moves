/* Tela de carregamento das fotos. Vai dentro da página, antes delas, e vale também para as que chegam depois. */
(() => {
    const root = document.documentElement;
    root.classList.add("fotos");
    const photo = (target) => target instanceof HTMLImageElement && target.matches("[data-photo]");
    const ready = (img) => {
        if (img.classList.contains("is-ready")) return;
        // Já estava no navegador: aparece direto. Só a que demorou chega com transição.
        const asked = performance.getEntriesByName(img.currentSrc).pop();
        img.classList.add("is-ready");
        near.unobserve(img);
        if (asked && asked.duration > 80) img.classList.add("is-fresh");
    };
    // load e error não sobem pela página, mas passam por aqui na ida.
    document.addEventListener("load", (event) => { if (photo(event.target)) ready(event.target); }, true);
    document.addEventListener("error", (event) => {
        const img = event.target;
        if (!photo(img) || img.classList.contains("is-failed")) return;
        // Primeiro tenta o tamanho principal; se também falhar, fica o desenho de "sem foto".
        const source = img.parentElement?.matches("picture") ? [...img.parentElement.querySelectorAll("source")] : [];
        if (img.srcset || source.length) {
            source.forEach((other) => other.remove());
            img.removeAttribute("srcset");
            img.src = img.getAttribute("src");
            return;
        }
        img.classList.add("is-failed");
        img.src = `${document.body.dataset.base}/container/shared/assets/images/sem-foto.svg`;
    }, true);
    // O brilho só roda perto da tela. Longe dela, o fundo parado basta.
    const near = new IntersectionObserver((entries) => entries.forEach((entry) => entry.target.classList.toggle("is-near", entry.isIntersecting)), { rootMargin: "200px" });
    const watch = (node) => {
        if (node.nodeType !== 1) return;
        (photo(node) ? [node] : node.querySelectorAll("img[data-photo]")).forEach((img) => (img.complete && img.naturalWidth ? ready(img) : near.observe(img)));
    };
    new MutationObserver((changes) => changes.forEach((change) => change.addedNodes.forEach(watch))).observe(root, { childList: true, subtree: true });
    const warm = (event) => event.target.closest?.(".card")?.classList.add("is-warm");
    document.addEventListener("pointerover", warm, { passive: true });
    document.addEventListener("focusin", warm);
})();
