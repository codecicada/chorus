<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Files\Search;

use OCP\Files\Search\ISearchComparison;

/**
 * One condition of a file search, on the public OCP\Files\Search\ISearchComparison: core's own
 * class is private. __toString() follows core's format, which its query optimizer uses as a key.
 */
final class Comparison implements ISearchComparison {
	/** @var array<string, mixed> */
	private array $hints = [];

	public function __construct(
		private string $type,
		private string $field,
		private string|int|bool|\DateTime|array $value,
	) {
	}

	public function getType(): string {
		return $this->type;
	}

	public function getField(): string {
		return $this->field;
	}

	public function getValue(): string|int|bool|\DateTime|array {
		return $this->value;
	}

	public function getExtra(): string {
		return '';
	}

	public function getQueryHint(string $name, $default) {
		return $this->hints[$name] ?? $default;
	}

	public function setQueryHint(string $name, $value): void {
		$this->hints[$name] = $value;
	}

	public function __toString(): string {
		return $this->field . ' ' . $this->type . ' ' . json_encode($this->value);
	}
}
