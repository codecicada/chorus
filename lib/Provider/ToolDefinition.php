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
 * - $openWorld: the tool makes a request outside this Nextcloud instance, or sends a message, mail
 *   or notification to other people.
 *
 * $destructive and $openWorld default to the opposite of $readOnly, as MCP's annotation defaults
 * do: a write tool that leaves them out is treated as destructive and open-world, and needs the
 * delete grant. Set both on every write tool.
 *
 * $untrusted names the result fields that may hold text written by someone other than the user,
 * such as a chat message or a feed item: "items[].message" for a field of each list item, "*" for
 * the whole result. Chorus names them in the description and after each result, so the model
 * treats that text as data.
 *
 * $loggedArguments names the arguments whose values Chorus may keep in the user's log of tool calls
 * and show there, such as a path or an id. Never name one that can hold content, a title, a search
 * term, a message or a secret. The default is none, so a call is logged without a target.
 */
final class ToolDefinition {
	public readonly bool $destructive;
	public readonly bool $openWorld;

	/**
	 * @param string $name lower case letters, digits and underscores, starting with a letter or digit, at most 48 characters
	 * @param string $title a short human readable name
	 * @param string $description what the tool does, written for the model that calls it
	 * @param array<string, mixed> $inputSchema a JSON Schema with "type": "object"
	 * @param ?bool $destructive null for the default, !$readOnly
	 * @param ?bool $openWorld null for the default, !$readOnly
	 * @param list<string> $untrusted result field paths, or "*" for the whole result
	 * @param list<string> $loggedArguments names of properties of the input schema. Since contract 0.9.0
	 */
	public function __construct(
		public readonly string $name,
		public readonly string $title,
		public readonly string $description,
		public readonly array $inputSchema,
		public readonly bool $readOnly = false,
		?bool $destructive = null,
		public readonly bool $idempotent = false,
		?bool $openWorld = null,
		public readonly array $untrusted = [],
		public readonly array $loggedArguments = [],
	) {
		$this->destructive = $destructive ?? !$readOnly;
		$this->openWorld = $openWorld ?? !$readOnly;
	}
}
