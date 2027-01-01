<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Leiterrunde
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Leiterrunde\Event;

use OCP\EventDispatcher\Event;

/**
 * Somebody saved a task list or a person, so the names that texts take from the
 * current list (TaskService::namesForTexts) may be different now.
 */
class TaskNamesEvent extends Event {
}
