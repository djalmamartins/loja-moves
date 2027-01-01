// Trazer de outra loja: envio da planilha em pedaços e andamento da importação.
document.addEventListener("DOMContentLoaded", function () {
    const form = document.querySelector("[data-import-send]");
    if (form) {
        const find = function (name) { return form.querySelector("[data-import-" + name + "]"); };
        const input = find("file"), drop = find("drop"), box = find("bar"), bar = box.querySelector("progress"), status = find("status");
        const PIECE = Number(form.dataset.piece), MAX = Number(form.dataset.max);
        let busy = false;
        const say = function (text, problem) { status.textContent = text; status.classList.toggle("is-problem", Boolean(problem)); };
        const ask = async function (fields, piece) {
            for (let n = 0; ; n++) {
                const data = new FormData();
                data.set("csrf", form.elements.csrf.value);
                Object.entries(fields).forEach(function ([key, value]) { data.set(key, value); });
                if (piece) data.set("piece", piece, "pedaco");
                try {
                    const answer = await fetch(form.action, {method: "POST", body: data, headers: {"X-Requested-With": "XMLHttpRequest"}});
                    return await answer.json();
                } catch (error) {
                    // Abrir a planilha não se repete: poderia criar duas.
                    if (n === 4 || fields.action === "open") throw error;
                    say("Sem conexão. Tentando de novo...");
                    await new Promise(function (done) { setTimeout(done, 1000 * 2 ** n); });
                }
            }
        };
        const send = async function (file) {
            if (busy || !file) return;
            if (!/\.(csv|txt|xlsx|xls)$/i.test(file.name)) { say("Envie uma planilha CSV ou XLSX.", true); return; }
            if (file.size > MAX) { say("O arquivo passa de 20 MB. Divida em partes.", true); return; }
            busy = input.disabled = true;
            box.hidden = false;
            bar.value = 0;
            const kind = (form.querySelector("[name=kind]:checked") || form.querySelector("[name=kind]")).value;
            const check = function (answer) { if (answer.problem) throw answer.problem; return answer; };
            try {
                say("Enviando: 0%");
                const token = check(await ask({action: "start", name: file.name, size: file.size})).token;
                for (let sent = 0, stuck = 0; sent < file.size;) {
                    const received = check(await ask({action: "piece", token: token, offset: sent}, file.slice(sent, sent + PIECE))).received;
                    stuck = received > sent ? 0 : stuck + 1;
                    if (stuck > 3) throw new Error("parou");
                    sent = received;
                    bar.value = Math.floor(sent / file.size * 100);
                    say("Enviando: " + bar.value + "%");
                }
                bar.removeAttribute("value");
                say("Lendo a planilha. Uma grande leva até um minuto.");
                window.location.href = check(await ask({action: "open", token: token, name: file.name, kind: kind})).go;
                return;
            } catch (problem) {
                box.hidden = true;
                say(typeof problem === "string" ? problem : "O envio não terminou. Confira a internet e escolha o arquivo de novo.", true);
            }
            busy = input.disabled = false;
            input.value = "";
        };
        input.addEventListener("change", function () { send(input.files[0]); });
        ["dragover", "dragleave", "drop"].forEach(function (name) {
            drop.addEventListener(name, function (event) {
                event.preventDefault();
                drop.classList.toggle("is-over", name === "dragover");
                if (name === "drop") send(event.dataTransfer.files[0]);
            });
        });
    }

    const work = document.querySelector("[data-import-progress]");
    if (work) {
        const bar = work.querySelector("progress"), text = work.querySelector("[data-import-text]"), number = function (value) { return value.toLocaleString("pt-BR"); };
        const noun = text.textContent.includes("contatos") ? " contatos" : " produtos";
        const look = async function () {
            try {
                const now = await (await fetch(work.dataset.importProgress, {headers: {Accept: "application/json"}})).json();
                if (now.status !== work.dataset.status) { window.location.reload(); return; }
                bar.max = Math.max(1, now.total + now.photos);
                bar.value = now.total + now.photos - now.left - now.photos_left;
                text.textContent = now.status === "undoing" ? "Faltam " + number(now.left) : number(now.total - now.left) + " de " + number(now.total) + noun + (now.photos ? " · " + number(now.photos - now.photos_left) + " de " + number(now.photos) + " fotos" : "");
            } catch (error) { /* A próxima volta tenta de novo. */ }
            setTimeout(look, 4000);
        };
        setTimeout(look, 3000);
    }
});
