<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Leiterrunde
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Leiterrunde\Service;

use OCA\Leiterrunde\Db\DateChange;
use OCA\Leiterrunde\Db\TeamDate;

/**
 * Days and times of a date. Days are "2027-01-26", times "19:30", both as on the
 * clock on the wall, so they never depend on a time zone.
 */
class DateRules {
	/** The day in the week or month always follows from the first day. */
	public const FREQS = ['once', 'weekly', 'biweekly', 'monthly_day', 'monthly_pos', 'monthly_last', 'yearly'];

	public static function day(mixed $v): ?\DateTimeImmutable {
		$d = is_string($v) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $v, new \DateTimeZone('UTC')) : false;
		return $d !== false && $d->format('Y-m-d') === $v ? $d : null;
	}

	public static function plus(string $day, int $days): string {
		return self::day($day)->modify(($days < 0 ? '' : '+') . $days . ' days')->format('Y-m-d');
	}

	/** @return string[] the days from $from to $to on which the date starts */
	public static function days(string $start, string $freq, ?string $until, string $from, string $to): array {
		$first = self::day($start);
		if ($first === null) {
			return [];
		}
		$from = max($from, $start);
		$to = $until === null ? $to : min($to, $until);
		if ($from > $to) {
			return [];
		}
		if ($freq === 'once') {
			return $from === $start ? [$start] : [];
		}
		$out = [];
		if ($freq === 'weekly' || $freq === 'biweekly') {
			$step = $freq === 'weekly' ? 7 : 14;
			$gone = intdiv((int)$first->diff(self::day($from))->days + $step - 1, $step);
			for ($d = self::plus($start, $gone * $step); $d <= $to; $d = self::plus($d, $step)) {
				$out[] = $d;
			}
			return $out;
		}
		$month = self::day(substr($from, 0, 7) . '-01');
		for (; $month->format('Y-m-d') <= $to; $month = $month->modify('+1 month')) {
			if ($freq === 'yearly' && $month->format('m') !== $first->format('m')) {
				continue;
			}
			$d = self::inMonth($first, $freq, $month);
			if ($d !== null && $d >= $from && $d <= $to) {
				$out[] = $d;
			}
		}
		return $out;
	}

	private static function inMonth(\DateTimeImmutable $first, string $freq, \DateTimeImmutable $month): ?string {
		$length = (int)$month->format('t');
		$day = (int)$first->format('j');
		if ($freq === 'monthly_pos' || $freq === 'monthly_last') {
			$offset = ((int)$first->format('N') - (int)$month->format('N') + 7) % 7;
			$day = $freq === 'monthly_last'
				? $offset + 1 + 7 * intdiv($length - $offset - 1, 7)
				: $offset + 1 + 7 * intdiv($day - 1, 7);
			return $day <= $length ? $month->format('Y-m-') . sprintf('%02d', $day) : null;
		}
		return $month->format('Y-m-') . sprintf('%02d', min($day, $length));
	}

	/**
	 * One day of a date, with the changes for that day.
	 * @return array{day: string, start: string, end: string, start_time: ?string, end_time: ?string, location: ?string, cancelled: bool, changed: bool, note: ?string}
	 */
	public static function occurrence(TeamDate $d, string $day, ?DateChange $c = null): array {
		$start = $c?->getNewDay() ?? $day;
		$from = $c?->getStartTime() ?? $d->getStartTime();
		$to = $c?->getStartTime() !== null ? $c->getEndTime() : $d->getEndTime();
		$length = $d->getEndDate() === null ? 0 : (int)self::day($d->getStartDate())->diff(self::day($d->getEndDate()))->days;
		// "19:00 to 01:00" ends on the next day
		if ($length === 0 && $from !== null && $to !== null && $to <= $from) {
			$length = 1;
		}
		return [
			'day' => $day, 'start' => $start, 'end' => self::plus($start, $length),
			'start_time' => $from, 'end_time' => $to,
			'location' => $c?->getLocation() ?? $d->getLocation(),
			'cancelled' => $c?->getCancelled() === 1,
			'changed' => $c !== null && $c->getCancelled() !== 1,
			'note' => $c?->getNote(),
		];
	}

	/** Start and end to compare, the end not included. Without an end time a date takes one hour. @return array{string, string} */
	public static function span(array $o): array {
		if ($o['start_time'] === null) {
			return [$o['start'] . ' 00:00', self::plus($o['end'], 1) . ' 00:00'];
		}
		$from = $o['start'] . ' ' . $o['start_time'];
		return [$from, $o['end_time'] !== null ? $o['end'] . ' ' . $o['end_time']
			: ($o['end'] > $o['start'] ? self::plus($o['end'], 1) . ' 00:00' : (new \DateTimeImmutable($from, new \DateTimeZone('UTC')))->modify('+1 hour')->format('Y-m-d H:i'))];
	}

	public static function overlap(array $a, array $b): bool {
		[$from, $to] = self::span($a);
		[$from2, $to2] = self::span($b);
		return $from < $to2 && $from2 < $to;
	}

	/**
	 * Which of these days overlap. Much faster than comparing each with each other.
	 * @param array<string, mixed>[] $list as from occurrence() @return array{int, int}[] pairs of keys
	 */
	public static function pairs(array $list): array {
		$spans = array_map(self::span(...), $list);
		asort($spans);
		$out = $open = [];
		foreach ($spans as $i => [$from]) {
			$open = array_filter($open, static fn (string $to) => $to > $from);
			foreach ($open as $j => $to) {
				$out[] = [$j, $i];
			}
			$open[$i] = $spans[$i][1];
		}
		return $out;
	}

	/** @param array{all: bool, roles: string[], statuses: string[], persons: int[]} $audience @param string[] $roles */
	public static function isInvited(array $audience, int $personId, string $status, array $roles): bool {
		if (in_array($status, ['ehemalig', 'inaktiv'], true)) {
			return false;
		}
		return $audience['all'] || in_array($personId, $audience['persons'], true)
			|| in_array($status, $audience['statuses'], true) || array_intersect($roles, $audience['roles']) !== [];
	}
}
