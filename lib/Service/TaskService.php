<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Leiterrunde
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Leiterrunde\Service;

use OCA\Leiterrunde\AppInfo\Application;
use OCA\Leiterrunde\Db\Person;
use OCA\Leiterrunde\Db\PersonMapper;
use OCA\Leiterrunde\Db\Task;
use OCA\Leiterrunde\Db\TaskList;
use OCA\Leiterrunde\Db\TaskListMapper;
use OCA\Leiterrunde\Db\TaskMapper;
use OCA\Leiterrunde\Db\TaskPersonMapper;
use OCA\Leiterrunde\Exception\ApiException;
use OCA\Leiterrunde\Exception\ForbiddenException;
use OCP\IAppConfig;

/**
 * The task lists of the leader team, usually one per year. One of them is the
 * current one: its names are available to other apps, for example for the
 * privacy notice.
 */
class TaskService {
	public const CURRENT = 'task_list_current';
	private const MAX_TASKS = 300;
	/** People who left the team. They stay in old lists, but get no new tasks. */
	public const GONE = ['ehemalig'];

	public function __construct(
		private TaskListMapper $lists,
		private TaskMapper $tasks,
		private TaskPersonMapper $people,
		private PersonMapper $persons,
		private IAppConfig $config,
		private AuditService $audit,
		private TaskGroupService $groups,
		private TaskFolderService $folders,
	) {
	}

	/** Names in public texts and groups with rights are never up to the people themselves. */
	private function allowsSelfSignup(Task $t): bool {
		return $t->allowsSelfSignup() && ($t->getNcGroup() === null || !$this->groups->givesRights($t->getNcGroup()));
	}

	public function currentId(): int {
		return (int)$this->config->getValueString(Application::APP_ID, self::CURRENT, '0');
	}

	/** @return list<array{id: int, title: string, signup: bool, current: bool}> */
	public function lists(): array {
		$current = $this->currentId();
		return array_map(static fn (TaskList $l) => [
			'id' => $l->getId(), 'title' => $l->getTitle(), 'signup' => $l->getSignup() === 1, 'current' => $l->getId() === $current,
		], $this->lists->findAll());
	}

	/** Everything a page needs to show one list. */
	public function show(int $listId): array {
		$list = $this->lists->find($listId);
		$persons = $this->personsById();
		$by = $this->people->peopleByList($listId);
		return [
			'id' => $list->getId(),
			'title' => $list->getTitle(),
			'signup' => $list->getSignup() === 1,
			'current' => $list->getId() === $this->currentId(),
			'sections' => $list->sectionDefs(),
			'tasks' => array_map(fn (Task $t) => [
				'id' => $t->getId(),
				'section' => $t->getSection(),
				'title' => $t->getTitle(),
				'description' => $t->getDescription(),
				'effort' => $t->getEffort(),
				'min' => $t->getMinPeople(),
				'max' => $t->getMaxPeople(),
				'self_signup' => $t->getSelfSignup() === 1,
				'open' => $this->allowsSelfSignup($t),
				'text_key' => $t->getTextKey(),
				'group' => $t->getNcGroup() === null ? null : ['gid' => $t->getNcGroup(), 'display' => $this->groups->displayName($t->getNcGroup())],
				'folder' => $this->folders->url($t),
				'people' => array_values(array_map(static fn (int $id) => [
					'id' => $id,
					'first_name' => $persons[$id]->getFirstName(),
					'last_name' => $persons[$id]->getLastName(),
					'gone' => in_array($persons[$id]->getStatus(), self::GONE, true),
				], array_filter($by[$t->getId()] ?? [], static fn (int $id) => isset($persons[$id])))),
			], $this->tasks->findByList($listId)),
		];
	}

	/** @return array<int, Person> */
	private function personsById(): array {
		$out = [];
		foreach ($this->persons->findAll(null, null, 5000) as $p) {
			$out[$p->getId()] = $p;
		}
		return $out;
	}

	/* ---- lists ---- */

	public function createList(string $title, ?int $copyFrom = null, bool $withPeople = false): TaskList {
		$source = $copyFrom !== null ? $this->lists->find($copyFrom) : null;
		$list = new TaskList();
		$list->setTitle(self::line($title, 120, new ApiException('The list needs a name', 422)));
		$list->setSections($source?->getSections() ?? '[]');
		$list->setCreatedAt(time());
		$list = $this->lists->insert($list);
		if ($source !== null) {
			$by = $withPeople ? $this->people->peopleByList($source->getId()) : [];
			$persons = $withPeople ? $this->personsById() : [];
			foreach ($this->tasks->findByList($source->getId()) as $old) {
				$t = new Task();
				$t->setListId($list->getId());
				$t->setSection($old->getSection());
				$t->setPosition($old->getPosition());
				$t->setTitle($old->getTitle());
				$t->setDescription($old->getDescription());
				$t->setEffort($old->getEffort());
				$t->setMinPeople($old->getMinPeople());
				$t->setMaxPeople($old->getMaxPeople());
				$t->setSelfSignup($old->getSelfSignup());
				$t->setTextKey($old->getTextKey());
				$t->setNcGroup($old->getNcGroup());
				$t->setFolderId($old->getFolderId());
				$t = $this->tasks->insert($t);
				foreach ($by[$old->getId()] ?? [] as $pid) {
					if (isset($persons[$pid]) && !in_array($persons[$pid]->getStatus(), self::GONE, true)) {
						$this->people->add($t->getId(), $pid);
					}
				}
			}
		}
		if (!$this->hasCurrent()) {
			$this->makeCurrent($list->getId());
		}
		return $list;
	}

	private function hasCurrent(): bool {
		$current = $this->currentId();
		return array_filter($this->lists->findAll(), static fn (TaskList $l) => $l->getId() === $current) !== [];
	}

	public function makeCurrent(int $listId): void {
		$this->lists->find($listId);
		$this->config->setValueString(Application::APP_ID, self::CURRENT, (string)$listId);
	}

	public function updateList(int $listId, ?string $title, ?bool $signup, ?array $sections): void {
		$list = $this->lists->find($listId);
		if ($title !== null) {
			$list->setTitle(self::line($title, 120, new ApiException('The list needs a name', 422)));
		}
		if ($signup !== null) {
			$list->setSignup($signup ? 1 : 0);
		}
		if ($sections !== null) {
			$list->setSections(self::sectionsJson($sections));
			// Tasks of a section that is gone move to the end, without a section.
			$ids = array_column($list->sectionDefs(), 'id');
			foreach ($this->tasks->findByList($listId) as $t) {
				if ($t->getSection() !== null && !in_array($t->getSection(), $ids, true)) {
					$t->setSection(null);
					$this->tasks->update($t);
				}
			}
		}
		$this->lists->update($list);
	}

	private static function sectionsJson(array $sections): string {
		$out = [];
		foreach ($sections as $s) {
			$id = is_array($s) && is_string($s['id'] ?? null) ? $s['id'] : '';
			if (!preg_match('/^[a-z0-9]{1,20}$/D', $id) || isset($out[$id])) {
				throw new ApiException('Invalid section', 422);
			}
			$out[$id] = ['id' => $id, 'label' => self::line($s['label'] ?? '', 100, new ApiException('Every section needs a name', 422))];
		}
		if (count($out) > 30) {
			throw new ApiException('Too many sections', 422);
		}
		return json_encode(array_values($out), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
	}

	public function deleteList(int $listId): void {
		$list = $this->lists->find($listId);
		if ($listId === $this->currentId() && count($this->lists->findAll()) > 1) {
			throw new ApiException('First choose another list as the current one', 422);
		}
		foreach ($this->tasks->findByList($listId) as $t) {
			$this->people->removeTask($t->getId());
			$this->tasks->delete($t);
		}
		$this->lists->delete($list);
	}

	/* ---- tasks ---- */

	/**
	 * @param bool $admin whether a Nextcloud administrator does this; only they decide about groups
	 * @return int id of the list
	 */
	public function saveTask(?int $id, int $listId, array $in, bool $admin = false): int {
		if ($id !== null) {
			$t = $this->tasks->find($id);
			$listId = $t->getListId();
		} else {
			$t = new Task();
			$t->setListId($listId);
		}
		$list = $this->lists->find($listId);
		$others = array_filter($this->tasks->findByList($listId), static fn (Task $o) => $o->getId() !== $id);
		if ($id === null) {
			if (count($others) >= self::MAX_TASKS) {
				throw new ApiException('Too many tasks', 422);
			}
			$t->setPosition($others === [] ? 0 : 1 + max(array_map(static fn (Task $o) => $o->getPosition(), $others)));
		}
		if (!$admin) {
			unset($in['group']);
			if ($t->getNcGroup() !== null) {
				$in['self_signup'] = $t->getSelfSignup() === 1;
			}
		}
		$this->fill($t, $in, $list);
		if (array_key_exists('group', $in)) {
			$gid = is_string($in['group']) && $in['group'] !== '' ? $in['group'] : null;
			if ($gid !== null && $gid !== $t->getNcGroup()) {
				$this->groups->check($gid);
			}
			$t->setNcGroup($gid);
		}
		foreach ($others as $o) {
			if ($t->getTextKey() !== null && $o->getTextKey() === $t->getTextKey()) {
				throw new ApiException('Another task already uses this placeholder: %s', 422, [$o->getTitle()]);
			}
		}
		$id === null ? $this->tasks->insert($t) : $this->tasks->update($t);
		return $listId;
	}

	private function fill(Task $t, array $in, TaskList $list): void {
		$t->setTitle(self::line($in['title'] ?? '', 200, new ApiException('The task needs a name', 422)));
		$description = is_scalar($in['description'] ?? null) ? trim((string)$in['description']) : '';
		if (mb_strlen($description) > 5000) {
			throw new ApiException('The explanation is too long', 422);
		}
		$t->setDescription($description === '' ? null : $description);
		$effort = is_string($in['effort'] ?? null) ? strtoupper(trim($in['effort'])) : '';
		$t->setEffort(in_array($effort, ['A', 'B', 'C'], true) ? $effort : null);
		$min = self::number($in['min'] ?? null);
		$max = self::number($in['max'] ?? null);
		if ($min !== null && $max !== null && $min > $max) {
			throw new ApiException('The highest number of people is lower than the lowest', 422);
		}
		$t->setMinPeople($min);
		$t->setMaxPeople($max);
		$section = $in['section'] ?? null;
		$t->setSection(in_array($section, array_column($list->sectionDefs(), 'id'), true) ? $section : null);
		$t->setSelfSignup(($in['self_signup'] ?? true) ? 1 : 0);
		$key = is_scalar($in['text_key'] ?? null) ? mb_strtolower(trim((string)$in['text_key'], " {}\t\n")) : '';
		if ($key !== '' && !preg_match('/^[a-z][a-z0-9_-]{1,39}$/D', $key)) {
			throw new ApiException('A placeholder may only contain the letters a to z, numbers, - and _', 422);
		}
		$t->setTextKey($key === '' ? null : $key);
	}

	public function deleteTask(int $id): int {
		$t = $this->tasks->find($id);
		$this->people->removeTask($id);
		$this->tasks->delete($t);
		return $t->getListId();
	}

	/** @param array $order list of {id, section} in the new order; tasks that are missing keep their place at the end */
	public function reorder(int $listId, array $order): void {
		$sections = array_column($this->lists->find($listId)->sectionDefs(), 'id');
		$tasks = [];
		foreach ($this->tasks->findByList($listId) as $t) {
			$tasks[$t->getId()] = $t;
		}
		$pos = 0;
		foreach ($order as $o) {
			$t = is_array($o) ? ($tasks[(int)($o['id'] ?? 0)] ?? null) : null;
			if ($t === null) {
				continue;
			}
			unset($tasks[$t->getId()]);
			$t->setPosition($pos++);
			$t->setSection(in_array($o['section'] ?? null, $sections, true) ? $o['section'] : null);
			$this->tasks->update($t);
		}
		foreach ($tasks as $t) {
			$t->setPosition($pos++);
			$this->tasks->update($t);
		}
	}

	/* ---- who does it ---- */

	/**
	 * @param ?int $self id of the person who does this for themselves; null for somebody who manages the lists
	 * @return int id of the list
	 */
	public function assign(int $taskId, int $personId, ?int $self): int {
		$t = $this->tasks->find($taskId);
		$this->checkSelf($t, $personId, $self);
		$person = $this->persons->find($personId);
		if (in_array($person->getStatus(), self::GONE, true)) {
			throw new ApiException('This person is no longer in the team', 422);
		}
		$there = $this->people->peopleOf($taskId);
		if (in_array($personId, $there, true)) {
			return $t->getListId();
		}
		if ($self !== null && $t->getMaxPeople() !== null && count($there) >= $t->getMaxPeople()) {
			throw new ApiException('Somebody was faster: this task already has enough people', 409);
		}
		$this->people->add($taskId, $personId);
		$this->audit->diff('person', $personId, null, ['task_added' => $this->auditTitle($t)]);
		return $t->getListId();
	}

	/** @return int id of the list */
	public function unassign(int $taskId, int $personId, ?int $self): int {
		$t = $this->tasks->find($taskId);
		$this->checkSelf($t, $personId, $self);
		if (in_array($personId, $this->people->peopleOf($taskId), true)) {
			$this->people->remove($taskId, $personId);
			$this->audit->diff('person', $personId, null, ['task_removed' => $this->auditTitle($t)]);
		}
		return $t->getListId();
	}

	private function auditTitle(Task $t): string {
		return $t->getTitle() . ' (' . $this->lists->find($t->getListId())->getTitle() . ')';
	}

	private function checkSelf(Task $t, int $personId, ?int $self): void {
		if ($self === null) {
			return;
		}
		if ($self !== $personId) {
			throw new ForbiddenException('No permission');
		}
		if ($this->lists->find($t->getListId())->getSignup() !== 1) {
			throw new ForbiddenException('Signing up is closed for this list');
		}
		if (!$this->allowsSelfSignup($t)) {
			throw new ForbiddenException('The board assigns this task');
		}
	}

	public function forgetPerson(int $personId): void {
		$this->people->removePerson($personId);
	}

	/** @return list<array{id: int, title: string, description: ?string}> tasks of a person in the current list */
	public function ofPerson(int $personId): array {
		$list = $this->currentId();
		$by = $list === 0 ? [] : $this->people->peopleByList($list);
		$out = [];
		foreach ($by === [] ? [] : $this->tasks->findByList($list) as $t) {
			if (in_array($personId, $by[$t->getId()] ?? [], true)) {
				$out[] = ['id' => $t->getId(), 'title' => $t->getTitle(), 'description' => $t->getDescription()];
			}
		}
		return $out;
	}

	/**
	 * For other apps: the names behind the placeholders of the current list.
	 * @return array<string, array{title: string, names: list<string>}>
	 */
	public function namesForTexts(): array {
		$list = $this->currentId();
		if ($list === 0) {
			return [];
		}
		$by = $this->people->peopleByList($list);
		$persons = null;
		$out = [];
		foreach ($this->tasks->findByList($list) as $t) {
			if ($t->getTextKey() === null) {
				continue;
			}
			$persons ??= $this->personsById();
			$names = [];
			foreach ($by[$t->getId()] ?? [] as $pid) {
				if (isset($persons[$pid]) && !in_array($persons[$pid]->getStatus(), self::GONE, true)) {
					$names[] = trim($persons[$pid]->getFirstName() . ' ' . $persons[$pid]->getLastName());
				}
			}
			$out[$t->getTextKey()] = ['title' => $t->getTitle(), 'names' => $names];
		}
		return $out;
	}

	/* ---- import ---- */

	/**
	 * New list from a pasted table.
	 * @param array $rows {section: string} or {title, description, effort, min, max, people: string}
	 * @return array{id: int, tasks: int, assigned: int, unknown: list<string>}
	 */
	public function import(string $title, array $rows): array {
		if (count($rows) > self::MAX_TASKS + 30) {
			throw new ApiException('Too many tasks', 422);
		}
		$sections = [];
		foreach ($rows as $r) {
			if (is_array($r) && is_string($r['section'] ?? null)) {
				$sections[] = ['id' => 's' . (count($sections) + 1), 'label' => $r['section']];
			}
		}
		$list = new TaskList();
		$list->setTitle(self::line($title, 120, new ApiException('The list needs a name', 422)));
		$list->setSections(self::sectionsJson($sections));
		$tasks = [];
		$keys = [];
		$n = 0;
		foreach ($rows as $r) {
			if (!is_array($r)) {
				continue;
			}
			if (is_string($r['section'] ?? null)) {
				$n++;
				continue;
			}
			$t = new Task();
			$key = self::guessKey(is_scalar($r['title'] ?? null) ? (string)$r['title'] : '');
			if (isset($keys[$key])) {
				$key = '';
			}
			$keys[$key] = true;
			$this->fill($t, ['section' => 's' . $n, 'text_key' => $key, 'self_signup' => true] + $r, $list);
			$t->setPosition(count($tasks));
			$tasks[] = [$t, is_scalar($r['people'] ?? null) ? (string)$r['people'] : ''];
		}
		if ($tasks === []) {
			throw new ApiException('No tasks found in the table', 422);
		}
		// Everything is checked, now write.
		$list->setCreatedAt(time());
		$list = $this->lists->insert($list);
		$persons = array_filter($this->personsById(), static fn (Person $p) => !in_array($p->getStatus(), self::GONE, true));
		$assigned = 0;
		$unknown = [];
		foreach ($tasks as [$t, $names]) {
			$t->setListId($list->getId());
			$t = $this->tasks->insert($t);
			$ids = [];
			foreach (self::splitNames($names) as $name) {
				$id = self::matchPerson($name, $persons);
				if ($id === null) {
					$unknown[] = $name;
				} elseif (!in_array($id, $ids, true)) {
					$ids[] = $id;
					$this->people->add($t->getId(), $id);
					$assigned++;
				}
			}
		}
		if (!$this->hasCurrent()) {
			$this->makeCurrent($list->getId());
		}
		return ['id' => $list->getId(), 'tasks' => count($tasks), 'assigned' => $assigned, 'unknown' => array_values(array_unique($unknown))];
	}

	private static function guessKey(string $title): string {
		return match (1) {
			preg_match('/^vorstand\b/iu', trim($title)) => 'vorstand',
			preg_match('/^datenschutz/iu', trim($title)) => 'datenschutz',
			default => '',
		};
	}

	/** @return string[] */
	public static function splitNames(string $text): array {
		$parts = preg_split('#\s*(?:[,;/&+\n\r]|\bund\b)\s*#u', $text) ?: [];
		return array_values(array_filter(array_map('trim', $parts), static fn (string $s) => preg_match('/\p{L}/u', $s) === 1));
	}

	/** A full name, or a first name that only one person has. @param array<int, Person> $persons */
	public static function matchPerson(string $name, array $persons): ?int {
		$norm = static fn (string $s) => (string)preg_replace('/[\s.]+/u', ' ', mb_strtolower(trim($s, " \t.")));
		$name = $norm($name);
		$full = $short = $first = [];
		foreach ($persons as $id => $p) {
			$f = $norm($p->getFirstName());
			$l = $norm($p->getLastName());
			if ($name === "$f $l" || $name === "$l $f") {
				$full[] = $id;
			}
			if ($l !== '' && $name === $f . ' ' . mb_substr($l, 0, 1)) {
				$short[] = $id;
			}
			if ($name === $f) {
				$first[] = $id;
			}
		}
		foreach ([$full, $short, $first] as $hits) {
			if ($hits !== []) {
				return count($hits) === 1 ? $hits[0] : null;
			}
		}
		return null;
	}

	/* ---- helpers ---- */

	private static function line(mixed $v, int $max, ApiException $missing): string {
		$v = is_scalar($v) ? trim((string)preg_replace('/\s+/u', ' ', (string)$v)) : '';
		if ($v === '') {
			throw $missing;
		}
		if (mb_strlen($v) > $max) {
			throw new ApiException('One of the entries is too long', 422);
		}
		return $v;
	}

	private static function number(mixed $v): ?int {
		if ($v === null || $v === '') {
			return null;
		}
		if (!is_numeric($v) || (int)$v < 0 || (int)$v > 999) {
			throw new ApiException('Invalid number of people', 422);
		}
		return (int)$v;
	}
}
