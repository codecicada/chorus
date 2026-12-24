<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Migration;

use Closure;
use OCA\Chorus\OAuth\OAuthStore;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Adds the most a client may do to its codes and tokens (spec: oauth, "Cap on a client"). Rows
 * stored before have no value, which is no cap, so connected clients keep working.
 */
class Version002400Date20261223000400 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		$changed = false;
		foreach ([OAuthStore::CODES, OAuthStore::TOKENS] as $name) {
			$table = $schema->getTable($name);
			if (!$table->hasColumn('max_level')) {
				// read, write or delete
				$table->addColumn('max_level', Types::STRING, ['notnull' => false, 'length' => 16]);
				$changed = true;
			}
		}
		return $changed ? $schema : null;
	}
}
