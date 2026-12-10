<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Leiterrunde
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Leiterrunde\Tests\Unit;

use OCA\Leiterrunde\Db\AuditEntry;
use OCA\Leiterrunde\Db\AuditMapper;
use OCA\Leiterrunde\Service\AuditService;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

class AuditServiceTest extends TestCase {
	public function testArrayChangesAreStoredAsJsonInsteadOfCollapsingToArray(): void {
		$mapper = $this->createMock(AuditMapper::class);
		$mapper->expects($this->once())->method('insert')
			->with($this->callback(static function (AuditEntry $entry): bool {
				return $entry->getField() === 'approver_users'
					&& $entry->getOldValue() === '[]'
					&& $entry->getNewValue() === '["alice"]';
			}));
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);

		(new AuditService($mapper, $session))->diff(
			'training_type',
			7,
			['approver_users' => []],
			['approver_users' => ['alice']],
		);
	}

	public function testEqualArraysDoNotProduceAuditNoise(): void {
		$mapper = $this->createMock(AuditMapper::class);
		$mapper->expects($this->never())->method('insert');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);

		(new AuditService($mapper, $session))->diff(
			'training_type',
			7,
			['approver_users' => ['alice']],
			['approver_users' => ['alice']],
		);
	}
}
