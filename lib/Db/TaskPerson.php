<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Leiterrunde
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Leiterrunde\Db;

/**
 * @method int getTaskId()
 * @method void setTaskId(int $v)
 * @method int getPersonId()
 * @method void setPersonId(int $v)
 */
class TaskPerson extends BaseEntity {
	protected int $taskId = 0;
	protected int $personId = 0;

	public function __construct() {
		$this->addType('taskId', 'integer');
		$this->addType('personId', 'integer');
	}
}
