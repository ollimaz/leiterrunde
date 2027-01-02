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

/** @extends QBMapper<DateChange> */
class DateChangeMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'lr_date_changes', DateChange::class);
	}

	/** @return array<int, array<string, DateChange>> date id => day => change */
	public function all(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName());
		$out = [];
		foreach ($this->findEntities($qb) as $c) {
			$out[$c->getDateId()][$c->getDay()] = $c;
		}
		return $out;
	}

	public function deleteByDate(int $dateId, ?string $day = null): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('date_id', $qb->createNamedParameter($dateId, IQueryBuilder::PARAM_INT)));
		if ($day !== null) {
			$qb->andWhere($qb->expr()->eq('day', $qb->createNamedParameter($day)));
		}
		$qb->executeStatement();
	}
}
