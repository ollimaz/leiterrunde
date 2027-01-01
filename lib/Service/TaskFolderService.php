<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Leiterrunde
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Leiterrunde\Service;

use OCA\Leiterrunde\AppInfo\Application;
use OCA\Leiterrunde\Db\Task;
use OCA\Leiterrunde\Db\TaskMapper;
use OCA\Leiterrunde\Exception\ApiException;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\IAppConfig;
use OCP\IURLGenerator;

/**
 * A folder in Files for each task. It is created with the rights of the person
 * who clicks, always in a team folder. Next year's list keeps using it. This app
 * never deletes a folder.
 */
class TaskFolderService {
	private const PATH = 'task_folder_path';
	private const DEFAULT = '/Leiterrunde/Aufgaben/{aufgabe}';
	private const TASK = ['{aufgabe}', '{task}'];

	public function __construct(
		private IRootFolder $root,
		private IAppConfig $config,
		private TaskMapper $tasks,
		private IURLGenerator $urls,
	) {
	}

	public function path(): string {
		return $this->config->getValueString(Application::APP_ID, self::PATH, self::DEFAULT);
	}

	public function setPath(string $path): void {
		$this->config->setValueString(Application::APP_ID, self::PATH, self::validPath($path));
	}

	public static function validPath(string $path): string {
		$parts = array_values(array_filter(array_map('trim', explode('/', $path)), static fn (string $p) => $p !== ''));
		$rest = implode('/', $parts);
		if (mb_strlen($rest) > 400 || count($parts) < 2 || preg_match('/[{}]/', $parts[0])
			|| str_replace(self::TASK, '', $rest) === $rest
			|| preg_match('/[{}]/', str_replace(self::TASK, '', $rest))
			|| array_filter($parts, static fn (string $p) => self::cleanName($p) !== $p) !== []) {
			throw new ApiException('Please enter a path that begins with a folder and contains %s', 422, [self::TASK[0]]);
		}
		return '/' . $rest;
	}

	/** A name that also works on Windows computers that sync the folder. */
	public static function cleanName(string $name): string {
		$name = (string)preg_replace('/[\p{Cc}\s]+/u', ' ', str_replace(['/', '\\', ':', '|', '*', '?', '"', '<', '>'], ' ', $name));
		return trim(mb_substr(trim($name, ' .'), 0, 80), ' .');
	}

	/** @return list<string> */
	public static function segments(string $path, Task $task): array {
		$name = self::cleanName($task->getTitle());
		$name = $name === '' ? (string)$task->getId() : $name;
		return array_map(static fn (string $p) => self::cleanName(str_replace(self::TASK, $name, $p)), explode('/', trim($path, '/')));
	}

	public function url(Task $task): ?string {
		return $task->getFolderId() === null ? null : $this->urls->getAbsoluteURL('/index.php/f/' . $task->getFolderId());
	}

	/** Creates the folders that are missing, and uses those that are already there. @return int how many tasks got a folder */
	public function createAll(int $listId, string $uid): int {
		$home = $this->root->getUserFolder($uid);
		$n = 0;
		foreach ($this->tasks->findByList($listId) as $task) {
			if ($task->getFolderId() !== null && $home->getFirstNodeById($task->getFolderId()) instanceof Folder) {
				continue;
			}
			$task->setFolderId($this->folder($task, $home)->getId());
			$this->tasks->update($task);
			$n++;
		}
		return $n;
	}

	private function folder(Task $task, Folder $home): Folder {
		$own = $home->getMountPoint()->getMountPoint();
		$current = $home;
		$path = '';
		foreach (self::segments($this->path(), $task) as $name) {
			$path .= '/' . $name;
			// Never in the private files of a person: nobody else would see it there.
			if ($current->getMountPoint()->getMountPoint() === $own && !$current->nodeExists($name)) {
				throw new ApiException('You do not have the team folder "%s". Please check the path and your access to the folder.', 422, [$path]);
			}
			try {
				$current = $current->nodeExists($name) ? $current->get($name) : $current->newFolder($name);
			} catch (NotPermittedException|NotFoundException) {
				throw new ApiException('You may not create the folder "%s"', 403, [$path]);
			}
			if (!$current instanceof Folder) {
				throw new ApiException('"%s" is a file, not a folder', 422, [$path]);
			}
		}
		if ($current->getMountPoint()->getMountPoint() === $own) {
			throw new ApiException('"%s" is in your private files. Please choose a team folder.', 422, [$path]);
		}
		return $current;
	}
}
