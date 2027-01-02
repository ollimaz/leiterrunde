/* SPDX-FileCopyrightText: 2027 Leiterrunde
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Dates of the team, answers, rooms and cars.
 *   #/termine                    list, month, rooms and cars
 *   #/termine/neu, .../buchen    new date, new booking
 *   #/termine/{id}/{day}         one day of a date
 *   #/termine/{id}/bearbeiten    the whole date or series
 */
import './lr-common.mjs'; // sets window.LeiterrundeUI

const UI = window.LeiterrundeUI;
const { h, toast, lrPageHeader, field, checkField, formActions, emptyState, menuButton, personMultiSelect, viewState, dialog } = UI;
const { t: _t, n: _n } = UI.l10n('leiterrunde');

/* ---------- days, tested in tests/calendar.test.mjs ----------
   Days are strings like "2027-01-26" and never depend on a time zone. */

const pad = (n) => String(n).padStart(2, '0');
const utc = (day) => new Date(day + 'T00:00:00Z');
const iso = (d) => d.toISOString().slice(0, 10);
export const plus = (day, n) => { const d = utc(day); d.setUTCDate(d.getUTCDate() + n); return iso(d); };
export const today = () => { const d = new Date(); return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); };

/** The weeks of a month, Monday first, with the days around it. */
export function monthDays(month) {
	const first = month + '-01';
	const start = plus(first, -((utc(first).getUTCDay() + 6) % 7));
	const last = plus(nextMonth(month, 1) + '-01', -1);
	const out = [];
	for (let d = start; d <= last || out.length % 7; d = plus(d, 1)) out.push(d);
	return out;
}
export function nextMonth(month, n) {
	const [y, m] = month.split('-').map(Number);
	const i = y * 12 + m - 1 + n;
	return Math.floor(i / 12) + '-' + pad(i % 12 + 1);
}

/** How a date can repeat, worked out from its first day. */
export function repeats(day) {
	const n = +day.slice(8), length = +plus(nextMonth(day.slice(0, 7), 1) + '-01', -1).slice(8);
	return ['once', 'weekly', 'biweekly', ...(n + 7 > length ? ['monthly_last'] : []), ...(n <= 28 ? ['monthly_pos'] : []), 'monthly_day', 'yearly'];
}

const fmt = (day, opts) => utc(day).toLocaleDateString(UI.lrLocale(), { timeZone: 'UTC', ...opts });
const weekday = (day) => fmt(day, { weekday: 'long' });
const long = (day) => fmt(day, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
const short = (day) => fmt(day, { weekday: 'short', day: '2-digit', month: '2-digit', year: 'numeric' });

export function repeatText(freq, day) {
	const wd = weekday(day);
	switch (freq) {
		case 'weekly': return _t('Every week on {weekday}', { weekday: wd });
		case 'biweekly': return _t('Every two weeks on {weekday}', { weekday: wd });
		case 'monthly_last': return _t('Every month on the last {weekday}', { weekday: wd });
		case 'monthly_pos': return _t('Every month on {weekday} number {n}', { weekday: wd, n: Math.ceil(+day.slice(8) / 7) });
		case 'monthly_day': return _t('Every month on day {n}', { n: +day.slice(8) });
		case 'yearly': return _t('Every year on {day}', { day: fmt(day, { day: 'numeric', month: 'long' }) });
		default: return _t('Does not repeat');
	}
}

export function timeText(o) {
	if (!o.start_time) return _t('All day');
	return o.end_time ? _t('{from} to {to}', { from: o.start_time, to: o.end_time }) : _t('from {from}', { from: o.start_time });
}

/* ---------- small parts ---------- */

const ANSWERS = { yes: _t('Yes'), maybe: _t('Maybe'), no: _t('No') };
const KINDS = { room: _t('Room'), car: _t('Car'), other: _t('Other') };
const btn = (label, onclick, cls = '') => h('button', { type: 'button', class: 'lr-btn ' + cls, onclick }, label);
const guard = (fn) => async (...a) => { try { await fn(...a); } catch (e) { toast(e.message); } };
const url = (o) => '#/termine/' + o.id + '/' + o.day;
const multiDay = (o) => o.end > o.start && !(o.start_time && o.end_time && o.end_time <= o.start_time && o.end === plus(o.start, 1));
const whenText = (o) => (multiDay(o) ? _t('until {day}', { day: short(o.end) }) + ' · ' : '') + timeText(o);

function countsText(c) {
	return [_t('{n} yes', { n: c.yes }), c.maybe ? _t('{n} maybe', { n: c.maybe }) : null, c.no ? _t('{n} no', { n: c.no }) : null, c.open ? _t('{n} open', { n: c.open }) : null].filter(Boolean).join(' · ');
}

const canAnswer = (o) => o.replies && o.invited && !o.cancelled && !o.past;

function answerButtons(o, onAnswer) {
	return h('div', { class: 'lr-seg', role: 'group', 'aria-label': _t('Can you come?') + ' ' + o.title }, ...Object.entries(ANSWERS).map(([k, l]) =>
		h('button', { type: 'button', class: 'lr-seg-btn' + (o.answer === k ? ' on-' + k : ''), 'aria-pressed': o.answer === k ? 'true' : 'false', onclick: () => onAnswer(o.answer === k ? null : k) }, l)));
}

const dayText = (c) => short(c.start) + (multiDay(c) ? ' – ' + short(c.end) : '') + ' · ' + timeText(c);

/** One thing that is in the way. Opens in a new tab where a form would be lost. */
function clashLine(c, newTab) {
	return h('div', {}, c.resources.length ? c.resources.join(', ') + ' · ' : null, dayText(c), c.title ? [' · ', h('a', { href: url(c), target: newTab ? '_blank' : null }, c.title)] : null,
		c.both ? ' · ' + _n('%n person is invited to both', '%n people are invited to both', c.both) : null);
}
const clashBox = (title, rows, total, newTab) => (rows.length ? h('div', { class: 'lr-warn' }, h('strong', {}, title), ...rows.map(c => clashLine(c, newTab)),
	total > rows.length ? h('div', {}, _n('and %n more', 'and %n more', total - rows.length)) : null) : null);

/** Warnings while a form is open. `ask` gives what to check, or null. */
function clashChecker(api, ask) {
	const box = h('div', { class: 'lr-clashes', 'aria-live': 'polite' });
	let asked = 0;
	const run = async () => {
		const mine = ++asked, json = ask();
		const r = json && await api('/calendar-check', { method: 'POST', json }).catch(() => null);
		if (mine !== asked) return;
		box.replaceChildren(...(r ? [clashBox(_t('Already taken:'), r.taken, r.taken_total, true), clashBox(_t('At the same time:'), r.same_time, r.same_time_total, true),
			json.date?.resources.length && !r.taken_total ? h('p', { class: 'lr-ok' }, _t('The chosen rooms and cars are free.')) : null] : []).filter(Boolean));
	};
	return { box, run };
}

/** In a list: what else is at the same time, as a short line. */
function clashNote(o) {
	const list = o.clashes || [];
	if (!list.length) return null;
	const twice = list.filter(c => c.resources.length);
	const names = (twice.length ? twice : list).slice(0, 3).map(c => c.title || _t('another date'));
	return h('div', { class: 'lr-small' }, h('span', { class: 'lr-badge warn' }, twice.length ? _t('Booked twice') : _t('Overlap')), ' ',
		[twice.length ? [...new Set(twice.flatMap(c => c.resources))].join(', ') : null, names.join(', ') + (list.length > names.length ? ' …' : '')].filter(Boolean).join(' · '));
}

/** One line in a list of dates. */
function row(o, names, onAnswer) {
	const info = [whenText(o), o.location, o.resources?.map(id => names.get(id)).filter(Boolean).join(', ')].filter(Boolean).join(' · ');
	return h('div', { class: 'lr-date' + (o.cancelled ? ' cancelled' : '') },
		h('div', { class: 'lr-date-day' }, h('span', {}, fmt(o.start, { weekday: 'short' })), h('b', {}, +o.start.slice(8)), h('span', {}, fmt(o.start, { month: 'short' }))),
		h('div', { class: 'lr-date-what' }, h('a', { href: url(o) }, o.title), ' ',
			o.cancelled ? h('span', { class: 'lr-badge fail' }, _t('Called off')) : o.changed ? h('span', { class: 'lr-badge warn' }, _t('Changed')) : null,
			o.kind === 'booking' ? h('span', { class: 'lr-badge missing' }, _t('Booking')) : null,
			h('div', { class: 'lr-small lr-muted' }, info),
			o.note ? h('div', { class: 'lr-small' }, o.note) : null, clashNote(o)),
		o.replies && !o.cancelled ? h('div', { class: 'lr-date-reply' },
			canAnswer(o) ? answerButtons(o, onAnswer) : null, h('a', { class: 'lr-small lr-muted', href: url(o) }, countsText(o.counts))) : null);
}

const sendAnswer = (api, o, answer, more = {}) => api('/calendar/' + o.id + '/days/' + o.day + '/answer', { method: 'PUT', json: { answer, comment: o.comment, ...more } });

/** What is next for me, for the overview page. */
async function upcoming({ api }) {
	const data = await api('/calendar?from=' + today() + '&to=' + plus(today(), 60));
	const mine = data.entries.filter(o => o.kind === 'meeting' && (o.mine || o.cancelled && o.invited));
	const names = new Map(data.resources.map(r => [r.id, r.name]));
	const box = h('div', {});
	const draw = () => box.replaceChildren(...(mine.length ? mine.slice(0, 4).map(o => row(o, names, guard(async (a) => { Object.assign(o, await sendAnswer(api, o, a)); draw(); })))
		: [emptyState(_t('No dates in the next weeks.'))]), h('p', {}, h('a', { href: '#/termine' }, _t('All dates'))));
	draw();
	return box;
}

/* ---------- pages ---------- */

/** Filled in when somebody clicks on a day in the month. */
let presetDay = null;

function pages({ api, view, go, ME }) {
	const write = !!ME.caps['calendar.write'], book = write || !!ME.caps['calendar.book'];
	const put = (path, json) => api(path, { method: 'PUT', json });
	const post = (path, json = {}) => api(path, { method: 'POST', json });
	const back = () => h('a', { class: 'lr-btn quiet', href: '#/termine' }, _t('Back to the calendar'));

	/** What happened besides saving. */
	const told = (text, r) => {
		const more = [];
		if (r.answers_reset) more.push(_t('The day or time has changed, so everybody has to answer again.'));
		if (r.notified) more.push(_n('%n person was notified.', '%n people were notified.', r.notified.sent), r.notified.no_account ? _n('%n person has no Nextcloud account.', '%n people have no Nextcloud account.', r.notified.no_account) : null);
		toast([text, ...more].filter(Boolean).join(' '), false);
	};

	/** Saves, and asks those who manage the calendar when a room or car is taken. */
	const saveAsking = async (save) => {
		try { return await save(false); } catch (e) {
			if (!write || e.status !== 409 || !confirm(e.message + '\n\n' + _t('Save anyway?'))) throw e;
			return save(true);
		}
	};
	const send = async (method, path, json) => {
		const res = await fetch(OC.generateUrl('/apps/leiterrunde/api' + path), { method, headers: { requesttoken: OC.requestToken, 'Content-Type': 'application/json' }, body: JSON.stringify(json) });
		const data = await res.json().catch(() => ({}));
		if (!res.ok) throw Object.assign(new Error(data.error || _t('Error') + ' ' + res.status), { status: res.status });
		return data;
	};

	async function mainPage() {
		const vs = viewState('termine');
		const st = { tab: 'list', mine: false, month: today().slice(0, 7), ...vs.get() };
		let picked = null, data = null, names = new Map();
		const body = h('div', {});
		const tabs = h('div', { class: 'lr-tabs' });
		const keep = (patch) => { Object.assign(st, patch); vs.set(patch); load(); };

		const load = guard(async () => {
			const days = monthDays(st.month);
			const [from, to] = st.tab === 'month' ? [days[0], days.at(-1)] : [today(), plus(today(), 400)];
			data = await api('/calendar?from=' + from + '&to=' + to);
			names = new Map(data.resources.map(r => [r.id, r.name]));
			draw();
		});
		const answer = (o) => guard(async (a) => { Object.assign(o, await sendAnswer(api, o, a)); draw(); });
		const shown = () => data.entries.filter(o => o.kind !== 'busy' && (!st.mine || o.mine));
		const mineBox = () => checkField(_t('Only my dates'), h('input', { type: 'checkbox', checked: st.mine, onchange: e => keep({ mine: e.target.checked }) }));

		const list = () => {
			const out = [h('div', { class: 'lr-search' }, mineBox())];
			let month = '';
			for (const o of shown()) {
				if (o.start.slice(0, 7) !== month) { month = o.start.slice(0, 7); out.push(h('h2', { class: 'lr-date-month' }, fmt(month + '-01', { month: 'long', year: 'numeric' }))); }
				out.push(row(o, names, answer(o)));
			}
			if (out.length === 1) out.push(emptyState(write ? _t('No dates yet. Enter the first one, for example your regular meeting.') : _t('No dates yet.')));
			return out;
		};

		const month = () => {
			const days = monthDays(st.month);
			const on = (d) => shown().filter(o => o.start <= d && (multiDay(o) ? o.end : o.start) >= d);
			const grid = h('div', { class: 'lr-cal' }, ...days.slice(0, 7).map(d => h('div', { class: 'lr-cal-wd' }, fmt(d, { weekday: 'short' }))),
				...days.map(d => h('div', { class: 'lr-cal-day' + (d.slice(0, 7) !== st.month ? ' other' : '') + (d === today() ? ' today' : '') + (d === picked ? ' picked' : ''), onclick: e => { if (!e.target.closest('a')) { picked = d; draw(); } } },
					h('button', { type: 'button', class: 'lr-cal-nr', 'aria-label': long(d) }, +d.slice(8)),
					...on(d).map(o => h('a', { class: 'lr-cal-item' + (o.mine ? ' mine' : '') + (o.cancelled ? ' cancelled' : '') + (o.clashes.length ? ' clash' : ''), href: url(o), title: o.title + (o.clashes.length ? ' (' + _t('Overlap') + ')' : '') }, (o.clashes.length ? '⚠ ' : '') + (o.start_time && o.start === d ? o.start_time + ' ' : '') + o.title)))));
			const step = (n) => { picked = null; keep({ month: nextMonth(st.month, n) }); };
			const out = [h('div', { class: 'lr-calnav' }, h('button', { type: 'button', class: 'lr-btn quiet', 'aria-label': _t('Previous month'), onclick: () => step(-1) }, '‹'),
				h('strong', { 'aria-live': 'polite' }, fmt(st.month + '-01', { month: 'long', year: 'numeric' })),
				h('button', { type: 'button', class: 'lr-btn quiet', 'aria-label': _t('Next month'), onclick: () => step(1) }, '›'),
				btn(_t('Today'), () => { picked = today(); keep({ month: today().slice(0, 7) }); }, 'quiet'), mineBox()), grid];
			if (picked) {
				const rows = on(picked);
				out.push(h('h2', { class: 'lr-date-month' }, long(picked)), ...(rows.length ? rows.map(o => row(o, names, answer(o))) : [emptyState(_t('Nothing on this day.'))]),
					write ? h('p', {}, btn(_t('New date on this day'), () => { presetDay = picked; go('#/termine/neu'); }, 'secondary')) : null);
			}
			return out;
		};

		const resources = () => {
			const active = data.resources.filter(r => !r.archived), old = data.resources.filter(r => r.archived);
			const card = (r) => {
				const next = data.entries.filter(o => o.resources?.includes(r.id) && !o.cancelled).slice(0, 5);
				return h('article', { class: 'lr-pcard' },
					h('div', { class: 'lr-pcard-head' }, h('strong', {}, r.name), h('span', { class: 'lr-badge missing' }, KINDS[r.kind])),
					r.info ? h('div', { class: 'lr-task-desc' }, r.info) : null,
					next.length ? h('ul', { class: 'lr-actions-list lr-small' }, ...next.map(o => h('li', {}, h('span', {}, short(o.start) + ' · ' + whenText(o)), o.id ? h('a', { href: url(o) }, o.title) : h('span', { class: 'lr-muted' }, _t('taken')))))
						: h('div', { class: 'lr-small lr-muted' }, _t('Nothing booked.')),
					write ? h('div', { class: 'lr-pcard-actions' }, btn(_t('Edit'), () => resourceDialog(r), 'quiet lr-btn-sm')) : null);
			};
			return [
				h('div', { class: 'lr-search' }, book && active.length ? btn(_t('Book a room or car'), () => go('#/termine/buchen')) : null, write ? btn(_t('Add a room or car'), () => resourceDialog(null), active.length ? 'secondary' : '') : null),
				active.length ? h('div', { class: 'lr-cardsgrid' }, ...active.map(card)) : emptyState(_t('No rooms or cars yet. Add them here, then they can be booked and nobody books them twice.')),
				old.length && write ? h('details', { class: 'lr-details' }, h('summary', {}, _t('No longer offered')), ...old.map(r => h('p', {}, r.name, ' ', btn(_t('Edit'), () => resourceDialog(r), 'quiet lr-btn-sm')))) : null,
			];
		};

		const resourceDialog = (r) => {
			const name = h('input', { type: 'text', maxlength: 100, value: r?.name || '' });
			const kind = h('select', {}, ...Object.entries(KINDS).map(([k, l]) => h('option', { value: k, selected: r?.kind === k }, l)));
			const info = h('textarea', { rows: 3, maxlength: 2000 });
			info.value = r?.info || '';
			const archived = h('input', { type: 'checkbox', checked: !!r?.archived });
			dialog(r ? r.name : _t('Add a room or car'), h('div', { class: 'lr-formgrid' }, field(_t('Name'), name, 8), field(_t('Kind'), kind, 4),
				field(_t('Good to know'), info, 12, _t('For example where the key is, how many seats there are or who to ask.')),
				r ? h('div', { class: 'lr-f col-12' }, checkField(_t('No longer offered'), archived)) : null),
			(close) => [btn(_t('Save'), guard(async () => {
				const json = { name: name.value, kind: kind.value, info: info.value, archived: archived.checked };
				await (r ? put('/calendar-resources/' + r.id, json) : post('/calendar-resources', json));
				close(); load();
			})), btn(_t('Cancel'), close, 'quiet'), r ? btn(_t('Delete'), guard(async () => {
				if (!confirm(_t('Delete "{title}"?', { title: r.name }))) return;
				const left = await api('/calendar-resources/' + r.id, { method: 'DELETE' });
				if (left.some(x => x.id === r.id)) toast(_t('It is still booked, so it is now under "No longer offered".'), false);
				close(); load();
			}), 'quiet') : null].filter(Boolean));
		};

		const draw = () => {
			tabs.replaceChildren(...[['list', _t('List')], ['month', _t('Month')], ['resources', _t('Rooms and cars')]].map(([k, l]) =>
				h('button', { type: 'button', class: st.tab === k ? 'active' : '', 'aria-current': st.tab === k ? 'page' : 'false', onclick: () => keep({ tab: k }) }, l)));
			body.replaceChildren(...{ list, month, resources }[st.tab]().filter(Boolean));
		};

		const phoneHelp = () => dialog(_t('In my calendar'), [
			h('p', {}, _t('The dates are already in your Nextcloud calendar. Changes show up there on their own. You find two calendars there:')),
			h('ul', { class: 'lr-actions-list' },
				h('li', {}, h('span', {}, h('strong', {}, _t('Leiterrunde: my dates')), h('br'), _t('What you are invited to, without what you declined, and your bookings.'))),
				h('li', {}, h('span', {}, h('strong', {}, _t('Leiterrunde: other dates')), h('br'), _t('Dates of the team that you are not invited to or have declined. Tick it in the calendar to show it. No date is in both calendars.')))),
			h('p', {}, _t('On your phone they appear once it is connected to your Nextcloud calendar. Answers and changes are made here in the app.'))],
		(close) => [data?.calendar_app ? h('a', { class: 'lr-btn', href: OC.generateUrl('/apps/calendar') }, _t('Open the calendar')) : null, btn(_t('Close'), close, 'quiet')].filter(Boolean));

		await load();
		view(lrPageHeader({ title: _t('Dates'), actions: [
			write ? btn(_t('New date'), () => { presetDay = null; go('#/termine/neu'); }) : null,
			btn(_t('In my calendar'), phoneHelp, 'secondary')].filter(Boolean) }), tabs, body);
	}

	async function formPage(kind, id) {
		if (kind === 'booking' ? !book : !write && !id) { go('#/termine'); return; }
		const [o, data] = await Promise.all([id ? api('/calendar/' + id) : null, api('/calendar?from=' + today() + '&to=' + today())]);
		if (o && !o.can_edit) { go(url(o)); return; }
		const meeting = (o?.kind || kind) === 'meeting';
		const [opts, people] = meeting ? await Promise.all([api('/calendar-options'), api('/persons/options')]) : [null, []];
		const rule = o?.rule || { start_date: presetDay || today(), freq: 'once', audience: { all: true, roles: [], statuses: [], persons: [] } };
		const time = (v) => h('input', { type: 'time', value: v || '' });
		const title = h('input', { type: 'text', maxlength: 200, value: o?.title || '' });
		const day = h('input', { type: 'date', value: rule.start_date }), endDay = h('input', { type: 'date', value: rule.end_date || '' });
		const from = time(rule.start_time), to = time(rule.end_time);
		const freq = h('select', {}), until = h('input', { type: 'date', value: rule.repeat_until || '' });
		const place = h('input', { type: 'text', maxlength: 255, value: rule.location || '' });
		const text = h('textarea', { rows: 3, maxlength: 5000 });
		text.value = o?.description || '';
		const check = (on) => h('input', { type: 'checkbox', checked: !!on });
		const replies = check(o ? o.replies : meeting), hidden = check(o?.hidden), notify = check(false);

		const untilField = field(_t('Repeat until (optional)'), until, 6), endField = field(_t('Last day, if it takes several days'), endDay, 6);
		const drawFreq = () => {
			const now = freq.value || rule.freq;
			const list = day.value ? repeats(day.value) : ['once'];
			freq.replaceChildren(...list.map(f => h('option', { value: f, selected: f === now }, repeatText(f, day.value || today()))));
			untilField.style.display = freq.value === 'once' ? 'none' : '';
			endField.style.display = freq.value === 'once' ? '' : 'none';
		};
		drawFreq();

		// who is invited
		const a = rule.audience;
		const persons = new Set(a.persons);
		const who = h('select', { 'aria-label': _t('Invited') }, h('option', { value: 'all', selected: a.all }, _t('Everybody in the team')), h('option', { value: 'some', selected: !a.all }, _t('Only some')));
		const boxes = (list, on) => list.map(([k, l]) => ({ k, i: check(on.includes(k)), l }));
		const statusLabel = (d) => d.label || UI.BADGE_LABELS[d.key] || d.key;
		const statuses = boxes((opts?.statuses || []).map(d => [d.key, statusLabel(d)]), a.statuses), roles = boxes(Object.entries(opts?.roles || {}).map(([k, l]) => [k, ROLE_LABELS[l] || l]), a.roles);
		const chips = h('div', { class: 'lr-picked' });
		const drawChips = () => chips.replaceChildren(...[...persons].map(pid => {
			const p = people.find(x => x.id === pid), name = p ? p.first_name + ' ' + p.last_name : '#' + pid;
			return h('span', { class: 'lr-chip' }, name, h('button', { type: 'button', class: 'lr-chip-x', 'aria-label': _t('Remove') + ': ' + name, onclick: () => { persons.delete(pid); drawChips(); clashes.run(); } }, '×'));
		}));
		drawChips();
		const some = h('div', { class: 'lr-targets' },
			personMultiSelect({ persons: people.filter(p => !['ehemalig', 'inaktiv'].includes(p.status)), isSelected: it => persons.has(it.id), onAdd: p => { persons.add(p.id); drawChips(); clashes.run(); } }), chips,
			h('div', { class: 'lr-targets-row' }, h('span', { class: 'lr-muted' }, _t('Status:')), ...statuses.map(b => checkField(b.l, b.i))),
			h('div', { class: 'lr-targets-row' }, h('span', { class: 'lr-muted' }, _t('Role:')), ...roles.map(b => checkField(b.l, b.i))));
		const drawWho = () => { some.style.display = who.value === 'some' ? '' : 'none'; };
		who.addEventListener('change', () => { drawWho(); clashes.run(); }); drawWho();

		// rooms and cars
		const offered = data.resources.filter(r => !r.archived || o?.resources.includes(r.id)).map(r => ({ r, i: check(o?.resources.includes(r.id)) }));
		const collect = () => ({
			kind: meeting ? 'meeting' : 'booking', title: title.value, start_date: day.value, end_date: endDay.value, start_time: from.value, end_time: to.value, freq: freq.value, repeat_until: until.value,
			location: place.value, description: text.value, resources: offered.filter(x => x.i.checked).map(x => x.r.id), replies: replies.checked, hidden: hidden.checked,
			audience: { all: who.value === 'all', persons: [...persons], statuses: statuses.filter(b => b.i.checked).map(b => b.k), roles: roles.filter(b => b.i.checked).map(b => b.k) },
		});
		const clashes = clashChecker(api, () => { const date = collect(); return date.start_date ? { id: id || null, date } : null; });
		day.addEventListener('change', drawFreq);
		freq.addEventListener('change', drawFreq);
		for (const el of [day, endDay, from, to, freq, until, ...offered.map(x => x.i), ...statuses.map(b => b.i), ...roles.map(b => b.i)]) el.addEventListener('change', clashes.run);

		const resourceField = offered.length ? h('div', { class: 'lr-f col-12' }, h('label', { class: 'lr-flabel' }, _t('Rooms and cars')),
			h('div', { class: 'lr-targets-row' }, ...offered.map(x => checkField(x.r.name, x.i)))) : null;
		const save = guard(async () => {
			const r = await saveAsking((force) => send(id ? 'PUT' : 'POST', '/calendar' + (id ? '/' + id : ''), { date: collect(), force, notify: notify.checked }));
			told(_t('Saved.'), r);
			go(url(r));
		});
		view(lrPageHeader({ title: id ? (o.freq === 'once' ? _t('Edit date') : _t('Edit the whole series')) : meeting ? _t('New date') : _t('Book a room or car'),
			lede: id && o.freq !== 'once' ? _t('To move or cancel a single day, open that day in the calendar.') : null, actions: [back()] }),
		h('div', { class: 'lr-form lr-formgrid' },
			field(meeting ? _t('Title') : _t('What for?'), title, 12),
			meeting ? null : resourceField,
			field(_t('Day'), day, 4), field(_t('From (empty: all day)'), from, 4), field(_t('To'), to, 4),
			field(_t('Repetition'), freq, 6), untilField, endField,
			meeting ? null : clashes.box,
			meeting ? field(_t('Place'), place, 12) : null,
			meeting ? resourceField : null,
			meeting ? clashes.box : null,
			meeting ? h('div', { class: 'lr-f col-12' }, h('label', { class: 'lr-flabel' }, _t('Invited')), who, some,
				checkField(_t('Ask who can come'), replies), checkField(_t('Only visible to those invited'), hidden), checkField(id ? _t('Tell everybody invited about the change now') : _t('Tell everybody invited now'), notify)) : null,
			field(_t('Notes'), text, 12)),
		formActions(btn(_t('Save'), save), btn(_t('Cancel'), () => (id ? go(url(o)) : go('#/termine')), 'quiet')));
		clashes.run();
	}

	async function datePage(id, day) {
		let o = await api('/calendar/' + id + (day ? '?day=' + day : ''));
		const data = await api('/calendar?from=' + o.start + '&to=' + o.start);
		const names = new Map(data.resources.map(r => [r.id, r.name]));
		const path = '/calendar/' + id + '/days/' + o.day;
		const series = o.freq !== 'once';

		const changeDialog = (cancel) => {
			const note = h('input', { type: 'text', maxlength: 500, value: o.note || '', placeholder: _t('For example the reason') });
			const newDay = h('input', { type: 'date', value: o.start }), from = h('input', { type: 'time', value: o.start_time || '' }), to = h('input', { type: 'time', value: o.end_time || '' });
			const place = h('input', { type: 'text', maxlength: 255, value: o.location || '' });
			const notify = h('input', { type: 'checkbox', checked: o.kind === 'meeting' });
			const change = () => (cancel ? { cancelled: true, note: note.value } : { new_day: newDay.value, start_time: from.value, end_time: to.value, location: place.value, note: note.value });
			const clashes = clashChecker(api, () => (newDay.value ? { id, day: o.day, change: change() } : null));
			if (!cancel) { for (const el of [newDay, from, to]) el.addEventListener('change', clashes.run); clashes.run(); }
			const title = cancel ? _t('Cancel this date') : _t('Change only this day');
			dialog(title, h('div', { class: 'lr-formgrid' }, h('p', { class: 'lr-f col-12' }, short(o.start) + ' · ' + o.title),
				...(cancel ? [] : [field(_t('Day'), newDay, 4), field(_t('From'), from, 4), field(_t('To'), to, 4), clashes.box, field(_t('Place'), place, 12)]),
				field(_t('Note (optional)'), note, 12),
				o.kind === 'meeting' ? h('div', { class: 'lr-f col-12' }, checkField(_t('Tell everybody invited now'), notify)) : null),
			(close) => [btn(title, guard(async () => {
				const r = await saveAsking((force) => send('PUT', path, { change: change(), force, notify: o.kind === 'meeting' && notify.checked }));
				told(_t('Saved.'), r); close(); o = r.date; draw();
			})), btn(_t('Close'), close, 'quiet')]);
		};
		const restore = guard(async () => { const r = await saveAsking((force) => send('PUT', path, { change: { restore: true }, force })); told(_t('Saved.'), r); o = r.date; draw(); });
		const remove = guard(async () => {
			if (!confirm(series ? _t('Delete "{title}" with all its days and answers? To cancel a single day, use "Cancel this date".', { title: o.title }) : _t('Delete "{title}"?', { title: o.title }))) return;
			await api('/calendar/' + id, { method: 'DELETE' });
			toast(_t('Deleted'), false); go('#/termine');
		});

		const peopleList = () => {
			const group = (key) => o.people.filter(p => p.answer === key);
			const chip = (p) => h('span', { class: 'lr-task-name' + (p.id === ME.person?.id ? ' me' : ''), title: p.comment || null }, p.name, p.comment ? ': ' + p.comment : null);
			if (!o.replies) return [h('div', { class: 'lr-task-names' }, ...o.people.map(chip))];
			return [['yes', _t('Coming')], ['maybe', _t('Maybe')], ['no', _t('Not coming')], [null, _t('No answer yet')]].map(([k, l]) => [l, group(k)]).filter(([, p]) => p.length)
				.map(([l, p]) => h('div', {}, h('h3', { class: 'lr-date-month' }, l + ' (' + p.length + ')'), h('div', { class: 'lr-task-names' }, ...p.map(chip))));
		};
		const answerFor = () => {
			const body = h('div', {});
			const render = () => body.replaceChildren(...o.people.map(p => h('div', { class: 'lr-checkline' }, h('span', {}, p.name),
				answerButtons({ title: p.name, answer: p.answer }, guard(async (a) => { o = await sendAnswer(api, o, a, { comment: p.comment, person_id: p.id }); render(); draw(); })))));
			render();
			dialog(_t('Enter answers for others'), body, (close) => [btn(_t('Done'), close)]);
		};

		const draw = () => {
			const menu = [];
			if (o.can_edit) {
				if (series) menu.push({ label: _t('Edit the whole series'), onclick: () => go('#/termine/' + id + '/bearbeiten') });
				if (o.cancelled || o.changed) menu.push({ label: _t('Back to normal'), onclick: restore });
				if (!o.cancelled) menu.push({ label: _t('Cancel this date'), onclick: () => changeDialog(true) });
				if (write && o.replies && !o.cancelled) menu.push({ label: _t('Remind those without an answer'), onclick: guard(async () => told('', { notified: await post(path + '/remind') })) }, { label: _t('Enter answers for others'), onclick: answerFor });
				menu.push({ label: _t('Delete'), danger: true, onclick: remove });
			}
			const comment = h('input', { type: 'text', maxlength: 200, value: o.comment || '', placeholder: _t('Comment, for example: coming later'), 'aria-label': _t('Comment') });
			const facts = [[_t('When'), long(o.start) + (multiDay(o) ? ' – ' + long(o.end) : '') + ', ' + timeText(o)], [_t('Place'), o.location],
				[_t('Rooms and cars'), o.resources.map(r => names.get(r)).filter(Boolean).join(', ')], [_t('Repetition'), series ? repeatText(o.freq, o.day) : null], [_t('Notes'), o.description]].filter(f => f[1]);
			view(lrPageHeader({ title: o.title, actions: [back(),
				o.can_edit && !o.cancelled ? btn(series ? _t('Change only this day') : _t('Edit'), () => (series ? changeDialog(false) : go('#/termine/' + id + '/bearbeiten')), 'secondary') : null,
				menu.length ? menuButton(_t('More'), menu) : null].filter(Boolean) }),
			o.cancelled ? h('p', { class: 'lr-warn' }, h('strong', {}, _t('This date is cancelled.')), o.note ? ' ' + o.note : '') : o.changed ? h('p', { class: 'lr-warn' }, _t('Something is different this time.'), o.note ? ' ' + o.note : '') : null,
			clashBox(_t('Already taken:'), o.clashes.filter(c => c.resources.length), 0), clashBox(_t('At the same time:'), o.clashes.filter(c => !c.resources.length), 0),
			h('dl', { class: 'lr-facts' }, ...facts.flatMap(([k, v]) => [h('dt', {}, k), h('dd', {}, v)])),
			canAnswer(o) ? h('section', {}, h('h2', {}, _t('Can you come?')), h('div', { class: 'lr-search' }, answerButtons(o, guard(async (a) => { o = await sendAnswer(api, o, a, { comment: comment.value }); draw(); })),
				comment, o.answer ? btn(_t('Save comment'), guard(async () => { o = await sendAnswer(api, o, o.answer, { comment: comment.value }); toast(_t('Saved'), false); draw(); }), 'quiet') : null)) : null,
			o.replies && !ME.person ? h('p', { class: 'lr-small' }, _t('To answer, your account has to be linked to a person. Please ask the board.')) : null,
			o.kind === 'meeting' ? h('h2', { class: 'lr-section' }, _t('Invited')) : null,
			...(o.kind === 'meeting' ? (o.people.length ? peopleList() : [emptyState(_t('Nobody is invited yet.'))]) : []),
			o.next.length > 1 ? h('h2', { class: 'lr-section' }, _t('Next dates')) : null,
			o.next.length > 1 ? h('div', { class: 'lr-task-names' }, ...o.next.map(n => h('a', { class: 'lr-task-name' + (n.cancelled ? ' gone' : '') + (n.day === o.day ? ' me' : ''), href: '#/termine/' + id + '/' + n.day }, short(n.start)))) : null);
		};
		draw();
	}

	return { mainPage, formPage, datePage };
}

const ROLE_LABELS = { Leaders: _t('Leaders'), Board: _t('Board'), Treasurer: _t('Treasurer'), 'Training officers': _t('Training officers'), 'Leiterrunde admin': _t('Leiterrunde admin') };

/** @return {?Promise} null if the address belongs to another page */
function route(hash, ctx) {
	const m = hash.match(/^#\/termine(?:\/(neu|buchen|\d+)(?:\/(bearbeiten|\d{4}-\d\d-\d\d))?)?$/);
	if (!m) return null;
	const p = pages(ctx);
	if (!m[1]) return p.mainPage();
	if (m[1] === 'neu') return p.formPage('meeting');
	if (m[1] === 'buchen') return p.formPage('booking');
	return m[2] === 'bearbeiten' ? p.formPage(null, +m[1]) : p.datePage(+m[1], m[2]);
}

// repeats, repeatText and timeText are also used by the events app
window.LeiterrundeCalendar = { route, upcoming, repeats, repeatText, timeText };
