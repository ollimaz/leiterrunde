<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Leiterrunde
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Leiterrunde\Db;

/**
 * A room, a car or something else that only one group can use at a time.
 *
 * @method string getName()
 * @method void setName(string $v)
 * @method string getKind()
 * @method void setKind(string $v)
 * @method ?string getInfo()
 * @method void setInfo(?string $v)
 * @method int getArchived()
 * @method void setArchived(int $v)
 */
class Resource extends BaseEntity {
	protected string $name = '';
	protected string $kind = 'room';
	protected ?string $info = null;
	protected int $archived = 0;

	public function __construct() {
		$this->addType('archived', 'integer');
	}
}
