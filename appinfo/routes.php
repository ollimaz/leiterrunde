<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Leiterrunde
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

return [
	'routes' => [
		['name' => 'page#index', 'url' => '/', 'verb' => 'GET'],

		['name' => 'Api\\Me#index', 'url' => '/api/me', 'verb' => 'GET'],
		['name' => 'Api\\Overview#index', 'url' => '/api/overview', 'verb' => 'GET'],

		['name' => 'Api\\Users#index', 'url' => '/api/users', 'verb' => 'GET'],
		['name' => 'Api\\Persons#index', 'url' => '/api/persons', 'verb' => 'GET'],
		['name' => 'Api\\Persons#create', 'url' => '/api/persons', 'verb' => 'POST'],
		['name' => 'Api\\Persons#birthdays', 'url' => '/api/persons/birthdays', 'verb' => 'GET'],
		['name' => 'Api\\Persons#fields', 'url' => '/api/persons/fields', 'verb' => 'GET'],
		['name' => 'Api\\Persons#options', 'url' => '/api/persons/options', 'verb' => 'GET'],
		['name' => 'Api\\Persons#import', 'url' => '/api/persons/import', 'verb' => 'POST'],
		['name' => 'Api\\Persons#mapAccounts', 'url' => '/api/persons/map-accounts', 'verb' => 'GET'],
		['name' => 'Api\\Persons#saveMapAccounts', 'url' => '/api/persons/map-accounts', 'verb' => 'POST'],
		['name' => 'Api\\Persons#show', 'url' => '/api/persons/{id}', 'verb' => 'GET'],
		['name' => 'Api\\Persons#update', 'url' => '/api/persons/{id}', 'verb' => 'PUT'],
		['name' => 'Api\\Persons#destroy', 'url' => '/api/persons/{id}', 'verb' => 'DELETE'],
		['name' => 'Api\\Persons#audit', 'url' => '/api/persons/{id}/audit', 'verb' => 'GET'],

		['name' => 'Api\\Documents#index', 'url' => '/api/documents', 'verb' => 'GET'],
		['name' => 'Api\\Documents#mine', 'url' => '/api/documents/mine', 'verb' => 'GET'],
		['name' => 'Api\\Documents#byPerson', 'url' => '/api/persons/{pid}/documents', 'verb' => 'GET'],
		['name' => 'Api\\Documents#targets', 'url' => '/api/documents/targets', 'verb' => 'GET'],
		['name' => 'Api\\Documents#create', 'url' => '/api/documents', 'verb' => 'POST'],
		['name' => 'Api\\Documents#show', 'url' => '/api/documents/{id}', 'verb' => 'GET'],
		['name' => 'Api\\Documents#update', 'url' => '/api/documents/{id}', 'verb' => 'PUT'],
		['name' => 'Api\\Documents#destroy', 'url' => '/api/documents/{id}', 'verb' => 'DELETE'],
		['name' => 'Api\\Documents#file', 'url' => '/api/documents/{id}/file', 'verb' => 'GET'],
		['name' => 'Api\\Documents#uploadFile', 'url' => '/api/documents/{id}/file', 'verb' => 'POST'],
		['name' => 'Api\\Documents#requestSign', 'url' => '/api/documents/{id}/requests', 'verb' => 'POST'],
		['name' => 'Api\\Documents#updateRequest', 'url' => '/api/documents/{id}/requests/{rid}', 'verb' => 'PUT'],
		['name' => 'Api\\Documents#destroyRequest', 'url' => '/api/documents/{id}/requests/{rid}', 'verb' => 'DELETE'],
		['name' => 'Api\\Documents#uploadRequestFile', 'url' => '/api/documents/{id}/requests/{rid}/file', 'verb' => 'POST'],
		['name' => 'Api\\Documents#requestFile', 'url' => '/api/documents/{id}/requests/{rid}/file', 'verb' => 'GET'],
		['name' => 'Api\\Documents#sign', 'url' => '/api/documents/{id}/sign', 'verb' => 'POST'],
		['name' => 'Api\\Documents#signFile', 'url' => '/api/documents/{id}/sign-file', 'verb' => 'POST'],





		['name' => 'Api\\Tasks#index', 'url' => '/api/task-lists', 'verb' => 'GET'],
		['name' => 'Api\\Tasks#create', 'url' => '/api/task-lists', 'verb' => 'POST'],
		['name' => 'Api\\Tasks#import', 'url' => '/api/task-lists/import', 'verb' => 'POST'],
		['name' => 'Api\\Tasks#options', 'url' => '/api/task-options', 'verb' => 'GET'],
		['name' => 'Api\\Tasks#folderPath', 'url' => '/api/task-options/folder-path', 'verb' => 'PUT'],
		['name' => 'Api\\Tasks#createFolders', 'url' => '/api/task-lists/{id}/folders', 'verb' => 'POST'],
		['name' => 'Api\\Tasks#show', 'url' => '/api/task-lists/{id}', 'verb' => 'GET'],
		['name' => 'Api\\Tasks#update', 'url' => '/api/task-lists/{id}', 'verb' => 'PUT'],
		['name' => 'Api\\Tasks#destroy', 'url' => '/api/task-lists/{id}', 'verb' => 'DELETE'],
		['name' => 'Api\\Tasks#current', 'url' => '/api/task-lists/{id}/current', 'verb' => 'PUT'],
		['name' => 'Api\\Tasks#order', 'url' => '/api/task-lists/{id}/order', 'verb' => 'PUT'],
		['name' => 'Api\\Tasks#addTask', 'url' => '/api/task-lists/{id}/tasks', 'verb' => 'POST'],
		['name' => 'Api\\Tasks#updateTask', 'url' => '/api/tasks/{tid}', 'verb' => 'PUT'],
		['name' => 'Api\\Tasks#destroyTask', 'url' => '/api/tasks/{tid}', 'verb' => 'DELETE'],
		['name' => 'Api\\Tasks#assign', 'url' => '/api/tasks/{tid}/people', 'verb' => 'POST'],
		['name' => 'Api\\Tasks#unassign', 'url' => '/api/tasks/{tid}/people/{pid}', 'verb' => 'DELETE'],

		['name' => 'Api\\Calendar#index', 'url' => '/api/calendar', 'verb' => 'GET'],
		['name' => 'Api\\Calendar#create', 'url' => '/api/calendar', 'verb' => 'POST'],
		['name' => 'Api\\Calendar#options', 'url' => '/api/calendar-options', 'verb' => 'GET'],
		['name' => 'Api\\Calendar#check', 'url' => '/api/calendar-check', 'verb' => 'POST'],
		['name' => 'Api\\Calendar#show', 'url' => '/api/calendar/{id}', 'verb' => 'GET', 'requirements' => ['id' => '\d+']],
		['name' => 'Api\\Calendar#update', 'url' => '/api/calendar/{id}', 'verb' => 'PUT', 'requirements' => ['id' => '\d+']],
		['name' => 'Api\\Calendar#destroy', 'url' => '/api/calendar/{id}', 'verb' => 'DELETE', 'requirements' => ['id' => '\d+']],
		['name' => 'Api\\Calendar#change', 'url' => '/api/calendar/{id}/days/{day}', 'verb' => 'PUT'],
		['name' => 'Api\\Calendar#answer', 'url' => '/api/calendar/{id}/days/{day}/answer', 'verb' => 'PUT'],
		['name' => 'Api\\Calendar#remind', 'url' => '/api/calendar/{id}/days/{day}/remind', 'verb' => 'POST'],
		['name' => 'Api\\Calendar#createResource', 'url' => '/api/calendar-resources', 'verb' => 'POST'],
		['name' => 'Api\\Calendar#updateResource', 'url' => '/api/calendar-resources/{id}', 'verb' => 'PUT'],
		['name' => 'Api\\Calendar#destroyResource', 'url' => '/api/calendar-resources/{id}', 'verb' => 'DELETE'],

		['name' => 'Api\\Settings#show', 'url' => '/api/settings', 'verb' => 'GET'],
		['name' => 'Api\\Settings#update', 'url' => '/api/settings', 'verb' => 'PUT'],
		['name' => 'Api\\Settings#regenerateSecret', 'url' => '/api/settings/secret/regenerate', 'verb' => 'POST'],
		['name' => 'Api\\Settings#roles', 'url' => '/api/settings/roles', 'verb' => 'GET'],
		['name' => 'Api\\Settings#saveRoles', 'url' => '/api/settings/roles', 'verb' => 'PUT'],
		['name' => 'Api\\Settings#statusGroups', 'url' => '/api/settings/status-groups', 'verb' => 'GET'],
		['name' => 'Api\\Settings#saveStatusGroups', 'url' => '/api/settings/status-groups', 'verb' => 'PUT'],
		['name' => 'Api\\Settings#groups', 'url' => '/api/groups', 'verb' => 'GET'],
		['name' => 'Api\\Settings#storage', 'url' => '/api/settings/storage', 'verb' => 'GET'],
		['name' => 'Api\\Settings#saveStorage', 'url' => '/api/settings/storage', 'verb' => 'PUT'],
		['name' => 'Api\\Settings#storageUserCheck', 'url' => '/api/settings/storage/user-check', 'verb' => 'GET'],

		['name' => 'Api\\Audit#index', 'url' => '/api/audit', 'verb' => 'GET'],








		['name' => 'Api\\Sync#index', 'url' => '/api/sync', 'verb' => 'POST'],
	],
];
