<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Tools;

use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCA\Chorus\Provider\IToolProvider;
use OCA\Chorus\Provider\ToolContext;
use OCA\Chorus\Provider\ToolDefinition;
use OCA\Chorus\Provider\ToolResult;

/**
 * A provider whose tools and behaviour each test sets.
 */
class FakeProvider implements IToolProvider {
	/** @var list<mixed> */
	public array $tools = [];
	public ?\Throwable $listFailure = null;
	public ?\Throwable $callFailure = null;
	/** Runs inside callTool(), before anything else happens there. */
	public ?\Closure $whileCalled = null;
	/** Returned by callTool() instead of the text argument. */
	public ?ToolResult $result = null;
	/** @var list<array{name: string, arguments: array<string, mixed>, user: string}> */
	public array $calls = [];

	public static function echoTool(): ToolDefinition {
		return new ToolDefinition(
			'echo',
			'Echo',
			'Returns its text argument.',
			['type' => 'object', 'properties' => ['text' => ['type' => 'string']], 'required' => ['text']],
			readOnly: true,
		);
	}

	public function getTools(ToolContext $context): array {
		if ($this->listFailure !== null) {
			throw $this->listFailure;
		}
		return $this->tools;
	}

	public function callTool(string $name, array $arguments, ToolContext $context): ToolResult {
		$this->calls[] = ['name' => $name, 'arguments' => $arguments, 'user' => $context->getUserId()];
		if ($this->whileCalled !== null) {
			($this->whileCalled)();
		}
		if ($this->callFailure !== null) {
			throw $this->callFailure;
		}
		if (!is_string($arguments['text'] ?? null)) {
			throw new InvalidToolArgumentException('text must be a string');
		}
		return $this->result ?? ToolResult::text($arguments['text']);
	}
}
