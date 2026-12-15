/* SPDX-FileCopyrightText: 2026 Leiterrunde
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import vm from 'node:vm';

const source = (await readFile(new URL('../js/lr-common.mjs', import.meta.url), 'utf8')).replace(/^export\s+/gm, '');

class ElementStub {
	constructor(tag, document) {
		this.tag = tag;
		this.document = document;
		this.children = [];
		this.attrs = {};
		this.style = {};
		this.dataset = {};
		this.className = '';
		this.value = '';
		this.nodeType = 1;
		this.listeners = {};
		this.classList = {
			add: (...names) => { this.className = [...new Set([...this.className.split(/\s+/).filter(Boolean), ...names])].join(' '); },
			remove: (...names) => { this.className = this.className.split(/\s+/).filter(c => c && !names.includes(c)).join(' '); },
			toggle: (name, force) => { const active = force !== undefined ? !!force : !this.className.split(/\s+/).includes(name); this.classList[active ? 'add' : 'remove'](name); },
			contains: name => this.className.split(/\s+/).includes(name),
		};
	}
	setAttribute(name, value) {
		this.attrs[name] = String(value);
		if (name === 'id') this.document.ids[String(value)] = this;
		if (name === 'value') this.value = String(value);
	}
	addEventListener(type, fn) { (this.listeners[type] ??= []).push(fn); }
	append(...items) { this.children.push(...items); }
	prepend(...items) { this.children.unshift(...items); }
	replaceChildren(...items) { this.children = items; }
	before() {}
	remove() {}
	isConnected() { return true; }
	matches(selector) {
		if (selector.startsWith('#')) return this.attrs.id === selector.slice(1);
		if (selector.startsWith('.')) return this.className.split(/\s+/).includes(selector.slice(1));
		return this.tag === selector;
	}
	querySelector(selector) {
		for (const child of this.children) {
			if (child?.nodeType === 1) {
				if (child.matches(selector)) return child;
				const found = child.querySelector(selector);
				if (found) return found;
			}
		}
		return null;
	}
	set textContent(value) { this.children = value === '' ? [] : [this.document.createTextNode(value)]; }
	get textContent() {
		return this.children.map(c => c?.nodeType === 3 ? c.textContent : c?.textContent || '').join('');
	}
}

function documentStub() {
	const doc = {
		ids: {},
		createElement(tag) { return new ElementStub(tag, doc); },
		createTextNode(text) { return { nodeType: 3, textContent: String(text) }; },
		getElementById(id) { return doc.ids[id] || null; },
		addEventListener() {},
	};
	doc.body = doc.createElement('body');
	doc.head = doc.createElement('head');
	return doc;
}

async function mountForMe(meData) {
	const document = documentStub();
	const listeners = {};
	const toastErrors = [];
	const context = vm.createContext({
		document,
		OC: { generateUrl: p => p, getLocale: () => 'en', requestToken: '' },
		window: {
			OCP: { Toast: { error(message) { toastErrors.push(String(message)); }, success() {} } },
			t: (app, text) => text,
			n: (app, one, many, count) => count === 1 ? one : many,
			addEventListener: (type, fn) => { listeners[type] = fn; },
			scrollY: 0,
			scrollTo() {},
		},
		location: { hash: '#/allowed' },
		history: { replaceState() {} },
		sessionStorage: { getItem: () => null, setItem() {} },
		setTimeout, clearTimeout,
		requestAnimationFrame: fn => fn(),
		fetch: async () => ({
			ok: true,
			headers: { get: () => 'application/json' },
			json: async () => meData,
		}),
		console,
	});
	context.window.LeiterrundeUI = undefined;
	vm.runInContext(source, context);
	const ui = context.window.LeiterrundeUI;
	await ui.mountApp({
		appId: 'test',
		title: 'Test',
		nav: [
			{ route: '#/allowed', label: 'Allowed', cap: ['missing', 'granted'] },
			{ route: '#/blocked', label: 'Blocked', cap: ['missing', 'other'] },
			{ route: '#/string', label: 'String cap', cap: 'granted' },
			{ route: '#/person', label: 'Person only', requiresPerson: true },
		],
		routes: {
			'#/allowed': async () => {},
			'#/blocked': async () => {},
			'#/string': async () => {},
			'#/person': async () => {},
		},
		defaultRoute: '#/allowed',
	});
	return { document, toastErrors };
}

test('mountApp treats array capabilities as any-of and string capabilities as before', async () => {
	const { document, toastErrors } = await mountForMe({ uid: 'u1', caps: { granted: true } });
	assert.deepEqual(toastErrors, []);
	const navText = document.getElementById('lr-nav').textContent;
	assert.match(navText, /Allowed/);
	assert.match(navText, /String cap/);
	assert.doesNotMatch(navText, /Blocked/);
});

test('mountApp hides person-only navigation without a linked person', async () => {
	const unlinked = await mountForMe({ uid: 'u1', caps: {}, person: null });
	assert.doesNotMatch(unlinked.document.getElementById('lr-nav').textContent, /Person only/);

	const linked = await mountForMe({ uid: 'u1', caps: {}, person: { id: 1 } });
	assert.match(linked.document.getElementById('lr-nav').textContent, /Person only/);
});

function allNodes(root, predicate = () => true) {
	if (!root || typeof root !== 'object') return [];
	return [...(predicate(root) ? [root] : []), ...(root.children || []).flatMap(child => allNodes(child, predicate))];
}

function fireClick(el) {
	(el.listeners.click || []).forEach(fn => fn({ stopPropagation() {}, preventDefault() {} }));
}

test('listView supports clickable count chips, grouped sorting, result counts and reset', () => {
	const document = documentStub();
	const context = vm.createContext({
		document,
		OC: { generateUrl: p => p, getLocale: () => 'en', requestToken: '' },
		window: {
			t: (app, text) => text,
			n: (app, one, many, count) => count === 1 ? one : many,
			addEventListener() {},
		},
		sessionStorage: { getItem: () => null, setItem() {} },
		console,
	});
	vm.runInContext(source, context);
	const rows = [
		{ name: 'Ok person', score: 0, bad: false },
		{ name: 'Problem person', score: 2, bad: true },
	];
	const lv = context.listView({
		filters: [{ key: 'state', label: 'Status', display: 'chips', options: [
			{ value: '', label: 'All', count: items => items.length },
			{ value: 'bad', label: 'Needs attention', count: items => items.filter(r => r.bad).length },
		], apply: r => r.bad }],
		sorts: [
			{ key: 'state', group: 'Overall status', label: 'Least urgent first', labelDesc: 'Needs attention', dirs: [-1, 1], value: r => r.score },
			{ key: 'name', group: 'Person', label: 'Name', value: r => r.name },
		],
		resultCount: (visible, total) => visible + ' of ' + total,
		reset: 'Reset',
		row: r => { const tr = document.createElement('tr'); tr.textContent = r.name; return tr; },
	});
	lv.setRows(rows);
	const chips = allNodes(lv.el, n => n.classList?.contains('lr-chip'));
	assert.equal(chips.length, 2);
	assert.match(chips[0].textContent, /All/);
	assert.match(chips[0].textContent, /2/);
	assert.match(chips[1].textContent, /Needs attention/);
	assert.match(chips[1].textContent, /1/);
	const count = allNodes(lv.el, n => n.classList?.contains('lr-listcount'))[0];
	assert.equal(count.textContent, '2 of 2');

	fireClick(chips[1]);
	assert.equal(count.textContent, '1 of 2');
	assert.equal(chips[1].classList.contains('active'), true);
	assert.equal(chips[0].classList.contains('active'), false);
	assert.equal(allNodes(lv.el, n => n.tag === 'tr' && n.textContent === 'Problem person').length, 1);
	assert.equal(allNodes(lv.el, n => n.tag === 'tr' && n.textContent === 'Ok person').length, 0);

	const groupEls = allNodes(lv.el, n => n.tag === 'optgroup');
	assert.deepEqual(groupEls.map(n => n.attrs.label), ['Overall status', 'Person']);
	assert.equal(groupEls[0].children[0].attrs.value, 'state:-1');
	assert.equal(groupEls[0].children[0].textContent, 'Needs attention');
	const reset = allNodes(lv.el, n => n.tag === 'button' && n.textContent === 'Reset')[0];
	fireClick(reset);
	assert.equal(count.textContent, '2 of 2');
	assert.equal(chips[0].classList.contains('active'), true);
});
