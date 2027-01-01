/* Criar com IA: manda as fotos e o texto, preenche o formulário e deixa voltar atrás. Salvar continua com a pessoa. */
(() => {
    const box = document.querySelector('[data-ai]'), form = box?.closest('form');
    if (!form) return;
    const at = name => box.querySelector(`[data-ai-${name}]`), status = at('status'), write = at('write'), undo = at('undo'), missing = at('missing');
    const files = form.querySelector('[name="images[]"]'), field = name => form.elements[name];
    const description = field('description'), editor = () => window.MovesOrganicEditor?.get(description.id);
    let before = null;

    const chosen = () => [...files.files].filter(file => file.type.startsWith('image/')).slice(0, 3);
    const say = (text, bad) => { status.textContent = text; status.classList.toggle('is-bad', Boolean(bad)); };
    const photosLabel = () => { const n = chosen().length; at('photos').lastChild.textContent = n ? (n === 1 ? '1 foto escolhida' : `${n} fotos escolhidas`) : 'Escolher fotos'; };

    // A foto vai pequena: chega mais rápido e sem o local em que foi tirada.
    const small = async file => {
        const picture = await createImageBitmap(file), scale = Math.min(1, 1024 / Math.max(picture.width, picture.height));
        const canvas = Object.assign(document.createElement('canvas'), {width: Math.round(picture.width * scale), height: Math.round(picture.height * scale)});
        const pen = canvas.getContext('2d');
        pen.fillStyle = '#fff';
        pen.fillRect(0, 0, canvas.width, canvas.height);
        pen.drawImage(picture, 0, 0, canvas.width, canvas.height);
        return new Promise(done => canvas.toBlob(done, 'image/jpeg', .88));
    };

    const inputs = () => [...['name', 'subtitle', 'seo_title', 'seo_description'].map(field), ...form.querySelectorAll('[name^="attributes["]')];
    const html = () => editor()?.getContent() ?? description.value;
    const setHtml = text => { description.value = text; editor()?.setExternalContent(text); };
    const mark = (input, on) => input.classList.toggle('is-ai', on);
    const holder = description.closest('.studio-organic-editor');

    const fill = answer => {
        before = {values: inputs().map(input => input.value), html: html(), boxes: [...form.querySelectorAll('[name="categories[]"]:checked')]};
        const put = (input, text) => { if (!input || !text || input.value === text) return; input.value = text; mark(input, true); input.dispatchEvent(new Event('change', {bubbles: true})); };
        ['name', 'subtitle', 'seo_title', 'seo_description'].forEach(name => put(field(name), answer[name]));
        // A ficha que a pessoa já preencheu fica como está.
        Object.entries(answer.attributes).forEach(([key, text]) => { const input = form.querySelector(`[name="attributes[${CSS.escape(key)}]"]`); if (input && !input.value.trim()) put(input, text); });
        if (answer.description) { setHtml(answer.description); mark(holder, true); }
        answer.categories.forEach(id => { const one = form.querySelector(`[name="categories[]"][value="${id}"]`); if (one) one.checked = true; });
        const list = missing.querySelector('ul');
        list.replaceChildren(...answer.missing.map(text => Object.assign(document.createElement('li'), {textContent: text})));
        missing.hidden = !answer.missing.length;
        undo.hidden = false;
    };
    const clean = () => { inputs().forEach(input => mark(input, false)); mark(holder, false); };

    at('photos').addEventListener('click', () => files.click());
    files.addEventListener('change', photosLabel);
    form.addEventListener('input', event => { if (event.target.classList?.contains('is-ai')) mark(event.target, false); });

    undo.addEventListener('click', () => {
        inputs().forEach((input, i) => { input.value = before.values[i]; });
        setHtml(before.html);
        form.querySelectorAll('[name="categories[]"]').forEach(one => { one.checked = before.boxes.includes(one); });
        clean();
        undo.hidden = missing.hidden = true;
        say('Voltou ao que estava.');
    });

    write.addEventListener('click', async () => {
        if (write.disabled) return;
        write.disabled = true;
        undo.hidden = missing.hidden = true;
        clean();
        say('Escrevendo… Pode levar até um minuto.');
        try {
            const data = new FormData();
            data.set('csrf', form.elements.csrf.value);
            data.set('product', box.dataset.productId);
            ['ai_notes', 'name', 'brand', 'library_cover'].forEach(name => data.set(name, field(name)?.value || ''));
            data.set('description', html());
            form.querySelectorAll('[name^="attributes["]').forEach(input => data.set(input.name, input.value));
            form.querySelectorAll('[data-variants] [data-option]').forEach(input => { if (input.value.trim()) data.append('ai_options[]', input.value.trim()); });
            for (const file of chosen()) data.append('ai_photos[]', await small(file).catch(() => { throw new Error('Não deu para abrir a foto. Use JPG, PNG ou WebP.'); }), 'foto.jpg');
            const response = await fetch(box.dataset.ai, {method: 'POST', body: data, headers: {'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json'}});
            const answer = await response.json().catch(() => { throw new Error('A IA não respondeu. Tente de novo daqui a pouco.'); });
            if (!answer.fields) {
                const words = document.createElement('div');
                words.innerHTML = answer.message || '';
                throw new Error(words.textContent.trim() || 'A IA não respondeu. Tente de novo daqui a pouco.');
            }
            fill(answer.fields);
            at('left').querySelector('b').textContent = answer.left;
            say('Pronto. Leia, corrija o que quiser e salve. Nada mudou na loja ainda.' + (answer.fields.cut ? ' Tirei uma parte que afirmava algo que você não informou.' : ''));
        } catch (error) { say(error.message, true); }
        finally { write.disabled = false; }
    });
    photosLabel();
})();
