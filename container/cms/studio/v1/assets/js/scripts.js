window.StudioModal = {
    get(target) {
        const element = typeof target === "string" ? document.querySelector(target) : target;
        if (!element) return null;
        return {
            open() {
                element.classList.add("is-open");
                element.setAttribute("aria-hidden", "false");
                document.body.classList.add("studio-modal-open");
                element.querySelector("input:not([type=hidden]),select,textarea,button")?.focus();
            },
            close() {
                element.classList.remove("is-open");
                element.setAttribute("aria-hidden", "true");
                if (!document.querySelector(".studio-modal.is-open")) document.body.classList.remove("studio-modal-open");
            }
        };
    }
};

document.addEventListener("click", function (event) {
    const opener = event.target.closest("[data-studio-modal-open]");
    if (opener) {
        event.preventDefault();
        window.StudioModal.get(opener.dataset.studioModalOpen)?.open();
        return;
    }
    const closer = event.target.closest("[data-studio-modal-close]");
    if (closer) window.StudioModal.get(closer.closest(".studio-modal"))?.close();
    if (event.target.classList.contains("studio-modal")) window.StudioModal.get(event.target)?.close();
});

document.addEventListener("keydown", function (event) {
    if (event.key === "Escape") window.StudioModal.get(document.querySelector(".studio-modal.is-open"))?.close();
});

document.addEventListener("DOMContentLoaded", function () {
    const requestError = "<div class='message error icon-warning'>Não foi possível processar sua requisição. Tente de novo.</div>";
    const load = document.querySelector(".ajax_load");
    const loadTitle = document.querySelector(".ajax_load_box_title");
    const responses = document.querySelector(".ajax_response");

    const setLoading = function (active) {
        if (!load) return;
        load.style.display = active ? "flex" : "none";
        if (active && loadTitle) loadTitle.textContent = "Aguarde, carregando...";
    };

    // Mensagens de retorno

    const animate = function (message, seconds) {
        const time = document.createElement("div");
        time.className = "message_time";
        time.style.cssText = "width:0;transition:width " + seconds + "s linear";
        message.append(time);
        requestAnimationFrame(function () { requestAnimationFrame(function () { time.style.width = "100%"; }); });
        setTimeout(function () { message.remove(); }, seconds * 1000 + 200);
    };
    const showMessage = function (html, seconds) {
        if (!responses) return;
        const holder = document.createElement("div");
        holder.innerHTML = html;
        Array.from(holder.children).forEach(function (message) {
            message.setAttribute("role", "status");
            responses.append(message);
            animate(message, seconds);
        });
    };
    responses?.querySelectorAll(".message").forEach(function (message, index) { animate(message, 4 + index); });
    responses?.addEventListener("click", function (event) { event.target.closest(".message")?.remove(); });

    // Envio com retorno em JSON: redirect, reload e message

    const send = function (url, data, done) {
        const request = new XMLHttpRequest();
        request.open("POST", url);
        request.setRequestHeader("X-Requested-With", "XMLHttpRequest");
        request.setRequestHeader("Accept", "application/json");
        request.upload.addEventListener("progress", function (event) {
            if (!loadTitle || !event.lengthComputable) return;
            const percent = Math.round(event.loaded / event.total * 100);
            loadTitle.textContent = percent >= 100 ? "Aguarde, carregando..." : "Enviando (" + percent + "%)";
        });
        request.addEventListener("loadend", function () {
            let response = null;
            try { response = JSON.parse(request.responseText); } catch (error) { /* tratado abaixo */ }
            if (!response) {
                setLoading(false);
                showMessage(requestError, 5);
                return;
            }
            if (response.redirect) {
                const target = new URL(response.redirect, location.href);
                const samePage = target.href.split("#")[0] === location.href.split("#")[0];
                location.href = target.href;
                if (samePage && target.hash) location.reload();
                return;
            }
            if (response.reload) { location.reload(); return; }
            setLoading(false);
            done?.();
            if (response.message) showMessage(response.message, 5);
        });
        setLoading(true);
        request.send(data);
    };

    document.addEventListener("click", function (event) {
        const clicked = event.target.closest("[data-post]");
        if (!clicked) return;
        event.preventDefault();
        if (clicked.dataset.confirm && !window.confirm(clicked.dataset.confirm)) return;
        const data = new FormData();
        Object.entries(clicked.dataset).forEach(function ([key, value]) { data.append(key, value); });
        send(clicked.dataset.post, data);
    });

    // Fica no documento para que a validação de cada tela rode antes.
    document.addEventListener("submit", function (event) {
        const form = event.target;
        if (event.defaultPrevented || form.classList.contains("ajax_off") || form.closest("[data-own-forms]") || (form.method || "").toLowerCase() !== "post") return;
        event.preventDefault();
        const data = new FormData(form);
        if (event.submitter?.name) data.set(event.submitter.name, event.submitter.value);
        send(event.submitter?.getAttribute("formaction") || form.getAttribute("action") || location.href, data, function () {
            form.querySelectorAll("input[type=file]").forEach(function (input) { input.value = ""; });
            if (form.dataset.reset === "true") form.reset();
        });
    });

    // Máscaras: cada 0 é um dígito e cada A é letra ou dígito, como no CNPJ

    const masks = {
        "mask-date": ["00/00/0000"], "mask-datetime": ["00/00/0000 00:00"], "mask-month": ["00/0000"],
        "mask-doc": ["000.000.000-00", "AA.AAA.AAA/AAAA-00"], "mask-pj": ["AA.AAA.AAA/AAAA-00"], "mask-card": ["0000 0000 0000 0000"],
        "mask-cep": ["00000-000"], "mask-phone": ["(00) 0000-0000", "(00) 00000-0000"], "mask-cell": ["(00) 00000-0000"]
    };
    const applyMask = function (value, options) {
        const letters = options[options.length - 1].includes("A");
        const digits = letters ? value.toUpperCase().replace(/[^0-9A-Z]/g, "") : value.replace(/\D/g, "");
        const mask = options.find(function (option) { return option.replace(/[^0A]/g, "").length >= digits.length && (option.includes("A") || !/[A-Z]/.test(digits)); }) || options[options.length - 1];
        let output = "";
        let position = 0;
        for (const char of mask) {
            if (position >= digits.length) break;
            output += char === "0" || char === "A" ? digits[position++] : char;
        }
        return output;
    };
    document.addEventListener("input", function (event) {
        const input = event.target;
        const name = Object.keys(masks).find(function (key) { return input.classList?.contains(key); });
        if (name) input.value = applyMask(input.value, masks[name]);
        if (input.classList?.contains("mask-money")) {
            const digits = input.value.replace(/\D/g, "").replace(/^0+(?=\d)/, "").padStart(3, "0");
            input.value = digits.slice(0, -2).replace(/\B(?=(\d{3})+$)/g, ".") + "," + digits.slice(-2);
        }
    });

    // Endereço pelo CEP

    const cep = document.getElementById("cep");
    cep?.addEventListener("blur", async function () {
        const digits = cep.value.replace(/\D/g, "");
        if (digits.length !== 8) return;
        try {
            const address = await (await fetch("https://viacep.com.br/ws/" + digits + "/json/")).json();
            if (address.erro) return;
            Object.entries({rua: "logradouro", bairro: "bairro", cidade: "localidade", uf: "uf"}).forEach(function ([id, key]) {
                const field = document.getElementById(id);
                if (field) field.value = address[key] || field.value;
            });
        } catch (error) { /* o endereço continua editável */ }
    });
});

// Biblioteca de mídia reutilizável em capas, configurações e editores.
document.addEventListener("DOMContentLoaded", function () {
    const modal = document.getElementById("studio-library-picker");
    if (!modal) return;
    const grid = modal.querySelector("[data-library-grid]");
    const search = modal.querySelector("[data-library-search]");
    const count = modal.querySelector("[data-library-count]");
    let images = [];
    let activeTrigger = null;
    let loaded = false;
    const close = function () { modal.classList.remove("open"); modal.setAttribute("aria-hidden", "true"); activeTrigger = null; };
    const choose = function (image) {
        if (!activeTrigger) return;
        if (activeTrigger.dataset.mediaEditor) {
            const editorId = activeTrigger.dataset.mediaEditor;
            const html = '<img src="' + image.url.replace(/"/g, '&quot;') + '" alt="' + image.name.replace(/"/g, '&quot;') + '"><p><br></p>';
            window.MovesOrganicEditor?.insert(editorId, html);
            document.querySelector(".mce_upload")?.style.setProperty("display", "none");
        } else if (activeTrigger.dataset.mediaTarget) {
            const target = document.querySelector(activeTrigger.dataset.mediaTarget);
            if (target) { target.value = image.path; target.dispatchEvent(new Event("change", {bubbles: true})); }
            if (activeTrigger.dataset.mediaPreview) {
                const preview = document.querySelector(activeTrigger.dataset.mediaPreview);
                if (preview) { preview.src = image.url; preview.classList.remove("is-empty"); }
            }
        }
        close();
    };
    const render = function () {
        const term = (search.value || "").trim().toLowerCase();
        const filtered = images.filter(function (image) { return image.name.toLowerCase().includes(term); });
        grid.innerHTML = "";
        filtered.forEach(function (image) {
            const button = document.createElement("button");
            button.type = "button";
            button.title = image.name;
            const img = document.createElement("img"); img.src = image.url; img.alt = image.name; img.loading = "lazy";
            const span = document.createElement("span"); span.textContent = image.name;
            button.append(img, span); button.addEventListener("click", function () { choose(image); }); grid.appendChild(button);
        });
        if (!filtered.length) grid.innerHTML = "<p>Nenhuma imagem encontrada.</p>";
        count.textContent = filtered.length + " imagem(ns)";
    };
    document.addEventListener("click", function (event) {
        const trigger = event.target.closest("[data-media-picker]");
        if (!trigger) return;
        event.preventDefault(); activeTrigger = trigger; modal.classList.add("open"); modal.setAttribute("aria-hidden", "false"); search.focus();
        if (loaded) { render(); return; }
        fetch(modal.dataset.libraryUrl, {headers: {"X-Requested-With": "XMLHttpRequest"}}).then(function (response) { if (!response.ok) throw new Error("library"); return response.json(); }).then(function (data) { images = data.images || []; loaded = true; render(); }).catch(function () { grid.innerHTML = "<p>Não foi possível carregar a biblioteca.</p>"; });
    });
    modal.querySelector("[data-library-close]")?.addEventListener("click", close);
    modal.addEventListener("click", function (event) { if (event.target === modal) close(); });
    search.addEventListener("input", render);
    document.addEventListener("keydown", function (event) { if (event.key === "Escape" && modal.classList.contains("open")) close(); });
});

// MovesOS media library: attachment details modal
document.addEventListener("DOMContentLoaded", function () {
    var source = document.getElementById("studio-media-data");
    var modal = document.getElementById("studio-media-modal");
    if (!source || !modal) return;
    var media = JSON.parse(source.textContent || "[]");
    var preview = modal.querySelector(".studio-media-preview img");
    var title = modal.querySelector("#media-modal-title");
    var usage = modal.querySelector("#media-modal-use");
    var urlInput = modal.querySelector(".studio-media-url input");
    var original = modal.querySelector(".studio-media-actions>a");
    var pathInput = modal.querySelector('input[name="path"]');

    function closeMedia() {
        modal.classList.remove("open");
        modal.setAttribute("aria-hidden", "true");
        document.body.style.overflow = "";
    }
    document.querySelectorAll(".studio-media-open").forEach(function (button) {
        button.addEventListener("click", function () {
            var item = media[Number(button.dataset.mediaIndex)];
            if (!item) return;
            preview.src = item.url; preview.alt = item.name; title.textContent = item.name;
            usage.textContent = item.usage ? "Em uso: " + item.usage_labels.join(", ") : "Arquivo sem vínculos — pode ser excluído.";
            modal.querySelector('[data-field="mime"]').textContent = item.mime || "Não identificado";
            modal.querySelector('[data-field="size"]').textContent = new Intl.NumberFormat("pt-BR", {maximumFractionDigits: 2}).format(item.size / 1024) + " KB";
            modal.querySelector('[data-field="dimensions"]').textContent = item.width + " × " + item.height + " px";
            modal.querySelector('[data-field="extension"]').textContent = item.extension;
            modal.querySelector('[data-field="date"]').textContent = item.date;
            modal.querySelector('[data-field="path"]').textContent = item.path;
            urlInput.value = item.url; original.href = item.url; pathInput.value = item.path;
            modal.classList.add("open"); modal.setAttribute("aria-hidden", "false"); document.body.style.overflow = "hidden";
        });
    });
    modal.querySelector(".studio-media-close").addEventListener("click", closeMedia);
    modal.addEventListener("click", function (event) { if (event.target === modal) closeMedia(); });
    document.addEventListener("keydown", function (event) { if (event.key === "Escape") closeMedia(); });
    modal.querySelector("[data-copy-url]").addEventListener("click", function () {
        navigator.clipboard.writeText(urlInput.value).then(function () {
            var icon = modal.querySelector("[data-copy-url] ion-icon"); icon.setAttribute("name", "checkmark-outline");
            setTimeout(function () { icon.setAttribute("name", "copy-outline"); }, 1400);
        });
    });
});
