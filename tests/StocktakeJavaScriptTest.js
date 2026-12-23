import test from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {runInNewContext} from 'node:vm';

function countWorksheet(size) {
    const element = (value = '') => ({value, hidden: false, disabled: false, listeners: {}, addEventListener(name, callback) { this.listeners[name] = callback; }});
    const rows = Array.from({length: size}, (_, index) => ({hidden: false, cells: [{textContent: `Fictional item ${String(index + 1).padStart(3, '0')}`}]}));
    const inputs = rows.map((_, index) => ({...element(), dataset: {itemId: String(index + 1)}}));
    const controls = Object.fromEntries(['controls', 'search', 'previous', 'next', 'page', 'payload'].map(name => [`[data-count-${name}]`, element()]));
    const form = {
        ...element(),
        querySelector: selector => controls[selector],
        querySelectorAll: selector => selector === '[data-count-row]' ? rows : inputs,
    };
    const window = element();
    const document = {querySelector: () => null, getElementById: () => null, querySelectorAll: selector => selector === '[data-count-worksheet]' ? [form] : []};
    const source = readFileSync(new URL('../resources/js/app.js', import.meta.url), 'utf8').replace(/^import .*;$/gm, '');
    runInNewContext(source, {document, window});

    return {form, rows, inputs, window, controls};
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
