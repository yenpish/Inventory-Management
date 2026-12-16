function scaledQuantity(value) {
    if (!/^[0-9]{1,14}(?:\.[0-9]{1,4})?$/.test(value)) { return null; }
    const [whole, fraction = ''] = value.split('.');
    return BigInt(whole) * 10000n + BigInt(fraction.padEnd(4, '0'));
}

function displayQuantity(value) {
    return value.includes('.') ? value.replace(/0+$/, '').replace(/\.$/, '') : value;
}

export function issueQuantityPreview(value, available, unit) {
    if (value.trim() === '') { return {text: '', invalid: false}; }
    const quantity = scaledQuantity(value.trim());
    const stock = scaledQuantity(available);
    if (quantity === null) {
        return {text: 'Use a positive quantity with up to 14 whole digits and 4 decimal places.', invalid: true};
    }
    if (quantity === 0n) { return {text: 'Quantity must be greater than zero.', invalid: true}; }
    if (stock === null) { return {text: 'Stock unavailable. Reload the form.', invalid: true}; }
    if (quantity > stock) { return {text: 'Insufficient stock at this location.', invalid: true}; }
    const remainder = stock - quantity;
    const formatted = displayQuantity((remainder / 10000n).toString() + '.' + (remainder % 10000n).toString().padStart(4, '0'));
    return {text: 'Stock after issue: ' + formatted + (unit ? ' ' + unit : ''), invalid: false};
}

export function availableIssueItems(items, selectedIds, search) {
    const selected = new Set(selectedIds);
    const term = search.trim().toLocaleLowerCase();
    return items.filter((item) => !selected.has(item.id) && (item.code + ' ' + item.name).toLocaleLowerCase().includes(term));
}

if (typeof document !== 'undefined') {
    document.querySelectorAll('[data-issue-location]').forEach((select) => {
        select.addEventListener('change', () => {
            document.querySelector('[data-issue-batch]')?.remove();
            if (select.value) { select.form.requestSubmit(); }
        });
    });

    document.querySelectorAll('[data-issue-batch]').forEach((form) => {
        const items = JSON.parse(form.dataset.items);
        const rows = form.querySelector('[data-issue-rows]');
        if (!rows) { return; }
        const search = form.querySelector('[data-issue-search]');
        const results = form.querySelector('[data-issue-results]');
        const status = form.querySelector('[data-issue-status]');
        const template = form.querySelector('[data-issue-template]');
        let nextId = rows.children.length;

        const updatePreview = (row, edited = false) => {
            const input = row.querySelector('[data-issue-quantity]');
            const preview = issueQuantityPreview(input.value, row.dataset.available, row.dataset.unit);
            const output = row.querySelector('[data-issue-remaining]');
            output.textContent = preview.text;
            output.hidden = preview.text === '';
            output.classList.toggle('text-red-700', preview.invalid);
            output.classList.toggle('text-slate-500', !preview.invalid);
            if (edited) {
                row.querySelector('[data-issue-server-error]')?.setAttribute('hidden', '');
            }
            if (preview.invalid) { input.setAttribute('aria-invalid', 'true'); }
            else if (edited) { input.removeAttribute('aria-invalid'); }
        };

        const update = () => {
            const selected = [...rows.children].map((row, index) => {
                row.querySelector('[type="hidden"]').name = 'rows[' + index + '][item_id]';
                row.querySelector('[data-issue-quantity]').name = 'rows[' + index + '][quantity]';
                return row.dataset.itemId;
            });
            form.querySelector('[data-issue-empty]').hidden = selected.length !== 0;
            form.querySelector('[data-issue-review]').disabled = selected.length === 0;
            if (!results) { return; }
            const matches = availableIssueItems(items, selected, search.value);
            const atLimit = selected.length >= 100;
            results.replaceChildren();
            results.hidden = atLimit || matches.length === 0;
            status.textContent = atLimit ? 'Up to 100 items per issue. Remove an item to add another.'
                : matches.length === 0 ? (search.value.trim() ? 'No matching stock items.' : 'All available items have been added.')
                : matches.length > 20 ? 'Showing 20 of ' + matches.length + ' items. Refine your search.' : '';
            status.hidden = status.textContent === '';
            if (atLimit) { return; }
            matches.slice(0, 20).forEach((item) => {
                const entry = document.createElement('li');
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'flex w-full min-w-0 items-center justify-between gap-3 rounded-md px-3 py-2 text-left text-sm hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-emerald-600';
                button.setAttribute('aria-label', 'Add ' + item.name + ' (' + item.code + '). Available: ' + displayQuantity(item.available) + ' ' + item.unit);
                button.innerHTML = '<span class="min-w-0 flex-1"><span data-result-name class="block font-medium wrap-anywhere"></span><span data-result-code class="block font-mono text-xs text-slate-500 wrap-anywhere"></span></span><span data-result-stock class="min-w-0 max-w-[45%] text-right text-xs text-slate-600 wrap-anywhere"></span>';
                button.querySelector('[data-result-name]').textContent = item.name;
                button.querySelector('[data-result-code]').textContent = item.code;
                button.querySelector('[data-result-stock]').textContent = 'Available: ' + displayQuantity(item.available) + ' ' + item.unit;
                button.addEventListener('click', () => addItem(item));
                entry.append(button);
                results.append(entry);
            });
        };

        const bind = (row) => {
            row.querySelector('[data-issue-quantity]').addEventListener('input', () => updatePreview(row, true));
            row.querySelector('[data-issue-remove]').addEventListener('click', () => {
                row.remove();
                update();
                search?.focus();
            });
            updatePreview(row);
        };

        const addItem = (item) => {
            if (rows.children.length >= 100 || [...rows.children].some((row) => row.dataset.itemId === item.id)) { return; }
            const row = template.content.firstElementChild.cloneNode(true);
            row.dataset.itemId = item.id;
            row.dataset.available = item.available;
            row.dataset.unit = item.unit;
            row.querySelector('[type="hidden"]').value = item.id;
            row.querySelector('[data-issue-name]').textContent = item.name;
            row.querySelector('[data-issue-code]').textContent = item.code;
            row.querySelector('[data-issue-quantity-item]').textContent = ' for ' + item.name;
            row.querySelector('[data-issue-available]').textContent = 'Available: ' + displayQuantity(item.available) + ' ' + item.unit;
            const input = row.querySelector('[data-issue-quantity]');
            input.id = 'issue-quantity-' + nextId++;
            row.querySelector('label').htmlFor = input.id;
            const feedback = row.querySelector('[data-issue-feedback]');
            feedback.id = input.id + '-feedback';
            input.setAttribute('aria-describedby', feedback.id);
            row.querySelector('[data-issue-remove]').setAttribute('aria-label', 'Remove ' + item.name);
            rows.append(row);
            bind(row);
            search.value = '';
            update();
            input.focus();
        };

        [...rows.children].forEach(bind);
        search?.addEventListener('input', update);
        search?.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' || event.key === 'ArrowDown') {
                event.preventDefault();
                results.querySelector('button')?.focus();
            } else if (event.key === 'Escape') {
                search.value = '';
                update();
            }
        });
        results?.addEventListener('keydown', (event) => {
            const buttons = [...results.querySelectorAll('button')];
            const index = buttons.indexOf(event.target);
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                const next = index + (event.key === 'ArrowDown' ? 1 : -1);
                if (next < 0) { search.focus(); }
                else { buttons[Math.min(next, buttons.length - 1)]?.focus(); }
            } else if (event.key === 'Escape') {
                event.preventDefault();
                search.focus();
            }
        });
        form.querySelector('[data-issue-selector]')?.removeAttribute('hidden');
        window.addEventListener('pageshow', () => {
            [...rows.children].forEach((row) => updatePreview(row));
            update();
        });
        update();
    });
}
