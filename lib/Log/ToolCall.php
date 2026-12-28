<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Log;

use OCA\Chorus\Provider\ToolDefinition;

/**
 * One tool call while it runs: ToolRegistry fills it in step by step, and ToolCallLog records it in
 * whatever state the call ended.
 */
final class ToolCall {
	/**
	 * Stands for the tool of a call to an unknown tool, whose name is text from the client. No tool
	 * can have this name: tool names have no brackets.
	 */
	public const UNKNOWN_TOOL = '(unknown)';

	private string $tool = self::UNKNOWN_TOOL;
	private Outcome $outcome = Outcome::Failed;
	/** @var array<string, int|bool|string|list<int|bool|string>> */
	private array $target = [];
	private CallKind $kind = CallKind::Rejected;
	private ?int $entryId = null;
	private ?CallingClient $client = null;

	/**
	 * The call names a published tool.
	 */
	public function names(string $publicName): void {
		$this->tool = $publicName;
	}

	/**
	 * The arguments are valid and the provider is about to run.
	 *
	 * @param array<array-key, mixed> $arguments
	 */
	public function reaches(ToolDefinition $tool, array $arguments): void {
		$this->target = LoggedValues::pick($tool->loggedArguments, $arguments);
		$this->kind = $tool->readOnly ? CallKind::Read : CallKind::Change;
	}

	public function ends(Outcome $outcome): void {
		$this->outcome = $outcome;
		if ($outcome === Outcome::Invalid) {
			// Invalid arguments can hold anything, so none of them is a target.
			$this->target = [];
		}
	}

	/**
	 * The call has an entry in the log, stored before its provider ran.
	 */
	public function isStoredAs(int $entryId, CallingClient $client): void {
		$this->entryId = $entryId;
		$this->client = $client;
	}

	public function entryId(): ?int {
		return $this->entryId;
	}

	/**
	 * The client its entry names. The call itself can end that client's access.
	 */
	public function client(): ?CallingClient {
		return $this->client;
	}

	public function tool(): string {
		return $this->tool;
	}

	public function outcome(): Outcome {
		return $this->outcome;
	}

	/**
	 * @return array<string, int|bool|string|list<int|bool|string>> the logged arguments, by name
	 */
	public function target(): array {
		return $this->target;
	}

	public function kind(): CallKind {
		return $this->kind;
	}

	/**
	 * Whether a write or delete tool reached its provider.
	 */
	public function isChanging(): bool {
		return $this->kind === CallKind::Change;
	}
}
