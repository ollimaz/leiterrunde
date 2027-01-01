<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Leiterrunde
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Leiterrunde\Db;

/**
 * @method string getTitle()
 * @method void setTitle(string $v)
 * @method int getSignup()
 * @method void setSignup(int $v)
 * @method ?string getSections()
 * @method void setSections(?string $v)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $v)
 */
class TaskList extends BaseEntity {
	protected string $title = '';
	/** 1 = everybody may put themselves down for a task */
	protected int $signup = 0;
	/** JSON list of {id, label} */
	protected ?string $sections = null;
	protected int $createdAt = 0;

	public function __construct() {
		$this->addType('signup', 'integer');
		$this->addType('createdAt', 'integer');
	}

	/** @return list<array{id: string, label: string}> */
	public function sectionDefs(): array {
		$s = json_decode((string)$this->sections, true);
		return is_array($s) ? $s : [];
	}
}
