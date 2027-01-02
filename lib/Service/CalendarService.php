<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Leiterrunde
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Leiterrunde\Service;

use OCA\Leiterrunde\Db\DateAnswer;
use OCA\Leiterrunde\Db\DateAnswerMapper;
use OCA\Leiterrunde\Db\DateChange;
use OCA\Leiterrunde\Db\DateChangeMapper;
use OCA\Leiterrunde\Db\Person;
use OCA\Leiterrunde\Db\PersonMapper;
use OCA\Leiterrunde\Db\Resource;
use OCA\Leiterrunde\Db\ResourceMapper;
use OCA\Leiterrunde\Db\TeamDate;
use OCA\Leiterrunde\Db\TeamDateMapper;
use OCA\Leiterrunde\Exception\ApiException;
use OCA\Leiterrunde\Exception\ForbiddenException;
use OCA\Leiterrunde\Exception\NotFoundException;
use OCP\IL10N;

/**
 * Dates of the team with invitations and answers, and the rooms and cars they use.
 *
 * Everybody in the team sees the dates, unless a date is only for those invited.
 * "calendar.write" changes dates, "calendar.book" books rooms and cars.
 */
class CalendarService {
	public const ANSWERS = ['yes', 'maybe', 'no'];
	public const KINDS = ['room', 'car', 'other'];
	/** How far ahead double bookings are looked for. */
	private const AHEAD_DAYS = 731;

	/** @var TeamDate[]|null */
	private ?array $dates = null;
	private array $changeMap = [];
	private array $answerMap = [];
	/** @var array<int, Resource>|null */
	private ?array $resourceMap = null;
	/** @var array<int, Person>|null */
	private ?array $people = null;
	/** @var array<string, string[]>|null account => roles */
	private ?array $rolesByUser = null;

	public function __construct(
		private PermissionService $perm,
		private RoleService $roles,
		private TeamDateMapper $dateMapper,
		private DateChangeMapper $changeMapper,
		private DateAnswerMapper $answerMapper,
		private ResourceMapper $resourceMapper,
		private PersonMapper $persons,
		private NotificationService $notifications,
		private AuditService $audit,
	) {
	}

	private static function today(): string {
		return (new \DateTimeImmutable('today'))->format('Y-m-d');
	}

	private function load(): void {
		if ($this->dates === null) {
			$this->dates = $this->dateMapper->findAll();
			$this->changeMap = $this->changeMapper->all();
			$this->answerMap = $this->answerMapper->all();
		}
	}

	/** @return array<int, Resource> */
	private function allResources(): array {
		return $this->resourceMap ??= $this->resourceMapper->all();
	}

	private function uid(): string {
		return $this->perm->requireLoggedIn()->getUID();
	}

	private function me(): ?Person {
		return $this->perm->currentPerson();
	}

	private function canWrite(): bool {
		return $this->perm->has('calendar.write');
	}

	private function canEdit(TeamDate $d): bool {
		return $this->canWrite() || ($d->getKind() === 'booking' && $d->getCreatedBy() === $this->uid() && $this->perm->has('calendar.book'));
	}

	/* ---- who is invited ---- */

	/** @return string[] */
	private function rolesOf(?string $uid): array {
		if ($this->rolesByUser === null) {
			$this->rolesByUser = [];
			foreach ($this->roles->roleGroups() as $role => $groups) {
				foreach ($groups as $gid) {
					foreach ($this->perm->groupMembers($gid) as $member) {
						$this->rolesByUser[$member][] = $role;
					}
				}
			}
		}
		return $uid === null ? [] : ($this->rolesByUser[$uid] ?? []);
	}

	private function isInvited(TeamDate $d, Person $p): bool {
		$a = $d->invited();
		return $d->getKind() === 'meeting'
			&& DateRules::isInvited($a, $p->getId(), $p->getStatus(), $a['roles'] === [] ? [] : $this->rolesOf($p->getNcUserId()));
	}

	/** @return Person[] in order of their names */
	private function invitees(TeamDate $d): array {
		$this->people ??= $this->persons->findAll(null, null, 5000);
		return array_values(array_filter($this->people, fn (Person $p) => $this->isInvited($d, $p)));
	}

	private function isVisible(TeamDate $d): bool {
		if ($d->getHidden() === 0 || $d->getCreatedBy() === $this->uid() || $this->canWrite()) {
			return true;
		}
		$me = $this->me();
		return $me !== null && $this->isInvited($d, $me);
	}

	private function isMine(TeamDate $d, string $day): bool {
		if ($d->getKind() === 'booking') {
			return $d->getCreatedBy() === $this->uid();
		}
		$me = $this->me();
		return $me !== null && $this->isInvited($d, $me) && ($this->answerMap[$d->getId()][$day][$me->getId()] ?? null)?->getAnswer() !== 'no';
	}

	/* ---- reading ---- */

	/** @return array<string, mixed>[] the days of a date that touch $from to $to */
	private function occurrences(TeamDate $d, string $from, string $to): array {
		$changes = $this->changeMap[$d->getId()] ?? [];
		$length = $d->getEndDate() === null ? 1 : (int)DateRules::day($d->getStartDate())->diff(DateRules::day($d->getEndDate()))->days;
		$days = DateRules::days($d->getStartDate(), $d->getFreq(), $d->getRepeatUntil(), DateRules::plus($from, -$length), $to);
		foreach ($changes as $day => $c) {
			if ($c->getNewDay() !== null && !in_array((string)$day, $days, true) && $this->occursOn($d, (string)$day)) {
				$days[] = (string)$day;
			}
		}
		$out = [];
		foreach ($days as $day) {
			$o = DateRules::occurrence($d, $day, $changes[$day] ?? null);
			// a night that ends at 01:00 belongs to the day it starts
			if ($o['start'] <= $to && ($o['start'] >= $from || ($d->getEndDate() !== null && $o['end'] >= $from))) {
				$out[] = $o;
			}
		}
		return $out;
	}

	private function occursOn(TeamDate $d, string $day): bool {
		return DateRules::days($d->getStartDate(), $d->getFreq(), $d->getRepeatUntil(), $day, $day) !== [];
	}

	private function present(TeamDate $d, array $o): array {
		if (!$this->isVisible($d)) {
			// only that the room or car is taken, not by what
			return ['id' => null, 'kind' => 'busy', 'title' => null, 'resources' => $d->resourceIds(), 'cancelled' => $o['cancelled'],
				'day' => $o['day'], 'start' => $o['start'], 'end' => $o['end'], 'start_time' => $o['start_time'], 'end_time' => $o['end_time']];
		}
		$me = $this->me();
		$invited = $me !== null && $this->isInvited($d, $me);
		$row = $o + [
			'id' => $d->getId(), 'kind' => $d->getKind(), 'title' => $d->getTitle(), 'description' => $d->getDescription(),
			'freq' => $d->getFreq(), 'resources' => $d->resourceIds(), 'hidden' => $d->getHidden() === 1, 'replies' => $d->getReplies() === 1,
			'invited' => $invited, 'mine' => $this->isMine($d, $o['day']), 'can_edit' => $this->canEdit($d),
			'past' => $o['end'] < self::today(),
			'answer' => null, 'comment' => null, 'counts' => null,
		];
		if ($row['replies']) {
			$answers = $this->answerMap[$d->getId()][$o['day']] ?? [];
			$own = $me === null ? null : ($answers[$me->getId()] ?? null);
			$row['answer'] = $own?->getAnswer();
			$row['comment'] = $own?->getComment();
			$counts = ['yes' => 0, 'maybe' => 0, 'no' => 0, 'open' => 0];
			foreach ($this->invitees($d) as $p) {
				$counts[($answers[$p->getId()] ?? null)?->getAnswer() ?? 'open']++;
			}
			$row['counts'] = $counts;
		}
		return $row;
	}

	/** @return array<string, mixed>[] */
	public function entries(string $from, string $to, bool $withClashes = false): array {
		if (DateRules::day($from) === null || DateRules::day($to) === null || $to < $from || $to > DateRules::plus($from, 800)) {
			throw new ApiException('Invalid period', 422);
		}
		$this->load();
		$out = [];
		foreach ($this->dates as $d) {
			if (!$this->isVisible($d) && $d->resourceIds() === []) {
				continue;
			}
			foreach ($this->occurrences($d, $from, $to) as $o) {
				$out[] = $this->present($d, $o);
			}
		}
		if ($withClashes) {
			$clashes = $this->clashesIn($from, $to);
			foreach ($out as &$row) {
				$row['clashes'] = $row['id'] === null ? [] : ($clashes[$row['id']][$row['day']] ?? []);
			}
			unset($row);
		}
		usort($out, static fn ($a, $b) => [$a['start'], $a['start_time'] ?? '', $a['title'] ?? ''] <=> [$b['start'], $b['start_time'] ?? '', $b['title'] ?? '']);
		return $out;
	}

	/**
	 * What is in the way of a date: another one that uses the same room or car, or another meeting of the team.
	 * Null if the two don't get in each other's way, even at the same time.
	 */
	private function clash(TeamDate $x, TeamDate $d, array $o): ?array {
		$shared = array_values(array_intersect($x->resourceIds(), $d->resourceIds()));
		$visible = $this->isVisible($d);
		// that there is a date which only those invited may see stays a secret
		if ($shared === [] && !($visible && $x->getKind() === 'meeting' && $d->getKind() === 'meeting')) {
			return null;
		}
		$names = $this->allResources();
		return ['id' => $visible ? $d->getId() : null, 'day' => $visible ? $o['day'] : null, 'title' => $visible ? $d->getTitle() : null,
			'start' => $o['start'], 'end' => $o['end'], 'start_time' => $o['start_time'], 'end_time' => $o['end_time'],
			'resources' => array_map(static fn (int $r) => isset($names[$r]) ? $names[$r]->getName() : '#' . $r, $shared)];
	}

	/** Everything from today on that is in the way of something else. @return array<int, array<string, array<string, mixed>[]>> by date and day */
	private function clashesIn(string $from, string $to): array {
		$from = max($from, self::today());
		if ($from > $to) {
			return [];
		}
		$days = $of = [];
		foreach ($this->dates as $d) {
			if ($this->isVisible($d) || $d->resourceIds() !== []) {
				foreach ($this->occurrences($d, DateRules::plus($from, -1), DateRules::plus($to, 1)) as $o) {
					if (!$o['cancelled']) {
						$days[] = $o;
						$of[] = $d;
					}
				}
			}
		}
		$out = [];
		foreach (DateRules::pairs($days) as [$i, $j]) {
			foreach ($of[$i] === $of[$j] ? [] : [[$i, $j], [$j, $i]] as [$a, $b]) {
				if ($days[$a]['end'] >= self::today() && ($clash = $this->clash($of[$a], $of[$b], $days[$b])) !== null) {
					$out[$of[$a]->getId()][$days[$a]['day']][] = $clash;
				}
			}
		}
		return $out;
	}

	private function find(int $id): TeamDate {
		$this->load();
		foreach ($this->dates as $d) {
			if ($d->getId() === $id && $this->isVisible($d)) {
				return $d;
			}
		}
		throw new NotFoundException('Not found', 404);
	}

	private function findEditable(int $id): TeamDate {
		$d = $this->find($id);
		if (!$this->canEdit($d)) {
			throw new ForbiddenException('No permission');
		}
		return $d;
	}

	private function occurrence(TeamDate $d, string $day): array {
		if (DateRules::day($day) === null || !$this->occursOn($d, $day)) {
			throw new NotFoundException('Not found', 404);
		}
		return DateRules::occurrence($d, $day, $this->changeMap[$d->getId()][$day] ?? null);
	}

	/** A date with everybody invited. Without a day, the next one (or the last, if all are over). */
	public function show(int $id, ?string $day = null): array {
		$d = $this->find($id);
		$today = self::today();
		if ($day === null || $day === '') {
			$next = $this->occurrences($d, $today, DateRules::plus($today, 800));
			usort($next, static fn ($a, $b) => $a['start'] <=> $b['start']);
			$day = $next[0]['day'] ?? null;
			if ($day === null) {
				$all = DateRules::days($d->getStartDate(), $d->getFreq(), $d->getRepeatUntil(), $d->getStartDate(), max($today, $d->getStartDate()));
				$day = end($all) ?: $d->getStartDate();
			}
		}
		$o = $this->occurrence($d, $day);
		$row = $this->present($d, $o);
		$row['clashes'] = $row['past'] ? [] : $this->clashes($d, [$o]);
		$answers = $this->answerMap[$id][$day] ?? [];
		$row['people'] = array_map(static fn (Person $p) => [
			'id' => $p->getId(), 'name' => $p->getFirstName() . ' ' . $p->getLastName(),
			'answer' => ($answers[$p->getId()] ?? null)?->getAnswer(), 'comment' => ($answers[$p->getId()] ?? null)?->getComment(),
		], $this->invitees($d));
		$row['next'] = $d->getFreq() === 'once' ? [] : array_slice(array_map(
			static fn ($o) => ['day' => $o['day'], 'start' => $o['start'], 'cancelled' => $o['cancelled']],
			$this->occurrences($d, $today, DateRules::plus($today, 800)),
		), 0, 12);
		if ($row['can_edit']) {
			$row['rule'] = ['start_date' => $d->getStartDate(), 'end_date' => $d->getEndDate(), 'start_time' => $d->getStartTime(), 'end_time' => $d->getEndTime(),
				'freq' => $d->getFreq(), 'repeat_until' => $d->getRepeatUntil(), 'location' => $d->getLocation(), 'audience' => $d->invited()];
		}
		return $row;
	}

	/** What the two calendars in Nextcloud show. @return array<string, mixed>[] */
	public function feed(bool $mine): array {
		$today = self::today();
		$rows = $this->entries(DateRules::plus($today, -90), DateRules::plus($today, 400));
		$names = array_map(static fn (Resource $r) => $r->getName(), $this->allResources());
		$out = [];
		foreach ($rows as $r) {
			if ($r['kind'] !== 'busy' && (bool)$r['mine'] === $mine) {
				$r['resource_names'] = array_values(array_intersect_key($names, array_flip($r['resources'])));
				$out[] = $r;
			}
		}
		return $out;
	}

	/* ---- writing ---- */

	private static function text(mixed $v, int $max): ?string {
		$v = trim(is_scalar($v) ? (string)$v : '');
		if (mb_strlen($v) > $max) {
			throw new ApiException('Text too long (max %s characters)', 422, [(string)$max]);
		}
		return $v === '' ? null : $v;
	}

	private static function dayOrNull(mixed $v): ?string {
		if ($v === null || $v === '') {
			return null;
		}
		$day = DateRules::day($v)?->format('Y-m-d');
		if ($day === null || $day < '2000-01-01' || $day > '2100-12-31') {
			throw new ApiException('Please enter a valid day', 422);
		}
		return $day;
	}

	private static function timeOrNull(mixed $v): ?string {
		if ($v === null || $v === '') {
			return null;
		}
		if (!is_string($v) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $v)) {
			throw new ApiException('Please enter a valid time', 422);
		}
		return $v;
	}

	/** Takes over and checks what the form sends. */
	private function fill(TeamDate $d, array $in): void {
		$title = self::text($in['title'] ?? null, 200) ?? throw new ApiException('Please enter a title', 422);
		$start = self::dayOrNull($in['start_date'] ?? null) ?? throw new ApiException('Please enter a valid day', 422);
		$freq = (string)($in['freq'] ?? 'once');
		if (!in_array($freq, DateRules::FREQS, true)) {
			throw new ApiException('Invalid repetition', 422);
		}
		$end = $freq === 'once' ? self::dayOrNull($in['end_date'] ?? null) : null;
		$end = $end === $start ? null : $end;
		$from = self::timeOrNull($in['start_time'] ?? null);
		$to = $from === null ? null : self::timeOrNull($in['end_time'] ?? null);
		$until = $freq === 'once' ? null : self::dayOrNull($in['repeat_until'] ?? null);
		if (($end !== null && $end < $start) || ($until !== null && $until < $start)) {
			throw new ApiException('The end is before the start', 422);
		}
		if ($end !== null && $end > DateRules::plus($start, 60)) {
			throw new ApiException('A date can take 60 days at most', 422);
		}
		if ($from !== null && $from === $to && $end === null) {
			throw new ApiException('The end is before the start', 422);
		}
		$d->setTitle($title);
		$d->setDescription(self::text($in['description'] ?? null, 5000));
		$d->setLocation(self::text($in['location'] ?? null, 255));
		$d->setStartDate($start);
		$d->setEndDate($end);
		$d->setStartTime($from);
		$d->setEndTime($to);
		$d->setFreq($freq);
		$d->setRepeatUntil($until);

		$known = $this->allResources();
		$before = $d->resourceIds();
		$ids = array_values(array_unique(array_map('intval', array_filter((array)($in['resources'] ?? []), 'is_numeric'))));
		foreach ($ids as $id) {
			if (!isset($known[$id]) || ($known[$id]->getArchived() === 1 && !in_array($id, $before, true))) {
				throw new ApiException('This room or car does not exist', 422);
			}
		}
		$d->setResources(json_encode($ids));

		if ($d->getKind() === 'booking') {
			if ($ids === []) {
				throw new ApiException('Please choose a room or car', 422);
			}
			$d->setAudience(null);
			$d->setHidden(0);
			$d->setReplies(0);
			return;
		}
		$a = is_array($in['audience'] ?? null) ? $in['audience'] : [];
		$list = static fn (string $key): array => array_values(array_unique(array_map('strval', array_filter((array)($a[$key] ?? []), 'is_scalar'))));
		$all = filter_var($a['all'] ?? false, FILTER_VALIDATE_BOOLEAN);
		if (array_diff($list('roles'), array_keys(RoleService::ROLES)) !== [] || count($list('statuses')) > 30 || count($list('persons')) > 1000) {
			throw new ApiException('Invalid selection of people', 422);
		}
		$d->setAudience(json_encode([
			'all' => $all,
			'roles' => $all ? [] : $list('roles'),
			'statuses' => $all ? [] : array_map(static fn (string $s) => mb_substr($s, 0, 30), $list('statuses')),
			'persons' => $all ? [] : array_map('intval', $list('persons')),
		]));
		$d->setHidden(filter_var($in['hidden'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 1 : 0);
		$d->setReplies(filter_var($in['replies'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 1 : 0);
	}

	/** The date as the form describes it, checked but not saved. */
	private function draft(?int $id, array $in): TeamDate {
		if ($id !== null) {
			// a copy, so a refused change leaves the original alone
			$d = clone $this->findEditable($id);
		} else {
			$d = new TeamDate();
			$d->setKind(($in['kind'] ?? '') === 'booking' ? 'booking' : 'meeting');
			if (!$this->canWrite()) {
				$this->perm->require($d->getKind() === 'booking' ? 'calendar.book' : 'calendar.write');
			}
			$d->setCreatedBy($this->uid());
			$d->setCreatedAt(time());
		}
		$this->fill($d, $in);
		return $d;
	}

	/**
	 * What is in the way of these days of a date, with the number of people invited to both.
	 * @param array<string, mixed>[] $mine
	 * @return array<string, mixed>[]
	 */
	private function clashes(TeamDate $x, array $mine): array {
		$this->load();
		$mine = array_values(array_filter($mine, static fn ($o) => !$o['cancelled']));
		if ($mine === []) {
			return [];
		}
		$from = min(array_column($mine, 'start'));
		$to = max(array_column($mine, 'end'));
		$ids = fn (TeamDate $d): array => array_map(static fn (Person $p) => $p->getId(), $this->invitees($d));
		$invited = $ids($x);
		$out = [];
		foreach ($this->dates as $d) {
			if ($d->getId() === $x->getId()) {
				continue;
			}
			$both = null;
			foreach ($this->occurrences($d, DateRules::plus($from, -1), $to) as $o) {
				if ($o['cancelled']) {
					continue;
				}
				foreach ($mine as $m) {
					// the days first, they are quick to compare
					if ($o['start'] <= $m['end'] && $o['end'] >= $m['start'] && DateRules::overlap($m, $o)) {
						$clash = $this->clash($x, $d, $o);
						if ($clash === null) {
							break 2;
						}
						$both ??= $clash['id'] === null ? 0 : count(array_intersect($invited, $ids($d)));
						$out[] = $clash + ['both' => $both];
						break;
					}
				}
			}
		}
		usort($out, static fn ($a, $b) => [$a['start'], $a['start_time'] ?? ''] <=> [$b['start'], $b['start_time'] ?? '']);
		return $out;
	}

	/** @return array<string, mixed>[] */
	private function clashesOf(TeamDate $d): array {
		$from = max(self::today(), $d->getStartDate());
		$rows = $d->getId() !== null ? $this->occurrences($d, $from, DateRules::plus($from, self::AHEAD_DAYS))
			: array_map(static fn (string $day) => DateRules::occurrence($d, $day), DateRules::days($d->getStartDate(), $d->getFreq(), $d->getRepeatUntil(), $from, DateRules::plus($from, self::AHEAD_DAYS)));
		return $this->clashes($d, $rows);
	}

	/**
	 * What is in the way of a date that is not saved yet, or of a change to one day of it.
	 * @return array{taken: array, taken_total: int, same_time: array, same_time_total: int}
	 */
	public function check(?int $id, array $in, ?string $day = null, array $change = []): array {
		if ($id !== null && $day !== null) {
			$d = $this->findEditable($id);
			$all = $this->clashes($d, [$this->changed($d, $day, $change)[1]]);
		} else {
			$all = $this->clashesOf($this->draft($id, ['title' => '-'] + $in));
		}
		$taken = self::taken($all);
		$others = array_values(array_filter($all, static fn ($c) => $c['resources'] === []));
		return ['taken' => array_slice($taken, 0, 5), 'taken_total' => count($taken), 'same_time' => array_slice($others, 0, 5), 'same_time_total' => count($others)];
	}

	/** Only a room or car in use is refused. People decide themselves where they go. */
	private static function taken(array $clashes): array {
		return array_values(array_filter($clashes, static fn ($c) => $c['resources'] !== []));
	}

	private function refuseConflicts(array $conflicts, bool $force): void {
		if ($conflicts === [] || ($force && $this->canWrite())) {
			return;
		}
		$c = $conflicts[0];
		throw new ApiException('Already taken: %1$s on %2$s', 409, [implode(', ', $c['resources']), DateRules::day($c['start'])->format('d.m.Y') . ($c['start_time'] !== null ? ' ' . $c['start_time'] : '')]);
	}

	/** @return array{id: int, day: ?string, answers_reset: int, notified: ?array} */
	public function save(?int $id, array $in, bool $force = false, bool $notify = false): array {
		$d = $this->draft($id, $in);
		$this->refuseConflicts(self::taken($this->clashesOf($d)), $force);
		$d->setUpdatedAt(time());
		$reset = 0;
		if ($id === null) {
			$d = $this->dateMapper->insert($d);
			$this->audit->diff('date', $d->getId(), null, ['_action' => 'created']);
		} else {
			$old = $this->find($id);
			$d = $this->dateMapper->update($d);
			$this->audit->diff('date', $id, $old->jsonSerialize(), $d->jsonSerialize());
			$when = static fn (TeamDate $x) => [$x->getStartDate(), $x->getEndDate(), $x->getStartTime(), $x->getEndTime(), $x->getFreq()];
			if ($when($old) !== $when($d)) {
				// Who had time on the old day may not have time on the new one.
				$reset = $this->answerMapper->deleteByDate($id, $d->getFreq() === 'once' && $old->getFreq() === 'once' ? '' : self::today());
				if ($d->getFreq() === 'once') {
					$this->changeMapper->deleteByDate($id);
				}
			}
		}
		$this->dates = null;
		$day = $this->show($d->getId())['day'];
		return ['id' => $d->getId(), 'day' => $day, 'answers_reset' => $reset,
			'notified' => $notify && $d->getKind() === 'meeting' ? $this->notify($d, $day, $id === null ? 'date_invited' : 'date_changed') : null];
	}

	public function delete(int $id): void {
		$d = $this->findEditable($id);
		$this->answerMapper->deleteByDate($id);
		$this->changeMapper->deleteByDate($id);
		$this->dateMapper->delete($d);
		$this->audit->diff('date', $id, null, ['_action' => 'deleted']);
		$this->dates = null;
	}

	/** One day as it would be after a change. @return array{?DateChange, array<string, mixed>} no change if it is back to normal */
	private function changed(TeamDate $d, string $day, array $in): array {
		$id = $d->getId();
		$this->occurrence($d, $day); // is there such a day?
		if (filter_var($in['restore'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
			return [null, DateRules::occurrence($d, $day)];
		}
		$c = new DateChange();
		$c->setDateId($id);
		$c->setDay($day);
		$c->setCancelled(filter_var($in['cancelled'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 1 : 0);
		$c->setNote(self::text($in['note'] ?? null, 500));
		if ($c->getCancelled() === 0) {
			$new = self::dayOrNull($in['new_day'] ?? null);
			$c->setNewDay($new === $day ? null : $new);
			$from = self::timeOrNull($in['start_time'] ?? null);
			$to = $from === null ? null : self::timeOrNull($in['end_time'] ?? null);
			if ($from !== null && $from === $to) {
				throw new ApiException('The end is before the start', 422);
			}
			if ($from !== $d->getStartTime() || $to !== $d->getEndTime()) {
				$c->setStartTime($from);
				$c->setEndTime($to);
			}
			$place = self::text($in['location'] ?? null, 255);
			$c->setLocation($place === $d->getLocation() ? null : $place);
		} elseif (($this->changeMap[$id][$day] ?? null) !== null) {
			// keep a move, so that the cancelled day is shown where people expect it
			$old = $this->changeMap[$id][$day];
			$c->setNewDay($old->getNewDay());
			$c->setStartTime($old->getStartTime());
			$c->setEndTime($old->getEndTime());
			$c->setLocation($old->getLocation());
		}
		return [$c, DateRules::occurrence($d, $day, $c)];
	}

	/** Cancels or moves one day, or puts it back to normal. */
	public function change(int $id, string $day, array $in, bool $force = false, bool $notify = false): array {
		$d = $this->findEditable($id);
		$before = $this->occurrence($d, $day);
		[$c, $after] = $this->changed($d, $day, $in);
		$this->refuseConflicts(self::taken($this->clashes($d, [$after])), $force);
		$this->changeMapper->deleteByDate($id, $day);
		if ($c !== null) {
			$this->changeMapper->insert($c);
		}
		$reset = DateRules::span($before) !== DateRules::span($after) ? $this->answerMapper->deleteByDate($id, null, $day) : 0;
		$show = static fn (array $o) => trim($o['start'] . ' ' . $o['start_time'] . ($o['cancelled'] ? ' cancelled' : ''));
		$this->audit->diff('date', $id, [$day => $show($before)], [$day => $show($after)]);
		$this->dates = null;
		return ['answers_reset' => $reset, 'notified' => $notify ? $this->notify($d, $day, $after['cancelled'] ? 'date_cancelled' : 'date_changed') : null];
	}

	/** An answer for yourself, or for somebody else if you manage the calendar. */
	public function answer(int $id, string $day, ?string $answer, ?string $comment, ?int $personId): void {
		$d = $this->find($id);
		$o = $this->occurrence($d, $day);
		$me = $this->me();
		if ($personId !== null && $personId !== $me?->getId()) {
			$this->perm->require('calendar.write');
			$person = $this->persons->find($personId);
		} else {
			$person = $me ?? throw new ForbiddenException('Your account is not linked to a person.');
		}
		if ($d->getReplies() === 0 || $o['cancelled'] || !$this->isInvited($d, $person)) {
			throw new ApiException('No answer is needed for this date', 422);
		}
		if ($o['end'] < self::today() && !$this->canWrite()) {
			throw new ApiException('This date is over', 422);
		}
		if ($answer !== null && !in_array($answer, self::ANSWERS, true)) {
			throw new ApiException('Invalid answer', 422);
		}
		$row = $this->answerMap[$id][$day][$person->getId()] ?? null;
		if ($answer === null) {
			if ($row !== null) {
				$this->answerMapper->delete($row);
			}
		} else {
			$new = $row ?? new DateAnswer();
			$new->setDateId($id);
			$new->setDay($day);
			$new->setPersonId($person->getId());
			$new->setAnswer($answer);
			$new->setComment(self::text($comment, 200));
			$new->setUpdatedAt(time());
			$row === null ? $this->answerMapper->insert($new) : $this->answerMapper->update($new);
		}
		$this->dates = null;
	}

	/* ---- notifications ---- */

	/** Reminds everybody invited who has not answered. */
	public function remind(int $id, string $day): array {
		$this->perm->require('calendar.write');
		$d = $this->find($id);
		if ($d->getReplies() === 0 || $this->occurrence($d, $day)['cancelled']) {
			throw new ApiException('No answer is needed for this date', 422);
		}
		return $this->notify($d, $day, 'date_reminder');
	}

	/** @return array{sent: int, no_account: int} */
	private function notify(TeamDate $d, string $day, string $subject): array {
		$this->load();
		$o = $this->occurrence($d, $day);
		$answers = $this->answerMap[$d->getId()][$day] ?? [];
		$uids = [];
		$none = 0;
		foreach ($this->invitees($d) as $p) {
			if ($subject === 'date_reminder' && isset($answers[$p->getId()])) {
				continue;
			}
			if ($p->getNcUserId() === null) {
				$none++;
			} elseif ($p->getNcUserId() !== $this->uid()) {
				$uids[] = $p->getNcUserId();
			}
		}
		$title = $d->getTitle();
		$when = DateRules::day($o['start'])->format('d.m.Y') . ($o['start_time'] !== null ? ', ' . $o['start_time'] : '');
		$link = $this->notifications->dateLink($d->getId(), $day);
		$extra = implode("\n", array_filter([$o['location'], $o['note']]));
		$body = $title . "\n" . $when . ($extra !== '' ? "\n" . $extra : '') . "\n\n" . $link;
		$this->notifications->notifyUsers($uids, $subject, ['object_id' => $d->getId() . ':' . $day, 'date_id' => $d->getId(), 'day' => $day, 'title' => $title, 'when' => $when],
			static fn (IL10N $l): array => [match ($subject) {
				'date_invited' => $l->t('New date: %1$s on %2$s', [$title, $when]),
				'date_changed' => $l->t('Changed: %1$s on %2$s', [$title, $when]),
				'date_cancelled' => $l->t('Cancelled: %1$s on %2$s', [$title, $when]),
				default => $l->t('Can you come? %1$s on %2$s', [$title, $when]),
			}, $body]);
		return ['sent' => count($uids), 'no_account' => $none];
	}

	/* ---- rooms and cars ---- */

	/** @return array<string, mixed>[] */
	public function resources(): array {
		return array_values(array_map(static fn (Resource $r) => $r->jsonSerialize(), $this->allResources()));
	}

	public function saveResource(?int $id, array $in): array {
		$this->perm->require('calendar.write');
		$r = $id === null ? new Resource() : $this->resourceMapper->find($id);
		$before = $id === null ? null : $r->jsonSerialize();
		$r->setName(self::text($in['name'] ?? null, 100) ?? throw new ApiException('Please enter a name', 422));
		$kind = (string)($in['kind'] ?? 'room');
		$r->setKind(in_array($kind, self::KINDS, true) ? $kind : 'other');
		$r->setInfo(self::text($in['info'] ?? null, 2000));
		$r->setArchived(filter_var($in['archived'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 1 : 0);
		$r = $id === null ? $this->resourceMapper->insert($r) : $this->resourceMapper->update($r);
		$this->audit->diff('resource', $r->getId(), $before, $r->jsonSerialize());
		$this->resourceMap = null;
		return $this->resources();
	}

	/** Takes a room or car off the list. If dates use it, it stays with them. */
	public function removeResource(int $id): array {
		$this->perm->require('calendar.write');
		$r = $this->resourceMapper->find($id);
		$this->load();
		foreach ($this->dates as $d) {
			if (in_array($id, $d->resourceIds(), true)) {
				return $this->saveResource($id, ['archived' => true] + $r->jsonSerialize());
			}
		}
		$this->resourceMapper->delete($r);
		$this->audit->diff('resource', $id, null, ['_action' => 'deleted']);
		$this->resourceMap = null;
		return $this->resources();
	}
}
