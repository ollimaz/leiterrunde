<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Leiterrunde
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Leiterrunde\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/** Task lists: who does what in a year. */
class Version1000Date20270101150000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		if (!$schema->hasTable('lr_task_lists')) {
			$table = $schema->createTable('lr_task_lists');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('title', Types::STRING, ['notnull' => true, 'length' => 120]);
			$table->addColumn('signup', Types::SMALLINT, ['notnull' => true, 'default' => 0]);
			$table->addColumn('sections', Types::TEXT, ['notnull' => false]);
			$table->addColumn('created_at', Types::BIGINT, ['notnull' => true]);
			$table->setPrimaryKey(['id']);
		}

		if (!$schema->hasTable('lr_tasks')) {
			$table = $schema->createTable('lr_tasks');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('list_id', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('section', Types::STRING, ['notnull' => false, 'length' => 20]);
			$table->addColumn('position', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$table->addColumn('title', Types::STRING, ['notnull' => true, 'length' => 200]);
			$table->addColumn('description', Types::TEXT, ['notnull' => false]);
			$table->addColumn('effort', Types::STRING, ['notnull' => false, 'length' => 1]);
			$table->addColumn('min_people', Types::INTEGER, ['notnull' => false]);
			$table->addColumn('max_people', Types::INTEGER, ['notnull' => false]);
			$table->addColumn('self_signup', Types::SMALLINT, ['notnull' => true, 'default' => 1]);
			$table->addColumn('text_key', Types::STRING, ['notnull' => false, 'length' => 40]);
			$table->addColumn('nc_group', Types::STRING, ['notnull' => false, 'length' => 64]);
			$table->addColumn('folder_id', Types::BIGINT, ['notnull' => false]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['list_id'], 'lr_tasks_list_idx');
		}

		if (!$schema->hasTable('lr_task_people')) {
			$table = $schema->createTable('lr_task_people');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('task_id', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('person_id', Types::BIGINT, ['notnull' => true]);
			$table->setPrimaryKey(['id']);
			$table->addUniqueIndex(['task_id', 'person_id'], 'lr_tpeople_uniq');
			$table->addIndex(['person_id'], 'lr_tpeople_person_idx');
		}

		return $schema;
	}
}
