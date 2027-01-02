<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Leiterrunde
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Leiterrunde\Db;

/**
 * @method int getDateId()
 * @method void setDateId(int $v)
 * @method string getDay()
 * @method void setDay(string $v)
 * @method int getPersonId()
 * @method void setPersonId(int $v)
 * @method string getAnswer()
 * @method void setAnswer(string $v)
 * @method ?string getComment()
 * @method void setComment(?string $v)
 * @method int getUpdatedAt()
 * @method void setUpdatedAt(int $v)
 */
class DateAnswer extends BaseEntity {
	protected int $dateId = 0;
	protected string $day = '';
	protected int $personId = 0;
	protected string $answer = '';
	protected ?string $comment = null;
	protected int $updatedAt = 0;

	public function __construct() {
		foreach (['dateId', 'personId', 'updatedAt'] as $p) {
			$this->addType($p, 'integer');
		}
	}
}
