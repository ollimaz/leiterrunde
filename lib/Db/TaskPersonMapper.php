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

/** @extends QBMapper<TaskPerson> */
class TaskPersonMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'lr_task_people', TaskPerson::class);
	}

	/** @return array<int, int[]> task id => person ids, in the order they were added */
	public function peopleByList(int $listId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('p.task_id', 'p.person_id')->from($this->getTableName(), 'p')
			->innerJoin('p', 'lr_tasks', 't', $qb->expr()->eq('t.id', 'p.task_id'))
			->where($qb->expr()->eq('t.list_id', $qb->createNamedParameter($listId, IQueryBuilder::PARAM_INT)))
			->orderBy('p.id', 'ASC');
		$res = $qb->executeQuery();
		$out = [];
		while ($row = $res->fetch()) {
			$out[(int)$row['task_id']][] = (int)$row['person_id'];
		}
		$res->closeCursor();
		return $out;
	}

	/** @return string[] groups of the tasks a person has in a list */
	public function groupsOf(int $personId, int $listId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->selectDistinct('t.nc_group')->from($this->getTableName(), 'p')
			->innerJoin('p', 'lr_tasks', 't', $qb->expr()->eq('t.id', 'p.task_id'))
			->where($qb->expr()->eq('t.list_id', $qb->createNamedParameter($listId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('p.person_id', $qb->createNamedParameter($personId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->isNotNull('t.nc_group'));
		$res = $qb->executeQuery();
		$out = [];
		while ($row = $res->fetch()) {
			$out[] = (string)$row['nc_group'];
		}
		$res->closeCursor();
		return $out;
	}

	/** @return int[] */
	public function peopleOf(int $taskId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('task_id', $qb->createNamedParameter($taskId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'ASC');
		return array_map(static fn (TaskPerson $p) => $p->getPersonId(), $this->findEntities($qb));
	}

	public function add(int $taskId, int $personId): void {
		$p = new TaskPerson();
		$p->setTaskId($taskId);
		$p->setPersonId($personId);
		$this->insert($p);
	}

	public function remove(int $taskId, int $personId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('task_id', $qb->createNamedParameter($taskId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('person_id', $qb->createNamedParameter($personId, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}

	public function removeTask(int $taskId): void {
		$this->removeBy('task_id', $taskId);
	}

	public function removePerson(int $personId): void {
		$this->removeBy('person_id', $personId);
	}

	private function removeBy(string $column, int $id): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq($column, $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}
}
