<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Leiterrunde
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Leiterrunde\Db;

/**
 * @method int getListId()
 * @method void setListId(int $v)
 * @method ?string getSection()
 * @method void setSection(?string $v)
 * @method int getPosition()
 * @method void setPosition(int $v)
 * @method string getTitle()
 * @method void setTitle(string $v)
 * @method ?string getDescription()
 * @method void setDescription(?string $v)
 * @method ?string getEffort()
 * @method void setEffort(?string $v)
 * @method ?int getMinPeople()
 * @method void setMinPeople(?int $v)
 * @method ?int getMaxPeople()
 * @method void setMaxPeople(?int $v)
 * @method int getSelfSignup()
 * @method void setSelfSignup(int $v)
 * @method ?string getTextKey()
 * @method void setTextKey(?string $v)
 * @method ?string getNcGroup()
 * @method void setNcGroup(?string $v)
 * @method ?int getFolderId()
 * @method void setFolderId(?int $v)
 */
class Task extends BaseEntity {
	protected int $listId = 0;
	protected ?string $section = null;
	protected int $position = 0;
	protected string $title = '';
	protected ?string $description = null;
	/** A (a lot), B or C (little) */
	protected ?string $effort = null;
	protected ?int $minPeople = null;
	protected ?int $maxPeople = null;
	protected int $selfSignup = 1;
	/** Placeholder for the names in texts, for example the privacy notice */
	protected ?string $textKey = null;
	/** Nextcloud group of everybody who has the task */
	protected ?string $ncGroup = null;
	protected ?int $folderId = null;

	public function __construct() {
		foreach (['listId', 'position', 'minPeople', 'maxPeople', 'selfSignup', 'folderId'] as $f) {
			$this->addType($f, 'integer');
		}
	}

	/** Names in public texts are never up to the people themselves. */
	public function allowsSelfSignup(): bool {
		return $this->selfSignup === 1 && $this->textKey === null;
	}
}
