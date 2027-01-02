<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Leiterrunde
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Leiterrunde\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/** @extends QBMapper<DateAnswer> */
class DateAnswerMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'lr_date_answers', DateAnswer::class);
	}

	/** @return array<int, array<string, array<int, DateAnswer>>> date id => day => person id => answer */
	public function all(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName());
		$out = [];
		foreach ($this->findEntities($qb) as $a) {
			$out[$a->getDateId()][$a->getDay()][$a->getPersonId()] = $a;
		}
		return $out;
	}

	public function deleteByPerson(int $personId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('person_id', $qb->createNamedParameter($personId, IQueryBuilder::PARAM_INT)))
			->executeStatement();
	}

	/** @param ?string $since only answers for this day or later @param ?string $day only answers for this day */
	public function deleteByDate(int $dateId, ?string $since = null, ?string $day = null): int {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('date_id', $qb->createNamedParameter($dateId, IQueryBuilder::PARAM_INT)));
		if ($since !== null) {
			$qb->andWhere($qb->expr()->gte('day', $qb->createNamedParameter($since)));
		}
		if ($day !== null) {
			$qb->andWhere($qb->expr()->eq('day', $qb->createNamedParameter($day)));
		}
		return $qb->executeStatement();
	}
}
