<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Search;

use OC\AppFramework\Bootstrap\Coordinator;
use OC\Search\SearchComposer;
use OC\Search\SearchQuery;
use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCP\IUser;
use OCP\Search\IFilter;
use OCP\Search\ISearchQuery;
use OCP\Search\SearchResultEntry;
use Psr\Container\ContainerInterface;

/**
 * Nextcloud's unified search, kept to the search providers in SearchSources.
 *
 * No public API runs a unified search, so this uses the internal OC\Search\SearchComposer and
 * OC\Search\SearchQuery, the way core/Controller/UnifiedSearchController.php does, and the internal
 * OC\AppFramework\Bootstrap\Coordinator, from which the composer takes its search providers.
 */
class UnifiedSearch {
	public function __construct(
		private SearchComposer $composer,
		private Coordinator $coordinator,
		private ContainerInterface $container,
	) {
	}

	/**
	 * The ids in SearchSources that Nextcloud can search now. It leaves out a search provider that
	 * the admin did not allow (unified_search.providers_allowed) or that hides itself from the
	 * user, as Talk's do. No search provider sees the query here.
	 *
	 * @return list<string>
	 */
	public function available(IUser $user): array {
		$local = [];
		$arguments = self::listArguments(new \ReflectionMethod($this->composer, 'getProviders'), $user);
		foreach ($this->composer->getProviders(...$arguments) as $provider) {
			// Nextcloud sets isExternalProvider from OCP\Search\IExternalProvider. An external
			// provider sends the query to a service outside Nextcloud.
			$local[$provider['id']] = ($provider['isExternalProvider'] ?? true) === false;
		}
		$apps = $this->registeringApps();
		return array_values(array_filter(
			array_keys(SearchSources::ALL),
			static fn (string $id): bool => ($local[$id] ?? false) && ($apps[$id] ?? []) === [SearchSources::ALL[$id]['from']],
		));
	}

	/**
	 * The arguments of SearchComposer::getProviders(). Nextcloud 34.0.7 and 35.0.4 put the user
	 * before the route; 34.0.6 and 35.0.3 take no user.
	 *
	 * @internal public for the unit tests
	 * @return list<mixed>
	 */
	public static function listArguments(\ReflectionFunctionAbstract $method, IUser $user): array {
		$values = ['user' => $user, 'route' => '', 'routeParameters' => []];
		return array_map(static fn (\ReflectionParameter $parameter): mixed => $values[$parameter->getName()], $method->getParameters());
	}

	/**
	 * When two apps register the same id, the composer lists the last one and searches the first.
	 * So the apps come from the registrations, and an id must have one only.
	 *
	 * @return array<string, list<string>> search provider id => the apps that register it
	 */
	private function registeringApps(): array {
		$apps = [];
		foreach ($this->coordinator->getRegistrationContext()?->getSearchProviders() ?? [] as $registration) {
			try {
				$id = $this->container->get($registration->getService())->getId();
			} catch (\Throwable) {
				// The composer skips it too, and logs it.
				continue;
			}
			$apps[$id][] = $registration->getAppId();
		}
		return $apps;
	}

	/**
	 * One page of one search provider's hits, newest first where it sorts by date.
	 *
	 * @return array{entries: list<SearchResultEntry>, isPaginated: bool, cursor: int|string|null}
	 */
	public function page(IUser $user, string $id, string $query, int $limit, int|string|null $cursor): array {
		$filters = $this->composer->buildFilterList($id, [IFilter::BUILTIN_TERM => $query]);
		if ($filters->count() === 0) {
			// Nextcloud drops a term shorter than its unified_search_min_search_length setting.
			throw new InvalidToolArgumentException('query is too short for this Nextcloud');
		}
		return $this->composer->search($user, $id, new SearchQuery($filters, ISearchQuery::SORT_DATE_DESC, $limit, $cursor))->jsonSerialize();
	}
}
