<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Provider;

/**
 * The result of one tool call.
 *
 * Use error() for a failure the model can act on, for example "Not found: Documents/x.md". The
 * model reads the message and can correct its next call.
 */
final class ToolResult {
	/**
	 * @param array<string, mixed>|null $structured
	 */
	private function __construct(
		private readonly string $text,
		private readonly ?array $structured,
		private readonly bool $isError,
		private readonly ?string $notice = null,
	) {
	}

	public static function text(string $text): self {
		return new self($text, null, false);
	}

	/**
	 * Structured data. Clients get it as structuredContent and as JSON text. For a list, use list():
	 * data([]) gives {}.
	 *
	 * @param array<mixed> $data a list is wrapped as {"items": [...]}, because MCP requires an object
	 */
	public static function data(array $data): self {
		$structured = array_is_list($data) && $data !== [] ? ['items' => $data] : $data;
		$text = json_encode($structured === [] ? new \stdClass() : $structured, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		return new self($text, $structured, false);
	}

	/**
	 * A list. Clients always get {"items": [...]}, also when the list is empty, where data([])
	 * would give {}.
	 *
	 * @param array<mixed> $items keys are dropped, so items is always a JSON array
	 */
	public static function list(array $items): self {
		$structured = ['items' => array_values($items)];
		$text = json_encode($structured, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		return new self($text, $structured, false);
	}

	public static function error(string $message): self {
		return new self($message, null, true);
	}

	/**
	 * The same result with a second text block after the first. Chorus uses it to mark text
	 * written by other people; providers have no need for it.
	 * @internal
	 */
	public function withNotice(string $notice): self {
		return new self($this->text, $this->structured, $this->isError, $notice);
	}

	public function isError(): bool {
		return $this->isError;
	}

	/**
	 * The MCP CallToolResult.
	 *
	 * @return array{content: list<array{type: string, text: string}>, structuredContent?: array<string, mixed>|\stdClass, isError?: true}
	 */
	public function toArray(): array {
		$result = ['content' => [['type' => 'text', 'text' => $this->text]]];
		if ($this->notice !== null) {
			$result['content'][] = ['type' => 'text', 'text' => $this->notice];
		}
		if ($this->structured !== null) {
			$result['structuredContent'] = $this->structured === [] ? new \stdClass() : $this->structured;
		}
		if ($this->isError) {
			$result['isError'] = true;
		}
		return $result;
	}
}
