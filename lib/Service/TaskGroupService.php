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
use OCA\Leiterrunde\Db\TaskMapper;
use OCA\Leiterrunde\Db\TaskPersonMapper;
use OCA\Leiterrunde\Exception\ApiException;
use OCP\IAppConfig;
use OCP\IGroupManager;

/**
 * Nextcloud groups of the people who have a task in the current list. Whoever
 * takes on the task joins the group, whoever gives it back leaves it, unless
 * another task or the status of the person includes the same group.
 */
class TaskGroupService {
	public function __construct(
		private IAppConfig $config,
		private TaskMapper $tasks,
		private TaskPersonMapper $people,
		private PersonMapper $persons,
		private StatusGroupService $statusGroups,
		private RoleService $roles,
		private IGroupManager $groupManager,
	) {
	}

	/** Groups that give rights in this app. Nobody may put themselves into one. */
	public function givesRights(string $gid): bool {
		return in_array($gid, array_merge(...array_values($this->roles->roleGroups())), true);
	}

	public function displayName(string $gid): string {
		return $this->groupManager->get($gid)?->getDisplayName() ?? $gid;
	}

	/** @throws ApiException */
	public function check(string $gid): void {
		if (in_array($gid, StatusGroupService::PROTECTED_GROUPS, true)) {
			throw new ApiException('This group cannot belong to a task: %s', 422, [$gid]);
		}
		if (!$this->groupManager->groupExists($gid)) {
			throw new ApiException('Group does not exist: %s', 422, [$gid]);
		}
	}

	/** @return array<int, string[]> person id => groups of their tasks in the current list */
	private function grants(): array {
		$list = (int)$this->config->getValueString(Application::APP_ID, TaskService::CURRENT, '0');
		$groups = [];
		foreach ($list === 0 ? [] : $this->tasks->findByList($list) as $t) {
			if ($t->getNcGroup() !== null) {
				$groups[$t->getId()] = $t->getNcGroup();
			}
		}
		$out = [];
		foreach ($groups === [] ? [] : $this->people->peopleByList($list) as $taskId => $ids) {
			foreach (isset($groups[$taskId]) ? $ids : [] as $pid) {
				$out[$pid][$groups[$taskId]] = $groups[$taskId];
			}
		}
		return array_map('array_values', $out);
	}

	/**
	 * Run a change of the lists and bring the groups in line with it.
	 * @template T
	 * @param callable(): T $change
	 * @return array{T, array{added: string[], removed: string[], failed: string[], no_account: bool}}
	 */
	public function around(callable $change): array {
		$before = $this->grants();
		$result = $change();
		$after = $this->grants();
		$sum = ['added' => [], 'removed' => [], 'failed' => [], 'no_account' => false];
		$ids = array_filter(array_unique([...array_keys($before), ...array_keys($after)]), static fn (int $id) => ($before[$id] ?? []) !== ($after[$id] ?? []));
		foreach ($ids === [] ? [] : $this->persons->findAll(null, null, 5000) as $p) {
			if (!in_array($p->getId(), $ids, true) || in_array($p->getStatus(), TaskService::GONE, true)) {
				continue; // whoever left lost the groups with the change of the status
			}
			$old = $before[$p->getId()] ?? [];
			$new = $after[$p->getId()] ?? [];
			$keep = $this->statusGroups->rules()[$p->getStatus()] ?? [];
			$one = $this->statusGroups->apply($p, array_diff($new, $old), array_diff($old, $new, $keep));
			foreach (['added', 'removed', 'failed'] as $k) {
				$sum[$k] = array_values(array_unique([...$sum[$k], ...$one[$k]]));
			}
			$sum['no_account'] = $sum['no_account'] || $one['no_account'];
		}
		return [$result, $sum];
	}
}
