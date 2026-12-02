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
 * Creates the OAuth tables (spec: oauth, "Client registration", "Consent" and "Token request").
 */
class Version001400Date20261202000000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		$changed = false;

		if (!$schema->hasTable(OAuthStore::CLIENTS)) {
			$table = $schema->createTable(OAuthStore::CLIENTS);
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('client_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('client_name', Types::STRING, ['notnull' => true, 'length' => 200]);
			// A JSON list of the registered redirect URIs.
			$table->addColumn('redirect_uris', Types::TEXT, ['notnull' => true]);
			$table->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$table->setPrimaryKey(['id']);
			$table->addUniqueIndex(['client_id'], 'chorus_oauth_client_id');
			$table->addIndex(['created_at'], 'chorus_oauth_client_created');
			$changed = true;
		}

		if (!$schema->hasTable(OAuthStore::CODES)) {
			$table = $schema->createTable(OAuthStore::CODES);
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('code_hash', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('client_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('redirect_uri', Types::TEXT, ['notnull' => true]);
			$table->addColumn('code_challenge', Types::STRING, ['notnull' => true, 'length' => 128]);
			$table->addColumn('expires_at', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$table->setPrimaryKey(['id']);
			$table->addUniqueIndex(['code_hash'], 'chorus_oauth_code_hash');
			$table->addIndex(['user_id'], 'chorus_oauth_code_user');
			$table->addIndex(['client_id'], 'chorus_oauth_code_client');
			$table->addIndex(['expires_at'], 'chorus_oauth_code_expires');
			$changed = true;
		}

		if (!$schema->hasTable(OAuthStore::TOKENS)) {
			$table = $schema->createTable(OAuthStore::TOKENS);
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('token_hash', Types::STRING, ['notnull' => true, 'length' => 64]);
			// access or refresh
			$table->addColumn('kind', Types::STRING, ['notnull' => true, 'length' => 16]);
			$table->addColumn('grant_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('client_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('expires_at', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$table->addColumn('used', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
			$table->setPrimaryKey(['id']);
			$table->addUniqueIndex(['token_hash'], 'chorus_oauth_token_hash');
			$table->addIndex(['grant_id'], 'chorus_oauth_token_grant');
			$table->addIndex(['user_id'], 'chorus_oauth_token_user');
			$table->addIndex(['client_id'], 'chorus_oauth_token_client');
			$table->addIndex(['expires_at'], 'chorus_oauth_token_expires');
			$changed = true;
		}

		return $changed ? $schema : null;
	}
}
