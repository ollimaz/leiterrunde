<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Leiterrunde
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Leiterrunde\Service\Sync;

/** Optional list of addresses the website may call from, on top of the signature. IPv4, IPv6 and networks (CIDR). */
class SourceAddress {
	/** @return ?list<string> null if an entry is no address */
	public static function parse(string $list): ?array {
		$entries = preg_split('/[\s,;]+/', $list, -1, PREG_SPLIT_NO_EMPTY) ?: [];
		foreach ($entries as $entry) {
			if (self::range($entry) === null) {
				return null;
			}
		}
		return array_values(array_unique($entries));
	}

	/** An empty list means no limit. A broken one lets nobody in. */
	public static function allowed(string $ip, string $list): bool {
		if (trim($list) === '') {
			return true;
		}
		$bin = self::binary($ip);
		foreach ($bin === null ? [] : (self::parse($list) ?? []) as $entry) {
			[$net, $bits] = self::range($entry);
			if (strlen($net) !== strlen($bin)) {
				continue;
			}
			$bytes = intdiv($bits, 8);
			$mask = 0xff & (0xff << (8 - $bits % 8));
			if (substr($bin, 0, $bytes) === substr($net, 0, $bytes)
				&& ($bits % 8 === 0 || (ord($bin[$bytes]) & $mask) === (ord($net[$bytes]) & $mask))) {
				return true;
			}
		}
		return false;
	}

	/** @return ?array{string, int} */
	private static function range(string $entry): ?array {
		[$ip, $bits] = explode('/', $entry, 2) + [1 => null];
		$bin = self::binary($ip);
		if ($bin === null) {
			return null;
		}
		$max = 8 * strlen($bin);
		if ($bits === null) {
			return [$bin, $max];
		}
		return ctype_digit($bits) && strlen($bits) <= 3 && (int)$bits >= 1 && (int)$bits <= $max ? [$bin, (int)$bits] : null;
	}

	private static function binary(string $ip): ?string {
		if (preg_match('/^::ffff:(\d+\.\d+\.\d+\.\d+)$/iD', $ip, $m)) {
			$ip = $m[1];
		}
		return filter_var($ip, FILTER_VALIDATE_IP) === false ? null : (string)inet_pton($ip);
	}
}
