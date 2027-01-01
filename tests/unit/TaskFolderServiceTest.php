<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Leiterrunde
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Leiterrunde\Tests\Unit;

use OCA\Leiterrunde\Db\Task;
use OCA\Leiterrunde\Exception\ApiException;
use OCA\Leiterrunde\Service\TaskFolderService;
use PHPUnit\Framework\TestCase;

class TaskFolderServiceTest extends TestCase {
	private function segments(string $path, string $title): array {
		$t = new Task();
		$t->setId(7);
		$t->setTitle($title);
		return TaskFolderService::segments($path, $t);
	}

	public function testFolderIsNamedAfterTheTask(): void {
		$this->assertSame(['Leiterrunde', 'Aufgaben', 'Technik Musik'], $this->segments('/Leiterrunde/Aufgaben/{aufgabe}', ' Technik / Musik. '));
		$this->assertSame(['Team', '7'], $this->segments('/Team/{aufgabe}', '../..'), 'never leaves the folder');
	}

	public function testPathNeedsAFolderAndTheTask(): void {
		$this->assertSame('/Leiterrunde/{aufgabe}', TaskFolderService::validPath(' Leiterrunde//{aufgabe}/ '));
		foreach (['', '/{aufgabe}', '/Leiterrunde', '/Leiterrunde/{jahr}/{aufgabe}', '/Leiterrunde/../{aufgabe}', '/Leiterrunde/a:b/{aufgabe}'] as $bad) {
			try {
				TaskFolderService::validPath($bad);
				$this->fail($bad . ' was accepted');
			} catch (ApiException) {
				$this->addToAssertionCount(1);
			}
		}
	}
}
