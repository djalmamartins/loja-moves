// Editor da página inicial e das landing pages: rascunho salvo sozinho, prévia da loja ao lado e seções que mudam de lugar.
document.addEventListener("DOMContentLoaded", function () {
    const editor = document.querySelector("[data-home-editor]");
    if (!editor) return;
    const form = editor.querySelector("form");
    const list = editor.querySelector("[data-home-sections]");
    const stage = editor.querySelector("[data-home-stage]");
    const status = document.querySelector("[data-home-status]");
    const problems = document.querySelector("[data-home-problems]");
    const url = form.getAttribute("action");
    const sections = function () { return Array.from(list.children); };
    let timer = 0, saving = null, dirty = false, uploads = 0, stopped = false;

    /* Envio */

    const post = function (fields) {
        const data = fields instanceof FormData ? fields : new FormData();
        if (data !== fields) Object.entries(fields).forEach(function ([name, value]) { data.set(name, value); });
        data.set("csrf", form.elements.csrf.value);
        return fetch(url, {method: "POST", body: data, headers: {"X-Requested-With": "XMLHttpRequest", Accept: "application/json"}}).then(function (response) { return response.json(); }).then(function (answer) {
            if (!answer.message) return answer;
            const holder = document.createElement("div");
            holder.innerHTML = answer.message;
            throw new Error(holder.textContent.trim());
        });
    };
    const say = function (text, bad) { status.textContent = text; status.classList.toggle("is-bad", Boolean(bad)); };
    const save = function () {
        clearTimeout(timer);
        if (saving) return saving.then(save);
        if (!dirty) return Promise.resolve();
        dirty = false;
        say("Salvando o rascunho…");
        const data = new FormData(form);
        data.set("action", "draft");
        saving = post(data).then(function (answer) {
            form.elements.revision.value = answer.revision;
            document.querySelectorAll("[data-needs-draft]").forEach(function (button) { button.disabled = false; });
            problems.hidden = !answer.problems.length;
            problems.querySelector("span").textContent = answer.problems[0] || "";
            say("Rascunho salvo. A loja ainda não mudou.");
            const slug = form.querySelector("[data-slug]");
            if (slug && answer.slug) slug.textContent = answer.slug;
            show();
        }).catch(function (error) {
            dirty = true;
            say(error.message === "Failed to fetch" ? "Sem conexão. O rascunho não foi salvo." : error.message, true);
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
    window.addEventListener("beforeunload", function (event) { if (!stopped && (dirty || saving || uploads)) event.preventDefault(); });
    form.addEventListener("submit", function (event) { event.preventDefault(); event.stopPropagation(); });

    /* Prévia: a página nova carrega escondida e só então troca de lugar com a que está à vista. */

    let device = "desktop", focused = null, arriving = false;
    if (matchMedia("(max-width:1024px)").matches) device = "phone";
    editor.querySelectorAll("[data-home-device]").forEach(function (button) { button.setAttribute("aria-pressed", String(button.dataset.homeDevice === device)); });
    const width = function () { return device === "phone" ? 390 : 1280; };
    const fit = function () {
        const scale = Math.min(1, stage.clientWidth / width());
        stage.querySelectorAll("iframe").forEach(function (frame) {
            frame.style.width = width() + "px";
            frame.style.height = stage.clientHeight / scale + "px";
            frame.style.transform = "scale(" + scale + ")";
            frame.style.left = Math.max(0, (stage.clientWidth - width() * scale) / 2) + "px";
        });
    };
    const spot = function (id, move) {
        const page = stage.querySelector("iframe.is-ready")?.contentDocument;
        if (!page) return;
        page.querySelectorAll("[data-section]").forEach(function (holder) {
            const block = holder.firstElementChild;
            if (!block) return;
            const on = holder.dataset.section === id;
            block.style.outline = on ? "4px solid #ff0a8a" : "";
            block.style.outlineOffset = on ? "-4px" : "";
            if (on && move) block.scrollIntoView({block: "center", behavior: "smooth"});
        });
    };
    const show = function () {
        stage.querySelectorAll("iframe:not(.is-ready)").forEach(function (frame) { frame.remove(); });
        const frame = document.createElement("iframe");
        frame.title = editor.dataset.previewTitle;
        frame.src = editor.dataset.preview;
        frame.addEventListener("load", function () {
            const page = frame.contentDocument;
            if (!page || !page.querySelector("main")) { say("Não foi possível abrir a prévia. Atualize a página.", true); return; }
            const before = stage.querySelector("iframe.is-ready");
            frame.contentWindow.scrollTo({top: before?.contentWindow.scrollY || 0, behavior: "instant"});
            // Na prévia, clicar escolhe a seção. Os links não saem da página.
            page.addEventListener("click", function (event) {
                const holder = event.target.closest("[data-section]");
                if (event.target.closest("a, form button")) event.preventDefault();
                if (holder) open(holder.dataset.section, false);
            }, true);
            page.addEventListener("submit", function (event) { event.preventDefault(); event.stopPropagation(); }, true);
            frame.classList.add("is-ready");
            before?.remove();
            // Uma seção nova só existe na página que acabou de carregar.
            spot(focused, arriving);
            arriving = false;
        });
        stage.append(frame);
        fit();
    };
    new ResizeObserver(fit).observe(stage);

    /* Seções */

    const open = function (id, move) {
        focused = id;
        sections().forEach(function (section) {
            const on = section.dataset.section === id;
            section.querySelector(".home-section__body").hidden = !on;
            section.querySelector("[data-section-open]").setAttribute("aria-expanded", String(on));
            section.classList.toggle("is-open", on);
            if (on && !move) section.scrollIntoView({block: "nearest"});
        });
        spot(id, move);
    };
    const describe = function () {
        const count = {};
        sections().forEach(function (section) {
            count[section.dataset.type] = (count[section.dataset.type] || 0) + 1;
            const named = Array.from(section.querySelectorAll("[data-summary]")).map(function (input) { return input.value.trim(); }).filter(Boolean);
            const source = section.querySelector('select[name$="[source]"]');
            section.querySelector("[data-section-summary]").textContent = named.join(" · ") || source?.selectedOptions[0]?.textContent || "";
        });
        editor.querySelectorAll("[data-section-add]").forEach(function (button) {
            const max = Number(button.dataset.max);
            button.disabled = sections().length >= Number(list.dataset.limit) || (max > 0 && (count[button.dataset.type || button.dataset.sectionAdd] || 0) >= max);
        });
    };
    const fresh = function () { return "s" + Date.now().toString(36) + Math.random().toString(36).slice(2, 6); };
    const place = function (section, after) {
        after ? after.after(section) : list.append(section);
        list.dispatchEvent(new CustomEvent("rows:refresh", {bubbles: true}));
        open(section.dataset.section, true);
        section.scrollIntoView({block: "nearest"});
        section.querySelector("[data-section-open]").focus();
        describe();
        arriving = true;
        touch(0);
    };
    const copy = function (section) {
        const old = section.dataset.section, id = fresh(), twin = section.cloneNode(true);
        // cloneNode não leva a opção escolhida nos campos de lista.
        const chosen = section.querySelectorAll("select");
        twin.querySelectorAll("select").forEach(function (select, index) { select.value = chosen[index].value; });
        const rename = function (root) {
            root.querySelectorAll("*").forEach(function (element) {
                ["name", "id", "data-media-target", "data-media-preview"].forEach(function (name) {
                    const value = element.getAttribute(name);
                    if (value) element.setAttribute(name, value.replace("sections[" + old + "]", "sections[" + id + "]").replace("imagem-" + old + "-", "imagem-" + id + "-"));
                });
                if (element.tagName === "TEMPLATE") rename(element.content);
            });
        };
        rename(twin);
        twin.dataset.section = id;
        place(twin, section);
    };

    editor.addEventListener("click", function (event) {
        const button = event.target.closest("button");
        if (!button) return;
        const section = button.closest("[data-section]");
        if (button.matches("[data-section-open]")) {
            open(section.classList.contains("is-open") ? null : section.dataset.section, true);
        } else if (button.matches("[data-section-copy]")) {
            if (sections().length < Number(list.dataset.limit)) copy(section);
        } else if (button.matches("[data-section-add]")) {
            const holder = document.createElement("template");
            holder.innerHTML = document.querySelector('[data-section-model="' + button.dataset.sectionAdd + '"]').innerHTML.replaceAll("__s__", fresh());
            editor.querySelector("[data-home-add]").open = false;
            place(holder.content.firstElementChild, null);
        } else if (button.matches("[data-picture-clear]")) {
            const input = editor.querySelector(button.dataset.pictureClear);
            const image = input.closest("[data-picture]").querySelector("img");
            input.value = "";
            image.removeAttribute("src");
            image.classList.add("is-empty");
            touch(0);
        } else if (button.matches("[data-home-device]")) {
            device = button.dataset.homeDevice;
            editor.querySelectorAll("[data-home-device]").forEach(function (other) { other.setAttribute("aria-pressed", String(other === button)); });
            fit();
            setTimeout(function () { spot(focused, true); }, 150);
        } else if (button.matches("[data-home-view]")) {
            editor.dataset.view = button.dataset.homeView;
            editor.querySelectorAll("[data-home-view]").forEach(function (other) { other.setAttribute("aria-pressed", String(other === button)); });
            fit();
            spot(focused, true);
        }
    });
    // Remover uma seção inteira pede confirmação antes de a lista agir.
    document.addEventListener("click", function (event) {
        const button = event.target.closest(".home-section__tools [data-row-remove]");
        if (button && !confirm("Remover esta seção do rascunho?")) { event.preventDefault(); event.stopPropagation(); }
    }, true);

    form.addEventListener("rows:change", function () { describe(); touch(0); });
    form.addEventListener("input", function () { describe(); touch(700); });
    form.addEventListener("change", function (event) {
        const input = event.target;
        if (input.matches("[data-section-switch]")) input.closest("[data-section]").classList.toggle("is-off", !input.checked);
        if (input.matches('[name$="[categories][]"]') && input.checked) {
            const all = Array.from(input.closest("fieldset").querySelectorAll("input:checked"));
            if (all.length > 4) { input.checked = false; say("Escolha até quatro categorias.", true); return; }
        }
        if (input.matches("[data-picture-file]")) {
            if (!input.files[0]) return;
            const box = input.closest("[data-picture]"), data = new FormData();
            data.set("action", "image");
            data.set("image", input.files[0]);
            input.value = "";
            uploads++;
            say("Enviando a imagem…");
            post(data).then(function (answer) {
                box.querySelector("input[type=hidden]").value = answer.path;
                box.querySelector("img").src = answer.src;
                box.querySelector("img").classList.remove("is-empty");
                touch(0);
            }).catch(function (error) { say(error.message, true); }).finally(function () { uploads--; });
            return;
        }
        touch(input.matches("input:not([type=checkbox]):not([type=hidden]),textarea") ? 300 : 0);
    });

    /* Arrastar pela alça. Quem usa teclado tem Subir e Descer. */

    let dragged = null;
    list.addEventListener("pointerdown", function (event) {
        if (!event.target.closest("[data-grip]") || event.button) return;
        event.preventDefault();
        dragged = event.target.closest("[data-section]");
        const start = sections().indexOf(dragged);
        dragged.classList.add("is-dragged");
        const move = function (moved) {
            const over = sections().find(function (section) {
                const box = section.getBoundingClientRect();
                return section !== dragged && moved.clientY >= box.top && moved.clientY <= box.bottom;
            });
            if (!over) return;
            const box = over.getBoundingClientRect(), down = sections().indexOf(over) > sections().indexOf(dragged);
            // Só passa da metade, para seções de alturas diferentes não ficarem trocando sem parar.
            if (down ? moved.clientY > box.top + box.height / 2 : moved.clientY < box.top + box.height / 2) down ? over.after(dragged) : over.before(dragged);
        };
        const end = function () {
            document.removeEventListener("pointermove", move);
            document.removeEventListener("pointerup", end);
            document.removeEventListener("pointercancel", end);
            dragged.classList.remove("is-dragged");
            list.dispatchEvent(new CustomEvent("rows:refresh", {bubbles: true}));
            if (sections().indexOf(dragged) !== start) touch(0);
            dragged = null;
        };
        document.addEventListener("pointermove", move);
        document.addEventListener("pointerup", end);
        document.addEventListener("pointercancel", end);
    });

    /* Publicar, descartar e trazer uma versão */

    document.addEventListener("click", function (event) {
        const button = event.target.closest("[data-home-action]");
        if (!button || button.disabled) return;
        if (uploads) { say("Espere a imagem terminar de enviar.", true); return; }
        const action = button.dataset.homeAction;
        if (button.dataset.homeConfirm && !confirm(button.dataset.homeConfirm)) return;
        button.disabled = true;
        // Publicar leva o que acabou de ser digitado. As outras ações trocam o rascunho: basta esperar o envio em andamento.
        const before = action === "publish" ? save() : (clearTimeout(timer), dirty = false, saving || Promise.resolve());
        before.then(function () { return post({action: action, revision: form.elements.revision.value, version: button.dataset.version || ""}); }).then(function (answer) {
            stopped = true;
            location.href = answer.redirect;
        }).catch(function (error) { button.disabled = false; say(error.message, true); });
    });

    describe();
    show();
});
