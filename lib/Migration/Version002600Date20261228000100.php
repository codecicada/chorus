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
 * Stores the kind of each logged tool call (spec: tool-call-log, "Limits per client"). Entries from
 * before count as changes, the kind that is kept longest.
 */
class Version002600Date20261228000100 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		$table = $schema->getTable(ToolCallStore::TABLE);
		if ($table->hasColumn('call_kind')) {
			return null;
		}
		// change, read or rejected. The default also lets an older version of Chorus write entries.
		$table->addColumn('call_kind', Types::STRING, ['notnull' => true, 'length' => 16, 'default' => 'change']);
		$table->addIndex(['user_id', 'client_kind', 'client_ref', 'call_kind', 'id'], 'chorus_tool_calls_limit');
		return $schema;
	}
}
