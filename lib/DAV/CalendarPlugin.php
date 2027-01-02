<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Leiterrunde
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Leiterrunde\DAV;

use OCA\DAV\CalDAV\Integration\ExternalCalendar;
use OCA\DAV\CalDAV\Integration\ICalendarProvider;
use OCA\Leiterrunde\AppInfo\Application;
use OCA\Leiterrunde\Service\CalendarService;
use OCA\Leiterrunde\Service\NotificationService;
use OCA\Leiterrunde\Service\PermissionService;
use OCP\IConfig;
use OCP\IUserSession;
use OCP\L10N\IFactory;

/**
 * Two read-only calendars for everybody in the team, in the Nextcloud calendar and on phones:
 * "mine" has the dates I am invited to, without those I declined, and my bookings.
 * "team" has the other dates I can see: not invited, or declined. No date is in both, so that
 * nobody sees it twice with both calendars switched on. It is not ticked at first.
 */
class CalendarPlugin implements ICalendarProvider {
	private const CALENDARS = ['mine', 'team'];

	public function __construct(
		private CalendarService $calendar,
		private PermissionService $perm,
		private NotificationService $links,
		private IUserSession $session,
		private IConfig $config,
		private IFactory $l10n,
	) {
	}

	public function getAppId(): string {
		return Application::APP_ID;
	}

	public function fetchAllForCalendarHome(string $principalUri): array {
		return $this->mayUse($principalUri) ? array_map(fn (string $uri) => $this->calendar($principalUri, $uri), self::CALENDARS) : [];
	}

	public function hasCalendarInCalendarHome(string $principalUri, string $calendarUri): bool {
		return in_array($calendarUri, self::CALENDARS, true) && $this->mayUse($principalUri);
	}

	public function getCalendarInCalendarHome(string $principalUri, string $calendarUri): ?ExternalCalendar {
		return $this->hasCalendarInCalendarHome($principalUri, $calendarUri) ? $this->calendar($principalUri, $calendarUri) : null;
	}

	/** Only in your own calendars, and only as a member of the team. */
	private function mayUse(string $principalUri): bool {
		$uid = $this->session->getUser()?->getUID();
		return $uid !== null && $principalUri === 'principals/users/' . $uid && $this->perm->has('app.access', $uid);
	}

	private function calendar(string $principalUri, string $uri): TeamCalendar {
		$l = $this->l10n->get(Application::APP_ID);
		$mine = $uri === 'mine';
		return new TeamCalendar($principalUri, $uri, $this->session->getUser()->getUID(),
			$mine ? $l->t('Leiterrunde: my dates') : $l->t('Leiterrunde: other dates'), $mine ? '#E8590C' : '#6C757D', $mine,
			function () use ($mine, $l): array {
				$out = [];
				foreach ($this->calendar->feed($mine) as $o) {
					$out[IcsBuilder::name($o)] = IcsBuilder::build($o, $this->links->dateLink($o['id'], $o['day']), $l);
				}
				return $out;
			}, $this->config);
	}
}
