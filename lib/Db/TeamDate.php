<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Leiterrunde
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Leiterrunde\Db;

/**
 * A date of the team, once or repeating, or the booking of a room or car.
 *
 * @method string getKind()
 * @method void setKind(string $v)
 * @method string getTitle()
 * @method void setTitle(string $v)
 * @method ?string getDescription()
 * @method void setDescription(?string $v)
 * @method ?string getLocation()
 * @method void setLocation(?string $v)
 * @method string getStartDate()
 * @method void setStartDate(string $v)
 * @method ?string getEndDate()
 * @method void setEndDate(?string $v)
 * @method ?string getStartTime()
 * @method void setStartTime(?string $v)
 * @method ?string getEndTime()
 * @method void setEndTime(?string $v)
 * @method string getFreq()
 * @method void setFreq(string $v)
 * @method ?string getRepeatUntil()
 * @method void setRepeatUntil(?string $v)
 * @method ?string getAudience()
 * @method void setAudience(?string $v)
 * @method int getHidden()
 * @method void setHidden(int $v)
 * @method int getReplies()
 * @method void setReplies(int $v)
 * @method ?string getResources()
 * @method void setResources(?string $v)
 * @method string getCreatedBy()
 * @method void setCreatedBy(string $v)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $v)
 * @method int getUpdatedAt()
 * @method void setUpdatedAt(int $v)
 */
class TeamDate extends BaseEntity {
	protected string $kind = 'meeting';
	protected string $title = '';
	protected ?string $description = null;
	protected ?string $location = null;
	protected string $startDate = '';
	protected ?string $endDate = null;
	protected ?string $startTime = null;
	protected ?string $endTime = null;
	protected string $freq = 'once';
	protected ?string $repeatUntil = null;
	protected ?string $audience = null;
	protected int $hidden = 0;
	protected int $replies = 0;
	protected ?string $resources = null;
	protected string $createdBy = '';
	protected int $createdAt = 0;
	protected int $updatedAt = 0;

	public function __construct() {
		foreach (['hidden', 'replies', 'createdAt', 'updatedAt'] as $p) {
			$this->addType($p, 'integer');
		}
	}

	/** @return array{all: bool, roles: string[], statuses: string[], persons: int[]} */
	public function invited(): array {
		$a = json_decode($this->audience ?? '', true) ?: [];
		return ['all' => (bool)($a['all'] ?? false), 'roles' => $a['roles'] ?? [], 'statuses' => $a['statuses'] ?? [], 'persons' => $a['persons'] ?? []];
	}

	/** @return int[] */
	public function resourceIds(): array {
		return json_decode($this->resources ?? '', true) ?: [];
	}
}
