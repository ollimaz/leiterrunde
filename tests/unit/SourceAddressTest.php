<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Leiterrunde
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Leiterrunde\Tests\Unit;

use OCA\Leiterrunde\Service\Sync\SourceAddress;
use PHPUnit\Framework\TestCase;

class SourceAddressTest extends TestCase {
	public function testAddressesAndNetworks(): void {
		$list = "203.0.113.7\n198.51.100.128/25, 2001:db8:1::/48";
		foreach (['203.0.113.7', '::ffff:203.0.113.7', '198.51.100.200', '2001:db8:1:ffff::1'] as $ip) {
			$this->assertTrue(SourceAddress::allowed($ip, $list), $ip);
		}
		foreach (['203.0.113.8', '198.51.100.127', '2001:db8:2::1', '', 'x'] as $ip) {
			$this->assertFalse(SourceAddress::allowed($ip, $list), $ip);
		}
	}

	public function testEmptyListIsNoLimitAndABrokenOneLetsNobodyIn(): void {
		$this->assertTrue(SourceAddress::allowed('203.0.113.7', " \n"));
		$this->assertFalse(SourceAddress::allowed('203.0.113.7', '203.0.113.7 300.1.1.1'));
		$this->assertSame([], SourceAddress::parse(''));
		foreach (['300.1.1.1', '203.0.113.7/33', '203.0.113.7/0', '2001:db8::/129', 'example.org', '10.0.0.0/'] as $bad) {
			$this->assertNull(SourceAddress::parse($bad), $bad);
		}
	}
}
