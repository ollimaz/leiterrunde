<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Leiterrunde
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Leiterrunde\Tests\Unit;

use OCA\Leiterrunde\Db\Person;
use OCA\Leiterrunde\Db\PersonMapper;
use OCA\Leiterrunde\Db\Task;
use OCA\Leiterrunde\Db\TaskList;
use OCA\Leiterrunde\Db\TaskListMapper;
use OCA\Leiterrunde\Db\TaskMapper;
use OCA\Leiterrunde\Db\TaskPersonMapper;
use OCA\Leiterrunde\Exception\ApiException;
use OCA\Leiterrunde\Exception\ForbiddenException;
use OCA\Leiterrunde\Service\AuditService;
use OCA\Leiterrunde\Service\TaskFolderService;
use OCA\Leiterrunde\Service\TaskGroupService;
use OCA\Leiterrunde\Service\TaskService;
use PHPUnit\Framework\TestCase;

class TaskServiceTest extends TestCase {
	/** @var array<int, TaskList> */
	private array $lists = [];
	/** @var array<int, Task> */
	private array $tasks = [];
	/** @var array<int, int[]> */
	private array $people = [];
	/** @var array<int, Person> */
	private array $persons = [];
	private string $current = '';

	protected function setUp(): void {
		foreach ([1 => ['Anna', 'Arndt', 'aktiv'], 2 => ['Ben', 'Berg', 'aktiv'], 3 => ['Ben', 'Conrad', 'nwl'], 4 => ['Dora', 'Dahl', 'ehemalig']] as $id => [$f, $l, $s]) {
			$p = new Person();
			$p->setId($id);
			$p->setFirstName($f);
			$p->setLastName($l);
			$p->setStatus($s);
			$this->persons[$id] = $p;
		}
	}

	private function store(string $class, array &$rows): object {
		$m = $this->createMock($class);
		$m->method('insert')->willReturnCallback(function ($e) use (&$rows) {
			$e->setId(count($rows) + 1);
			return $rows[$e->getId()] = $e;
		});
		$m->method('update')->willReturnArgument(0);
		$m->method('find')->willReturnCallback(function (int $id) use (&$rows) { return $rows[$id]; });
		return $m;
	}

	private function service(): TaskService {
		$lists = $this->store(TaskListMapper::class, $this->lists);
		$lists->method('findAll')->willReturnCallback(fn () => array_values($this->lists));
		$tasks = $this->store(TaskMapper::class, $this->tasks);
		$tasks->method('findByList')->willReturnCallback(function (int $id) {
			$out = array_values(array_filter($this->tasks, static fn (Task $t) => $t->getListId() === $id));
			usort($out, static fn (Task $a, Task $b) => $a->getPosition() <=> $b->getPosition());
			return $out;
		});
		$people = $this->createMock(TaskPersonMapper::class);
		$people->method('add')->willReturnCallback(function (int $t, int $p) { $this->people[$t][] = $p; });
		$people->method('remove')->willReturnCallback(function (int $t, int $p) { $this->people[$t] = array_values(array_diff($this->people[$t], [$p])); });
		$people->method('peopleOf')->willReturnCallback(fn (int $t) => $this->people[$t] ?? []);
		$people->method('peopleByList')->willReturnCallback(fn (int $l) => array_filter($this->people, fn (int $t) => $this->tasks[$t]->getListId() === $l, ARRAY_FILTER_USE_KEY));
		$persons = $this->createMock(PersonMapper::class);
		$persons->method('findAll')->willReturnCallback(fn () => array_values($this->persons));
		$persons->method('find')->willReturnCallback(fn (int $id) => $this->persons[$id]);
		$config = $this->createMock(\OCP\IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(fn ($a, $k, $d = '') => $this->current ?: $d);
		$config->method('setValueString')->willReturnCallback(function ($a, $k, $v) { $this->current = $v; return true; });
		$groups = $this->createMock(TaskGroupService::class);
		$groups->method('givesRights')->willReturnCallback(static fn (string $gid) => $gid === 'leiterrunde_vorstand');
		$groups->method('displayName')->willReturnArgument(0);
		return new TaskService($lists, $tasks, $people, $persons, $config, $this->createMock(AuditService::class), $groups, $this->createMock(TaskFolderService::class));
	}

	private const ROWS = [
		['section' => 'Must'],
		['title' => 'Vorstand (Team)', 'effort' => 'a', 'min' => 2, 'max' => 3, 'people' => 'Anna, Ben B. / Unknown', 'description' => 'x'],
		['title' => 'First aid', 'min' => 1, 'max' => 1, 'people' => 'Ben'],
		['section' => 'New'],
		['title' => 'Datenschutz', 'people' => 'Conrad Ben & Dora Dahl'],
	];

	private function import(): array {
		$s = $this->service();
		$r = $s->import('Tasks 2027', self::ROWS);
		$this->assertSame((string)$r['id'], $this->current, 'the first list is the current one');
		return [$s, $r];
	}

	public function testImportMatchesNamesOnlyWhenTheyAreClear(): void {
		[$s, $r] = $this->import();
		$this->assertSame(3, $r['tasks']);
		$this->assertSame(3, $r['assigned']);
		$this->assertSame(['Unknown', 'Ben', 'Dora Dahl'], $r['unknown']);
		$list = $s->show($r['id']);
		$this->assertSame(['Must', 'New'], array_column($list['sections'], 'label'));
		$this->assertSame(['s1', 's1', 's2'], array_column($list['tasks'], 'section'));
		$this->assertSame(['A', 2, 3], [$list['tasks'][0]['effort'], $list['tasks'][0]['min'], $list['tasks'][0]['max']]);
		$this->assertSame([false, true, false], array_column($list['tasks'], 'open'));
		$this->assertSame([
			'vorstand' => ['title' => 'Vorstand (Team)', 'names' => ['Anna Arndt', 'Ben Berg']],
			'datenschutz' => ['title' => 'Datenschutz', 'names' => ['Ben Conrad']],
		], $s->namesForTexts());
	}

	public function testPeopleWhoLeftDisappearFromTexts(): void {
		[$s] = $this->import();
		$this->persons[2]->setStatus('ehemalig');
		$this->assertSame(['Anna Arndt'], $s->namesForTexts()['vorstand']['names']);
	}

	public function testSelfSignupHasLimits(): void {
		[$s, $r] = $this->import();
		[$board, $aid] = [1, 2];
		$denied = function (callable $fn): string {
			try {
				$fn();
			} catch (ApiException $e) {
				return ($e instanceof ForbiddenException ? 'F:' : '') . $e->getMessage();
			}
			return 'allowed';
		};
		$this->assertSame('F:Signing up is closed for this list', $denied(fn () => $s->assign($aid, 1, 1)));
		$s->updateList($r['id'], null, true, null);
		$this->assertSame('F:No permission', $denied(fn () => $s->assign($aid, 2, 1)));
		$this->assertSame('F:No permission', $denied(fn () => $s->unassign($board, 2, 1)));
		$this->assertSame('F:The board assigns this task', $denied(fn () => $s->assign($board, 3, 3)));
		$this->assertSame('allowed', $denied(fn () => $s->assign($aid, 1, 1)));
		$this->assertStringStartsWith('Somebody was faster', $denied(fn () => $s->assign($aid, 2, 2)));
		$this->assertSame('allowed', $denied(fn () => $s->assign($aid, 2, null)), 'the board may add more');
		$this->assertSame('This person is no longer in the team', $denied(fn () => $s->assign($aid, 4, null)));
		$s->unassign($aid, 1, 1);
		$this->assertSame([2], $this->people[$aid]);
	}

	public function testCopyForTheNextYear(): void {
		[$s, $r] = $this->import();
		$this->persons[2]->setStatus('ehemalig');
		$empty = $s->show($s->createList('2028', $r['id'])->getId());
		$this->assertSame([[], [], []], array_column($empty['tasks'], 'people'));
		$this->assertSame('vorstand', $empty['tasks'][0]['text_key']);
		$this->assertFalse($empty['current']);
		$with = $s->show($s->createList('2028b', $r['id'], true)->getId());
		$this->assertSame([1], array_column($with['tasks'][0]['people'], 'id'));
	}

	public function testOrderAndSections(): void {
		[$s, $r] = $this->import();
		$s->reorder($r['id'], [['id' => 3, 'section' => 's1'], ['id' => 1, 'section' => 'nope']]);
		$this->assertSame([3, 1, 2], array_column($s->show($r['id'])['tasks'], 'id'));
		$s->updateList($r['id'], null, null, [['id' => 's2', 'label' => 'Only']]);
		$this->assertSame([null, null, null], array_column($s->show($r['id'])['tasks'], 'section'));
	}

	public function testPlaceholdersAreChecked(): void {
		[$s, $r] = $this->import();
		$s->saveTask(2, 0, ['title' => 'First aid', 'text_key' => ' {Erste-Hilfe} ']);
		$this->assertArrayHasKey('erste-hilfe', $s->namesForTexts());
		$this->expectExceptionMessage('Another task already uses this placeholder');
		$s->saveTask(2, 0, ['title' => 'First aid', 'text_key' => 'vorstand']);
	}

	public function testOnlyAdministratorsDecideAboutTheGroup(): void {
		[$s, $r] = $this->import();
		$s->updateList($r['id'], null, true, null);
		$s->saveTask(2, 0, ['title' => 'First aid', 'group' => 'media']);
		$this->assertNull($this->tasks[2]->getNcGroup(), 'ignored without administrator rights');
		$s->saveTask(2, 0, ['title' => 'First aid', 'group' => 'media', 'self_signup' => false], true);
		$this->assertSame('media', $this->tasks[2]->getNcGroup());
		$s->saveTask(2, 0, ['title' => 'Help', 'group' => '', 'self_signup' => true]);
		$this->assertSame('media', $this->tasks[2]->getNcGroup());
		$this->assertSame(0, $this->tasks[2]->getSelfSignup(), 'only administrators open a task with a group');
		$s->saveTask(2, 0, ['title' => 'First aid', 'group' => ''], true);
		$this->assertNull($this->tasks[2]->getNcGroup());
	}

	public function testNobodyTakesOnATaskWhoseGroupGivesRights(): void {
		[$s, $r] = $this->import();
		$s->updateList($r['id'], null, true, null);
		$s->unassign(2, 2, null);
		$s->saveTask(2, 0, ['title' => 'First aid', 'group' => 'leiterrunde_vorstand', 'self_signup' => true], true);
		$this->expectException(ForbiddenException::class);
		$s->assign(2, 1, 1);
	}

	public function testACopyKeepsGroupAndFolder(): void {
		[$s, $r] = $this->import();
		$s->saveTask(2, 0, ['title' => 'First aid', 'group' => 'media'], true);
		$this->tasks[2]->setFolderId(77);
		$copy = $s->createList('Tasks 2028', $r['id'], false);
		$t = array_values(array_filter($this->tasks, static fn (Task $t) => $t->getListId() === $copy->getId() && $t->getTitle() === 'First aid'))[0];
		$this->assertSame(['media', 77], [$t->getNcGroup(), $t->getFolderId()]);
	}
}
