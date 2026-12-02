<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Files\Search;

use OCP\Files\Search\ISearchBinaryOperator;
use OCP\Files\Search\ISearchOperator;

/**
 * An AND or OR of search conditions, on the public OCP\Files\Search\ISearchBinaryOperator.
 */
final class BinaryOperator implements ISearchBinaryOperator {
	/** @var array<string, mixed> */
	private array $hints = [];

	/**
	 * @param list<ISearchOperator> $arguments
	 */
	public function __construct(
		private string $type,
		private array $arguments,
	) {
	}

	public function getType() {
		return $this->type;
	}

	public function getArguments() {
		return $this->arguments;
	}

	public function getQueryHint(string $name, $default) {
		return $this->hints[$name] ?? $default;
	}

	public function setQueryHint(string $name, $value): void {
		$this->hints[$name] = $value;
	}

	public function __toString(): string {
		return '(' . implode(' ' . $this->type . ' ', array_map('strval', $this->arguments)) . ')';
	}
}
