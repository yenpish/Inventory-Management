import test from 'node:test';
import assert from 'node:assert/strict';
import {issueQuantityPreview, availableIssueItems} from '../resources/js/stock-issue-batch.js';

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
