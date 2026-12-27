<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\OAuth;

use GuzzleHttp\Psr7\DroppingStream;
use GuzzleHttp\Psr7\Utils;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Http\Client\IClientService;
use OCP\IUser;
use OCP\Security\IRemoteHostValidator;
use OCP\Security\RateLimiting\ILimiter;
use OCP\Security\RateLimiting\IRateLimitExceededException;
use Psr\Http\Message\ResponseInterface;

/**
 * Finds the client of a `client_id`: a registered one, or one known by its Client ID Metadata
 * Document (draft-ietf-oauth-client-id-metadata-document; spec: oauth, "Document URL",
 * "Document fetch", "Document contents" and "Document clients at the token endpoint").
 *
 * A document client is stored under the SHA-256 of its URL in hex: 64 characters, which fits the
 * client_id columns and cannot be a registered id (32 characters). It is reached only through its
 * URL, never through that stored id.
 */
class ClientResolver {
	public const RATE_LIMIT = 60;
	private const RATE_PERIOD = 3600;
	private const MAX_URL_LENGTH = 2000;
	private const MAX_BYTES = 5120;
	private const TIMEOUT = 5;
	private const MAX_REDIRECT_URIS = 10;
	private const MAX_NAME_LENGTH = 200;
	private const BAD_URL = 'The client\'s metadata document URL is not allowed';
	private const NOT_FETCHED = 'The client\'s metadata could not be fetched';

	public function __construct(
		private IOAuthStore $store,
		private IClientService $http,
		private IRemoteHostValidator $hosts,
		private ILimiter $limiter,
		private OAuthUrls $urls,
		private ITimeFactory $time,
	) {
	}

	public static function isDocumentUrl(string $clientId): bool {
		return str_starts_with($clientId, 'https://');
	}

	/**
	 * The id a client is stored under, or null for an id no client may use.
	 */
	public static function storedId(string $clientId): ?string {
		if (self::isDocumentUrl($clientId)) {
			return hash('sha256', $clientId);
		}
		return preg_match('/^[0-9a-f]{64}$/D', $clientId) === 1 ? null : $clientId;
	}

	/**
	 * The stored client of a client_id, without fetching anything.
	 */
	public function find(string $clientId): ?Client {
		$id = self::storedId($clientId);
		$client = $id === null || $id === '' ? null : $this->store->findClient($id);
		if ($client === null || !self::isDocumentUrl($clientId)) {
			return $client;
		}
		return new Client($client->clientId, $client->name, $client->redirectUris, $client->createdAt, $clientId);
	}

	/**
	 * Fetches the metadata document at $url, checks it and stores its client.
	 *
	 * @throws AuthorizationPageError with a message for the error page
	 */
	public function fetch(string $url, IUser $user): Client {
		$host = $this->checkUrl($url);
		try {
			$this->limiter->registerUserRequest('chorus-oauth-client-metadata', self::RATE_LIMIT, self::RATE_PERIOD, $user);
		} catch (IRateLimitExceededException) {
			throw new AuthorizationPageError('Too many client metadata fetches. Try again later.');
		}

		// Nextcloud's client reads the whole body before it returns, also with its 'stream' option. This
		// sink takes one byte over the limit, unpacked, and then ends the transfer. No public API limits
		// a response, hence the internal GuzzleHttp\Psr7 classes, which Nextcloud 34 and 35 bundle.
		$body = Utils::streamFor('');
		$status = 0;
		$failed = false;
		try {
			$this->http->newClient()->get($url, [
				'headers' => ['Accept' => 'application/json'],
				'allow_redirects' => false,
				'timeout' => self::TIMEOUT,
				'sink' => new DroppingStream($body, self::MAX_BYTES + 1),
				// The status of a transfer the sink ended, which has no response.
				'on_headers' => static function (ResponseInterface $response) use (&$status): void {
					$status = $response->getStatusCode();
				},
				// Nextcloud's client refuses local addresses after DNS resolution too.
				'nextcloud' => ['allow_local_address' => false],
			]);
		} catch (\Throwable) {
			$failed = true;
		}
		$tooLarge = $body->getSize() > self::MAX_BYTES;
		if ($status !== 200 || ($failed && !$tooLarge)) {
			throw new AuthorizationPageError(self::NOT_FETCHED);
		}
		if ($tooLarge) {
			throw self::invalid('it is larger than ' . self::MAX_BYTES . ' bytes');
		}
		$text = (string)$body;

		$client = $this->check($url, $host, $text);
		$this->store->saveClient($client);
		return new Client($client->clientId, $client->name, $client->redirectUris, $client->createdAt, $url);
	}

	/**
	 * @return string the host
	 * @throws AuthorizationPageError
	 */
	private function checkUrl(string $url): string {
		// RFC 3986 characters only, without '?' and '#': no query, no fragment.
		if (strlen($url) > self::MAX_URL_LENGTH || preg_match('~^https://[A-Za-z0-9\-._\~:/\[\]@!$&\'()*+,;=%]+$~D', $url) !== 1) {
			throw new AuthorizationPageError(self::BAD_URL);
		}
		$parts = parse_url($url);
		if ($parts === false || !isset($parts['host'], $parts['path']) || isset($parts['user']) || isset($parts['pass'])
			|| isset($parts['query']) || isset($parts['fragment']) || $parts['path'] === '/') {
			throw new AuthorizationPageError(self::BAD_URL);
		}
		// The authority must be exactly the host and port, so the host checked is the host fetched.
		$authority = $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
		if (preg_match('~^https://([^/]*)~', $url, $m) !== 1 || strcasecmp($m[1], $authority) !== 0
			|| preg_match('~^(\[[0-9A-Fa-f:.]+\]|[A-Za-z0-9]([A-Za-z0-9\-]*[A-Za-z0-9])?(\.[A-Za-z0-9]([A-Za-z0-9\-]*[A-Za-z0-9])?)*)$~D', $parts['host']) !== 1) {
			throw new AuthorizationPageError(self::BAD_URL);
		}
		foreach (explode('/', $parts['path']) as $segment) {
			$decoded = strtolower(rawurldecode($segment));
			if ($decoded === '.' || $decoded === '..') {
				throw new AuthorizationPageError(self::BAD_URL);
			}
		}
		$host = strtolower($parts['host']);
		$own = strtolower((string)parse_url($this->urls->issuer(), PHP_URL_HOST));
		if ($host === $own || !$this->hosts->isValid($host)) {
			throw new AuthorizationPageError(self::BAD_URL);
		}
		return $host;
	}

	/**
	 * @throws AuthorizationPageError
	 */
	private function check(string $url, string $host, string $text): Client {
		try {
			$document = json_decode($text, true, 8, JSON_THROW_ON_ERROR);
		} catch (\JsonException) {
			$document = null;
		}
		if (!is_array($document) || array_is_list($document)) {
			throw self::invalid('it is not a JSON object');
		}
		// Simple string comparison, as the draft requires: no normalisation.
		if (($document['client_id'] ?? null) !== $url) {
			throw self::invalid('client_id must be its own URL');
		}
		if (array_key_exists('client_secret', $document) || array_key_exists('client_secret_expires_at', $document)) {
			throw self::invalid('a public client has no client_secret');
		}
		if (array_key_exists('token_endpoint_auth_method', $document) && $document['token_endpoint_auth_method'] !== 'none') {
			throw self::invalid('token_endpoint_auth_method must be none');
		}
		if (array_key_exists('token_endpoint_auth_methods_supported', $document)
			&& (!is_array($document['token_endpoint_auth_methods_supported']) || !in_array('none', $document['token_endpoint_auth_methods_supported'], true))) {
			throw self::invalid('token_endpoint_auth_methods_supported must hold none');
		}
		$uris = $document['redirect_uris'] ?? null;
		if (!is_array($uris) || $uris === [] || !array_is_list($uris) || count($uris) > self::MAX_REDIRECT_URIS) {
			throw self::invalid('redirect_uris must list 1 to ' . self::MAX_REDIRECT_URIS . ' allowed URIs');
		}
		foreach ($uris as $uri) {
			if (!is_string($uri) || !ClientRegistration::isAllowedRedirectUri($uri)) {
				throw self::invalid('redirect_uris must list 1 to ' . self::MAX_REDIRECT_URIS . ' allowed URIs');
			}
		}
		if (array_key_exists('grant_types', $document)) {
			$grants = $document['grant_types'];
			if (!is_array($grants) || !in_array('authorization_code', $grants, true) || array_diff($grants, ['authorization_code', 'refresh_token']) !== []) {
				throw self::invalid('grant_types must hold authorization_code and only supported types');
			}
		}
		if (array_key_exists('response_types', $document)
			&& (!is_array($document['response_types']) || !in_array('code', $document['response_types'], true))) {
			throw self::invalid('response_types must hold code');
		}

		$name = $document['client_name'] ?? null;
		$name = is_string($name) ? trim($name) : '';
		return new Client(
			hash('sha256', $url),
			$name === '' ? $host : mb_substr($name, 0, self::MAX_NAME_LENGTH),
			array_values(array_unique($uris)),
			$this->time->getTime(),
		);
	}

	private static function invalid(string $reason): AuthorizationPageError {
		return new AuthorizationPageError('The client\'s metadata document is not valid: ' . $reason);
	}
}
