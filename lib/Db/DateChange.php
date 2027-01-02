<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Leiterrunde
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Leiterrunde\Db;

/**
 * What is different on one day of a date: cancelled, moved, other time or place.
 *
 * @method int getDateId()
 * @method void setDateId(int $v)
 * @method string getDay()
 * @method void setDay(string $v)
 * @method int getCancelled()
 * @method void setCancelled(int $v)
 * @method ?string getNewDay()
 * @method void setNewDay(?string $v)
 * @method ?string getStartTime()
 * @method void setStartTime(?string $v)
 * @method ?string getEndTime()
 * @method void setEndTime(?string $v)
 * @method ?string getLocation()
 * @method void setLocation(?string $v)
 * @method ?string getNote()
 * @method void setNote(?string $v)
 */
class DateChange extends BaseEntity {
	protected int $dateId = 0;
	protected string $day = '';
	protected int $cancelled = 0;
	protected ?string $newDay = null;
	protected ?string $startTime = null;
	protected ?string $endTime = null;
	protected ?string $location = null;
	protected ?string $note = null;

	public function __construct() {
		$this->addType('dateId', 'integer');
		$this->addType('cancelled', 'integer');
	}
}
