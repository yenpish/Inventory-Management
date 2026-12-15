document.querySelectorAll('[data-issue-location]').forEach((select) => {
    select.addEventListener('change', () => {
        const form = document.querySelector('[data-issue-batch]');
        if (!select.value) {
            form?.remove();
            return;
        }
        select.form.requestSubmit();
    });
});

document.querySelectorAll('[data-issue-batch]').forEach((form) => {
    const items = JSON.parse(form.dataset.items);
    const rows = form.querySelector('[data-issue-rows]');
    if (!rows) { return; }
    const search = form.querySelector('[data-issue-search]');
    const picker = form.querySelector('[data-issue-picker]');
    const add = form.querySelector('[data-issue-add]');
    const status = form.querySelector('[data-issue-status]');
    const display = (value) => value.includes('.') ? value.replace(/0+$/, '').replace(/\.$/, '') : value;
    const scaled = (value) => {
        if (!/^[0-9]{1,14}(?:\.[0-9]{1,4})?$/.test(value)) { return null; }
        const [whole, fraction = ''] = value.split('.');
        return BigInt(whole) * 10000n + BigInt(fraction.padEnd(4, '0'));
    };
    const formatScaled = (value) => display((value / 10000n).toString() + '.' + (value % 10000n).toString().padStart(4, '0'));
    let nextId = rows.children.length;
    const updateRemaining = (row) => {
        const quantity = scaled(row.querySelector('[data-issue-quantity]').value.trim());
        const available = scaled(row.dataset.available);
        const output = row.querySelector('[data-issue-remaining]');
        const insufficient = quantity !== null && available !== null && quantity > available;
        output.textContent = insufficient ? 'Insufficient stock' : 'Remaining: ' + (quantity !== null && quantity > 0n && available !== null ? formatScaled(available - quantity) : '—');
        output.classList.toggle('text-red-700', insufficient);
    };
    const update = () => {
        const selected = [...rows.children].map((row, index) => {
            row.querySelector('[type="hidden"]').name = 'rows[' + index + '][item_id]';
            row.querySelector('[data-issue-quantity]').name = 'rows[' + index + '][quantity]';
            return row.dataset.itemId;
        });
        form.querySelector('[data-issue-empty]').hidden = selected.length !== 0;
        form.querySelector('[data-issue-review]').disabled = selected.length === 0;
        if (!picker) { return; }
        const chosen = picker.value;
        const term = search.value.trim().toLocaleLowerCase();
        picker.replaceChildren(new Option('Choose an item', ''));
        items.filter((item) => !selected.includes(item.id) && (item.code + ' ' + item.name).toLocaleLowerCase().includes(term)).forEach((item) => {
            picker.add(new Option(item.code + ' — ' + item.name + ' · ' + display(item.available) + ' ' + item.unit, item.id));
        });
        picker.value = [...picker.options].some((option) => option.value === chosen) ? chosen : '';
        add.disabled = !picker.value || selected.length >= 100;
        status.textContent = selected.length >= 100 ? 'Up to 100 items per issue.' : picker.options.length === 1 && term ? 'No matching stock items.' : '';
        status.hidden = status.textContent === '';
    };
    const bind = (row) => {
        row.querySelector('[data-issue-quantity]').addEventListener('input', () => updateRemaining(row));
        row.querySelector('[data-issue-remove]').addEventListener('click', () => {
            row.remove();
            update();
            (picker ?? form.querySelector('[data-issue-review]')).focus();
        });
        updateRemaining(row);
    };
    [...rows.children].forEach(bind);
    search?.addEventListener('input', update);
    search?.addEventListener('keydown', (event) => { if (event.key === 'Enter') { event.preventDefault(); } });
    picker?.addEventListener('change', () => { add.disabled = !picker.value || rows.children.length >= 100; });
    add?.addEventListener('click', () => {
        const item = items.find((candidate) => candidate.id === picker.value);
        if (!item || rows.children.length >= 100 || [...rows.children].some((row) => row.dataset.itemId === item.id)) { return; }
        const row = document.createElement('div');
        row.dataset.issueRow = '';
        row.dataset.itemId = item.id;
        row.dataset.available = item.available;
        row.className = 'grid items-start gap-3 border-t border-slate-100 pt-3 sm:grid-cols-[minmax(0,1fr)_9rem_auto]';
        row.innerHTML = '<input type="hidden"><div class="min-w-0"><p data-name class="text-sm font-medium wrap-anywhere"></p><p data-available class="mt-1 text-xs text-slate-500 wrap-anywhere"></p></div><div class="min-w-0"><label class="block text-sm font-medium">Quantity <span aria-hidden="true" class="text-red-600">*</span><span class="sr-only"> required</span></label><input data-issue-quantity type="text" inputmode="decimal" required maxlength="19" class="form-control mt-1"><output data-issue-remaining aria-live="polite" class="mt-1 block text-xs text-slate-500"></output></div><button type="button" data-issue-remove class="button-secondary sm:mt-6">Remove</button>';
        row.querySelector('[type="hidden"]').value = item.id;
        row.querySelector('[data-name]').textContent = item.name;
        row.querySelector('[data-available]').textContent = item.code + ' · Available: ' + display(item.available) + ' ' + item.unit;
        const input = row.querySelector('[data-issue-quantity]');
        input.id = 'issue-quantity-' + nextId++;
        row.querySelector('label').htmlFor = input.id;
        const output = row.querySelector('[data-issue-remaining]');
        output.id = input.id + '-remaining';
        input.setAttribute('aria-describedby', output.id);
        row.querySelector('[data-issue-remove]').setAttribute('aria-label', 'Remove ' + item.name);
        rows.append(row);
        bind(row);
        search.value = '';
        update();
        input.focus();
    });
    window.addEventListener('pageshow', update);
    update();
});
