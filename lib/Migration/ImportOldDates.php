<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Leiterrunde
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Leiterrunde\Migration;

use OCA\Leiterrunde\AppInfo\Application;
use OCA\Leiterrunde\Db\TeamDate;
use OCA\Leiterrunde\Db\TeamDateMapper;
use OCA\Leiterrunde\Service\DateRules;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;

/**
 * Dates used to be part of the events app. Takes them over once each, the old
 * table stays as it is. Also runs when the events app is updated.
 */
class ImportOldDates implements IRepairStep {
	private const LAST = 'old_dates_imported';

	public function __construct(
		private IDBConnection $db,
		private IAppConfig $config,
		private TeamDateMapper $dates,
	) {
	}

	public function getName(): string {
		return 'Take over the dates from the events app';
	}

	public function run(IOutput $output): void {
		if (!$this->db->tableExists('lr_termine')) {
			return;
		}
		$last = (int)$this->config->getValueString(Application::APP_ID, self::LAST, '0');
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from('lr_termine')->where($qb->expr()->gt('id', $qb->createNamedParameter($last, IQueryBuilder::PARAM_INT)))->orderBy('id', 'ASC');
		$res = $qb->executeQuery();
		$rows = $res->fetchAll();
		$res->closeCursor();
		foreach ($rows as $row) {
			$this->dates->insert(self::convert($row));
			$this->config->setValueString(Application::APP_ID, self::LAST, (string)$row['id']);
		}
	}

	public static function convert(array $r): TeamDate {
		$text = static fn (string $k): ?string => ($r[$k] ?? null) === null || $r[$k] === '' ? null : (string)$r[$k];
		$freq = match ($r['freq']) {
			'weekly' => 'weekly',
			'monthly_date' => 'monthly_day',
			'monthly_weekday' => (int)$r['month_pos'] === -1 ? 'monthly_last' : 'monthly_pos',
			default => 'once',
		};
		$d = new TeamDate();
		$d->setKind('meeting');
		$d->setTitle(mb_substr((string)$r['title'], 0, 200));
		$d->setDescription($text('description'));
		$d->setLocation($text('location'));
		$d->setStartDate(self::firstDay(substr((string)$r['start_date'], 0, 10), $freq, $r));
		$d->setStartTime($text('start_time'));
		$d->setEndTime($text('start_time') === null ? null : $text('end_time'));
		$d->setFreq($freq);
		$until = $text('recur_until');
		$d->setRepeatUntil($freq === 'once' || $until === null ? null : max(substr($until, 0, 10), $d->getStartDate()));
		// It was only visible to those it was for, and to editors. It stays like that.
		$d->setAudience(json_encode([
			'all' => false,
			'roles' => json_decode($text('audience_roles') ?? '', true) ?: [],
			'statuses' => [],
			'persons' => array_map('intval', json_decode($text('audience_persons') ?? '', true) ?: []),
		]));
		$d->setHidden(1);
		$d->setReplies(0);
		$d->setResources('[]');
		$d->setCreatedBy((string)$r['created_by']);
		$d->setCreatedAt((int)$r['created_at']);
		$d->setUpdatedAt((int)$r['updated_at']);
		return $d;
	}

	/** The old form had the weekday next to the first day, now it follows from the first day. */
	private static function firstDay(string $start, string $freq, array $r): string {
		$weekday = (int)($r['weekday'] ?? 0);
		for ($i = 0; $i < 400; $i++) {
			$day = DateRules::plus($start, $i);
			$d = DateRules::day($day);
			$n = (int)$d->format('j');
			$fits = match ($freq) {
				'weekly' => (int)$d->format('N') === $weekday,
				'monthly_day' => $n === (int)$r['month_day'],
				'monthly_last' => (int)$d->format('N') === $weekday && $n + 7 > (int)$d->format('t'),
				'monthly_pos' => (int)$d->format('N') === $weekday && intdiv($n - 1, 7) + 1 === (int)$r['month_pos'],
				default => true,
			};
			if ($fits) {
				return $day;
			}
		}
		return $start;
	}
}
