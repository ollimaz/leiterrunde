<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Leiterrunde
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Leiterrunde\Service;

use OCA\Leiterrunde\AppInfo\Application;
use OCA\Leiterrunde\Db\Person;
use OCA\Leiterrunde\Db\TaskPersonMapper;
use OCA\Leiterrunde\Exception\ApiException;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;

/**
 * Nextcloud groups a person is in while they have a status: {statusKey: [gid,...]}.
 *
 * On a status change the groups of the new status are added and those of the previous one removed,
 * except groups both have or a task in the current list still includes (see TaskGroupService). Nothing happens on an unrelated edit, and groups that belong to neither
 * status are left alone. Only the explicitly linked account is touched. The email fallback used elsewhere is not enough here: users can change their own address.
 */
class StatusGroupService {
	/** Server administrators are never appointed or dismissed by a status. */
	public const PROTECTED_GROUPS = ['admin'];

	private const KEY = 'status_groups';
	private const MAX_GROUPS = 50;

	public function __construct(
		private IAppConfig $appConfig,
		private SettingsService $settings,
		private IGroupManager $groupManager,
		private IUserManager $userManager,
		private AuditService $audit,
		private LoggerInterface $logger,
		private TaskPersonMapper $taskPeople,
	) {
	}

	/** Groups of a status, and of the tasks in the current list as long as the person is in the team. @return string[] */
	private function groupsFor(?string $status, int $personId): array {
		$groups = $this->rules()[$status ?? ''] ?? [];
		if ($status === null || in_array($status, TaskService::GONE, true)) {
			return $groups;
		}
		$list = (int)$this->appConfig->getValueString(Application::APP_ID, TaskService::CURRENT, '0');
		return array_values(array_unique([...$groups, ...($list === 0 ? [] : $this->taskPeople->groupsOf($personId, $list))]));
	}

	/** @return array<string, string[]> group ids per existing status, without empty ones */
	public function rules(): array {
		$raw = json_decode($this->appConfig->getValueString(Application::APP_ID, self::KEY, ''), true);
		$out = [];
		foreach ($this->settings->personStatuses() as $status) {
			$gids = self::gids(is_array($raw) ? ($raw[$status] ?? []) : []);
			if ($gids !== []) {
				$out[$status] = $gids;
			}
		}
		return $out;
	}

	/** @return array<string, array<string, string>> {status: {gid: display name}}, for people who may change a status */
	public function rulesForDisplay(): array {
		return array_map(
			fn (array $gids) => array_combine($gids, array_map($this->displayName(...), $gids)),
			$this->rules(),
		);
	}

	/** @return list<array{gid: string, display: string}> groups that can be used in a rule */
	public function selectableGroups(): array {
		$out = [];
		foreach ($this->groupManager->search('') as $g) {
			if (!in_array($g->getGID(), self::PROTECTED_GROUPS, true)) {
				$out[] = ['gid' => $g->getGID(), 'display' => $g->getDisplayName()];
			}
		}
		return $out;
	}

	/** Validate and store. @throws ApiException */
	public function save(mixed $rules): void {
		if (!is_array($rules)) {
			throw new ApiException('Invalid group rules', 422);
		}
		$current = $this->rules();
		$statuses = $this->settings->personStatuses();
		$out = [];
		foreach ($rules as $status => $gids) {
			$status = (string)$status;
			if (!in_array($status, $statuses, true)) {
				throw new ApiException('Invalid status: %s', 422, [$status]);
			}
			if (!is_array($gids) || !array_is_list($gids)) {
				throw new ApiException('Invalid group rules', 422);
			}
			$gids = self::gids($gids);
			foreach ($gids as $gid) {
				if (in_array($gid, self::PROTECTED_GROUPS, true)) {
					throw new ApiException('This group cannot be changed by a status: %s', 422, [$gid]);
				}
				// a group deleted in the meantime must not block saving the other rules
				if (!in_array($gid, $current[$status] ?? [], true) && !$this->groupManager->groupExists($gid)) {
					throw new ApiException('Group does not exist: %s', 422, [$gid]);
				}
			}
			if (count($gids) > self::MAX_GROUPS) {
				throw new ApiException('Too many groups', 422);
			}
			if ($gids !== []) {
				$out[$status] = $gids;
			}
		}
		$this->appConfig->setValueString(Application::APP_ID, self::KEY, json_encode((object)$out, JSON_THROW_ON_ERROR));
	}

	/**
	 * Bring the groups in line if the status or the linked account changed.
	 * Never throws: the person is already saved, problems are reported in the result.
	 *
	 * @param ?array $before serialized person before the change, null for a new person
	 * @return array{added: string[], removed: string[], failed: string[], no_account: bool} group display names
	 */
	public function personChanged(?array $before, Person $p): array {
		$result = ['added' => [], 'removed' => [], 'failed' => [], 'no_account' => false];
		$oldUid = $before['nc_user_id'] ?? null;
		$newUid = $p->getNcUserId();
		if ($before !== null && ($before['status'] ?? null) === $p->getStatus() && $oldUid === $newUid) {
			return $result;
		}
		$old = $this->groupsFor($before['status'] ?? null, $p->getId());
		$new = $this->groupsFor($p->getStatus(), $p->getId());
		$newUser = $newUid !== null ? $this->userManager->get($newUid) : null;
		$oldUser = $oldUid === $newUid ? $newUser : ($oldUid !== null ? $this->userManager->get($oldUid) : null);
		if ($newUser === null) {
			$result['no_account'] = $new !== [];
		} else {
			foreach ($new as $gid) {
				$this->setMembership($newUser, $gid, true, $p, $result);
			}
		}
		if ($oldUser !== null) {
			// an account that is no longer linked loses all groups of the status
			foreach ($oldUid === $newUid ? array_diff($old, $new) : $old as $gid) {
				$this->setMembership($oldUser, $gid, false, $p, $result);
			}
		}
		$this->log($p, $result);
		return $result;
	}

	/**
	 * Add and remove groups of the linked account, for example for a task.
	 * @param string[] $add
	 * @param string[] $remove
	 * @return array{added: string[], removed: string[], failed: string[], no_account: bool} group display names
	 */
	public function apply(Person $p, array $add, array $remove): array {
		$result = ['added' => [], 'removed' => [], 'failed' => [], 'no_account' => false];
		$user = $p->getNcUserId() !== null ? $this->userManager->get($p->getNcUserId()) : null;
		if ($user === null) {
			$result['no_account'] = $add !== [];
			return $result;
		}
		foreach ($add as $gid) {
			$this->setMembership($user, $gid, true, $p, $result);
		}
		foreach ($remove as $gid) {
			$this->setMembership($user, $gid, false, $p, $result);
		}
		$this->log($p, $result);
		return $result;
	}

	private function log(Person $p, array $result): void {
		try {
			$changes = array_filter([
				'groups_added' => implode(', ', $result['added']),
				'groups_removed' => implode(', ', $result['removed']),
			], static fn (string $v) => $v !== '');
			$this->audit->diff('person', $p->getId(), null, $changes);
		} catch (\Throwable $e) {
			$this->logger->warning('Change log of group changes failed for person ' . $p->getId() . ': ' . $e->getMessage());
		}
	}

	private function setMembership(IUser $user, string $gid, bool $member, Person $p, array &$result): void {
		if (in_array($gid, self::PROTECTED_GROUPS, true)) {
			return;
		}
		$name = $gid;
		try {
			$group = $this->groupManager->get($gid);
			if ($group === null) {
				// nothing to remove from a deleted group
				if ($member) {
					$result['failed'][] = $name;
				}
				return;
			}
			$name = $group->getDisplayName();
			if ($group->inGroup($user) === $member) {
				return;
			}
			if (!($member ? $group->canAddUser() : $group->canRemoveUser())) {
				$result['failed'][] = $name;
				return;
			}
			$member ? $group->addUser($user) : $group->removeUser($user);
			// backends and other apps can refuse the change without an error
			$result[$group->inGroup($user) !== $member ? 'failed' : ($member ? 'added' : 'removed')][] = $name;
		} catch (\Throwable $e) {
			$result['failed'][] = $name;
			$this->logger->warning('Group change failed for person ' . $p->getId() . ', group ' . $gid . ': ' . $e->getMessage());
		}
	}

	private function displayName(string $gid): string {
		return $this->groupManager->get($gid)?->getDisplayName() ?? $gid;
	}

	/** @return string[] */
	private static function gids(mixed $list): array {
		$out = [];
		foreach (is_array($list) ? $list : [] as $gid) {
			if (is_string($gid) && $gid !== '') {
				$out[$gid] = $gid;
			}
		}
		return array_values($out);
	}
}
