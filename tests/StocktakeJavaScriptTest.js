import test from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {runInNewContext} from 'node:vm';

function countWorksheet(size) {
    const element = (value = '') => ({value, hidden: false, disabled: false, listeners: {}, addEventListener(name, callback) { this.listeners[name] = callback; }, focus() { this.focused = true; }});
    const rows = Array.from({length: size}, (_, index) => ({hidden: false, cells: [{textContent: `Fictional item ${String(index + 1).padStart(3, '0')}`}]}));
    const inputs = rows.map((_, index) => ({...element(), dataset: {itemId: String(index + 1)}}));
    const controls = Object.fromEntries(['controls', 'search', 'previous', 'next', 'page', 'payload'].map(name => [`[data-count-${name}]`, element()]));
    const reason = element();
    const form = {
        ...element(),
        querySelector: selector => controls[selector],
        querySelectorAll: selector => selector === '[data-count-row]' ? rows : selector === '[data-count-input]' ? inputs : [...inputs, reason],
    };
    const location = element(size > 0 ? '1' : '');
    Object.defineProperty(location, 'selectedOptions', {get: () => [{textContent: `Fictional location ${location.value}`}]});
    const submissions = [];
    const loadForm = {...element(), dataset: {loadedLocation: location.value}, querySelector: () => location, submit() { submissions.push(location.value); }};
    const pendingLabel = element();
    const confirmation = {
        ...element(),
        open: false,
        returnValue: '',
        querySelector: () => pendingLabel,
        showModal() { this.open = true; },
        close(value) { if (value !== undefined) { this.returnValue = value; } this.open = false; this.listeners.close(); },
    };
    const window = element();
    const document = {
        querySelector: selector => selector === '[data-count-location-confirm]' ? confirmation : selector === '[data-count-worksheet]' && size > 0 ? form : null,
        getElementById: () => null,
        querySelectorAll: selector => selector === '[data-count-worksheet]' && size > 0 ? [form] : selector === '[data-count-load]' ? [loadForm] : [],
    };
    const source = readFileSync(new URL('../resources/js/app.js', import.meta.url), 'utf8').replace(/^import .*;$/gm, '');
    runInNewContext(source, {document, window});

    const showItems = () => {
        const event = {defaultPrevented: false, preventDefault() { this.defaultPrevented = true; }};
        loadForm.listeners.submit(event);
        if (!event.defaultPrevented) { loadForm.submit(); }
    };

    return {form, rows, inputs, window, controls, location, reason, confirmation, pendingLabel, submissions, showItems};
}

test('a single count page keeps search but hides unnecessary navigation', () => {
    for (const size of [1, 50]) {
        const {controls} = countWorksheet(size);
        assert.equal(controls['[data-count-controls]'].hidden, false);
        assert.equal(controls['[data-count-previous]'].hidden, true);
        assert.equal(controls['[data-count-next]'].hidden, true);
        assert.equal(controls['[data-count-page]'].textContent, `${size} ${size === 1 ? 'item' : 'items'}`);
    }
});

test('count navigation responds to search boundaries without losing off-page counts', () => {
    const {form, rows, inputs, controls, window} = countWorksheet(51);
    const search = controls['[data-count-search]'];
    const previous = controls['[data-count-previous]'];
    const next = controls['[data-count-next]'];
    const status = controls['[data-count-page]'];
    inputs[0].value = '0';
    inputs[50].value = '2.1234';
    assert.equal(previous.hidden, false);
    assert.equal(previous.disabled, true);
    assert.equal(next.disabled, false);
    next.listeners.click();
    assert.equal(status.textContent, '51 items, page 2 of 2');
    assert.equal(rows[50].hidden, false);
    assert.equal(rows[0].hidden, true);
    assert.equal(next.disabled, true);
    search.value = 'unmatched';
    search.listeners.input();
    assert.equal(status.textContent, '0 items');
    assert.equal(previous.hidden, true);
    assert.equal(next.hidden, true);
    search.value = 'item 051';
    search.listeners.input();
    assert.equal(status.textContent, '1 item');
    assert.equal(rows[50].hidden, false);
    search.value = '';
    search.listeners.input();
    assert.equal(status.textContent, '51 items, page 1 of 2');
    assert.equal(next.hidden, false);
    let prevented = false;
    search.listeners.keydown({key: 'Enter', preventDefault() { prevented = true; }});
    assert.equal(prevented, true);
    form.listeners.submit();
    assert.deepEqual(JSON.parse(controls['[data-count-payload]'].value), {'1': '0', '51': '2.1234'});
    assert.equal(controls['[data-count-payload]'].disabled, false);
    assert.equal(inputs.every(input => input.disabled), true);
    window.listeners.pageshow();
    assert.equal(inputs.every(input => !input.disabled), true);
    assert.equal(controls['[data-count-payload]'].disabled, true);
});

test('Show items does not warn for an empty worksheet, blank values or search alone', () => {
    for (const size of [0, 1]) {
        const {inputs, controls, location, reason, confirmation, submissions, showItems} = countWorksheet(size);
        inputs.forEach(input => { input.value = '   '; });
        reason.value = '  ';
        controls['[data-count-search]'].value = 'Fictional';
        location.value = '2';
        showItems();
        assert.equal(confirmation.open, false);
        assert.deepEqual(submissions, ['2']);
    }
});

for (const dismissal of ['Cancel', 'Escape']) {
    for (const draft of ['zero count', 'off-page count', 'reason only']) {
        test(`${dismissal} preserves the loaded worksheet and ${draft}`, () => {
            const {rows, inputs, controls, location, reason, confirmation, pendingLabel, submissions, showItems} = countWorksheet(51);
            if (draft === 'zero count') { inputs[0].value = '0'; }
            if (draft === 'off-page count') { inputs[50].value = '2.1234'; }
            if (draft === 'reason only') { reason.value = 'Fictional monthly count'; }
            controls['[data-count-search]'].value = 'item';
            controls['[data-count-search]'].listeners.input();
            if (draft !== 'off-page count') { controls['[data-count-next]'].listeners.click(); }
            const before = {counts: inputs.map(input => input.value), reason: reason.value, visible: rows.map(row => !row.hidden), query: controls['[data-count-search]'].value, page: controls['[data-count-page]'].textContent};
            location.value = '2';
            confirmation.returnValue = 'reload';
            showItems();
            assert.equal(confirmation.open, true);
            assert.equal(pendingLabel.textContent, 'Fictional location 2');
            assert.equal(location.value, '1');
            if (dismissal === 'Cancel') { confirmation.close('cancel'); } else { confirmation.close(); }
            assert.equal(location.value, '1');
            assert.equal(location.focused, true);
            assert.deepEqual(submissions, []);
            assert.deepEqual({counts: inputs.map(input => input.value), reason: reason.value, visible: rows.map(row => !row.hidden), query: controls['[data-count-search]'].value, page: controls['[data-count-page]'].textContent}, before);
            assert.equal(inputs.every(input => !input.disabled), true);
        });
    }
}

test('confirmation reloads the intended location once, including a reload of the same location', () => {
    for (const target of ['1', '2']) {
        const {inputs, location, confirmation, submissions, showItems} = countWorksheet(1);
        inputs[0].value = '8.2500';
        location.value = target;
        showItems();
        assert.equal(confirmation.open, true);
        assert.deepEqual(submissions, []);
        confirmation.close('reload');
        assert.deepEqual(submissions, [target]);
        assert.equal(location.value, target);
        confirmation.listeners.close();
        assert.deepEqual(submissions, [target]);
    }
});

test('a cancelled target is not reused when Show items is submitted again', () => {
    const {reason, location, confirmation, pendingLabel, submissions, showItems} = countWorksheet(1);
    reason.value = 'Fictional shelf count';
    location.value = '2';
    showItems();
    confirmation.close('cancel');
    location.value = '3';
    showItems();
    assert.equal(pendingLabel.textContent, 'Fictional location 3');
    confirmation.close('reload');
    assert.deepEqual(submissions, ['3']);
});
