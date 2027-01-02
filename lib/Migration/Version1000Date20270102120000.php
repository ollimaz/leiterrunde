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

/** Calendar of the team: dates, changes of single dates, answers, rooms and cars. */
class Version1000Date20270102120000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		if (!$schema->hasTable('lr_dates')) {
			$table = $schema->createTable('lr_dates');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('kind', Types::STRING, ['notnull' => true, 'length' => 10, 'default' => 'meeting']);
			$table->addColumn('title', Types::STRING, ['notnull' => true, 'length' => 200]);
			$table->addColumn('description', Types::TEXT, ['notnull' => false]);
			$table->addColumn('location', Types::STRING, ['notnull' => false, 'length' => 255]);
			$table->addColumn('start_date', Types::STRING, ['notnull' => true, 'length' => 10]);
			$table->addColumn('end_date', Types::STRING, ['notnull' => false, 'length' => 10]);
			$table->addColumn('start_time', Types::STRING, ['notnull' => false, 'length' => 5]);
			$table->addColumn('end_time', Types::STRING, ['notnull' => false, 'length' => 5]);
			$table->addColumn('freq', Types::STRING, ['notnull' => true, 'length' => 20, 'default' => 'once']);
			$table->addColumn('repeat_until', Types::STRING, ['notnull' => false, 'length' => 10]);
			$table->addColumn('audience', Types::TEXT, ['notnull' => false]);
			$table->addColumn('hidden', Types::SMALLINT, ['notnull' => true, 'default' => 0]);
			$table->addColumn('replies', Types::SMALLINT, ['notnull' => true, 'default' => 0]);
			$table->addColumn('resources', Types::TEXT, ['notnull' => false]);
			$table->addColumn('created_by', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('created_at', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('updated_at', Types::BIGINT, ['notnull' => true]);
			$table->setPrimaryKey(['id']);
		}

		if (!$schema->hasTable('lr_date_changes')) {
			$table = $schema->createTable('lr_date_changes');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('date_id', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('day', Types::STRING, ['notnull' => true, 'length' => 10]);
			$table->addColumn('cancelled', Types::SMALLINT, ['notnull' => true, 'default' => 0]);
			$table->addColumn('new_day', Types::STRING, ['notnull' => false, 'length' => 10]);
			$table->addColumn('start_time', Types::STRING, ['notnull' => false, 'length' => 5]);
			$table->addColumn('end_time', Types::STRING, ['notnull' => false, 'length' => 5]);
			$table->addColumn('location', Types::STRING, ['notnull' => false, 'length' => 255]);
			$table->addColumn('note', Types::STRING, ['notnull' => false, 'length' => 500]);
			$table->setPrimaryKey(['id']);
			$table->addUniqueIndex(['date_id', 'day'], 'lr_dchange_uniq');
		}

		if (!$schema->hasTable('lr_date_answers')) {
			$table = $schema->createTable('lr_date_answers');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('date_id', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('day', Types::STRING, ['notnull' => true, 'length' => 10]);
			$table->addColumn('person_id', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('answer', Types::STRING, ['notnull' => true, 'length' => 5]);
			$table->addColumn('comment', Types::STRING, ['notnull' => false, 'length' => 200]);
			$table->addColumn('updated_at', Types::BIGINT, ['notnull' => true]);
			$table->setPrimaryKey(['id']);
			$table->addUniqueIndex(['date_id', 'day', 'person_id'], 'lr_danswer_uniq');
			$table->addIndex(['person_id'], 'lr_danswer_person_idx');
		}

		if (!$schema->hasTable('lr_resources')) {
			$table = $schema->createTable('lr_resources');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('name', Types::STRING, ['notnull' => true, 'length' => 100]);
			$table->addColumn('kind', Types::STRING, ['notnull' => true, 'length' => 10, 'default' => 'room']);
			$table->addColumn('info', Types::TEXT, ['notnull' => false]);
			$table->addColumn('archived', Types::SMALLINT, ['notnull' => true, 'default' => 0]);
			$table->setPrimaryKey(['id']);
		}

		return $schema;
	}
}
