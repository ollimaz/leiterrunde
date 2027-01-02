<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Leiterrunde
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Leiterrunde\DAV;

use OCA\Leiterrunde\Service\DateRules;
use OCP\IL10N;
use Sabre\VObject\Component\VCalendar;

/** One day of a date as a calendar entry. Times have no zone, they mean the clock on the wall. */
class IcsBuilder {
	public static function name(array $o): string {
		return 'leiterrunde-' . $o['id'] . '-' . $o['day'] . '.ics';
	}

	public static function build(array $o, string $link, IL10N $l): string {
		$notes = [];
		if ($o['note'] !== null) {
			$notes[] = $o['note'];
		}
		if ($o['description'] !== null) {
			$notes[] = $o['description'];
		}
		if ($o['resource_names'] !== []) {
			$notes[] = $l->t('Booked: %s', [implode(', ', $o['resource_names'])]);
		}
		if ($o['replies'] && $o['invited'] && !$o['cancelled']) {
			$notes[] = match ($o['answer']) {
				'yes' => $l->t('Your answer: yes'),
				'maybe' => $l->t('Your answer: maybe'),
				'no' => $l->t('Your answer: no'),
				default => $l->t('You have not answered yet.'),
			};
		}
		$notes[] = $link;

		$event = [
			'UID' => 'leiterrunde-' . $o['id'] . '-' . $o['day'],
			'SUMMARY' => $o['cancelled'] ? $l->t('Cancelled: %s', [$o['title']]) : $o['title'],
			'DESCRIPTION' => implode("\n\n", $notes),
			'URL' => $link,
			'STATUS' => $o['cancelled'] ? 'CANCELLED' : 'CONFIRMED',
		];
		if ($o['location'] !== null) {
			$event['LOCATION'] = $o['location'];
		}
		$calendar = new VCalendar(['PRODID' => '-//Leiterrunde//Calendar//EN']);
		$v = $calendar->add('VEVENT', $event);
		// always the same, so that an unchanged entry keeps its ETag
		$v->DTSTAMP = '20270101T000000Z';
		$allDay = $o['start_time'] === null;
		[$from, $to] = DateRules::span($o);
		foreach (['DTSTART' => $from, 'DTEND' => $to] as $name => $at) {
			$plain = str_replace(['-', ':'], '', $at);
			$v->add($name, $allDay ? substr($plain, 0, 8) : str_replace(' ', 'T', $plain) . '00', $allDay ? ['VALUE' => 'DATE'] : []);
		}
		return $calendar->serialize();
	}
}
