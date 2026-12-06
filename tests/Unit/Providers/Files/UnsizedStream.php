<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Providers\Files;

/**
 * A stream of "a" bytes that, like some storage streams, reports no size. Open
 * "chorus-unsized://<length>".
 */
class UnsizedStream {
	/** Bytes handed out so far, over all streams. */
	public static int $served = 0;
	/** @var resource|null set by PHP */
	public $context;
	private int $left = 0;

	public static function register(): void {
		if (!in_array('chorus-unsized', stream_get_wrappers(), true)) {
			stream_wrapper_register('chorus-unsized', self::class);
		}
	}

	public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool {
		$this->left = (int)substr($path, strlen('chorus-unsized://'));
		return true;
	}

	public function stream_read(int $count): string {
		$n = min($count, $this->left);
		$this->left -= $n;
		self::$served += $n;
		return str_repeat('a', $n);
	}

	public function stream_eof(): bool {
		return $this->left === 0;
	}

	/** @return array<string, int> */
	public function stream_stat(): array {
		return [];
	}
}
