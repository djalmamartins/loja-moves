// Formulário de um Reel: envio em pedaços, que continua de onde parou, e capa tirada do próprio vídeo.
document.addEventListener("DOMContentLoaded", function () {
    const form = document.querySelector("[data-reel-form]");
    if (!form) return;
    const find = function (name) { return form.querySelector("[data-reel-" + name + "]"); };
    const file = find("file"), video = find("preview"), status = find("status"), box = find("progress"), bar = box.querySelector("progress");
    const resume = find("resume"), cancel = find("cancel"), frame = find("frame"), save = find("save"), upload = form.elements.upload;
    const cover = form.elements.cover, library = form.elements.library_cover, picture = form.querySelector(".reels-cover img");
    const PIECE = Number(form.dataset.piece), MAX = Number(form.dataset.max), SECONDS = Number(form.dataset.seconds);
    // Cada escolha de arquivo é uma rodada: o que sobrar da anterior é ignorado.
    let round = 0, chosen = null, token = "", sending = false, ownCover = false, address = "";
    const before = picture.getAttribute("src");

    const say = function (text, problem) { status.textContent = text; status.classList.toggle("is-problem", Boolean(problem)); };
    const wait = function (time) { return new Promise(function (done) { setTimeout(done, time); }); };
    const state = function (busy) {
        sending = busy;
        save.disabled = busy;
        cancel.hidden = !busy;
        if (busy) resume.hidden = true;
    };
    const ask = async function (fields, piece) {
        const data = new FormData();
        data.set("csrf", form.elements.csrf.value);
        Object.entries(fields).forEach(function ([key, value]) { data.set(key, value); });
        if (piece) data.set("piece", piece, "pedaco");
        const stop = new AbortController(), late = setTimeout(function () { stop.abort(); }, 120000);
        try {
            const answer = await fetch(form.dataset.upload, {method: "POST", body: data, signal: stop.signal, headers: {"X-Requested-With": "XMLHttpRequest"}});
            return await answer.json();
        } finally { clearTimeout(late); }
    };
    // Falha de rede: espera e tenta de novo. Problema dito pelo servidor não adianta repetir.
    const insist = async function (mine, fields, piece) {
        for (let n = 0; ; n++) {
            try { return await ask(fields, piece); } catch (error) {
                if (mine !== round || n === 5) throw error;
                say("Sem conexão. Tentando de novo...");
                await wait(1000 * 2 ** n);
                if (mine !== round) throw error;
            }
        }
    };
    // Sem o vídeo novo, a tela volta ao que estava salvo, com a capa que a pessoa tinha.
    const drop = function () {
        state(false);
        box.hidden = true;
        upload.value = token = "";
        chosen = null;
        const saved = video.dataset.saved || "";
        frame.disabled = true;
        video.hidden = !saved;
        find("none").hidden = Boolean(saved);
        find("pick").textContent = saved ? "Trocar o vídeo" : "Escolher o vídeo";
        if (saved) video.src = saved; else video.removeAttribute("src");
        video.load();
        if (ownCover) return;
        cover.value = "";
        picture.src = before;
        picture.classList.toggle("is-empty", !before);
    };
    const fail = function (text) { drop(); say(text, true); };

    const send = async function () {
        const mine = ++round, source = chosen, size = source.size;
        upload.value = "";
        token = "";
        state(true);
        box.hidden = false;
        const paint = function (sent) {
            const percent = Math.floor(sent / size * 100);
            bar.value = percent;
            say("Enviando o vídeo: " + percent + "%");
        };
        try {
            let answer = await insist(mine, {action: "start", name: source.name, size: size, modified: source.lastModified});
            if (mine !== round) return;
            if (answer.problem) { fail(answer.problem); return; }
            token = answer.token;
            let sent = answer.received, stuck = 0;
            paint(sent);
            do {
                answer = await insist(mine, {action: "piece", token: token, offset: sent}, source.slice(sent, Math.min(size, sent + PIECE)));
                if (mine !== round) return;
                if (answer.problem) { fail(answer.problem); return; }
                stuck = answer.received > sent ? 0 : stuck + 1;
                if (stuck > 3) throw new Error("O servidor não recebe o pedaço.");
                sent = answer.received;
                paint(sent);
            } while (!answer.ready);
            upload.value = token;
            state(false);
            box.hidden = true;
            say("Vídeo enviado. Falta salvar.");
        } catch (error) {
            if (mine !== round) return;
            state(false);
            resume.hidden = false;
            say("O envio parou em " + bar.value + "%. O que já foi enviado está guardado.", true);
        }
    };

    const still = function () {
        if (!video.videoWidth) return;
        const scale = Math.min(1, 1080 / video.videoWidth), canvas = document.createElement("canvas");
        canvas.width = Math.round(video.videoWidth * scale);
        canvas.height = Math.round(video.videoHeight * scale);
        canvas.getContext("2d").drawImage(video, 0, 0, canvas.width, canvas.height);
        canvas.toBlob(function (blob) {
            if (!blob || video.hidden) return;
            const files = new DataTransfer();
            files.items.add(new File([blob], "capa.jpg", {type: "image/jpeg"}));
            library.value = "";
            cover.files = files.files;
            picture.src = URL.createObjectURL(blob);
            picture.classList.remove("is-empty");
        }, "image/jpeg", 0.86);
    };
    video.addEventListener("loadeddata", function () { frame.disabled = false; });
    frame.addEventListener("click", function () { video.pause(); ownCover = true; still(); });
    [cover, library].forEach(function (input) { input.addEventListener("change", function () { ownCover = true; }); });

    file.addEventListener("change", function () {
        const next = file.files[0];
        file.value = "";
        if (!next) return;
        if (!/\.(mp4|m4v|mov)$/i.test(next.name)) { say("Este arquivo não serve. Escolha um vídeo MP4 ou MOV.", true); return; }
        if (next.size > MAX) { say("O vídeo tem " + Math.ceil(next.size / 1048576) + " MB. O limite é " + MAX / 1048576 + " MB.", true); return; }
        if (token && (sending || upload.value)) ask({action: "cancel", token: token}).catch(function () {});
        chosen = next;
        frame.disabled = true;
        if (address) URL.revokeObjectURL(address);
        address = URL.createObjectURL(next);
        video.src = address;
        video.hidden = false;
        find("none").hidden = true;
        find("pick").textContent = "Trocar o vídeo";
        // Deitado ou longo demais: avisa antes de gastar o envio. Quem decide de verdade é o servidor.
        const current = address;
        video.addEventListener("loadedmetadata", function () {
            if (video.src !== current || chosen !== next) return;
            const problem = video.videoWidth >= video.videoHeight && video.videoWidth ? "Este vídeo está deitado. Grave com o celular em pé, no formato 9:16." : video.duration > SECONDS + 1 ? "O vídeo passa de 3 minutos." : "";
            if (problem) { round++; if (token) ask({action: "cancel", token: token}).catch(function () {}); fail(problem); return; }
            if (!ownCover) video.addEventListener("seeked", still, {once: true});
            video.currentTime = Math.min(1, video.duration / 3 || 0);
        }, {once: true});
        send();
    });
    resume.addEventListener("click", send);
    addEventListener("online", function () { if (!resume.hidden) send(); });
    cancel.addEventListener("click", function () {
        round++;
        if (token) ask({action: "cancel", token: token}).catch(function () {});
        drop();
        say("Envio cancelado.");
    });
    // Salvar sem o vídeo novo guardaria o antigo sem avisar.
    form.addEventListener("submit", function (event) {
        if (event.submitter?.value === "delete" || !chosen || upload.value) return;
        event.preventDefault();
        event.stopPropagation();
        say(sending ? "Espere o envio do vídeo terminar." : "O vídeo não foi enviado. Escolha o arquivo ou continue o envio.", true);
    });
    addEventListener("beforeunload", function (event) { if (sending) event.preventDefault(); });
});
