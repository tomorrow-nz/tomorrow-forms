import assert from 'node:assert/strict';
import { test } from 'node:test';

import { formatDate, fromIso, monthShape, toIso, weekdayNames } from '../../assets/date-picker.js';

test('a date round-trips through the native input format', () => {
    assert.equal(toIso(new Date(2026, 0, 5)), '2026-01-05');
    assert.equal(toIso(fromIso('2026-12-31')), '2026-12-31');
    assert.equal(fromIso('2026-02-30'), null);
    assert.equal(fromIso(''), null);
});

test('a date is shown in the ACF display format', () => {
    const date = new Date(2026, 11, 3);

    assert.equal(formatDate(date, 'd/m/Y'), '03/12/2026');
    assert.equal(formatDate(date, 'F j, Y'), 'December 3, 2026');
    assert.equal(formatDate(date, 'D jS M y'), 'Thu 3rd Dec 26');
    assert.equal(formatDate(new Date(2026, 11, 22), 'l jS'), 'Tuesday 22nd');
    assert.equal(formatDate(new Date(2026, 11, 11), 'jS'), '11th');
});

test('a month knows where its first day falls and how long it is', () => {
    assert.deepEqual(monthShape(2026, 11, 1), { offset: 1, days: 31 });
    assert.deepEqual(monthShape(2026, 11, 0), { offset: 2, days: 31 });
    assert.deepEqual(monthShape(2028, 1, 1), { offset: 1, days: 29 });
});

test('weekday names start on the first day of the week', () => {
    assert.deepEqual(weekdayNames(1), ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun']);
    assert.equal(weekdayNames(0)[0], 'Sun');
});
