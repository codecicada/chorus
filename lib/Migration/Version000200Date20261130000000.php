<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Migration;

use Closure;
use OCA\Chorus\Grants\GrantStore;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Creates the table for per-user, per-group and default grants (spec: grants, "Effective grant").
 */
class Version000200Date20261130000000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		if ($schema->hasTable(GrantStore::TABLE)) {
			return null;
		}

		$table = $schema->createTable(GrantStore::TABLE);
		$table->addColumn('id', Types::BIGINT, [
			'autoincrement' => true,
			'notnull' => true,
			'unsigned' => true,
		]);
		// user, group or default
		$table->addColumn('target_type', Types::STRING, [
			'notnull' => true,
			'length' => 16,
		]);
		// The user or group id; null for an app default. Nextcloud user and group ids fit in 64.
		$table->addColumn('target_id', Types::STRING, [
			'notnull' => false,
			'length' => 64,
		]);
		$table->addColumn('app_id', Types::STRING, [
			'notnull' => true,
			'length' => 64,
		]);
		$table->addColumn('level', Types::STRING, [
			'notnull' => true,
			'length' => 16,
		]);
		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(['target_type', 'target_id', 'app_id'], 'chorus_grants_target');
		$table->addIndex(['app_id'], 'chorus_grants_app');
		return $schema;
	}
}
