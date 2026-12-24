<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OC\Search;

use OCP\Search\IFilter;
use OCP\Search\IFilterCollection;

/**
 * Stub of Nextcloud's private class (34.0.6, the same in 35.0.3), for unit tests only.
 */
class FilterCollection implements IFilterCollection {
	/** @var array<string, IFilter> */
	private array $filters;

	public function __construct(IFilter ...$filters) {
		$this->filters = $filters;
	}

	public function has(string $name): bool {
		return isset($this->filters[$name]);
	}

	public function get(string $name): ?IFilter {
		return $this->filters[$name] ?? null;
	}

	public function getIterator(): \Generator {
		yield from $this->filters;
	}

	public function count(): int {
		return count($this->filters);
	}
}
