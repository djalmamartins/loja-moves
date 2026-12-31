// Editor de visuais da loja e do checkout: guarda sozinho e mostra a prévia ao lado. Só "Publicar" muda a loja.
document.addEventListener("DOMContentLoaded", function () {
    const editor = document.querySelector("[data-look-editor]");
    if (!editor) return;
    const form = editor.querySelector("form");
    const stage = editor.querySelector("[data-look-stage]");
    const status = document.querySelector("[data-look-status]");
    let timer = 0, saving = null, dirty = false, stopped = false;
    let device = matchMedia("(max-width:1024px)").matches ? "phone" : "desktop";

    const say = function (text, bad) { status.textContent = text; status.classList.toggle("is-bad", Boolean(bad)); };
    const post = function (data) {
        data.set("csrf", form.elements.csrf.value);
        data.set("look", form.elements.look.value);
        data.set("revision", form.elements.revision.value);
        return fetch(form.getAttribute("action"), {method: "POST", body: data, headers: {"X-Requested-With": "XMLHttpRequest", Accept: "application/json"}}).then(function (response) { return response.json(); }).then(function (answer) {
            if (!answer.message) return answer;
            const holder = document.createElement("div");
            holder.innerHTML = answer.message;
            throw new Error(holder.textContent.trim());
        }).catch(function (error) { throw error.message === "Failed to fetch" ? new Error("Sem conexão. As edições não foram guardadas.") : error; });
    };
    const save = function () {
        clearTimeout(timer);
        if (saving) return saving.then(save);
        if (!dirty) return Promise.resolve();
        dirty = false;
        say("Guardando…");
        const data = new FormData(form);
        const files = Array.from(form.querySelectorAll("input[type=file]")).filter(function (input) { return input.files.length; });
        data.set("action", "draft");
        saving = post(data).then(function (answer) {
            form.elements.revision.value = answer.revision;
            files.forEach(function (input) { input.value = ""; });
            Object.entries(answer.pictures).forEach(function ([name, src]) { form.querySelector('[data-brand="' + name + '"]').src = src; });
            document.querySelectorAll("[data-needs-changes]").forEach(function (button) { button.disabled = !answer.pending; });
            say(answer.pending || !document.querySelector("[data-needs-changes]") ? "Edições guardadas. A loja ainda não mudou." : "É o que está na loja agora.");
            show();
        }).catch(function (error) {
            dirty = true;
            say(error.message, true);
            throw error;
        }).finally(function () { saving = null; });
        return saving;
    };
    const touch = function (delay) {
        if (stopped) return;
        dirty = true;
        clearTimeout(timer);
        timer = setTimeout(function () { save().catch(function () {}); }, delay);
    };
    window.addEventListener("beforeunload", function (event) { if (!stopped && (dirty || saving)) event.preventDefault(); });
    form.addEventListener("submit", function (event) { event.preventDefault(); event.stopPropagation(); });

    /* Prévia: a página nova carrega escondida e só então troca de lugar com a que está à vista. */

    const fit = function () {
        const width = device === "phone" ? 390 : 1280, scale = Math.min(1, stage.clientWidth / width);
        stage.querySelectorAll("iframe").forEach(function (frame) {
            frame.style.width = width + "px";
            frame.style.height = stage.clientHeight / scale + "px";
            frame.style.transform = "scale(" + scale + ")";
            frame.style.left = Math.max(0, (stage.clientWidth - width * scale) / 2) + "px";
        });
    };
    const show = function () {
        stage.querySelectorAll("iframe:not(.is-ready)").forEach(function (frame) { frame.remove(); });
        const frame = document.createElement("iframe");
        frame.title = stage.dataset.title;
        frame.src = editor.dataset.preview;
        frame.addEventListener("load", function () {
            const page = frame.contentDocument;
            if (!page || !page.querySelector("main")) { say("Não foi possível abrir a prévia. Atualize a página.", true); return; }
            const before = stage.querySelector("iframe.is-ready");
            frame.contentWindow.scrollTo({top: before?.contentWindow.scrollY || 0, behavior: "instant"});
            page.addEventListener("click", function (event) { if (event.target.closest("a, form button")) event.preventDefault(); }, true);
            page.addEventListener("submit", function (event) { event.preventDefault(); event.stopPropagation(); }, true);
            frame.classList.add("is-ready");
            before?.remove();
        });
        stage.append(frame);
        fit();
    };
    new ResizeObserver(fit).observe(stage);

    /* Campos */

    form.addEventListener("input", function (event) {
        const input = event.target;
        if (input.matches("[data-look-name]")) return;
        if (input.dataset.color) form.querySelector('[data-hex="' + input.dataset.color + '"]').value = input.value;
        if (input.dataset.hex) {
            const picker = form.querySelector('[data-color="' + input.dataset.hex + '"]');
            const whole = /^#[0-9a-f]{6}$/i.test(input.value);
            if (whole) picker.value = input.value;
            else if (input.value === "" && picker.dataset.default) picker.value = picker.dataset.default;
            // Um código pela metade ainda não é uma cor: espera a pessoa terminar.
            else { clearTimeout(timer); return; }
        }
        touch(input.type === "file" ? 0 : 500);
    });
    form.addEventListener("change", function (event) { if (event.target.dataset.hex) touch(0); });
    form.addEventListener("rows:change", function () { touch(0); });

    document.addEventListener("click", function (event) {
        const button = event.target.closest("button");
        if (!button || button.disabled) return;
        const press = function (name) { editor.querySelectorAll("[data-" + name + "]").forEach(function (other) { other.setAttribute("aria-pressed", String(other === button)); }); };
        if (button.dataset.lookDevice) {
            device = button.dataset.lookDevice;
            press("look-device");
            fit();
        } else if (button.dataset.lookView) {
            editor.dataset.view = button.dataset.lookView;
            press("look-view");
            fit();
        } else if (button.dataset.lookAction) {
            const action = button.dataset.lookAction;
            if (button.dataset.lookConfirm && !confirm(button.dataset.lookConfirm)) return;
            button.disabled = true;
            // Publicar e trocar o nome levam o que acabou de ser digitado; as outras ações trocam as edições.
            const before = action === "publish" || action === "rename" ? save() : (clearTimeout(timer), dirty = false, saving || Promise.resolve());
            before.then(function () {
                const data = new FormData();
                data.set("action", action);
                data.set("name", form.querySelector("[data-look-name]")?.value || "");
                return post(data);
            }).then(function (answer) {
                stopped = true;
                location.href = answer.redirect;
            }).catch(function (error) { button.disabled = false; say(error.message, true); });
        }
    });

    editor.querySelectorAll("[data-look-device]").forEach(function (button) { button.setAttribute("aria-pressed", String(button.dataset.lookDevice === device)); });
    show();
});
