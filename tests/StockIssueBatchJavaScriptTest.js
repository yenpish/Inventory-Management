import test from 'node:test';
import assert from 'node:assert/strict';
import {issueQuantityPreview, availableIssueItems, issueItemPage} from '../resources/js/stock-issue-batch.js';

test('an empty quantity hides the stock preview', () => {
    assert.deepEqual(issueQuantityPreview('  ', '5.0000', 'boxes'), {text: '', invalid: false});
});

test('valid quantities show exact stock after issue with the saved unit', () => {
    assert.deepEqual(issueQuantityPreview('2', '5.0000', 'boxes'), {text: 'Stock after issue: 3 boxes', invalid: false});
    assert.deepEqual(issueQuantityPreview('0.1234', '4.1234', 'metre'), {text: 'Stock after issue: 4 metre', invalid: false});
    assert.deepEqual(issueQuantityPreview('5', '5.0000', 'boxes'), {text: 'Stock after issue: 0 boxes', invalid: false});
    assert.deepEqual(issueQuantityPreview('0.0001', '99999999999999.9999', 'unit'), {text: 'Stock after issue: 99999999999999.9998 unit', invalid: false});
});

test('invalid and insufficient quantities show an error instead of a balance', () => {
    for (const value of ['-1', '1e2', '1,2', '0.00001', '100000000000000', 'wrong']) {
        const preview = issueQuantityPreview(value, '5.0000', 'boxes');
        assert.equal(preview.invalid, true);
        assert.equal(preview.text.includes('Stock after issue'), false);
    }
    assert.deepEqual(issueQuantityPreview('0', '5.0000', 'boxes'), {text: 'Quantity must be greater than zero.', invalid: true});
    assert.deepEqual(issueQuantityPreview('6', '5.0000', 'boxes'), {text: 'Insufficient stock at this location.', invalid: true});
});

const items = [
    {id: '1', name: 'Fictional A4 paper', code: 'PAPER-A4'},
    {id: '2', name: 'Fictional printer toner', code: 'TONER-01'},
    {id: '3', name: 'Fictional pens', code: 'PENS-01'},
];

test('results are available immediately and filter by partial name or code', () => {
    assert.deepEqual(availableIssueItems(items, [], ''), items);
    assert.deepEqual(availableIssueItems(items, [], ' A4 '), [items[0]]);
    assert.deepEqual(availableIssueItems(items, [], 'toner-0'), [items[1]]);
    assert.deepEqual(availableIssueItems(items, [], 'unmatched'), []);
});

test('adding excludes selected items and removing makes them selectable again', () => {
    assert.deepEqual(availableIssueItems(items, ['1', '3'], ''), [items[1]]);
    assert.deepEqual(availableIssueItems(items, ['3'], ''), [items[0], items[1]]);
    assert.deepEqual(availableIssueItems(items, ['1', '2', '3'], ''), []);
});

const catalogue = Array.from({length: 125}, (_, index) => ({id: String(index + 1), name: 'Fictional supply ' + (index + 1), code: 'DEMO-' + String(index + 1).padStart(3, '0')}));

test('results have ten items per page and every catalogue item remains reachable', () => {
    const first = issueItemPage(catalogue, [], '', 0);
    assert.equal(first.total, 125);
    assert.equal(first.pages, 13);
    assert.deepEqual(first.items, catalogue.slice(0, 10));
    assert.deepEqual(issueItemPage(catalogue, [], '', 1).items, catalogue.slice(10, 20));
    const last = issueItemPage(catalogue, [], '', 12);
    assert.deepEqual(last.items, catalogue.slice(120));
});

test('search covers the entire catalogue and clamps a previous page into the filtered results', () => {
    const result = issueItemPage(catalogue, [], 'DEMO-125', 8);
    assert.deepEqual(result, {items: [catalogue[124]], total: 1, page: 0, pages: 1});
    assert.deepEqual(issueItemPage(catalogue, [], 'unmatched', 8), {items: [], total: 0, page: 0, pages: 1});
});

test('selection exclusion and removal work across page boundaries', () => {
    const selected = catalogue.slice(0, 10).map(item => item.id);
    const result = issueItemPage(catalogue, selected, '', 0);
    assert.equal(result.total, 115);
    assert.deepEqual(result.items, catalogue.slice(10, 20));
    assert.equal(issueItemPage(catalogue, selected.slice(1), '', 0).items[0].id, '1');
    assert.deepEqual(selected, ['1', '2', '3', '4', '5', '6', '7', '8', '9', '10']);
});

test('the selected item limit does not truncate the eligible catalogue', () => {
    const selected = catalogue.slice(0, 100).map(item => item.id);
    const result = issueItemPage(catalogue, selected, '', 2);
    assert.equal(result.total, 25);
    assert.deepEqual(result.items, catalogue.slice(120));
});
