/* Pedido de troca: mostra só o que vale para o motivo escolhido e pede a conta ao servidor. */
(() => {
    const form = document.querySelector("[data-exchange]");
    if (!form) return;
    const allowed = JSON.parse(form.dataset.allowed), sum = form.querySelector("[data-sum]"), empty = sum.firstElementChild;
    const picked = (name) => form.querySelector(`[name="${name}"]:checked`)?.value || "";
    const whole = !form.querySelector("[name=reason]");
    let timer, turn = 0;

    const fit = () => {
        const reason = picked("reason"), list = allowed[reason] || Object.values(allowed).flat();
        form.querySelectorAll("[data-choice]").forEach((option) => {
            option.hidden = !list.includes(option.dataset.choice);
            if (option.hidden) option.querySelector("input").checked = false;
        });
        const now = [reason, whole ? "refund" : picked("resolution")];
        form.querySelectorAll("[data-when]").forEach((part) => {
            const piece = part.closest("[data-piece]");
            part.hidden = !part.dataset.when.split(" ").some((when) => now.includes(when)) || (piece && !piece.querySelector("[type=checkbox]").checked);
            part.querySelectorAll("input,select").forEach((field) => { field.disabled = part.hidden; });
        });
        form.querySelectorAll("[data-same]").forEach((option) => {
            option.hidden = option.disabled = !["defect", "wrong"].includes(reason);
            if (option.disabled && option.selected) option.parentElement.value = "";
        });
        form.querySelectorAll("[name^='quantity']").forEach((field) => { field.disabled = !field.closest("[data-piece]").querySelector("[type=checkbox]").checked; });
    };

    const node = (tag, text, className) => Object.assign(document.createElement(tag), { textContent: text, className: className || "" });
    const show = (data) => {
        const list = node("ul", "", "mini");
        data.rows.forEach(([name, value, detail]) => {
            const row = node("li", ""), left = node("span", name);
            if (detail) left.append(node("small", detail));
            row.append(left, node("span", value));
            list.append(row);
        });
        sum.replaceChildren(list);
        if (data.total) {
            const total = node("dl", "");
            total.append(node("dt", data.total[0], "total"), node("dd", data.total[1], "total"));
            sum.append(total);
        }
        data.notes.forEach((text) => sum.append(node("p", text, "hint")));
    };

    const count = async () => {
        const mine = ++turn;
        if (!whole && (!picked("reason") || !picked("resolution") || !form.querySelector("[data-piece] [type=checkbox]:checked"))) {
            sum.replaceChildren(empty);
            return;
        }
        sum.classList.add("is-busy");
        const data = new FormData(form);
        data.delete("photos[]");
        try {
            const answer = await (await fetch(form.dataset.exchange, { method: "POST", body: data, headers: { "X-Requested-With": "XMLHttpRequest" } })).json();
            if (mine !== turn) return;
            answer.rows ? show(answer) : sum.replaceChildren(node("p", answer.message, "hint"));
        } catch {
            if (mine === turn) sum.replaceChildren(node("p", "Não deu para calcular agora. O valor aparece na página do pedido depois do envio.", "hint"));
        }
        if (mine === turn) sum.classList.remove("is-busy");
    };
    const update = () => { fit(); clearTimeout(timer); timer = setTimeout(count, 150); };

    // Foto de celular passa do limite de envio de muito servidor. Ela vai já reduzida; se não der, vai como está.
    const shrink = async (file) => {
        try {
            const image = await createImageBitmap(file), scale = Math.min(1, 1600 / Math.max(image.width, image.height));
            const canvas = Object.assign(document.createElement("canvas"), { width: Math.round(image.width * scale), height: Math.round(image.height * scale) });
            const paint = canvas.getContext("2d");
            paint.fillStyle = "#fff";
            paint.fillRect(0, 0, canvas.width, canvas.height);
            paint.drawImage(image, 0, 0, canvas.width, canvas.height);
            const blob = await new Promise((done) => canvas.toBlob(done, "image/jpeg", 0.85));
            return blob && blob.size < file.size ? new File([blob], "foto.jpg", { type: "image/jpeg" }) : file;
        } catch { return file; }
    };
    form.querySelector("[type=file]")?.addEventListener("change", async ({ target }) => {
        const button = form.querySelector(".summary button"), box = new DataTransfer();
        button.disabled = true;
        for (const file of target.files) box.items.add(await shrink(file));
        target.files = box.files;
        button.disabled = false;
    });
    form.addEventListener("change", ({ target }) => { if (!["photos[]", "note", "pay_key"].includes(target.name)) update(); });
    update();
})();
