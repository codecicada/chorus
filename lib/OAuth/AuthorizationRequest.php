<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\OAuth;

use OCP\IUser;

/**
 * A checked authorization request (spec: oauth, "Authorization request").
 *
 * The client and the redirect URI are checked first: until both are known, an error cannot be sent
 * back to the client and shows a page instead. Every later error goes back to the redirect URI.
 */
final class AuthorizationRequest {
	private function __construct(
		public readonly Client $client,
		public readonly string $redirectUri,
		public readonly string $codeChallenge,
		public readonly ?string $state,
	) {
	}

	/**
	 * @param array<string, mixed> $params the request's query or form parameters
	 * @param OAuthUrls $urls knows the MCP endpoint's URL, in either form
	 * @param ?IUser $fetchFor the user a metadata document is fetched for; null looks up a stored
	 *                         document client without fetching it
	 * @throws AuthorizationPageError|AuthorizationRedirectError
	 */
	public static function from(array $params, ClientResolver $clients, OAuthUrls $urls, bool $userHasChorus, ?IUser $fetchFor = null): self {
		$clientId = $params['client_id'] ?? null;
		if (!is_string($clientId) || $clientId === '') {
			$client = null;
		} elseif ($fetchFor !== null && ClientResolver::isDocumentUrl($clientId)) {
			$client = $clients->fetch($clientId, $fetchFor);
		} else {
			$client = $clients->find($clientId);
		}
		if ($client === null) {
			throw new AuthorizationPageError('Unknown client');
		}

		$redirectUri = $params['redirect_uri'] ?? null;
		if ($redirectUri === null || $redirectUri === '') {
			if (count($client->redirectUris) !== 1) {
				throw new AuthorizationPageError('redirect_uri is required for this client');
			}
			$redirectUri = $client->redirectUris[0];
		}
		// Exact match only, as OAuth 2.1 requires.
		if (!is_string($redirectUri) || !in_array($redirectUri, $client->redirectUris, true)) {
			throw new AuthorizationPageError('redirect_uri is not registered for this client');
		}
		// A client registered before the redirect URI rules were tightened may hold one they refuse.
		if (!ClientRegistration::isAllowedRedirectUri($redirectUri)) {
			throw new AuthorizationPageError('redirect_uri is not allowed');
		}

		$state = $params['state'] ?? null;
		$state = is_string($state) && $state !== '' ? $state : null;
		$fail = static fn (string $error, string $description): AuthorizationRedirectError => new AuthorizationRedirectError($error, $description, $redirectUri, $state);

		if (($params['response_type'] ?? null) !== 'code') {
			throw $fail('unsupported_response_type', 'response_type must be code');
		}
		$challenge = $params['code_challenge'] ?? null;
		if (!is_string($challenge) || preg_match('/^[A-Za-z0-9._~-]{43,128}$/', $challenge) !== 1) {
			throw $fail('invalid_request', 'code_challenge is required (PKCE)');
		}
		if (($params['code_challenge_method'] ?? null) !== 'S256') {
			throw $fail('invalid_request', 'code_challenge_method must be S256');
		}
		$requested = $params['resource'] ?? null;
		if ($requested !== null && $requested !== '' && (!is_string($requested) || !$urls->isResource($requested))) {
			throw $fail('invalid_target', 'resource must be ' . $urls->resource());
		}
		if (!$userHasChorus) {
			throw $fail('access_denied', 'Chorus is not enabled for this user');
		}

		return new self($client, $redirectUri, $challenge, $state);
	}

	public function redirectHost(): string {
		return (string)parse_url($this->redirectUri, PHP_URL_HOST);
	}

	/**
	 * Whether every redirect URI of the client is on the user's own computer.
	 */
	public function loopbackOnly(): bool {
		foreach ($this->client->redirectUris as $uri) {
			if (!in_array(strtolower((string)parse_url($uri, PHP_URL_HOST)), ClientRegistration::LOOPBACK_HOSTS, true)) {
				return false;
			}
		}
		return true;
	}

	/**
	 * @param array<string, string> $params for example the code
	 */
	public function location(array $params, string $issuer): string {
		return self::withQuery($this->redirectUri, [...$params, 'state' => $this->state, 'iss' => $issuer]);
	}

	/**
	 * Adds parameters to a URI's query, keeping its own. Null values are left out.
	 *
	 * @param array<string, ?string> $params
	 */
	public static function withQuery(string $uri, array $params): string {
		$query = http_build_query(array_filter($params, static fn (?string $v): bool => $v !== null), '', '&', PHP_QUERY_RFC3986);
		return $uri . (str_contains($uri, '?') ? '&' : '?') . $query;
	}
}
