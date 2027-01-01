<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Leiterrunde
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Leiterrunde\Controller\Api;

use OCA\Leiterrunde\AppInfo\Application;
use OCA\Leiterrunde\Event\TaskNamesEvent;
use OCA\Leiterrunde\Exception\ForbiddenException;
use OCA\Leiterrunde\Service\PermissionService;
use OCA\Leiterrunde\Service\StatusGroupService;
use OCA\Leiterrunde\Service\TaskFolderService;
use OCA\Leiterrunde\Service\TaskGroupService;
use OCA\Leiterrunde\Service\TaskService;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/** Task lists. Everybody in the team sees them, "tasks.manage" changes them. */
class TasksController extends ApiController {
	public function __construct(
		IRequest $request,
		LoggerInterface $logger,
		private PermissionService $perm,
		private TaskService $tasks,
		private TaskGroupService $groups,
		private TaskFolderService $folders,
		private StatusGroupService $statusGroups,
		private IEventDispatcher $dispatcher,
	) {
		parent::__construct(Application::APP_ID, $request, $logger);
	}

	/** Change a list, keep the Nextcloud groups in line and show the list again. @param callable(): int $change returns the id of the list */
	private function change(callable $change): array {
		[$list, $groups] = $this->groups->around($change);
		$this->dispatcher->dispatchTyped(new TaskNamesEvent());
		return $this->tasks->show($list) + ['group_changes' => $groups];
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function index(): JSONResponse {
		return $this->wrap(function () {
			$this->perm->require('app.access');
			return $this->tasks->lists();
		});
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function show(int $id): JSONResponse {
		return $this->wrap(function () use ($id) {
			$this->perm->require('app.access');
			return $this->tasks->show($id);
		});
	}

	#[NoAdminRequired]
	public function create(string $title = '', ?int $copy_from = null, bool $with_people = false): JSONResponse {
		return $this->wrap(function () use ($title, $copy_from, $with_people) {
			$this->perm->require('tasks.manage');
			$id = $this->groups->around(fn () => $this->tasks->createList($title, $copy_from, $with_people)->getId())[0];
			$this->dispatcher->dispatchTyped(new TaskNamesEvent());
			return ['id' => $id];
		});
	}

	#[NoAdminRequired]
	public function import(string $title = '', array $rows = []): JSONResponse {
		return $this->wrap(function () use ($title, $rows) {
			$this->perm->require('tasks.manage');
			$result = $this->tasks->import($title, $rows);
			$this->dispatcher->dispatchTyped(new TaskNamesEvent());
			return $result;
		});
	}

	#[NoAdminRequired]
	public function update(int $id, ?string $title = null, ?bool $signup = null, ?array $sections = null): JSONResponse {
		return $this->wrap(function () use ($id, $title, $signup, $sections) {
			$this->perm->require('tasks.manage');
			$this->tasks->updateList($id, $title, $signup, $sections);
			return $this->tasks->show($id);
		});
	}

	#[NoAdminRequired]
	public function current(int $id): JSONResponse {
		return $this->wrap(function () use ($id) {
			$this->perm->require('tasks.manage');
			return $this->change(function () use ($id) {
				$this->tasks->makeCurrent($id);
				return $id;
			});
		});
	}

	#[NoAdminRequired]
	public function destroy(int $id): JSONResponse {
		return $this->wrap(function () use ($id) {
			$this->perm->require('tasks.manage');
			$this->groups->around(fn () => $this->tasks->deleteList($id));
			$this->dispatcher->dispatchTyped(new TaskNamesEvent());
			return ['ok' => true];
		});
	}

	#[NoAdminRequired]
	public function order(int $id, array $order = []): JSONResponse {
		return $this->wrap(function () use ($id, $order) {
			$this->perm->require('tasks.manage');
			$this->tasks->reorder($id, $order);
			return $this->tasks->show($id);
		});
	}

	#[NoAdminRequired]
	public function addTask(int $id): JSONResponse {
		return $this->wrap(function () use ($id) {
			$this->perm->require('tasks.manage');
			return $this->change(fn () => $this->tasks->saveTask(null, $id, $this->request->getParams(), $this->perm->isNcAdmin()));
		});
	}

	#[NoAdminRequired]
	public function updateTask(int $tid): JSONResponse {
		return $this->wrap(function () use ($tid) {
			$this->perm->require('tasks.manage');
			return $this->change(fn () => $this->tasks->saveTask($tid, 0, $this->request->getParams(), $this->perm->isNcAdmin()));
		});
	}

	#[NoAdminRequired]
	public function destroyTask(int $tid): JSONResponse {
		return $this->wrap(function () use ($tid) {
			$this->perm->require('tasks.manage');
			return $this->change(fn () => $this->tasks->deleteTask($tid));
		});
	}

	#[NoAdminRequired]
	public function assign(int $tid, int $person_id): JSONResponse {
		return $this->wrap(fn () => $this->change(fn () => $this->tasks->assign($tid, $person_id, $this->self())));
	}

	#[NoAdminRequired]
	public function unassign(int $tid, int $pid): JSONResponse {
		return $this->wrap(fn () => $this->change(fn () => $this->tasks->unassign($tid, $pid, $this->self())));
	}

	/** What the editor offers: groups only for Nextcloud administrators, as with the status of a person. */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function options(): JSONResponse {
		return $this->wrap(function () {
			$this->perm->require('tasks.manage');
			return [
				'groups' => $this->perm->isNcAdmin() ? $this->statusGroups->selectableGroups() : null,
				'folder_path' => $this->folders->path(),
			];
		});
	}

	#[NoAdminRequired]
	public function folderPath(string $path = ''): JSONResponse {
		return $this->wrap(function () use ($path) {
			$this->perm->require('settings.manage');
			$this->folders->setPath($path);
			return ['folder_path' => $this->folders->path()];
		});
	}

	#[NoAdminRequired]
	public function createFolders(int $id): JSONResponse {
		return $this->wrap(function () use ($id) {
			$this->perm->require('tasks.manage');
			$n = $this->folders->createAll($id, $this->perm->requireLoggedIn()->getUID());
			return ['created' => $n] + $this->tasks->show($id);
		});
	}

	/** null for somebody who manages the lists, otherwise the person of this account */
	private function self(): ?int {
		$this->perm->require('app.access');
		if ($this->perm->has('tasks.manage')) {
			return null;
		}
		return $this->perm->currentPerson()?->getId() ?? throw new ForbiddenException('Your account is not linked to a person.');
	}
}
