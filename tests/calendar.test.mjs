/* SPDX-FileCopyrightText: 2027 Leiterrunde
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { test } from 'node:test';

const t = (s, p = {}) => s.replace(/\{(\w+)\}/g, (m, k) => p[k] ?? m);
globalThis.window = { LeiterrundeUI: { l10n: () => ({ t, n: (one) => one }), lrLocale: () => 'en' } };
// without the import of lr-common.mjs, which needs a browser
const source = (await readFile(new URL('../js/calendar.mjs', import.meta.url), 'utf8')).replace(/^import .*$/m, '');
const { plus, monthDays, nextMonth, repeats, repeatText, timeText } = await import('data:text/javascript;base64,' + Buffer.from(source).toString('base64'));

test('days and months', () => {
	assert.equal(plus('2027-02-28', 1), '2027-03-01');
	assert.equal(nextMonth('2027-12', 1), '2028-01');
	assert.equal(nextMonth('2027-01', -1), '2026-12');
	const days = monthDays('2027-01');
	assert.deepEqual([days[0], days.at(-1), days.length], ['2026-12-28', '2027-01-31', 35]);
	assert.equal(monthDays('2027-02').length, 28);
});

test('the repetition follows from the first day', () => {
	assert.ok(repeats('2027-01-26').includes('monthly_last'));
	assert.ok(!repeats('2027-01-19').includes('monthly_last'));
	assert.ok(!repeats('2027-03-30').includes('monthly_pos'), 'not every month has a fifth Tuesday');
	assert.equal(repeatText('monthly_last', '2027-01-26'), 'Every month on the last Tuesday');
	assert.equal(repeatText('monthly_pos', '2027-01-26'), 'Every month on Tuesday number 4');
});

test('times', () => {
	assert.equal(timeText({ start_time: null }), 'All day');
	assert.equal(timeText({ start_time: '19:30', end_time: '22:00' }), '19:30 to 22:00');
});
