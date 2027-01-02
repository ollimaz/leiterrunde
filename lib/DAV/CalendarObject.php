<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Leiterrunde
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Leiterrunde\DAV;

use Sabre\CalDAV\ICalendarObject;
use Sabre\DAV\Exception\Forbidden;
use Sabre\DAVACL\IACL;

/** A read-only entry. */
class CalendarObject implements ICalendarObject, IACL {
	public function __construct(
		private TeamCalendar $calendar,
		private string $name,
		private string $data,
	) {
	}

	public function getName() {
		return $this->name;
	}

	public function get() {
		return $this->data;
	}

	public function getETag() {
		return '"' . hash('sha256', $this->data) . '"';
	}

	public function getSize() {
		return strlen($this->data);
	}

	public function getContentType() {
		return 'text/calendar; charset=utf-8';
	}

	public function getLastModified() {
		return null;
	}

	public function getOwner() {
		return $this->calendar->getOwner();
	}

	public function getGroup() {
		return null;
	}

	public function getACL() {
		return $this->calendar->getACL();
	}

	public function setACL(array $acl) {
		throw new Forbidden('This calendar is read-only');
	}

	public function getSupportedPrivilegeSet() {
		return null;
	}

	public function put($data) {
		throw new Forbidden('This calendar is read-only');
	}

	public function delete() {
		throw new Forbidden('This calendar is read-only');
	}

	public function setName($name) {
		throw new Forbidden('This calendar is read-only');
	}
}
