<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Leiterrunde
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Leiterrunde\Service;

use OCA\Leiterrunde\AppInfo\Application;
use OCA\Leiterrunde\Db\Person;
use OCA\Leiterrunde\Exception\ApiException;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;

/**
 * Nextcloud groups that follow the person status: {statusKey: {add: [gid,...], remove: [gid,...]}}.
 *
 * Rules run when a status is set or changed, or when an account is linked, never on an
 * unrelated edit, so groups changed by hand stay as they are. Only the explicitly linked account is
 * touched. The email fallback used elsewhere is not enough here: users can change their own address.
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
	) {
	}

	/** @return array<string, array{add: string[], remove: string[]}> rules of existing statuses */
	public function rules(): array {
		$raw = json_decode($this->appConfig->getValueString(Application::APP_ID, self::KEY, ''), true);
		$out = [];
		foreach ($this->settings->personStatuses() as $status) {
			$rule = is_array($raw) ? ($raw[$status] ?? null) : null;
			if (!is_array($rule)) {
				continue;
			}
			$add = self::gids($rule['add'] ?? []);
			$remove = self::gids($rule['remove'] ?? []);
			if ($add !== [] || $remove !== []) {
				$out[$status] = ['add' => $add, 'remove' => $remove];
			}
		}
		return $out;
	}

	/** Rules with display names, for people who may change a status. */
	public function rulesForDisplay(): array {
		return array_map(fn (array $rule) => [
			'add' => array_map($this->displayName(...), $rule['add']),
			'remove' => array_map($this->displayName(...), $rule['remove']),
		], $this->rules());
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
		foreach ($rules as $status => $rule) {
			$status = (string)$status;
			if (!in_array($status, $statuses, true)) {
				throw new ApiException('Invalid status: %s', 422, [$status]);
			}
			if (!is_array($rule) || !is_array($rule['add'] ?? []) || !is_array($rule['remove'] ?? [])) {
				throw new ApiException('Invalid group rules', 422);
			}
			$add = self::gids($rule['add'] ?? []);
			$remove = self::gids($rule['remove'] ?? []);
			$both = array_values(array_intersect($add, $remove));
			if ($both !== []) {
				throw new ApiException('A status cannot add and remove the same group: %s', 422, [$both[0]]);
			}
			$known = array_merge($current[$status]['add'] ?? [], $current[$status]['remove'] ?? []);
			foreach ([...$add, ...$remove] as $gid) {
				if (in_array($gid, self::PROTECTED_GROUPS, true)) {
					throw new ApiException('This group cannot be changed by a status: %s', 422, [$gid]);
				}
				// a group deleted in the meantime must not block saving the other rules
				if (!in_array($gid, $known, true) && !$this->groupManager->groupExists($gid)) {
					throw new ApiException('Group does not exist: %s', 422, [$gid]);
				}
			}
			if (count($add) + count($remove) > self::MAX_GROUPS) {
				throw new ApiException('Too many groups', 422);
			}
			if ($add !== [] || $remove !== []) {
				$out[$status] = ['add' => $add, 'remove' => $remove];
			}
		}
		$this->appConfig->setValueString(Application::APP_ID, self::KEY, json_encode((object)$out, JSON_THROW_ON_ERROR));
	}

	/**
	 * Apply the rule of the person's status if the status or the linked account changed.
	 * Never throws: the person is already saved, problems are reported in the result.
	 *
	 * @param ?array $before serialized person before the change, null for a new person
	 * @return array{added: string[], removed: string[], failed: string[], no_account: bool} group display names
	 */
	public function personChanged(?array $before, Person $p): array {
		$result = ['added' => [], 'removed' => [], 'failed' => [], 'no_account' => false];
		if ($before !== null
			&& ($before['status'] ?? null) === $p->getStatus()
			&& ($before['nc_user_id'] ?? null) === $p->getNcUserId()) {
			return $result;
		}
		$rule = $this->rules()[$p->getStatus()] ?? null;
		if ($rule === null) {
			return $result;
		}
		$user = $p->getNcUserId() !== null ? $this->userManager->get($p->getNcUserId()) : null;
		if ($user === null) {
			$result['no_account'] = true;
			return $result;
		}
		foreach (['add' => 'added', 'remove' => 'removed'] as $action => $done) {
			foreach ($rule[$action] as $gid) {
				if (in_array($gid, self::PROTECTED_GROUPS, true)) {
					continue;
				}
				$name = $gid;
				try {
					$name = $this->displayName($gid);
					$group = $this->groupManager->get($gid);
					if ($group === null) {
						// nothing to remove from a deleted group
						if ($action === 'add') {
							$result['failed'][] = $name;
						}
						continue;
					}
					if ($group->inGroup($user) === ($action === 'add')) {
						continue;
					}
					if (!($action === 'add' ? $group->canAddUser() : $group->canRemoveUser())) {
						$result['failed'][] = $name;
						continue;
					}
					$action === 'add' ? $group->addUser($user) : $group->removeUser($user);
					// backends and other apps can refuse the change without an error
					$result[$group->inGroup($user) === ($action === 'add') ? $done : 'failed'][] = $name;
				} catch (\Throwable $e) {
					$result['failed'][] = $name;
					$this->logger->warning('Group change by status failed for person ' . $p->getId() . ', group ' . $gid . ': ' . $e->getMessage());
				}
			}
		}
		try {
			$changes = array_filter([
				'groups_added' => implode(', ', $result['added']),
				'groups_removed' => implode(', ', $result['removed']),
			], static fn (string $v) => $v !== '');
			$this->audit->diff('person', $p->getId(), null, $changes);
		} catch (\Throwable $e) {
			$this->logger->warning('Change log of group changes failed for person ' . $p->getId() . ': ' . $e->getMessage());
		}
		return $result;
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
