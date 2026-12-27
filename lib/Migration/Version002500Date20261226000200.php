<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Migration;

use Closure;
use OCA\Chorus\AppClients\AppClientStore;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Creates the table of clients that sign in with an app password (spec: app-clients).
 */
class Version002500Date20261226000200 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		if ($schema->hasTable(AppClientStore::TABLE)) {
			return null;
		}
		$table = $schema->createTable(AppClientStore::TABLE);
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
		// The id of the app password in Nextcloud, never the secret or its hash.
		$table->addColumn('token_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
		$table->addColumn('name', Types::STRING, ['notnull' => false, 'length' => 200]);
		$table->addColumn('last_used', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		// read, write or delete; null is no limit, none a revoked app password
		$table->addColumn('max_level', Types::STRING, ['notnull' => false, 'length' => 16]);
		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(['token_id'], 'chorus_app_client_token');
		$table->addIndex(['user_id'], 'chorus_app_client_user');
		return $schema;
	}
}
