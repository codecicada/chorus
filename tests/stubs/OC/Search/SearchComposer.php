<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OC\Search;

use OCP\IUser;
use OCP\Search\ISearchQuery;
use OCP\Search\SearchResult;

/**
 * Stub of Nextcloud's private class (35.0.4, the same signatures in 34.0.7), for unit tests only:
 * the provider mocks it. Only what Chorus uses. Up to 34.0.6 and 35.0.3, getProviders() had no $user.
 */
class SearchComposer {
	/**
	 * @param array<string, mixed> $routeParameters
	 * @return list<array{id: string, appId: string, name: string, icon: string, order: int, isExternalProvider: bool, triggers: list<string>, filters: array<string, string>, inAppSearch: bool}>
	 */
	public function getProviders(IUser $user, string $route, array $routeParameters): array {
		return [];
	}

	/**
	 * @param array<string, string> $parameters
	 */
	public function buildFilterList(string $providerId, array $parameters): FilterCollection {
		return new FilterCollection();
	}

	/**
	 * @throws \InvalidArgumentException when the provider id is not registered
	 */
	public function search(IUser $user, string $providerId, ISearchQuery $query): SearchResult {
		throw new \InvalidArgumentException('stub');
	}
}
