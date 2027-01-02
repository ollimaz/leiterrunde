/* SPDX-FileCopyrightText: 2027 Leiterrunde
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { test } from 'node:test';

const t = (s, p = {}) => s.replace(/\{(\w+)\}/g, (m, k) => p[k] ?? m);
globalThis.window = { LeiterrundeUI: { l10n: () => ({ t, n: (one) => one }) } };
// without the import of lr-common.mjs, which needs a browser
const source = (await readFile(new URL('../js/tasks.mjs', import.meta.url), 'utf8')).replace(/^import .*$/m, '');
const { parseTable, range, needed, state, grouped, bars } = await import('data:text/javascript;base64,' + Buffer.from(source).toString('base64'));

const TABLE = [
	'Aufgabenliste Leiterrunde 2027\t\t\t\t\t',
	'Zeit:\tA (Viel) / B (Durchschnitt) / C (Wenig)\t\t\t\t',
	'Nr. \tZeit\tAufgabe\tBeschreibung\tVerantwortlich\tAnzahl',
	'\t\tMüssen\t\t\t24-33',
	'1\tA\tVorstand (Vorstandsteam)\tSitzungen / Satzung\tAnna, Ben\t(2-3)',
	'5\tC\tKassenprüfung\t"Einmal im Jahr\ndie ""Kasse"" prüfen"\t\t(2)',
	'\t\tNeue Aufgaben\t\t\t',
	'30\t\tSpond Admin\t\t\t(1)',
	'31\t\t\t\t\t',
].join('\r\n');

test('a table copied from Excel becomes tasks and sections', () => {
	const r = parseTable(TABLE);
	assert.equal(r.title, 'Aufgabenliste Leiterrunde 2027');
	assert.deepEqual(r.rows, [
		{ section: 'Müssen' },
		{ title: 'Vorstand (Vorstandsteam)', description: 'Sitzungen / Satzung', effort: 'A', people: 'Anna, Ben', min: 2, max: 3 },
		{ title: 'Kassenprüfung', description: 'Einmal im Jahr\ndie "Kasse" prüfen', effort: 'C', people: '', min: 2, max: 2 },
		{ section: 'Neue Aufgaben' },
		{ title: 'Spond Admin', description: '', effort: '', people: '', min: 1, max: 1 },
	]);
	assert.deepEqual(parseTable(''), { title: '', rows: [] });
});

test('numbers of people', () => {
	assert.equal(range(2, 3), '2–3');
	assert.equal(range(2, 2), '2');
	assert.equal(range(null, null), '');
	assert.equal(needed([{ min: 2, max: 3 }, { min: null, max: 1 }, { min: null, max: null }]), '3–4');
	const s = (n, min, max) => state({ people: Array(n).fill({}), min, max });
	assert.deepEqual([s(1, 2, 3), s(2, 2, 3), s(3, 2, 3), s(0, null, null), s(1, null, null)], ['open', 'ok', 'full', 'open', 'ok']);
});

test('tasks without a section are not lost', () => {
	const groups = grouped({ sections: [{ id: 's1', label: 'A' }], tasks: [{ section: 's1' }, { section: null }, { section: 'weg' }] });
	assert.deepEqual(groups.map(g => g.tasks.length), [1, 2]);
});

test('more time means more bars', () => {
	assert.deepEqual(['C', 'B', 'A', '', null].map(bars), [1, 2, 3, 0, 0]);
});
