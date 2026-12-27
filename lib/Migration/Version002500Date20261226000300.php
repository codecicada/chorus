<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Migration;

use Closure;
use OCA\Chorus\Log\ToolCallStore;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Creates the table of logged tool calls (spec: tool-call-log, "One entry per call").
 */
class Version002500Date20261226000300 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		if ($schema->hasTable(ToolCallStore::TABLE)) {
			return null;
		}
		$table = $schema->createTable(ToolCallStore::TABLE);
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
		$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
		$table->addColumn('called_at', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		// oauth, app_password or password
		$table->addColumn('client_kind', Types::STRING, ['notnull' => true, 'length' => 16]);
		// The OAuth grant id or the app password's id. Null for the login password.
		$table->addColumn('client_ref', Types::STRING, ['notnull' => false, 'length' => 64]);
		$table->addColumn('client_name', Types::STRING, ['notnull' => false, 'length' => 200]);
		$table->addColumn('tool', Types::STRING, ['notnull' => true, 'length' => 64]);
		// A JSON object of the logged arguments. Null without any.
		$table->addColumn('target', Types::TEXT, ['notnull' => false]);
		$table->addColumn('outcome', Types::STRING, ['notnull' => true, 'length' => 16]);
		$table->setPrimaryKey(['id']);
		$table->addIndex(['user_id', 'id'], 'chorus_tool_calls_user');
		$table->addIndex(['called_at'], 'chorus_tool_calls_time');
		return $schema;
	}
}
