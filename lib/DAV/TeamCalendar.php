<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Leiterrunde
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Leiterrunde\DAV;

use OCA\DAV\CalDAV\Integration\ExternalCalendar;
use OCA\DAV\CalDAV\Plugin;
use OCA\Leiterrunde\AppInfo\Application;
use OCP\IConfig;
use Sabre\CalDAV\CalendarQueryValidator;
use Sabre\CalDAV\Xml\Property\SupportedCalendarComponentSet;
use Sabre\DAV\Exception\Forbidden;
use Sabre\DAV\Exception\NotFound;
use Sabre\DAV\PropPatch;
use Sabre\VObject\Reader;

/** A calendar in Nextcloud that always shows what the app has. Nothing is copied, so nothing gets out of step. */
class TeamCalendar extends ExternalCalendar {
	private const ENABLED = '{http://owncloud.org/ns}calendar-enabled';
	private const COLOR = '{http://apple.com/ns/ical/}calendar-color';

	/** @var array<string, CalendarObject>|null */
	private ?array $objects = null;

	/** @param \Closure(): array<string, string> $load file name => iCalendar text */
	public function __construct(
		private string $principalUri,
		private string $uri,
		private string $uid,
		private string $title,
		private string $color,
		private bool $shownAtFirst,
		private \Closure $load,
		private IConfig $config,
	) {
		parent::__construct(Application::APP_ID, $uri);
	}

	/** @return array<string, CalendarObject> */
	private function objects(): array {
		if ($this->objects === null) {
			$this->objects = [];
			foreach (($this->load)() as $name => $data) {
				$this->objects[$name] = new CalendarObject($this, $name, $data);
			}
		}
		return $this->objects;
	}

	public function getChildren() {
		return array_values($this->objects());
	}

	public function getChild($name) {
		return $this->objects()[$name] ?? throw new NotFound('Not found');
	}

	public function childExists($name) {
		return isset($this->objects()[$name]);
	}

	public function calendarQuery(array $filters) {
		$validator = new CalendarQueryValidator();
		$out = [];
		foreach ($this->objects() as $name => $object) {
			$v = Reader::read($object->get());
			if ($validator->validate($v, $filters)) {
				$out[] = $name;
			}
			$v->destroy();
		}
		return $out;
	}

	public function getOwner() {
		return $this->principalUri;
	}

	public function getGroup() {
		return null;
	}

	public function getACL() {
		// write-properties lets people tick the calendar on and off and choose a color
		return array_map(fn (string $privilege) => ['privilege' => $privilege, 'principal' => $this->principalUri, 'protected' => true], ['{DAV:}read', '{DAV:}write-properties']);
	}

	public function setACL(array $acl) {
		throw new Forbidden('This calendar is read-only');
	}

	public function getSupportedPrivilegeSet() {
		return null;
	}

	public function createFile($name, $data = null) {
		throw new Forbidden('This calendar is read-only');
	}

	public function delete() {
		throw new Forbidden('This calendar is read-only');
	}

	public function getLastModified() {
		return null;
	}

	private function key(string $property): string {
		return 'calendar_' . $this->uri . ($property === self::COLOR ? '_color' : '_enabled');
	}

	public function propPatch(PropPatch $propPatch) {
		$propPatch->handle([self::ENABLED, self::COLOR], function (array $values) {
			$color = $values[self::COLOR] ?? null;
			if ($color !== null && !preg_match('/^#[0-9a-f]{6}([0-9a-f]{2})?$/iD', (string)$color)) {
				return false;
			}
			foreach ($values as $property => $value) {
				$this->config->setUserValue($this->uid, Application::APP_ID, $this->key($property), (string)$value);
			}
			return true;
		});
	}

	public function getProperties($properties) {
		$saved = fn (string $property, string $default) => $this->config->getUserValue($this->uid, Application::APP_ID, $this->key($property), $default);
		$out = [
			'{DAV:}displayname' => $this->title,
			self::COLOR => $saved(self::COLOR, $this->color),
			self::ENABLED => $saved(self::ENABLED, $this->shownAtFirst ? '1' : '0'),
			'{' . Plugin::NS_CALDAV . '}supported-calendar-component-set' => new SupportedCalendarComponentSet(['VEVENT']),
		];
		// Phones ask for this first and only load the entries when it has changed.
		if (in_array('{http://calendarserver.org/ns/}getctag', $properties, true)) {
			$out['{http://calendarserver.org/ns/}getctag'] = hash('sha256', implode('', array_map(static fn (CalendarObject $o) => $o->getETag(), $this->getChildren())));
		}
		return $out;
	}
}
