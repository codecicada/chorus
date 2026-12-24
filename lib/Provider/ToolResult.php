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
	/** The image types image() takes: those that MCP clients can show. */
	public const IMAGE_TYPES = ['image/png', 'image/jpeg', 'image/webp', 'image/gif'];

	/**
	 * @param list<array{type: 'text', text: string}|array{type: 'image', data: string, mimeType: string}> $content
	 * @param array<string, mixed>|null $structured
	 */
	private function __construct(
		private readonly array $content,
		private readonly ?array $structured,
		private readonly bool $isError,
	) {
	}

	public static function text(string $text): self {
		return new self([self::textBlock($text)], null, false);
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
		return new self([self::textBlock($text)], $structured, false);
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
		return new self([self::textBlock($text)], $structured, false);
	}

	/**
	 * An image the model can see. Scale it down first: clients limit the size of a result.
	 *
	 * @param string $data the bytes of the image file, not base64
	 * @param string $mimeType the type of $data, one of IMAGE_TYPES
	 * @param string $caption what the model must know to read the image; empty for none
	 * @throws \InvalidArgumentException when $mimeType is another type, or $data is empty
	 */
	public static function image(string $data, string $mimeType, string $caption = ''): self {
		if (!in_array($mimeType, self::IMAGE_TYPES, true)) {
			throw new \InvalidArgumentException('An image result must be one of ' . implode(', ', self::IMAGE_TYPES) . ', not ' . $mimeType);
		}
		if ($data === '') {
			throw new \InvalidArgumentException('An image result must not be empty');
		}
		$content = [['type' => 'image', 'data' => base64_encode($data), 'mimeType' => $mimeType]];
		if ($caption !== '') {
			$content[] = self::textBlock($caption);
		}
		return new self($content, null, false);
	}

	public static function error(string $message): self {
		return new self([self::textBlock($message)], null, true);
	}

	/**
	 * The same result with one more text block at the end. Chorus uses it to mark text
	 * written by other people; providers have no need for it.
	 * @internal
	 */
	public function withNotice(string $notice): self {
		return new self([...$this->content, self::textBlock($notice)], $this->structured, $this->isError);
	}

	public function isError(): bool {
		return $this->isError;
	}

	/**
	 * The MCP CallToolResult.
	 *
	 * @return array{content: list<array{type: 'text', text: string}|array{type: 'image', data: string, mimeType: string}>, structuredContent?: array<string, mixed>|\stdClass, isError?: true}
	 */
	public function toArray(): array {
		$result = ['content' => $this->content];
		if ($this->structured !== null) {
			$result['structuredContent'] = $this->structured === [] ? new \stdClass() : $this->structured;
		}
		if ($this->isError) {
			$result['isError'] = true;
		}
		return $result;
	}

	/** @return array{type: 'text', text: string} */
	private static function textBlock(string $text): array {
		return ['type' => 'text', 'text' => $text];
	}
}
