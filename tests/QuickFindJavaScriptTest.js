import test from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {runInNewContext} from 'node:vm';

function quickFind(wide, active = false) {
    const element = () => ({hidden: false, listeners: {}, attributes: {}, addEventListener(name, callback) { this.listeners[name] = callback; }, setAttribute(name, value) { this.attributes[name] = value; }, focus() { this.focused = true; }});
    const input = {...element(), value: 'Fictional laptop'};
    const form = {...element(), dataset: {quickFindActive: String(active)}, querySelector: () => input};
    const toggle = element();
    const media = {...element(), matches: wide};
    const source = readFileSync(new URL('../resources/js/app.js', import.meta.url), 'utf8');
    const start = source.indexOf('const quickFindForm =');
    const end = source.indexOf("document.querySelector('[data-password-toggle]')");
    assert.ok(start >= 0 && end > start);
    runInNewContext(source.slice(start, end), {
        document: {querySelector: selector => selector === '[data-quick-find-form]' ? form : toggle},
        window: {matchMedia: () => media},
    });
    return {form, toggle, input, media};
}

test('phone Quick Find expands on request and Escape preserves the query and restores focus', () => {
    const {form, toggle, input} = quickFind(false);
    assert.equal(form.hidden, true);
    assert.equal(toggle.hidden, false);
    assert.equal(toggle.attributes['aria-expanded'], 'false');
    toggle.listeners.click();
    assert.equal(form.hidden, false);
    assert.equal(input.focused, true);
    assert.equal(toggle.attributes['aria-expanded'], 'true');
    let prevented = false;
    form.listeners.keydown({key: 'Escape', preventDefault() { prevented = true; }});
    assert.equal(prevented, true);
    assert.equal(form.hidden, true);
    assert.equal(input.value, 'Fictional laptop');
    assert.equal(toggle.focused, true);
    toggle.listeners.click();
    assert.equal(form.hidden, false);
    toggle.listeners.click();
    assert.equal(form.hidden, true);
});

test('Quick Find stays visible on its results page on phones', () => {
    const {form, toggle} = quickFind(false, true);
    assert.equal(form.hidden, false);
    assert.equal(toggle.attributes['aria-expanded'], 'true');
});

test('desktop Quick Find stays visible and resize preserves the mobile expansion and query', () => {
    const {form, toggle, media, input} = quickFind(true);
    assert.equal(form.hidden, false);
    assert.equal(toggle.hidden, true);
    form.listeners.keydown({key: 'Escape', preventDefault() { assert.fail('Desktop search should stay open'); }});
    media.matches = false;
    media.listeners.change();
    assert.equal(form.hidden, true);
    assert.equal(toggle.hidden, false);
    toggle.listeners.click();
    media.matches = true;
    media.listeners.change();
    assert.equal(form.hidden, false);
    assert.equal(toggle.hidden, true);
    media.matches = false;
    media.listeners.change();
    assert.equal(form.hidden, false);
    assert.equal(input.value, 'Fictional laptop');
});
