/* Cadastro de produto: grade de variações e conjunto com as partes na mesma tela. */
(() => {
    const form = document.querySelector('[data-product]');
    if (!form) return;
    const value = (row, name) => row.querySelector(`[name$="[${name}]"]`);
    let next = 1000;

    const addRow = (grid) => {
        const body = grid.querySelector('[data-variants]'), before = body.lastElementChild;
        body.insertAdjacentHTML('beforeend', grid.querySelector('[data-variant-template]').innerHTML.replaceAll('__i__', next++));
        const row = body.lastElementChild;
        // Repete preço, peso e medidas da linha anterior: é o caso comum numa grade de tamanhos.
        if (before) ['price', 'compare_at', 'weight_g', 'length_cm', 'width_cm', 'height_cm', 'cost'].forEach(name => { value(row, name).value = value(before, name).value; });
        return row;
    };
    const optionsOf = row => [...row.querySelectorAll('[data-option]')].map(input => input.value.trim());
    const empty = row => !value(row, 'id').value && !value(row, 'sku').value && !value(row, 'price').value && !optionsOf(row).some(Boolean);

    const make = (grid) => {
        const fields = [...grid.querySelectorAll('[data-maker-option]')], note = grid.querySelector('[data-maker-note]');
        const lists = fields.map(input => [...new Set(input.value.split(',').map(text => text.trim()).filter(Boolean))]);
        const price = grid.querySelector('[data-maker-price]').value.trim(), stock = grid.querySelector('[data-maker-stock]').value;
        if (!lists.some(list => list.length)) { note.textContent = ' Escreva pelo menos um valor.'; return; }
        const combos = lists.reduce((all, list) => all.flatMap(one => (list.length ? list : ['']).map(text => [...one, text])), [[]]);
        const body = grid.querySelector('[data-variants]');
        [...body.children].filter(empty).forEach(row => row.remove());
        const key = values => values.map(text => text.toLowerCase()).join('\n');
        const had = new Set([...body.children].map(row => key(optionsOf(row))));
        let made = 0;
        combos.filter(values => !had.has(key(values))).forEach(values => {
            const row = addRow(grid);
            row.querySelectorAll('[data-option]').forEach((input, i) => { input.value = values[i]; });
            if (price) value(row, 'price').value = price;
            value(row, 'stock').value = stock || 0;
            made++;
        });
        note.textContent = made ? ` ${made === 1 ? '1 linha criada.' : made + ' linhas criadas.'}` : ' Essas linhas já existem.';
    };

    const parts = form.querySelector('[data-parts]'), on = form.querySelector('[data-set-on]'), add = form.querySelector('[data-add-part]');
    const first = form.querySelector('[data-first-name]'), setName = form.querySelector('[data-set-name]'), label = form.querySelector('[name="set[label]"]');
    const count = () => { add.hidden = parts.children.length >= Number(add.dataset.limit); };

    const addPart = () => {
        parts.insertAdjacentHTML('beforeend', form.querySelector('[data-part-template]').innerHTML.replaceAll('__p__', next++));
        const part = parts.lastElementChild;
        // A parte nova costuma ter as categorias, as cores, os tamanhos e o preço da primeira.
        form.querySelectorAll('[name="categories[]"]:checked').forEach(box => { const same = part.querySelector(`[name$="[categories][]"][value="${box.value}"]`); if (same) same.checked = true; });
        const rows = [...form.querySelector('[data-variants]').children];
        part.querySelectorAll('[data-maker-option]').forEach((input, i) => { input.value = [...new Set(rows.map(row => optionsOf(row)[i]).filter(Boolean))].join(', '); });
        part.querySelector('[data-maker-price]').value = rows.length ? value(rows[0], 'price').value : '';
        count();
        return part;
    };
    const required = () => { first.required = !on.value; };

    form.addEventListener('click', event => {
        const at = selector => event.target.closest(selector), grid = at('[data-grid]');
        if (at('[data-add-variant]')) addRow(grid).querySelector('input:not([type=hidden])').focus();
        else if (at('[data-remove-variant]')) at('tr').remove();
        else if (at('[data-make]')) make(grid);
        else if (at('[data-add-part]')) addPart().querySelector('input:not([type=hidden])').focus();
        else if (at('[data-remove-part]')) { at('[data-part]').remove(); count(); }
        else if (at('[data-start-set]')) {
            on.value = '1';
            form.classList.add('is-set');
            if (!parts.children.length) addPart();
            required();
            form.querySelector('[data-set]').scrollIntoView({ block: 'start' });
            setName.focus({ preventScroll: true });
        } else if (at('[data-cancel-set]')) {
            on.value = '';
            form.classList.remove('is-set');
            parts.replaceChildren();
            required();
            count();
        }
    });
    form.addEventListener('change', event => {
        if (!event.target.matches('[data-link]')) return;
        event.target.closest('[data-part]').querySelector('[data-part-new]').hidden = event.target.value !== '';
    });
    // Enter dentro de "Criar linhas" cria as linhas, em vez de salvar o produto.
    form.addEventListener('keydown', event => {
        if (event.key === 'Enter' && event.target.closest('[data-maker]') && event.target.matches('input')) { event.preventDefault(); make(event.target.closest('[data-grid]')); }
    });
    // O nome da primeira parte pode ficar vazio: a loja junta o da parte com o do conjunto.
    const hint = () => { first.placeholder = on.value ? [label.value || label.placeholder, setName.value].filter(Boolean).join(' ') : ''; };
    [setName, label].forEach(input => input.addEventListener('input', hint));

    // O PHP ignora, sem avisar, os campos depois do milésimo. As variações vão juntas num campo só.
    form.addEventListener('formdata', event => {
        const data = event.formData, grid = [...data.entries()].filter(([name]) => /^(variants|parts\[\w+\]\[variants\])\[/.test(name));
        new Set(grid.map(([name]) => name)).forEach(name => data.delete(name));
        data.append('grid', JSON.stringify(grid));
    });

    if (on.value && !parts.children.length) addPart();
    required();
    count();
})();
