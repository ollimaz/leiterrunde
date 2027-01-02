/* SPDX-FileCopyrightText: 2027 Leiterrunde
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Task lists: who does what in a year.
 *   #/aufgaben, #/aufgaben/{id}       the list
 *   #/aufgaben/{id}/reihum            one laptop goes around
 *   #/aufgaben/{id}/eintragen         everybody for themselves
 *   #/aufgaben/{id}/bearbeiten        tasks and sections
 *   #/aufgaben/neu, #/aufgaben/import new list
 */
import './lr-common.mjs'; // sets window.LeiterrundeUI

const UI = window.LeiterrundeUI;
const { h, toast, lrPageHeader, field, checkField, formActions, emptyState, menuButton, personMultiSelect, viewState, enhanceTables } = UI;
const { t: _t, n: _n } = UI.l10n('leiterrunde');

const EFFORT = { A: _t('A · a lot of time'), B: _t('B · some time'), C: _t('C · little time') };
const EFFORT_SHORT = { A: _t('a lot of time'), B: _t('some time'), C: _t('little time') };
const full = (p) => p.first_name + ' ' + p.last_name;
const byId = (list, id) => list.tasks.find(t => t.id === id);

/* ---------- pure helpers, tested in tests/tasks.test.mjs ---------- */

/** "2–3", "2" or "" */
export function range(min, max) {
	if (min === null && max === null) return '';
	if (min === null || max === null || min === max) return String(min ?? max);
	return min + '–' + max;
}

/** How many people a group of tasks needs in total. */
export function needed(tasks) {
	const sum = (f) => tasks.reduce((n, t) => n + (f(t) ?? 0), 0);
	return range(sum(t => t.min ?? t.max), sum(t => t.max ?? t.min));
}

/** 'open' (people missing), 'full' or 'ok' (enough, but there is room) */
export function state(t) {
	const n = t.people.length, min = t.min ?? t.max ?? 1, max = t.max ?? t.min;
	if (n < min) return 'open';
	return max !== null && n >= max ? 'full' : 'ok';
}

/** Tasks by section; those without a section come last. */
export function grouped(list) {
	const groups = list.sections.map(s => ({ id: s.id, label: s.label, tasks: list.tasks.filter(t => t.section === s.id) }));
	const rest = list.tasks.filter(t => !list.sections.some(s => s.id === t.section));
	if (rest.length || !groups.length) groups.push({ id: null, label: '', tasks: rest });
	return groups;
}

/** Cells of a table copied from Excel (tabs, quotes around cells with line breaks). */
export function cells(text) {
	const rows = [[]];
	let cell = '', quoted = false;
	const s = String(text).replace(/\r\n?/g, '\n');
	for (let i = 0; i < s.length; i++) {
		const c = s[i];
		if (quoted) {
			if (c === '"' && s[i + 1] === '"') { cell += '"'; i++; }
			else if (c === '"') quoted = false;
			else cell += c;
		} else if (c === '"' && cell === '') quoted = true;
		else if (c === '\t') { rows.at(-1).push(cell.trim()); cell = ''; }
		else if (c === '\n') { rows.at(-1).push(cell.trim()); cell = ''; rows.push([]); }
		else cell += c;
	}
	rows.at(-1).push(cell.trim());
	return rows.filter(r => r.some(Boolean));
}

const COLUMNS = { number: /^(nr|no|#)/i, effort: /^(zeit|aufwand|effort|time)/i, title: /^(aufgabe|task)/i, description: /^(beschreibung|erkl|description)/i, people: /^(verantwort|wer|name|responsible|people)/i, count: /^(anzahl|count|number of)/i };

/** @return {{title: string, rows: object[]}} what TaskService::import() expects */
export function parseTable(text) {
	const all = cells(text);
	const isHead = (r) => r.some(c => COLUMNS.title.test(c)) && r.some(c => COLUMNS.description.test(c) || COLUMNS.people.test(c));
	const headAt = all.findIndex(isHead);
	const col = { number: 0, effort: 1, title: 2, description: 3, people: 4, count: 5 };
	if (headAt >= 0) {
		for (const key of Object.keys(col)) col[key] = all[headAt].findIndex(c => COLUMNS[key].test(c));
	}
	const title = headAt > 0 ? (all.slice(0, headAt).flat().find(c => /\d{4}/.test(c)) || '') : '';
	const rows = [];
	for (const r of all.slice(headAt + 1)) {
		const get = (k) => (col[k] >= 0 ? r[col[k]] || '' : '');
		const name = get('title').replace(/\s+/g, ' ');
		if (!name) continue;
		if (!get('number') && !get('effort') && !get('description') && !get('people')) { rows.push({ section: name }); continue; }
		const m = get('count').match(/(\d+)(?:\s*[-–]\s*(\d+))?/);
		const min = m ? +m[1] : null;
		rows.push({
			title: name,
			description: get('description').replace(/[ \t]+/g, ' ').trim(),
			effort: (get('effort').match(/^[abc]\b/i)?.[0] || '').toUpperCase(),
			people: get('people'),
			min, max: m ? +(m[2] ?? m[1]) : null,
		});
	}
	return { title, rows };
}

/** How many of the three bars are filled. */
export const bars = (effort) => ({ A: 3, B: 2, C: 1 })[effort] ?? 0;

/* ---------- small parts ---------- */

/** Rising bars like the reception of a phone: the more, the more time a task takes. */
const effortBars = (effort) => (bars(effort) ? h('span', { class: 'lr-effort', role: 'img', title: _t('Time needed') + ': ' + EFFORT_SHORT[effort], 'aria-label': _t('Time needed') + ': ' + EFFORT_SHORT[effort] },
	...[1, 2, 3].map(i => h('span', { class: i <= bars(effort) ? 'on' : '' }))) : null);

/** What the bars mean, for screens without a mouse and for paper. */
const effortLegend = () => h('p', { class: 'lr-effort-legend lr-small lr-muted' }, _t('Time needed') + ':', ...['C', 'B', 'A'].map(k => h('span', {}, effortBars(k), ' ', EFFORT_SHORT[k])));

function countBadge(t) {
	const want = range(t.min, t.max);
	const cls = { open: 'warn', ok: 'ok', full: 'ok' }[state(t)];
	return h('span', { class: 'lr-badge ' + cls }, want ? _t('{n} of {want}', { n: t.people.length, want }) : String(t.people.length));
}

const names = (t, me = null) => t.people.map(p => h('span', { class: 'lr-task-name' + (p.gone ? ' gone' : '') + (p.id === me ? ' me' : ''), title: p.gone ? _t('No longer in the team') : null }, full(p)));

const description = (t) => (t.description ? h('div', { class: 'lr-task-desc' }, t.description) : null);

/** Opens the folder of the task in Files. */
const folderLink = (t) => (t.folder ? h('a', { class: 'lr-task-folder lr-small lr-no-print', href: t.folder, target: '_blank', rel: 'noopener', 'aria-label': _t('Folder') + ': ' + t.title }, _t('Folder')) : null);

function dialog(title, body, actions, cls = '') {
	const box = h('dialog', { class: 'lr lr-dialog ' + cls, 'aria-label': title });
	const close = () => box.close();
	box.append(h('h3', {}, title), ...[body].flat().filter(Boolean), formActions(...actions(close)));
	box.addEventListener('close', () => box.remove());
	document.body.append(box);
	box.showModal();
	return box;
}

const quiet = (label, onclick, cls = 'quiet') => h('button', { type: 'button', class: 'lr-btn ' + cls, onclick }, label);

/** Runs a change; errors become a message. */
const guard = (fn) => async (...a) => { try { await fn(...a); } catch (e) { toast(e.message); } };

/* ---------- pages ---------- */

function pages({ api, view, go, ME }) {
	const manage = !!ME.caps['tasks.manage'];
	const me = ME.person?.id ?? null;
	const url = (id, page = '') => '#/aufgaben/' + id + (page ? '/' + page : '');
	const back = (id) => h('a', { class: 'lr-btn quiet', href: url(id) }, _t('Back to the list'));
	const put = (path, json = {}) => api(path, { method: 'PUT', json });
	const post = (path, json = {}) => api(path, { method: 'POST', json });
	/** Say what happened to the Nextcloud groups. */
	const told = ({ group_changes: c, ...list }) => {
		if (c?.failed.length) toast(_t('Groups not changed: {groups}', { groups: c.failed.join(', ') }));
		else if (manage && (c?.added.length || c?.removed.length)) {
			toast(_t('Nextcloud groups:') + ' ' + [c.added.length ? _t('added to {groups}', { groups: c.added.join(', ') }) : null, c.removed.length ? _t('removed from {groups}', { groups: c.removed.join(', ') }) : null].filter(Boolean).join('; '), false);
		} else if (manage && c?.no_account) toast(_t('No groups changed, because no Nextcloud account is linked.'));
		return list;
	};
	const team = async () => (await api('/persons/options')).filter(p => !['ehemalig', 'inaktiv'].includes(p.status));
	const setPerson = async (t, pid, on) => told(await (on ? post('/tasks/' + t.id + '/people', { person_id: pid }) : api('/tasks/' + t.id + '/people/' + pid, { method: 'DELETE' })));

	async function listPage(id) {
		const lists = await api('/task-lists');
		if (!lists.length) {
			view(lrPageHeader({ title: _t('Tasks'), lede: _t('Who does what in the team.') }),
				emptyState(manage ? _t('There is no task list yet.') : _t('There is no task list yet. The board creates it.')),
				manage ? h('div', { class: 'lr-search' }, quiet(_t('Paste from Excel'), () => go('#/aufgaben/import'), ''), quiet(_t('Start with an empty list'), () => go('#/aufgaben/neu'), 'secondary')) : null);
			return;
		}
		id = lists.some(l => l.id === id) ? id : (lists.find(l => l.current) || lists[0]).id;
		let list = await api('/task-lists/' + id);
		const people = manage ? await team() : [];
		const vs = viewState('aufgaben');
		const st = { tab: 'tasks', q: '', filter: '', desc: true, ...vs.get() };
		const keep = (patch) => { Object.assign(st, patch); vs.set(patch); draw(); };
		const body = h('div', {});

		const picker = h('select', { 'aria-label': _t('List'), onchange: e => go(url(+e.target.value)) },
			...lists.map(l => h('option', { value: l.id, selected: l.id === id }, l.title + (l.current ? ' (' + _t('current') + ')' : ''))));
		const actions = [];
		if (list.signup && me !== null) actions.push(quiet(_t('Choose my tasks'), () => go(url(id, 'eintragen')), ''));
		if (manage) {
			actions.push(quiet(_t('Assign in turn'), () => go(url(id, 'reihum')), list.signup && me !== null ? 'secondary' : ''));
			actions.push(menuButton(_t('More'), [
				{ label: _t('Edit tasks and sections'), onclick: () => go(url(id, 'bearbeiten')) },
				{ label: list.signup ? _t('Close self sign-up') : _t('Open self sign-up'), onclick: guard(async () => {
					await put('/task-lists/' + id, { signup: !list.signup });
					toast(list.signup ? _t('Only the board can change the assignments now') : _t('Now everybody can choose tasks with their own account'), false);
					await listPage(id);
				}) },
				list.current ? null : { label: _t('Make this the current list'), onclick: guard(async () => {
					if (!confirm(_t('Make "{title}" the current list? Names in texts such as the privacy notice and the Nextcloud groups of the tasks then follow this list.', { title: list.title }))) return;
					told(await put('/task-lists/' + id + '/current'));
					await listPage(id);
				}) },
				{ label: _t('New list'), onclick: () => go('#/aufgaben/neu') },
				{ label: _t('Paste from Excel'), onclick: () => go('#/aufgaben/import') },
				{ label: _t('Print'), onclick: () => window.print() },
			]));
		} else {
			actions.push(quiet(_t('Print'), () => window.print(), 'secondary'));
		}

		const change = guard(async (t, pid, on) => { list = await setPerson(t, pid, on); draw(); });
		const assignDialog = (t) => {
			const chosen = h('div', { class: 'lr-picked' });
			const render = () => {
				const now = byId(list, t.id);
				chosen.replaceChildren(...(now.people.length ? now.people.map(p => h('span', { class: 'lr-chip' }, full(p),
					h('button', { type: 'button', class: 'lr-chip-x', 'aria-label': _t('Remove') + ': ' + full(p), onclick: async () => { await change(t, p.id, false); render(); } }, '×')))
					: [h('span', { class: 'lr-muted' }, _t('Nobody yet'))]));
			};
			render();
			dialog(t.title, [
				h('p', { class: 'lr-small lr-muted' }, [t.description, range(t.min, t.max) ? _t('People needed: {n}', { n: range(t.min, t.max) }) : null].filter(Boolean).join(' · ')),
				chosen,
				personMultiSelect({ persons: people, isSelected: (it) => byId(list, t.id).people.some(p => p.id === it.id), onAdd: async (p) => { await change(t, p.id, true); render(); } }),
			], (close) => [quiet(_t('Done'), close, '')], 'lr-dialog-tall');
		};

		const taskTable = () => {
			const q = st.q.trim().toLowerCase();
			const shown = (t) => (!q || [t.title, t.description, ...t.people.map(full)].join(' ').toLowerCase().includes(q))
				&& (st.filter !== 'open' || state(t) === 'open') && (st.filter !== 'mine' || t.people.some(p => p.id === me));
			let nr = 0;
			const rows = [];
			for (const g of grouped(list)) {
				const visible = g.tasks.map(t => [++nr, t]).filter(([, t]) => shown(t));
				if (!visible.length) continue;
				if (g.label) rows.push(h('tr', { class: 'lr-task-section' }, h('td', { colspan: st.desc ? 5 : 2 }, g.label, st.desc && needed(g.tasks) ? h('span', { class: 'lr-muted' }, ' · ' + _t('{n} people', { n: needed(g.tasks) })) : null)));
				for (const [n, t] of visible) {
					rows.push(h('tr', {},
						st.desc ? h('td', { class: 'num lr-muted' }, n) : null,
						h('td', { class: 'lr-task-what' }, h('strong', {}, t.title), ...(st.desc ? [folderLink(t), description(t)] : [])),
						st.desc ? h('td', {}, effortBars(t.effort)) : null,
						h('td', { class: 'lr-task-who' }, t.people.length ? h('div', { class: 'lr-task-names' }, ...names(t, me)) : h('span', { class: 'lr-muted' }, _t('open')),
							manage ? h('button', { type: 'button', class: 'lr-btn quiet lr-btn-sm lr-no-print', 'aria-label': _t('Assign') + ': ' + t.title, onclick: () => assignDialog(t) }, _t('Assign')) : null),
						st.desc ? h('td', { class: 'num' }, countBadge(t)) : null));
				}
			}
			if (!rows.length) return emptyState(list.tasks.length ? _t('No task matches.') : _t('This list has no tasks yet.'));
			// Without explanations it is a plain overview: only the tasks and who does them.
			return h('div', {}, st.desc && list.tasks.some(t => t.effort) ? effortLegend() : null, h('table', { class: 'lr-table lr-tasks' + (st.desc ? '' : ' lr-tasks-plain') },
				h('thead', {}, st.desc ? h('tr', {}, h('th', { class: 'num' }, _t('No.')), h('th', {}, _t('Task')), h('th', {}, _t('Time')), h('th', {}, _t('Responsible')), h('th', { class: 'num' }, _t('People')))
					: h('tr', {}, h('th', {}, _t('Task')), h('th', {}, _t('Responsible')))),
				h('tbody', {}, ...rows)));
		};

		const personTable = () => {
			const load = new Map(people.map(p => [p.id, { p, tasks: [] }]));
			for (const t of list.tasks) for (const p of t.people) {
				if (!load.has(p.id)) load.set(p.id, { p, tasks: [] });
				load.get(p.id).tasks.push(t);
			}
			const q = st.q.trim().toLowerCase();
			const rows = [...load.values()].filter(x => !q || full(x.p).toLowerCase().includes(q))
				.sort((a, b) => a.p.last_name.localeCompare(b.p.last_name) || a.p.first_name.localeCompare(b.p.first_name));
			if (!rows.length) return emptyState(_t('Nobody has a task yet.'));
			const without = rows.filter(x => !x.tasks.length).length;
			return h('div', {},
				without ? h('p', {}, _n('%n person has no task yet.', '%n people have no task yet.', without)) : null,
				h('table', { class: 'lr-table lr-tasks' },
					h('thead', {}, h('tr', {}, h('th', {}, _t('Person')), h('th', {}, _t('Tasks')), h('th', { class: 'num' }, _t('Count')))),
					h('tbody', {}, ...rows.map(x => h('tr', {}, h('td', {}, h('strong', {}, full(x.p))),
						h('td', {}, x.tasks.length ? h('div', { class: 'lr-task-load' }, ...x.tasks.map(t => h('span', {}, t.title, ' ', effortBars(t.effort)))) : h('span', { class: 'lr-badge warn' }, _t('no task'))),
						h('td', { class: 'num' }, x.tasks.length))))));
		};

		const open = h('p', { class: 'lr-lede' });
		const tabs = h('div', { class: 'lr-tabs lr-no-print' });
		const filters = h('div', { class: 'lr-search lr-no-print' });
		const search = h('input', { type: 'search', value: st.q, placeholder: _t('Search …'), oninput: e => keep({ q: e.target.value }) });
		const filterSel = h('select', { 'aria-label': _t('Filter'), onchange: e => keep({ filter: e.target.value }) },
			...[['', _t('All tasks')], ['open', _t('People missing')], ...(me === null ? [] : [['mine', _t('My tasks')]])].map(([v, l]) => h('option', { value: v, selected: st.filter === v }, l)));
		const descCb = h('input', { type: 'checkbox', checked: st.desc, onchange: e => keep({ desc: e.target.checked }) });
		const descBox = checkField(_t('Show details'), descCb);
		filters.append(picker, search, filterSel, descBox);
		const draw = () => {
			const missing = list.tasks.filter(t => state(t) === 'open').length;
			open.textContent = missing ? _n('%n task still needs people.', '%n tasks still need people.', missing) : (list.tasks.length ? _t('Every task has enough people.') : '');
			filterSel.style.display = descBox.style.display = st.tab === 'tasks' ? '' : 'none';
			tabs.replaceChildren(...[['tasks', _t('By task')], ['people', _t('By person')]].map(([k, l]) =>
				h('button', { type: 'button', class: st.tab === k ? 'active' : '', 'aria-current': st.tab === k ? 'page' : 'false', onclick: () => keep({ tab: k }) }, l)));
			body.replaceChildren(st.tab === 'people' ? personTable() : taskTable());
			enhanceTables(body);
		};
		draw();
		const head = lrPageHeader({ title: list.title, actions });
		head.firstChild.append(open);
		view(head,
			list.signup && !manage && me === null ? h('p', { class: 'lr-small' }, _t('To choose tasks yourself, your account has to be linked to a person. Please ask the board.')) : null,
			tabs, filters, body);
	}

	/** Cards to take on or give back tasks for one person. */
	function pickCards(list, person, { onToggle, full: blockFull }) {
		return grouped(list).filter(g => g.tasks.length).map(g => h('section', { class: 'lr-pick-group' },
			g.label ? h('h2', {}, g.label) : null,
			h('div', { class: 'lr-cardsgrid' }, ...g.tasks.map(t => {
				const mine = t.people.some(p => p.id === person.id);
				const blocked = !t.open || (blockFull && !mine && t.max !== null && t.people.length >= t.max);
				const btn = h('button', { type: 'button', class: 'lr-btn ' + (mine ? 'secondary' : ''), disabled: blocked || undefined, 'aria-label': (mine ? _t('Give back') : _t('Take on')) + ': ' + t.title, onclick: () => onToggle(t, !mine) },
					mine ? _t('Give back') : _t('Take on'));
				return h('article', { class: 'lr-pcard lr-pick' + (mine ? ' mine' : '') },
					h('div', { class: 'lr-pcard-head' }, h('strong', {}, t.title), countBadge(t)),
					description(t),
					h('div', { class: 'lr-task-names' }, ...names(t, person.id)),
					h('div', { class: 'lr-pcard-actions' },
						t.open ? (blocked ? h('span', { class: 'lr-muted lr-small' }, _t('Enough people')) : btn)
							: h('span', { class: 'lr-muted lr-small' }, _t('The board assigns this task')),
						t.effort ? h('span', { class: 'lr-small lr-muted lr-effort-text' }, effortBars(t.effort), ' ', EFFORT_SHORT[t.effort]) : null));
			}))));
	}

	/** Keeps a page up to date while others change the list. Stops when the page is left. */
	function follow(el, id, get, set) {
		const timer = setInterval(async () => {
			if (!el.isConnected) { clearInterval(timer); return; }
			if (document.hidden) return;
			try {
				const before = get();
				const next = await api('/task-lists/' + id);
				// a change of our own in the meantime is newer than this answer
				if (get() === before && JSON.stringify(next) !== JSON.stringify(before)) set(next);
			} catch { /* next time */ }
		}, 10000);
	}

	const summary = (list, person) => {
		const mine = list.tasks.filter(t => t.people.some(p => p.id === person.id));
		return mine.length ? mine.map(t => t.title).join(', ') : _t('no task yet');
	};

	async function ownPage(id) {
		let list = await api('/task-lists/' + id);
		if (me === null || !list.signup) { go(url(id)); return; }
		const box = h('div', {});
		const draw = () => {
			box.replaceChildren(h('p', { class: 'lr-pick-sum', 'aria-live': 'polite' }, h('strong', {}, _t('My tasks:')), ' ', summary(list, ME.person)),
				...pickCards(list, ME.person, { full: true, onToggle: guard(async (t, on) => {
					try { list = await setPerson(t, me, on); } catch (e) { list = await api('/task-lists/' + id); draw(); throw e; }
					draw();
				}) }));
		};
		draw();
		view(lrPageHeader({ title: _t('Choose my tasks'), lede: list.title, actions: [back(id)] }), box);
		follow(box, id, () => list, (l) => { list = l; if (!l.signup) { go(url(id)); return; } draw(); });
	}

	async function roundPage(id) {
		if (!manage) { go(url(id)); return; }
		let [list, people] = await Promise.all([api('/task-lists/' + id), team()]);
		let person = null;
		const box = h('div', { class: 'lr-round' });
		const count = (p) => list.tasks.filter(t => t.people.some(x => x.id === p.id)).length;
		const draw = () => {
			if (!person) {
				const todo = people.filter(p => !count(p)), done = people.filter(p => count(p));
				const button = (p) => h('button', { type: 'button', class: 'lr-round-name' + (count(p) ? ' done' : ''), onclick: () => { person = p; draw(); window.scrollTo(0, 0); box.closest('#app-content')?.scrollTo?.(0, 0); } },
					full(p), count(p) ? h('span', { class: 'lr-small' }, _n('%n task', '%n tasks', count(p))) : null);
				box.replaceChildren(...[
					h('h2', { class: 'lr-round-title' }, _t('Whose turn is it?')),
					people.length ? null : emptyState(_t('No people found.')),
					todo.length ? h('div', { class: 'lr-round-names' }, ...todo.map(button)) : null,
					done.length ? h('h3', {}, _t('Already have a task')) : null,
					done.length ? h('div', { class: 'lr-round-names' }, ...done.map(button)) : null].filter(Boolean));
				return;
			}
			box.replaceChildren(
				h('div', { class: 'lr-round-bar' },
					h('div', {}, h('div', { class: 'lr-round-title' }, full(person)), h('div', { 'aria-live': 'polite' }, summary(list, person))),
					quiet(_t('Done, next person'), () => { person = null; draw(); }, '')),
				...pickCards(list, person, { full: false, onToggle: guard(async (t, on) => { list = await setPerson(t, person.id, on); draw(); }) }));
		};
		draw();
		view(lrPageHeader({ title: _t('Assign in turn'), lede: _t('Pass the laptop around. Everybody picks their name and takes on tasks. {title}', { title: list.title }), actions: [back(id)] }), box);
		follow(box, id, () => list, (l) => { list = l; draw(); });
	}

	function taskForm(list, t, opts, done) {
		const title = h('input', { type: 'text', maxlength: 200, value: t?.title || '' });
		const text = h('textarea', { rows: 4, maxlength: 5000 });
		text.value = t?.description || '';
		const effort = h('select', {}, h('option', { value: '' }, '–'), ...Object.entries(EFFORT).map(([k, l]) => h('option', { value: k, selected: t?.effort === k }, l)));
		const section = h('select', {}, h('option', { value: '' }, '–'), ...list.sections.map(s => h('option', { value: s.id, selected: (t ? t.section : list.sections.at(-1)?.id) === s.id }, s.label)));
		const num = (v) => h('input', { type: 'number', min: 0, max: 999, value: v ?? '' });
		const min = num(t?.min), max = num(t?.max);
		const self = h('input', { type: 'checkbox', checked: t ? t.self_signup : true });
		const key = h('input', { type: 'text', maxlength: 42, value: t?.text_key || '', placeholder: 'vorstand' });
		const gid = t?.group?.gid || '';
		const group = opts.groups && h('select', {}, h('option', { value: '' }, '–'),
			...(gid && !opts.groups.some(g => g.gid === gid) ? [{ gid, display: gid }] : []).concat(opts.groups).map(g => h('option', { value: g.gid, selected: g.gid === gid }, g.display)));
		if (gid && !group) self.disabled = true;
		// A group can open doors, so taking on the task is then off until the administrator allows it on purpose.
		group?.addEventListener('change', () => { if (group.value) self.checked = false; });
		dialog(t ? _t('Edit task') : _t('New task'), h('div', { class: 'lr-formgrid' },
			field(_t('Task'), title, 12),
			field(_t('Explanation'), text, 12),
			field(_t('Section'), section, 6), field(_t('Time needed'), effort, 6),
			field(_t('People, at least'), min, 6), field(_t('People, at most'), max, 6),
			h('div', { class: 'lr-f col-12' }, checkField(_t('People may take on this task themselves'), self)),
			group ? field(_t('Nextcloud group'), group, 12, _t('Whoever has this task in the current list is in this group, and leaves it when they give the task back. This needs a linked account. Everyone who may manage task lists can hand out the group this way. Taking on the task yourself is switched off when you choose a group. Only allow it again if anyone in the team may have this group.'))
				: gid ? h('p', { class: 'lr-small lr-muted' }, _t('Nextcloud group: {group}. Only Nextcloud administrators can change this, and whether people may take on the task themselves.', { group: t.group.display })) : null,
			field(_t('Placeholder for texts'), key, 12, _t('Only needed if the names belong in a text. With "vorstand", the privacy notice shows the names wherever it says {vorstand}. They are then public on the website, so only the board can assign this task.', { vorstand: '{vorstand}' }))),
		(close) => [quiet(_t('Save'), guard(async () => {
			const json = { title: title.value, description: text.value, effort: effort.value, section: section.value || null, min: min.value, max: max.value, self_signup: self.checked, text_key: key.value, ...(group ? { group: group.value } : {}) };
			done(told(t ? await put('/tasks/' + t.id, json) : await post('/task-lists/' + list.id + '/tasks', json)));
			close();
		}), ''), quiet(_t('Cancel'), close)]);
	}

	async function editPage(id) {
		if (!manage) { go(url(id)); return; }
		let [list, opts] = await Promise.all([api('/task-lists/' + id), api('/task-options')]);
		const box = h('div', {});
		const save = (patch) => guard(async () => { list = await put('/task-lists/' + id, patch); draw(); })();
		const order = (groups) => guard(async () => {
			list = await put('/task-lists/' + id + '/order', { order: groups.flatMap(g => g.tasks.map(t => ({ id: t.id, section: g.id }))) });
			draw();
		})();
		/** One step up or down, also into the next section. */
		const move = (t, dir) => {
			const groups = grouped(list);
			const g = groups.findIndex(x => x.tasks.includes(t)), i = groups[g].tasks.indexOf(t);
			groups[g].tasks.splice(i, 1);
			if (i + dir >= 0 && i + dir <= groups[g].tasks.length) groups[g].tasks.splice(i + dir, 0, t);
			else if (dir < 0) groups[g - 1].tasks.push(t);
			else groups[g + 1].tasks.unshift(t);
			order(groups);
		};
		const arrow = (dir, disabled, label, onclick) => h('button', { type: 'button', class: 'lr-btn quiet lr-btn-sm', disabled: disabled || undefined, 'aria-label': (dir < 0 ? _t('Move up') : _t('Move down')) + ': ' + label, onclick }, dir < 0 ? '↑' : '↓');
		const draw = () => {
			const groups = grouped(list);
			box.replaceChildren(...groups.map((g, gi) => {
				const si = list.sections.findIndex(s => s.id === g.id);
				const swap = (d) => { const s = [...list.sections]; [s[si], s[si + d]] = [s[si + d], s[si]]; save({ sections: s }); };
				return h('section', { class: 'lr-task-edit' },
					si < 0 ? (list.sections.length ? h('h2', {}, _t('Without a section')) : null) : h('div', { class: 'lr-search' },
						h('input', { type: 'text', maxlength: 100, value: g.label, 'aria-label': _t('Name of the section'), onchange: e => save({ sections: list.sections.map(s => (s.id === g.id ? { ...s, label: e.target.value } : s)) }) }),
						arrow(-1, si === 0, g.label, () => swap(-1)), arrow(1, si === list.sections.length - 1, g.label, () => swap(1)),
						quiet(_t('Remove section'), () => { if (!g.tasks.length || confirm(_t('Remove the section? Its tasks stay and move to the end.'))) save({ sections: list.sections.filter(s => s.id !== g.id) }); })),
					...g.tasks.map((t, i) => h('div', { class: 'lr-item' },
						arrow(-1, gi === 0 && i === 0, t.title, () => move(t, -1)), arrow(1, gi === groups.length - 1 && i === g.tasks.length - 1, t.title, () => move(t, 1)),
						h('div', { class: 'lr-task-edit-what' }, h('strong', {}, t.title),
							t.text_key ? h('code', { class: 'lr-small' }, ' {' + t.text_key + '}') : null,
							h('div', { class: 'lr-small lr-muted' }, [t.effort ? EFFORT_SHORT[t.effort] : null, range(t.min, t.max) ? _t('{n} people', { n: range(t.min, t.max) }) : null, t.group ? _t('Group: {group}', { group: t.group.display }) : null, t.open ? null : _t('The board assigns this task')].filter(Boolean).join(' · '), ' ', folderLink(t))),
						quiet(_t('Edit'), () => taskForm(list, t, opts, (l) => { list = l; draw(); }), 'secondary'),
						quiet(_t('Delete'), guard(async () => {
							if (!confirm(t.people.length ? _t('Delete "{title}"? The names of this task are then gone, too.', { title: t.title }) : _t('Delete "{title}"?', { title: t.title }))) return;
							list = told(await api('/tasks/' + t.id, { method: 'DELETE' }));
							draw();
						})))));
			}));
		};
		draw();
		const title = h('input', { type: 'text', maxlength: 120, value: list.title, onchange: e => save({ title: e.target.value }) });
		const path = h('input', { type: 'text', maxlength: 400, value: opts.folder_path, disabled: !ME.caps['settings.manage'] || undefined, onchange: guard(async (e) => { opts.folder_path = e.target.value = (await put('/task-options/folder-path', { path: e.target.value })).folder_path; toast(_t('Saved'), false); }) });
		const foldersButton = quiet(_t('Create folders'), guard(async () => {
			if (!confirm(_t('Create a folder for every task that has none yet?'))) return;
			foldersButton.disabled = true;
			try {
				const { created, ...next } = await post('/task-lists/' + id + '/folders');
				list = next;
				draw();
				toast(created ? _n('%n folder is ready', '%n folders are ready', created) : _t('Every task already has its folder'), false);
			} finally { foldersButton.disabled = false; }
		}), 'secondary');
		const folders = field(_t('Folders in Files'), path, 6, _t('One folder per task, {aufgabe} stands for its name. Folders that are already there are used, and next year keeps them. Everybody with access to the team folder sees them. The app never deletes a folder.', { aufgabe: '{aufgabe}' }));
		folders.append(h('div', {}, foldersButton));
		const newId = () => { let i = 1; while (list.sections.some(s => s.id === 's' + i)) i++; return 's' + i; };
		view(lrPageHeader({ title: _t('Edit tasks and sections'), lede: _t('Every change is saved right away.'), actions: [back(id)] }),
			h('div', { class: 'lr-formgrid' }, field(_t('Name of the list'), title, 6), folders),
			h('div', { class: 'lr-search', style: 'margin-top:16px' },
				quiet(_t('New task'), () => taskForm(list, null, opts, (l) => { list = l; draw(); }), ''),
				quiet(_t('New section'), () => save({ sections: [...list.sections, { id: newId(), label: _t('New section') }] }), 'secondary'),
				quiet(_t('Delete list'), guard(async () => {
					if (!confirm(_t('Delete "{title}" with all tasks and names? This cannot be undone.', { title: list.title }))) return;
					await api('/task-lists/' + id, { method: 'DELETE' });
					go('#/aufgaben');
				}))),
			box);
	}

	async function newPage() {
		if (!manage) { go('#/aufgaben'); return; }
		const lists = await api('/task-lists');
		const title = h('input', { type: 'text', maxlength: 120, value: _t('Task list {year}', { year: new Date().getFullYear() + (lists.length ? 1 : 0) }) });
		const from = h('select', {}, h('option', { value: '' }, _t('Nothing, start empty')), ...lists.map(l => h('option', { value: l.id, selected: l.current }, l.title)));
		const withPeople = h('input', { type: 'checkbox' });
		view(lrPageHeader({ title: _t('New list'), lede: _t('The list that is current now stays until you change that.') }),
			h('div', { class: 'lr-form lr-formgrid' }, field(_t('Name of the list'), title, 6),
				lists.length ? field(_t('Copy tasks from'), from, 6) : null,
				lists.length ? h('div', { class: 'lr-f col-12' }, checkField(_t('Also copy who does what'), withPeople)) : null,
				formActions(quiet(_t('Create'), guard(async () => {
					const r = await post('/task-lists', { title: title.value, copy_from: from.value ? +from.value : null, with_people: withPeople.checked });
					go(url(r.id, from.value ? '' : 'bearbeiten'));
				}), ''), quiet(_t('Cancel'), () => go('#/aufgaben')))));
	}

	async function importPage() {
		if (!manage) { go('#/aufgaben'); return; }
		const text = h('textarea', { rows: 10, class: 'lr-task-paste' });
		const title = h('input', { type: 'text', maxlength: 120 });
		const preview = h('div', {});
		let rows = [], named = false;
		title.addEventListener('input', () => { named = true; });
		const button = quiet(_t('Create list'), guard(async () => {
			button.disabled = true;
			try {
				const r = await post('/task-lists/import', { title: title.value, rows });
				if (r.unknown.length) alertUnknown(r);
				else toast(_t('{n} tasks imported', { n: r.tasks }), false);
				go(url(r.id));
			} finally { button.disabled = false; }
		}), '');
		const alertUnknown = (r) => dialog(_t('{n} tasks imported', { n: r.tasks }), [
			h('p', {}, _t('These names could not be matched to exactly one person. Please assign them in the list:')),
			h('ul', {}, ...r.unknown.map(n => h('li', {}, n)))], (close) => [quiet(_t('OK'), close, '')]);
		const draw = () => {
			const r = parseTable(text.value);
			rows = r.rows;
			if (!named) title.value = r.title || _t('Task list {year}', { year: new Date().getFullYear() });
			const tasks = rows.filter(x => x.title);
			button.disabled = !tasks.length;
			preview.replaceChildren(...(tasks.length ? [h('p', {}, _n('%n task found', '%n tasks found', tasks.length)),
				h('table', { class: 'lr-table lr-tasks' }, h('thead', {}, h('tr', {}, ...[_t('Task'), _t('Time'), _t('Responsible'), _t('People')].map(x => h('th', {}, x)))),
					h('tbody', {}, ...rows.map(x => (x.section ? h('tr', { class: 'lr-task-section' }, h('td', { colspan: 4 }, x.section))
						: h('tr', {}, h('td', { class: 'lr-task-what' }, h('strong', {}, x.title), description(x)), h('td', {}, x.effort), h('td', {}, x.people), h('td', {}, range(x.min, x.max)))))))] : []));
			enhanceTables(preview);
		};
		text.addEventListener('input', draw);
		draw();
		view(lrPageHeader({ title: _t('Paste from Excel'), lede: _t('Select the whole table in Excel, including the heading row, copy it and paste it here. Names are matched to the people in the app.') }),
			h('div', { class: 'lr-formgrid' }, field(_t('Table'), text, 12), field(_t('Name of the list'), title, 6)),
			formActions(button, quiet(_t('Cancel'), () => go('#/aufgaben'))), preview);
	}

	return { listPage, ownPage, roundPage, editPage, newPage, importPage };
}

/** @return {?Promise} null if the address is not about tasks */
function route(hash, ctx) {
	const m = hash.match(/^#\/aufgaben(?:\/(\d+|neu|import)(?:\/(reihum|eintragen|bearbeiten))?)?$/);
	if (!m) return null;
	const p = pages(ctx);
	if (m[1] === 'neu') return p.newPage();
	if (m[1] === 'import') return p.importPage();
	const page = { reihum: p.roundPage, eintragen: p.ownPage, bearbeiten: p.editPage }[m[2]] || p.listPage;
	return page(m[1] ? +m[1] : null);
}

window.LeiterrundeTasks = { route };
