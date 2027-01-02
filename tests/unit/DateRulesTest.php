<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Leiterrunde
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Leiterrunde\Tests\Unit;

use OCA\Leiterrunde\Db\DateChange;
use OCA\Leiterrunde\Db\TeamDate;
use OCA\Leiterrunde\Migration\ImportOldDates;
use OCA\Leiterrunde\Service\DateRules;
use PHPUnit\Framework\TestCase;

class DateRulesTest extends TestCase {
	private static function days(string $start, string $freq, string $from, string $to, ?string $until = null): array {
		return DateRules::days($start, $freq, $until, $from, $to);
	}

	public function testTheLastTuesdayOfEachMonth(): void {
		$this->assertSame(['2027-01-26', '2027-02-23', '2027-03-30', '2027-04-27'], self::days('2027-01-26', 'monthly_last', '2027-01-01', '2027-05-01'));
		$this->assertSame(['2027-03-30'], self::days('2027-01-26', 'monthly_last', '2027-02-24', '2027-04-26'));
	}

	public function testWhichDaysOverlap(): void {
		$o = static fn (string $start, ?string $from, ?string $to, ?string $end = null) => ['start' => $start, 'end' => $end ?? $start, 'start_time' => $from, 'end_time' => $to];
		$list = [
			$o('2027-01-26', '19:30', '21:00'),
			$o('2027-01-26', '21:00', '22:00'), // right after the first one
			$o('2027-01-26', '20:45', null), // takes an hour
			$o('2027-01-27', '00:30', '02:00'),
			$o('2027-01-26', '23:00', '01:00', '2027-01-27'), // past midnight
			$o('2027-01-28', null, null, '2027-01-30'),
			$o('2027-01-30', '10:00', '11:00'),
			$o('2027-01-31', '10:00', '11:00'),
		];
		$pairs = array_map(static function (array $p) { sort($p); return implode('-', $p); }, DateRules::pairs($list));
		sort($pairs);
		$this->assertSame(['0-2', '1-2', '3-4', '5-6'], $pairs);
		$slow = [];
		foreach ($list as $i => $a) {
			foreach ($list as $j => $b) {
				if ($i < $j && DateRules::overlap($a, $b)) {
					$slow[] = $i . '-' . $j;
				}
			}
		}
		$this->assertSame($slow, $pairs);
		$this->assertSame([], DateRules::pairs([]));
	}

	public function testWeeksAcrossTheChangeOfTheClock(): void {
		$this->assertSame(['2027-03-22', '2027-03-29', '2027-04-05'], self::days('2027-01-04', 'weekly', '2027-03-16', '2027-04-05'));
		$this->assertSame(['2027-01-18', '2027-02-01'], self::days('2027-01-04', 'biweekly', '2027-01-05', '2027-02-14'));
	}

	public function testOtherRepetitions(): void {
		$this->assertSame(['2027-01-12', '2027-02-09'], self::days('2027-01-12', 'monthly_pos', '2027-01-01', '2027-03-01'));
		$this->assertSame(['2027-01-31', '2027-02-28', '2027-03-31'], self::days('2027-01-31', 'monthly_day', '2027-01-01', '2027-04-01'));
		$this->assertSame(['2028-02-29', '2029-02-28'], self::days('2028-02-29', 'yearly', '2027-01-01', '2029-12-31'));
		$this->assertSame(['2027-01-12'], self::days('2027-01-12', 'once', '2027-01-12', '2027-01-12'));
		$this->assertSame([], self::days('2027-01-12', 'once', '2027-01-13', '2027-02-01'));
		$this->assertSame(['2027-01-05'], self::days('2027-01-05', 'weekly', '2027-01-01', '2028-01-01', '2027-01-11'));
		$this->assertNull(DateRules::day('2027-02-30'));
	}

	private static function date(string $start, ?string $from, ?string $to, ?string $end = null): TeamDate {
		$d = new TeamDate();
		$d->setStartDate($start);
		$d->setStartTime($from);
		$d->setEndTime($to);
		$d->setEndDate($end);
		$d->setLocation('Pfarrheim');
		return $d;
	}

	public function testOverlap(): void {
		$at = static fn (...$a) => DateRules::occurrence(self::date(...$a), $a[0]);
		$evening = $at('2027-01-26', '19:30', '22:00');
		$this->assertTrue(DateRules::overlap($evening, $at('2027-01-26', '21:59', '23:00')));
		$this->assertFalse(DateRules::overlap($evening, $at('2027-01-26', '22:00', '23:00')), 'one after the other is fine');
		$this->assertTrue(DateRules::overlap($evening, $at('2027-01-26', null, null)), 'all day');
		$this->assertTrue(DateRules::overlap($evening, $at('2027-01-25', null, null, '2027-01-27')), 'several days');
		$night = $at('2027-01-26', '20:00', '01:00');
		$this->assertSame('2027-01-27', $night['end']);
		$this->assertTrue(DateRules::overlap($night, $at('2027-01-27', '00:30', '02:00')));
		$this->assertFalse(DateRules::overlap($night, $at('2027-01-27', '01:00', '02:00')));
		$this->assertSame(['2027-01-26 23:30', '2027-01-27 00:30'], DateRules::span($at('2027-01-26', '23:30', null)));
	}

	public function testOneDayCanBeDifferent(): void {
		$c = new DateChange();
		$c->setNewDay('2027-01-27');
		$c->setStartTime('18:00');
		$o = DateRules::occurrence(self::date('2027-01-26', '19:30', '22:00'), '2027-01-26', $c);
		$this->assertSame(['2027-01-26', '2027-01-27', '2027-01-27', '18:00', null, 'Pfarrheim', false, true], [$o['day'], $o['start'], $o['end'], $o['start_time'], $o['end_time'], $o['location'], $o['cancelled'], $o['changed']]);
		$c->setCancelled(1);
		$this->assertTrue(DateRules::occurrence(self::date('2027-01-26', null, null), '2027-01-26', $c)['cancelled']);
	}

	public function testWhoIsInvited(): void {
		$some = ['all' => false, 'roles' => ['vorstand'], 'statuses' => ['nwl'], 'persons' => [7]];
		$this->assertTrue(DateRules::isInvited($some, 7, 'aktiv', []));
		$this->assertTrue(DateRules::isInvited($some, 1, 'nwl', []));
		$this->assertTrue(DateRules::isInvited($some, 1, 'aktiv', ['leiter', 'vorstand']));
		$this->assertFalse(DateRules::isInvited($some, 1, 'aktiv', ['leiter']));
		$this->assertFalse(DateRules::isInvited($some, 7, 'ehemalig', ['vorstand']), 'whoever left the team');
		$this->assertTrue(DateRules::isInvited(['all' => true, 'roles' => [], 'statuses' => [], 'persons' => []], 1, 'aktiv', []));
	}

	public function testOldDatesKeepTheirDaysAndStayHidden(): void {
		$old = ['title' => 'Leiterrunde', 'description' => null, 'location' => 'Pfarrheim', 'start_date' => '2027-01-01', 'start_time' => '19:30', 'end_time' => '', 'freq' => 'monthly_weekday',
			'weekday' => 2, 'month_pos' => -1, 'month_day' => null, 'recur_until' => '2027-12-31', 'audience_roles' => '["leiter"]', 'audience_persons' => '["4"]', 'created_by' => 'olli', 'created_at' => 1, 'updated_at' => 2];
		$d = ImportOldDates::convert($old);
		$this->assertSame(['2027-01-26', 'monthly_last', '2027-12-31', '19:30', null, 1], [$d->getStartDate(), $d->getFreq(), $d->getRepeatUntil(), $d->getStartTime(), $d->getEndTime(), $d->getHidden()]);
		$this->assertSame(['all' => false, 'roles' => ['leiter'], 'statuses' => [], 'persons' => [4]], $d->invited());
		$this->assertSame(['2027-01-12', 'monthly_pos'], [($d = ImportOldDates::convert(['month_pos' => 2] + $old))->getStartDate(), $d->getFreq()]);
		$this->assertSame('2027-01-05', ImportOldDates::convert(['freq' => 'weekly'] + $old)->getStartDate());
		$this->assertSame(['2027-01-15', 'monthly_day'], [($d = ImportOldDates::convert(['freq' => 'monthly_date', 'month_day' => 15] + $old))->getStartDate(), $d->getFreq()]);
		$this->assertNull(ImportOldDates::convert(['freq' => 'once'] + $old)->getRepeatUntil());
	}
}
