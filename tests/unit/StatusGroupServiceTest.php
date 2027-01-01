<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Leiterrunde
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Leiterrunde\Tests\Unit;

use OCA\Leiterrunde\Db\Person;
use OCA\Leiterrunde\Exception\ApiException;
use OCA\Leiterrunde\Service\AuditService;
use OCA\Leiterrunde\Service\SettingsService;
use OCA\Leiterrunde\Service\StatusGroupService;
use OCP\IGroup;
use OCP\IUser;
use PHPUnit\Framework\TestCase;

class StatusGroupServiceTest extends TestCase {
	private string $stored = '';
	/** @var array<string, string[]> gid => member uids */
	private array $members = [];
	/** @var string[] groups that cannot be changed (e.g. LDAP) */
	private array $readOnly = [];
	private array $audited = [];
	/** @var string[] groups of the tasks the person has */
	private array $taskGroups = [];

	protected function setUp(): void {
		$this->members = ['admin' => ['anna'], 'leiter' => ['anna'], 'neu' => [], 'alt' => []];
	}

	private function service(): StatusGroupService {
		$config = $this->createMock(\OCP\IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(fn ($app, $key) => $key === 'task_list_current' ? '1' : $this->stored);
		$config->method('setValueString')->willReturnCallback(function ($app, $key, $value) {
			$this->stored = $value;
			return true;
		});
		$settings = $this->createMock(SettingsService::class);
		$settings->method('personStatuses')->willReturn(['aktiv', 'nwl', 'ehemalig']);
		$groups = $this->createMock(\OCP\IGroupManager::class);
		$groups->method('groupExists')->willReturnCallback(fn ($g) => isset($this->members[$g]));
		$groups->method('get')->willReturnCallback(fn ($g) => isset($this->members[$g]) ? $this->group($g) : null);
		$groups->method('search')->willReturnCallback(fn () => array_map($this->group(...), array_keys($this->members)));
		$users = $this->createMock(\OCP\IUserManager::class);
		$users->method('get')->willReturnCallback(function ($uid) {
			if (!in_array($uid, ['anna', 'ben'], true)) {
				return null;
			}
			$u = $this->createMock(IUser::class);
			$u->method('getUID')->willReturn($uid);
			return $u;
		});
		$audit = $this->createMock(AuditService::class);
		$audit->method('diff')->willReturnCallback(function ($type, $id, $before, $after) {
			$this->audited = $after;
		});
		$tasks = $this->createMock(\OCA\Leiterrunde\Db\TaskPersonMapper::class);
		$tasks->method('groupsOf')->willReturnCallback(fn () => $this->taskGroups);
		return new StatusGroupService($config, $settings, $groups, $users, $audit, $this->createMock(\Psr\Log\LoggerInterface::class), $tasks);
	}

	private function group(string $gid): IGroup {
		$g = $this->createMock(IGroup::class);
		$g->method('getGID')->willReturn($gid);
		$g->method('getDisplayName')->willReturn(ucfirst($gid));
		$g->method('canAddUser')->willReturn(!in_array($gid, $this->readOnly, true));
		$g->method('canRemoveUser')->willReturn(!in_array($gid, $this->readOnly, true));
		$g->method('inGroup')->willReturnCallback(fn (IUser $u) => in_array($u->getUID(), $this->members[$gid], true));
		$g->method('addUser')->willReturnCallback(function (IUser $u) use ($gid) {
			$this->members[$gid][] = $u->getUID();
		});
		$g->method('removeUser')->willReturnCallback(function (IUser $u) use ($gid) {
			$this->members[$gid] = array_values(array_diff($this->members[$gid], [$u->getUID()]));
		});
		return $g;
	}

	private function person(string $status, ?string $uid = 'anna'): Person {
		$p = new Person();
		$p->setId(1);
		$p->setStatus($status);
		$p->setNcUserId($uid);
		return $p;
	}

	public function testStatusChangeSwapsGroupsAndKeepsSharedOnes(): void {
		$s = $this->service();
		$this->members['extra'] = ['anna'];
		$this->members['neu'] = ['anna'];
		$s->save(['aktiv' => ['leiter', 'neu'], 'ehemalig' => ['alt', 'neu']]);
		$r = $s->personChanged(['status' => 'aktiv', 'nc_user_id' => 'anna'], $this->person('ehemalig'));
		$this->assertSame(['Alt'], $r['added']);
		$this->assertSame(['Leiter'], $r['removed']);
		$this->assertSame(['anna'], $this->members['alt']);
		$this->assertSame([], $this->members['leiter']);
		$this->assertSame(['anna'], $this->members['neu'], 'shared group stays');
		$this->assertSame(['anna'], $this->members['extra'], 'group without a status stays');
		$this->assertSame(['groups_added' => 'Alt', 'groups_removed' => 'Leiter'], $this->audited);
	}

	public function testStatusWithoutGroupsRemovesThePreviousOnes(): void {
		$s = $this->service();
		$s->save(['aktiv' => ['leiter']]);
		$this->assertSame(['Leiter'], $s->personChanged(['status' => 'aktiv', 'nc_user_id' => 'anna'], $this->person('nwl'))['removed']);
	}

	public function testUnrelatedEditKeepsGroupsChangedByHand(): void {
		$s = $this->service();
		$s->save(['aktiv' => ['neu']]);
		$s->personChanged(['status' => 'aktiv', 'nc_user_id' => 'anna'], $this->person('aktiv'));
		$this->assertSame([], $this->members['neu']);
	}

	public function testNewPersonAndNewlyLinkedAccountGetTheGroups(): void {
		$s = $this->service();
		$s->save(['aktiv' => ['neu', 'alt']]);
		$this->assertSame(['Neu', 'Alt'], $s->personChanged(null, $this->person('aktiv'))['added']);
		$this->members['neu'] = [];
		$this->assertSame(['Neu'], $s->personChanged(['status' => 'aktiv', 'nc_user_id' => null], $this->person('aktiv'))['added']);
	}

	public function testAccountThatIsNoLongerLinkedLosesTheGroups(): void {
		$s = $this->service();
		$s->save(['aktiv' => ['leiter']]);
		$s->personChanged(['status' => 'aktiv', 'nc_user_id' => 'anna'], $this->person('aktiv', 'ben'));
		$this->assertSame(['ben'], $this->members['leiter']);
		$s->personChanged(['status' => 'aktiv', 'nc_user_id' => 'ben'], $this->person('aktiv', null));
		$this->assertSame([], $this->members['leiter']);
	}

	public function testWithoutLinkedAccountNothingHappens(): void {
		$s = $this->service();
		$s->save(['aktiv' => ['neu']]);
		$this->assertTrue($s->personChanged(null, $this->person('aktiv', null))['no_account']);
		$this->assertFalse($s->personChanged(null, $this->person('nwl', null))['no_account']);
		$this->assertSame([], $this->members['neu']);
	}

	public function testReadOnlyAndDeletedGroupsAreReported(): void {
		$s = $this->service();
		$s->save(['aktiv' => ['neu', 'alt'], 'nwl' => ['leiter']]);
		unset($this->members['neu']);
		$this->readOnly = ['leiter'];
		$r = $s->personChanged(['status' => 'nwl', 'nc_user_id' => 'anna'], $this->person('aktiv'));
		$this->assertSame(['Alt'], $r['added']);
		$this->assertSame(['neu', 'Leiter'], $r['failed']);
	}

	public function testAdminGroupIsNeverTouched(): void {
		$s = $this->service();
		$this->assertNotContains('admin', array_column($s->selectableGroups(), 'gid'));
		$this->stored = '{"aktiv":["admin"]}';
		$s->personChanged(['status' => 'aktiv', 'nc_user_id' => 'anna'], $this->person('ehemalig'));
		$this->assertSame(['anna'], $this->members['admin']);
		$this->expectException(ApiException::class);
		$s->save(['nwl' => ['admin']]);
	}

	/** @dataProvider invalidRules */
	public function testInvalidRulesAreRejected(mixed $rules): void {
		$this->expectException(ApiException::class);
		$this->service()->save($rules);
	}

	public static function invalidRules(): array {
		return [
			'no list' => ['x'],
			'unknown status' => [['bogus' => ['neu']]],
			'unknown group' => [['aktiv' => ['gibtsnicht']]],
			'groups no list' => [['aktiv' => 'neu']],
			'groups with keys' => [['aktiv' => ['add' => ['neu']]]],
		];
	}

	public function testDeletedGroupDoesNotBlockSaving(): void {
		$s = $this->service();
		$s->save(['aktiv' => ['neu']]);
		unset($this->members['neu']);
		$s->save(['aktiv' => ['neu', 'alt']]);
		$this->assertSame(['neu', 'alt'], $s->rules()['aktiv']);
	}

	public function testRulesOfRemovedStatusesAreIgnored(): void {
		$this->stored = '{"weg":["neu"]}';
		$this->assertSame([], $this->service()->rules());
	}

	public function testGroupOfATaskStaysWhenTheStatusChanges(): void {
		$s = $this->service();
		$s->save(['aktiv' => ['leiter', 'neu']]);
		$this->members['neu'] = ['anna'];
		$this->taskGroups = ['neu'];
		$this->assertSame(['Leiter'], $s->personChanged(['status' => 'aktiv', 'nc_user_id' => 'anna'], $this->person('nwl'))['removed']);
		$this->assertSame(['Neu'], $s->personChanged(['status' => 'nwl', 'nc_user_id' => 'anna'], $this->person('ehemalig'))['removed'], 'whoever leaves loses it');
		$this->assertSame(['Neu'], $s->personChanged(['status' => 'nwl', 'nc_user_id' => null], $this->person('nwl', 'ben'))['added'], 'newly linked account gets it');
	}
}
