const form = document.querySelector("[data-signup]");
if (form) {
    const { name, slug } = form.elements;
    const note = form.querySelector("[data-free]");
    let own = slug.value !== "";
    let timer;

    const check = () => {
        clearTimeout(timer);
        if (slug.value.length < 3) return;
        timer = setTimeout(async () => {
            const asked = slug.value;
            const answer = await fetch(`/endereco?nome=${encodeURIComponent(asked)}`).then((response) => response.json()).catch(() => null);
            if (!answer || asked !== slug.value) return;
            note.textContent = answer.message;
            note.className = answer.free ? "yes" : "no";
        }, 400);
    };
    name.addEventListener("input", () => {
        if (own) return;
        slug.value = name.value.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase().replace(/[^a-z0-9]+/g, "-").replace(/^[^a-z]+|-+$/g, "").slice(0, 40).replace(/-+$/, "");
        check();
    });
    slug.addEventListener("input", () => { own = slug.value !== ""; check(); });

    // Começa com poucos layouts à vista. O escolhido nunca some.
    const first = matchMedia("(max-width: 820px)").matches ? 6 : 9;
    const cards = [...form.querySelectorAll("[data-of]")];
    const more = form.querySelector("[data-more]");
    const group = form.querySelector("[data-group]");
    let all = false;
    const show = () => {
        const fits = cards.filter((card) => !group.value || card.dataset.of === group.value);
        // Lugar para o escolhido, quando ele está mais para baixo.
        const limit = first - (cards.some((card) => card.querySelector("input").checked && !fits.slice(0, first).includes(card)) ? 1 : 0);
        cards.forEach((card) => {
            const place = fits.indexOf(card);
            card.hidden = !card.querySelector("input").checked && (place < 0 || (!all && place >= limit));
        });
        more.hidden = all || fits.length <= first;
        more.textContent = `Ver os ${fits.length} layouts`;
    };
    more.addEventListener("click", () => { all = true; show(); });
    group.addEventListener("change", () => { all = false; show(); });
    show();
}

const wait = document.querySelector("[data-wait]");
if (wait) {
    const timer = setInterval(async () => {
        const answer = await fetch(`${location.pathname}/estado`).then((response) => response.json()).catch(() => null);
        // No cadastro, espera o fim; na mensalidade, qualquer mudança.
        const signup = location.pathname.startsWith("/loja/");
        if (answer && (signup ? ["done", "failed", "discarded"].includes(answer.status) : answer.status !== wait.dataset.wait)) {
            clearInterval(timer);
            location.reload();
        }
    }, 2000);
}

// Cancelar pede dois toques, sem abrir janela.
document.querySelector("[data-sure]")?.addEventListener("click", (event) => {
    const button = event.currentTarget;
    if (button.dataset.sure !== "sim") {
        event.preventDefault();
        button.dataset.sure = "sim";
        button.textContent = "Confirmar cancelamento";
    }
});

// O total acompanha o plano e o espaço escolhidos. Quem cobra é o servidor, que refaz a conta.
const buy = document.querySelector("[data-total]");
if (buy) {
    const line = buy.querySelector(".total");
    const money = new Intl.NumberFormat("pt-BR", { style: "currency", currency: "BRL" });
    const sum = () => {
        const plan = buy.querySelector("[name=plan]:checked");
        const extra = buy.elements.extra;
        // Plano sem limite não precisa de espaço extra.
        extra.disabled = plan?.hasAttribute("data-free") ?? false;
        line.hidden = !plan;
        if (plan) line.lastElementChild.textContent = money.format(Number(plan.dataset.price) + (extra.disabled ? 0 : Number(extra.selectedOptions[0].dataset.price)));
    };
    buy.addEventListener("change", sum);
    sum();
}
