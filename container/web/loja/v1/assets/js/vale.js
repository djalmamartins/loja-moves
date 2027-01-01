/* Compra do vale: o cartão ao lado muda junto, e só aparecem os pagamentos que aceitam o valor. Quem confere é o servidor. */
(() => {
    const form = document.querySelector("[data-voucher-form]");
    if (!form) return;
    const $ = (selector) => form.querySelector(selector);
    const money = (cents) => (cents / 100).toLocaleString("pt-BR", { style: "currency", currency: "BRL" });
    const show = (name, text) => form.querySelectorAll(`[data-show="${name}"]`).forEach((part) => { part.textContent = text; });
    const initial = { to: $("[data-show=to]").textContent, from: $("[data-show=from]").textContent };
    const cents = () => {
        const chosen = $("[name=value]:checked");
        if (chosen?.dataset.cents) return Number(chosen.dataset.cents);
        const typed = (form.elements.other?.value || "").replace(/[^\d,.]/g, "");
        const clean = typed.includes(",") ? typed.replace(/\./g, "").replace(",", ".") : typed.replace(/\.(?=\d{3}(\D|$))/g, "");
        return Math.round((parseFloat(clean) || 0) * 100);
    };
    const fit = () => {
        const value = cents(), other = $("[data-other]");
        if (other) other.hidden = $("[name=value]:checked")?.value !== "outro";
        show("value", money(value));
        show("to", form.elements.to_name.value.trim() || initial.to);
        show("from", form.elements.from_name.value.trim() || form.elements.name.value.trim().split(" ")[0] || initial.from);
        const note = form.elements.message.value.trim();
        show("message", note);
        $("[data-show=message]").hidden = !note;
        $("[data-to-email]").hidden = $("[name=send]:checked").value !== "email";
        const options = [...form.querySelectorAll("[data-min]")];
        options.forEach((option) => {
            const max = Number(option.dataset.max);
            option.hidden = value > 0 && (value < Number(option.dataset.min) || (max > 0 && value > max));
            if (option.hidden) option.querySelector("input").checked = false;
        });
        $("[data-no-payment]").hidden = options.some((option) => !option.hidden);
    };
    form.addEventListener("input", fit);
    form.addEventListener("change", (event) => {
        if (event.target.name === "value") document.getElementById("erro-value").textContent = "";
        if (event.target.value === "outro") form.elements.other.focus();
    });
    fit();
})();
