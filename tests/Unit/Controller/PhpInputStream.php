<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Controller;

/**
 * Serves a fixed request body as php://input, which PHP leaves empty on the command line.
 *
 * Only php://input is served. Use withBody() so the real php:// wrapper is restored right after.
 */
class PhpInputStream {
	private static string $body = '';

	/** How many bytes of the body the code under test has read since withBody(). */
	public static int $bytesRead = 0;

	/** @var resource|null Set by PHP. */
	public $context;

	private int $position = 0;

	/**
	 * Runs $callback while php://input returns $body.
	 *
	 * @template T
	 * @param callable(): T $callback
	 * @return T
	 */
	public static function withBody(string $body, callable $callback): mixed {
		self::$body = $body;
		self::$bytesRead = 0;
		stream_wrapper_unregister('php');
		stream_wrapper_register('php', self::class);
		try {
			return $callback();
		} finally {
			stream_wrapper_restore('php');
		}
	}

	public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool {
		$this->position = 0;
		return $path === 'php://input';
	}

	public function stream_read(int $count): string {
		$chunk = substr(self::$body, $this->position, $count);
		$this->position += strlen($chunk);
		self::$bytesRead += strlen($chunk);
		return $chunk;
	}

	public function stream_eof(): bool {
		return $this->position >= strlen(self::$body);
	}

	/** @return array<string, int> */
	public function stream_stat(): array {
		return ['size' => strlen(self::$body)];
	}
}
