<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Leiterrunde
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Leiterrunde\Controller\Api;

use OCA\Leiterrunde\AppInfo\Application;
use OCA\Leiterrunde\Service\CalendarService;
use OCA\Leiterrunde\Service\PermissionService;
use OCA\Leiterrunde\Service\RoleService;
use OCA\Leiterrunde\Service\SettingsService;
use OCP\App\IAppManager;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/** The calendar of the team. CalendarService checks who may see and change what. */
class CalendarController extends ApiController {
	public function __construct(
		IRequest $request,
		LoggerInterface $logger,
		private PermissionService $perm,
		private CalendarService $calendar,
		private SettingsService $settings,
		private IAppManager $apps,
	) {
		parent::__construct(Application::APP_ID, $request, $logger);
	}

	/** @param callable(): mixed $fn */
	private function team(callable $fn): JSONResponse {
		return $this->wrap(function () use ($fn) {
			$this->perm->require('app.access');
			return $fn();
		});
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function index(string $from, string $to): JSONResponse {
		return $this->team(fn () => [
			'entries' => $this->calendar->entries($from, $to, true),
			'resources' => $this->calendar->resources(),
			'calendar_app' => $this->apps->isEnabledForUser('calendar'),
		]);
	}

	/** Who can be invited as a group. */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function options(): JSONResponse {
		return $this->team(function () {
			$this->perm->require('calendar.write');
			return [
				'roles' => RoleService::ROLES,
				'statuses' => array_values(array_filter($this->settings->personStatusDefs(), static fn ($d) => !in_array($d['key'], ['ehemalig', 'inaktiv'], true))),
			];
		});
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function show(int $id, ?string $day = null): JSONResponse {
		return $this->team(fn () => $this->calendar->show($id, $day));
	}

	#[NoAdminRequired]
	public function check(?int $id = null, array $date = [], ?string $day = null, array $change = []): JSONResponse {
		return $this->team(fn () => $this->calendar->check($id, $date, $day, $change));
	}

	#[NoAdminRequired]
	public function create(array $date = [], bool $force = false, bool $notify = false): JSONResponse {
		return $this->team(fn () => $this->calendar->save(null, $date, $force, $notify));
	}

	#[NoAdminRequired]
	public function update(int $id, array $date = [], bool $force = false, bool $notify = false): JSONResponse {
		return $this->team(fn () => $this->calendar->save($id, $date, $force, $notify));
	}

	#[NoAdminRequired]
	public function destroy(int $id): JSONResponse {
		return $this->team(function () use ($id) {
			$this->calendar->delete($id);
			return ['ok' => true];
		});
	}

	#[NoAdminRequired]
	public function change(int $id, string $day, array $change = [], bool $force = false, bool $notify = false): JSONResponse {
		return $this->team(fn () => $this->calendar->change($id, $day, $change, $force, $notify) + ['date' => $this->calendar->show($id, $day)]);
	}

	#[NoAdminRequired]
	public function answer(int $id, string $day, ?string $answer = null, ?string $comment = null, ?int $person_id = null): JSONResponse {
		return $this->team(function () use ($id, $day, $answer, $comment, $person_id) {
			$this->calendar->answer($id, $day, $answer, $comment, $person_id);
			return $this->calendar->show($id, $day);
		});
	}

	#[NoAdminRequired]
	public function remind(int $id, string $day): JSONResponse {
		return $this->team(fn () => $this->calendar->remind($id, $day));
	}

	#[NoAdminRequired]
	public function createResource(): JSONResponse {
		return $this->team(fn () => $this->calendar->saveResource(null, $this->request->getParams()));
	}

	#[NoAdminRequired]
	public function updateResource(int $id): JSONResponse {
		return $this->team(fn () => $this->calendar->saveResource($id, $this->request->getParams()));
	}

	#[NoAdminRequired]
	public function destroyResource(int $id): JSONResponse {
		return $this->team(fn () => $this->calendar->removeResource($id));
	}
}
