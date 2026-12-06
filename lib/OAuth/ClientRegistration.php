<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\OAuth;

use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Security\ISecureRandom;

/**
 * RFC 7591 dynamic registration of public clients (spec: oauth, "Client registration").
 */
class ClientRegistration {
	private const MAX_REDIRECT_URIS = 10;
	private const MAX_URI_LENGTH = 2000;
	private const MAX_NAME_LENGTH = 200;
	private const LOOPBACK_HOSTS = ['localhost', '127.0.0.1', '[::1]'];

	public function __construct(
		private IOAuthStore $store,
		private ITimeFactory $time,
		private ISecureRandom $random,
	) {
	}

	/**
	 * @param array<string, mixed> $metadata
	 * @throws OAuthError invalid_redirect_uri or invalid_client_metadata
	 */
	public function register(array $metadata): Client {
		$uris = $metadata['redirect_uris'] ?? null;
		if (!is_array($uris) || $uris === [] || !array_is_list($uris) || count($uris) > self::MAX_REDIRECT_URIS) {
			throw new OAuthError('invalid_redirect_uri', 'redirect_uris must list 1 to ' . self::MAX_REDIRECT_URIS . ' URIs');
		}
		foreach ($uris as $uri) {
			if (!is_string($uri) || !self::isAllowedRedirectUri($uri)) {
				throw new OAuthError('invalid_redirect_uri', 'Each redirect URI must be https, or http on localhost, 127.0.0.1 or [::1], without a fragment');
			}
		}

		$method = $metadata['token_endpoint_auth_method'] ?? 'none';
		if ($method !== 'none') {
			throw new OAuthError('invalid_client_metadata', 'Only public clients: token_endpoint_auth_method must be none');
		}
		$grantTypes = $metadata['grant_types'] ?? ['authorization_code'];
		if (!is_array($grantTypes) || array_diff($grantTypes, ['authorization_code', 'refresh_token']) !== []) {
			throw new OAuthError('invalid_client_metadata', 'grant_types may hold only authorization_code and refresh_token');
		}
		$responseTypes = $metadata['response_types'] ?? ['code'];
		if (!is_array($responseTypes) || array_diff($responseTypes, ['code']) !== []) {
			throw new OAuthError('invalid_client_metadata', 'response_types may hold only code');
		}

		$name = $metadata['client_name'] ?? null;
		$name = is_string($name) ? trim($name) : '';
		$client = new Client(
			$this->random->generate(32, ISecureRandom::CHAR_ALPHANUMERIC),
			$name === '' ? 'MCP client' : mb_substr($name, 0, self::MAX_NAME_LENGTH),
			array_values(array_unique($uris)),
			$this->time->getTime(),
		);
		$this->store->addClient($client);
		return $client;
	}

	/**
	 * Browsers parse a redirect URI with the WHATWG URL rules, not with parse_url(). The two agree
	 * only on plain URIs, so anything else is refused: the host Chorus checks and shows on the
	 * consent page must be the host the browser goes to.
	 */
	public static function isAllowedRedirectUri(string $uri): bool {
		// RFC 3986 characters only, without '#': no backslash, space, control or non-ASCII character.
		if (strlen($uri) > self::MAX_URI_LENGTH || preg_match('~^[A-Za-z0-9\-._\~:/?\[\]@!$&\'()*+,;=%]+$~D', $uri) !== 1) {
			return false;
		}
		$parts = parse_url($uri);
		if ($parts === false || !isset($parts['scheme'], $parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
			return false;
		}
		// The authority must be exactly the host and port, and the host a plain name or IP address.
		$authority = $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
		if (preg_match('~^[A-Za-z][A-Za-z0-9+.\-]*://([^/?]*)~', $uri, $m) !== 1 || strcasecmp($m[1], $authority) !== 0) {
			return false;
		}
		if (preg_match('~^(\[[0-9A-Fa-f:.]+\]|[A-Za-z0-9]([A-Za-z0-9\-]*[A-Za-z0-9])?(\.[A-Za-z0-9]([A-Za-z0-9\-]*[A-Za-z0-9])?)*)$~D', $parts['host']) !== 1) {
			return false;
		}
		$scheme = strtolower($parts['scheme']);
		$host = strtolower($parts['host']);
		return $scheme === 'https' || ($scheme === 'http' && in_array($host, self::LOOPBACK_HOSTS, true));
	}
}
