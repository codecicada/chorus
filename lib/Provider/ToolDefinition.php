<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Provider;

/**
 * What a tool publishes to MCP clients.
 *
 * The hints become MCP tool annotations. Clients use them to decide when to ask the user for
 * confirmation, so set them honestly:
 * - $readOnly: the tool changes nothing.
 * - $destructive: the tool can delete or overwrite data.
 * - $idempotent: calling the tool twice with the same arguments has the same effect as calling it once.
 */
final class ToolDefinition {
	/**
	 * @param string $name lower case letters, digits and underscores, starting with a letter or digit, at most 48 characters
	 * @param string $title a short human readable name
	 * @param string $description what the tool does, written for the model that calls it
	 * @param array<string, mixed> $inputSchema a JSON Schema with "type": "object"
	 */
	public function __construct(
		public readonly string $name,
		public readonly string $title,
		public readonly string $description,
		public readonly array $inputSchema,
		public readonly bool $readOnly = false,
		public readonly bool $destructive = false,
		public readonly bool $idempotent = false,
	) {
	}
}
