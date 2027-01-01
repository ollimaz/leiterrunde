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
use OCA\Leiterrunde\Db\TaskMapper;
use OCA\Leiterrunde\Db\TaskPersonMapper;
use OCA\Leiterrunde\Exception\ApiException;
use OCA\Leiterrunde\Service\RoleService;
use OCA\Leiterrunde\Service\StatusGroupService;
use OCA\Leiterrunde\Service\TaskGroupService;
use OCP\IAppConfig;
use OCP\IGroupManager;
use PHPUnit\Framework\TestCase;

class TaskGroupServiceTest extends TestCase {
	private string $current = '1';
	/** @var array<int, array<int, ?string>> list => task => group */
	private array $groups = [1 => [1 => 'media', 2 => 'media', 3 => 'board', 4 => null], 2 => [5 => 'media']];
	/** @var array<int, array<int, int[]>> list => task => people */
	private array $people = [1 => [1 => [1], 2 => [1, 2], 3 => [2], 4 => [3]], 2 => [5 => [3]]];
	/** @var array<int, array{string[], string[]}> what was applied per person */
	private array $applied = [];

	private function service(): TaskGroupService {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(fn () => $this->current);
		$tasks = $this->createMock(TaskMapper::class);
		$tasks->method('findByList')->willReturnCallback(fn (int $l) => array_map(static function (int $id, ?string $g) {
			$t = new Task();
			$t->setId($id);
			$t->setNcGroup($g);
			return $t;
		}, array_keys($this->groups[$l]), $this->groups[$l]));
		$people = $this->createMock(TaskPersonMapper::class);
		$people->method('peopleByList')->willReturnCallback(fn (int $l) => $this->people[$l]);
		$persons = $this->createMock(PersonMapper::class);
		$persons->method('findAll')->willReturn(array_map(static function (int $id, string $status) {
			$p = new Person();
			$p->setId($id);
			$p->setStatus($status);
			return $p;
		}, [1, 2, 3, 4], ['aktiv', 'nwl', 'aktiv', 'ehemalig']));
		$status = $this->createMock(StatusGroupService::class);
		$status->method('rules')->willReturn(['nwl' => ['board']]);
		$status->method('apply')->willReturnCallback(function (Person $p, array $add, array $remove) {
			$this->applied[$p->getId()] = [array_values($add), array_values($remove)];
			return ['added' => array_values($add), 'removed' => array_values($remove), 'failed' => [], 'no_account' => false];
		});
		$manager = $this->createMock(IGroupManager::class);
		$manager->method('groupExists')->willReturnCallback(static fn (string $g) => $g !== 'gone');
		return new TaskGroupService($config, $tasks, $people, $persons, $status, $this->createMock(RoleService::class), $manager);
	}

	public function testGroupStaysWhileAnotherTaskOrTheStatusIncludesIt(): void {
		$s = $this->service();
		$s->around(fn () => $this->people[1][1] = []);
		$this->assertSame([], $this->applied, 'the second task has the same group');
		[, $r] = $s->around(fn () => $this->people[1][2] = [2]);
		$this->assertSame([1 => [[], ['media']]], $this->applied);
		$this->assertSame(['media'], $r['removed']);
		$this->applied = [];
		$s->around(fn () => $this->people[1][3] = [1]);
		$this->assertSame([1 => [['board'], []], 2 => [[], []]], $this->applied, 'the status of person 2 includes the group');
	}

	public function testOnlyTheCurrentListCounts(): void {
		$s = $this->service();
		$s->around(fn () => $this->people[2][5] = [1, 3]);
		$this->assertSame([], $this->applied);
		$s->around(fn () => $this->current = '2');
		$this->assertSame([2 => [[], ['media']], 3 => [['media'], []]], $this->applied);
	}

	public function testChangingTheGroupOfATaskMovesItsPeople(): void {
		$this->service()->around(fn () => $this->groups[1][4] = 'media');
		$this->assertSame([3 => [['media'], []]], $this->applied);
	}

	public function testWhoeverLeftTheTeamGetsNothing(): void {
		$this->service()->around(fn () => $this->people[1][1][] = 4);
		$this->assertSame([], $this->applied);
	}

	public function testTheAdminGroupAndUnknownGroupsAreRefused(): void {
		$s = $this->service();
		$s->check('media');
		foreach (['admin', 'gone'] as $gid) {
			try {
				$s->check($gid);
				$this->fail($gid . ' was accepted');
			} catch (ApiException) {
				$this->addToAssertionCount(1);
			}
		}
	}
}
