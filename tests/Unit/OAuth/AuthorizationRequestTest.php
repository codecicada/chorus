<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\OAuth;

use OCA\Chorus\OAuth\AuthorizationPageError;
use OCA\Chorus\OAuth\AuthorizationRedirectError;
use OCA\Chorus\OAuth\AuthorizationRequest;
use OCA\Chorus\OAuth\Client;
use OCA\Chorus\OAuth\ClientResolver;
use OCA\Chorus\OAuth\OAuthUrls;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IUser;
use OCP\Security\IRemoteHostValidator;
use OCP\Security\RateLimiting\ILimiter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * spec: oauth, "Authorization request", "Document fetch" and "Document clients at the token endpoint".
 */
class AuthorizationRequestTest extends TestCase {
	private const RESOURCE = 'https://cloud.example/index.php/apps/chorus/mcp';
	private const CALLBACK = 'http://127.0.0.1:33418/callback';
	private const DOCUMENT = 'https://app.example/client.json';

	private FakeOAuthStore $store;
	private int $fetches = 0;
	private int $status = 200;

	protected function setUp(): void {
		$this->store = new FakeOAuthStore();
		$this->store->addClient(new Client('desk', 'Desk', [self::CALLBACK], 1796000000));
		$this->store->addClient(new Client('two', 'Two', ['https://a.example/cb', 'https://b.example/cb'], 1796000000));
		$this->store->addClient(new Client('old', 'Old', ['https://evil.example\@a.example/cb'], 1796000000));
	}

	/**
	 * @param array<string, mixed> $override
	 * @return array<string, mixed>
	 */
	private static function params(array $override = []): array {
		return array_merge([
			'response_type' => 'code',
			'client_id' => 'desk',
			'redirect_uri' => self::CALLBACK,
			'code_challenge' => str_repeat('a', 43),
			'code_challenge_method' => 'S256',
			'state' => 'xyz',
			'resource' => self::RESOURCE,
			'scope' => 'mcp',
		], $override);
	}

	private function check(array $params, bool $hasChorus = true, ?IUser $fetchFor = null): AuthorizationRequest {
		$urls = $this->createMock(OAuthUrls::class);
		$urls->method('resource')->willReturn(self::RESOURCE);
		$urls->method('isResource')->willReturnCallback(static fn (string $url): bool => $url === self::RESOURCE);
		$urls->method('issuer')->willReturn('https://cloud.example/index.php/apps/chorus');
		return AuthorizationRequest::from($params, $this->resolver($urls), $urls, $hasChorus, $fetchFor);
	}

	/** A resolver whose HTTP client serves the Desk metadata document at self::DOCUMENT. */
	private function resolver(OAuthUrls $urls): ClientResolver {
		$http = $this->createMock(IClient::class);
		$http->method('get')->willReturnCallback(function (): IResponse {
			$this->fetches++;
			$stream = fopen('php://memory', 'r+');
			fwrite($stream, (string)json_encode(['client_id' => self::DOCUMENT, 'client_name' => 'Desk', 'redirect_uris' => [self::CALLBACK]], JSON_UNESCAPED_SLASHES));
			rewind($stream);
			$response = $this->createMock(IResponse::class);
			$response->method('getStatusCode')->willReturn($this->status);
			$response->method('getBody')->willReturn($stream);
			return $response;
		});
		$service = $this->createMock(IClientService::class);
		$service->method('newClient')->willReturn($http);
		$hosts = $this->createMock(IRemoteHostValidator::class);
		$hosts->method('isValid')->willReturn(true);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(1796000000);
		return new ClientResolver($this->store, $service, $hosts, $this->createMock(ILimiter::class), $urls, $time);
	}

	public function testADocumentClientIsFetchedForTheSignedInUser(): void {
		$request = $this->check(self::params(['client_id' => self::DOCUMENT]), fetchFor: $this->createMock(IUser::class));

		$this->assertSame(1, $this->fetches);
		$this->assertSame('Desk', $request->client->name);
		$this->assertSame(self::DOCUMENT, $request->client->documentUrl);
		$this->assertSame(hash('sha256', self::DOCUMENT), $request->client->clientId);
	}

	public function testWithoutAUserToFetchForADocumentClientIsLookedUp(): void {
		$this->assertPage(self::params(['client_id' => self::DOCUMENT]));
		$this->store->addClient(new Client(hash('sha256', self::DOCUMENT), 'Desk', [self::CALLBACK], 1796000000));

		$request = $this->check(self::params(['client_id' => self::DOCUMENT]));

		$this->assertSame(0, $this->fetches);
		$this->assertSame(self::DOCUMENT, $request->client->documentUrl);
	}

	public function testAFailedFetchShowsAPage(): void {
		$this->status = 404;
		$this->expectExceptionObject(new AuthorizationPageError('The client\'s metadata could not be fetched'));
		$this->check(self::params(['client_id' => self::DOCUMENT]), fetchFor: $this->createMock(IUser::class));
	}

	public function testTheStoredIdOfADocumentClientIsNotAClientId(): void {
		$this->store->addClient(new Client(hash('sha256', self::DOCUMENT), 'Desk', [self::CALLBACK], 1796000000));
		$this->assertPage(self::params(['client_id' => hash('sha256', self::DOCUMENT)]));
	}

	public function testAValidRequest(): void {
		$request = $this->check(self::params());

		$this->assertSame('Desk', $request->client->name);
		$this->assertSame(self::CALLBACK, $request->redirectUri);
		$this->assertSame(str_repeat('a', 43), $request->codeChallenge);
		$this->assertSame('xyz', $request->state);
		$this->assertSame('127.0.0.1', $request->redirectHost());
	}

	public function testResourceAndStateAreOptional(): void {
		$request = $this->check(self::params(['resource' => null, 'state' => null]));
		$this->assertNull($request->state);
	}

	public function testTheOnlyRedirectUriIsTheDefault(): void {
		$this->assertSame(self::CALLBACK, $this->check(self::params(['redirect_uri' => null]))->redirectUri);
		$this->assertPage(self::params(['client_id' => 'two', 'redirect_uri' => null]));
	}

	/** @return iterable<string, array{array<string, mixed>}> */
	public static function pageErrors(): iterable {
		yield 'unknown client' => [['client_id' => 'nope']];
		yield 'no client' => [['client_id' => null]];
		yield 'unregistered redirect URI' => [['redirect_uri' => 'http://127.0.0.1:33418/other']];
		yield 'redirect URI prefix' => [['redirect_uri' => self::CALLBACK . '/x']];
		yield 'stored redirect URI the rules now refuse' => [['client_id' => 'old', 'redirect_uri' => 'https://evil.example\@a.example/cb']];
	}

	#[DataProvider('pageErrors')]
	public function testErrorsThatShowAPage(array $override): void {
		$this->assertPage(self::params($override));
	}

	/** @return iterable<string, array{array<string, mixed>, string, bool}> */
	public static function redirectErrors(): iterable {
		yield 'response type' => [['response_type' => 'token'], 'unsupported_response_type', true];
		yield 'no PKCE' => [['code_challenge' => null], 'invalid_request', true];
		yield 'short challenge' => [['code_challenge' => 'abc'], 'invalid_request', true];
		yield 'plain PKCE' => [['code_challenge_method' => 'plain'], 'invalid_request', true];
		yield 'no PKCE method' => [['code_challenge_method' => null], 'invalid_request', true];
		yield 'other resource' => [['resource' => 'https://other.example/mcp'], 'invalid_target', true];
		yield 'user without Chorus' => [[], 'access_denied', false];
	}

	#[DataProvider('redirectErrors')]
	public function testErrorsThatRedirect(array $override, string $error, bool $hasChorus): void {
		try {
			$this->check(self::params($override), $hasChorus);
			$this->fail('expected a redirect');
		} catch (AuthorizationRedirectError $e) {
			$this->assertSame($error, $e->error);
			$url = $e->location('https://cloud.example/index.php/apps/chorus');
			$this->assertStringStartsWith(self::CALLBACK . '?', $url);
			parse_str((string)parse_url($url, PHP_URL_QUERY), $query);
			$this->assertSame($error, $query['error']);
			$this->assertSame('xyz', $query['state']);
			$this->assertSame('https://cloud.example/index.php/apps/chorus', $query['iss']);
		}
	}

	public function testRedirectKeepsTheUrisOwnQuery(): void {
		$this->store->addClient(new Client('q', 'Q', ['https://app.example/cb?tenant=1'], 1796000000));
		$request = $this->check(self::params(['client_id' => 'q', 'redirect_uri' => 'https://app.example/cb?tenant=1', 'state' => null]));
		$this->assertSame('https://app.example/cb?tenant=1&code=c&iss=https%3A%2F%2Fi.example', $request->location(['code' => 'c'], 'https://i.example'));
	}

	private function assertPage(array $params): void {
		$this->expectException(AuthorizationPageError::class);
		$this->check($params);
	}
}
