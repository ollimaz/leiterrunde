<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Leiterrunde
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Leiterrunde\Migration;

use OCA\Leiterrunde\AppInfo\Application;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;

/**
 * Removes the obsolete certificate-access role and its module capabilities
 * from saved role configuration. Certificate visibility is controlled by
 * training-type access lists instead.
 */
class PruneFzRole implements IRepairStep {
	public function __construct(
		private IAppConfig $appConfig,
	) {
	}

	public function getName(): string {
		return 'Leiterrunde: remove obsolete certificate-access role configuration';
	}

	public function run(IOutput $output): void {
		$roleGroupsRaw = $this->appConfig->getValueString(Application::APP_ID, 'role_groups', '');
		if ($roleGroupsRaw !== '') {
			$roleGroups = json_decode($roleGroupsRaw, true);
			if (is_array($roleGroups) && array_key_exists('fz', $roleGroups)) {
				unset($roleGroups['fz']);
				$this->appConfig->setValueString(Application::APP_ID, 'role_groups', json_encode($roleGroups));
			}
		}

		$roleCapsRaw = $this->appConfig->getValueString(Application::APP_ID, 'role_caps', '');
		if ($roleCapsRaw === '') {
			return;
		}
		$roleCaps = json_decode($roleCapsRaw, true);
		if (!is_array($roleCaps)) {
			return;
		}
		$changed = false;
		foreach (array_keys($roleCaps) as $capId) {
			if (str_starts_with((string)$capId, 'fz.')) {
				unset($roleCaps[$capId]);
				$changed = true;
			}
		}
		foreach ($roleCaps as $capId => $roles) {
			if (!is_array($roles) || !in_array('fz', $roles, true)) {
				continue;
			}
			$roleCaps[$capId] = array_values(array_filter($roles, static fn ($role) => $role !== 'fz'));
			$changed = true;
		}
		if ($changed) {
			$encoded = json_encode($roleCaps);
			if ($encoded !== false) {
				$this->appConfig->setValueString(Application::APP_ID, 'role_caps', $encoded);
			}
		}
	}
}
