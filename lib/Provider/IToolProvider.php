<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Provider;

/**
 * The tools of one Nextcloud app.
 *
 * An app implements this interface and registers the class through RegisterToolProvidersEvent.
 * Chorus resolves the class from the server container, so constructor injection works as usual.
 *
 * Chorus prefixes every tool name with the app id: tool "create_card" of app "deck" is published
 * as "deck_create_card".
 */
interface IToolProvider {
	/**
	 * The tools this provider offers to one user.
	 *
	 * Return fewer tools to hide the ones the user cannot use. Do no expensive work here: Chorus
	 * calls this method on every tools/list and tools/call request.
	 *
	 * @return list<ToolDefinition>
	 */
	public function getTools(ToolContext $context): array;

	/**
	 * Runs one tool as the user in $context.
	 *
	 * Chorus has already checked that $name is one of the tools from getTools() and that every key in
	 * the schema's "required" list is present. Check the types and values of the arguments yourself.
	 *
	 * @param string $name the tool name without the app id prefix
	 * @param array<string, mixed> $arguments the arguments the client sent
	 * @throws InvalidToolArgumentException when an argument is wrong; the client sees the message
	 */
	public function callTool(string $name, array $arguments, ToolContext $context): ToolResult;
}
