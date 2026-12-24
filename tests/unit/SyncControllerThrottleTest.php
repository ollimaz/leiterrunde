<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Leiterrunde
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Leiterrunde\Tests;

use PHPUnit\Framework\TestCase;

class SyncControllerThrottleTest extends TestCase {
	/**
	 * All families share the address of the website, so a signed request must
	 * never be counted. Checks the source, because the unit tests have no OCP.
	 */
	public function testOnlyInvalidSignaturesAreThrottled(): void {
		$source = (string)file_get_contents(__DIR__ . '/../../lib/Controller/Api/SyncController.php');
		$this->assertSame(1, substr_count($source, '#[BruteForceProtection('));
		$this->assertStringContainsString("#[BruteForceProtection(action: 'leiterrunde_sync')]", $source);
		$this->assertSame(1, substr_count($source, '->throttle('));
		$this->assertLessThan(strpos($source, '$payload = json_decode('), strpos($source, '->throttle('), 'throttled before the signature is accepted, never after');
	}
}
