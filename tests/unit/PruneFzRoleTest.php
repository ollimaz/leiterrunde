<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Leiterrunde
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Leiterrunde\Tests\Unit;

use OCA\Leiterrunde\Migration\PruneFzRole;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

class PruneFzRoleTest extends TestCase {
	public function testPrunesLegacyFzRoleConfiguration(): void {
		$values = [
			'role_groups' => json_encode(['leiter' => ['leiterrunde_leiter'], 'fz' => ['leiterrunde_fz']]),
			'role_caps' => json_encode([
				'persons.read' => ['leiter', 'fz'],
				'fz.read' => ['fz'],
				'fz.write' => ['fz'],
			]),
		];
		$written = [];
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(static fn ($app, $key, $default = '') => $values[$key] ?? $default);
		$config->method('setValueString')->willReturnCallback(static function ($app, $key, $value) use (&$written) {
			$written[$key] = $value;
		});

		(new PruneFzRole($config))->run($this->createMock(IOutput::class));

		$roleGroups = json_decode($written['role_groups'], true);
		$this->assertArrayNotHasKey('fz', $roleGroups);
		$this->assertSame(['leiterrunde_leiter'], $roleGroups['leiter']);
		$roleCaps = json_decode($written['role_caps'], true);
		$this->assertArrayNotHasKey('fz.read', $roleCaps);
		$this->assertArrayNotHasKey('fz.write', $roleCaps);
		$this->assertSame(['leiter'], $roleCaps['persons.read']);
	}
}
