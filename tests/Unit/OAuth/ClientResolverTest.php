<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\OAuth;

use GuzzleHttp\Psr7\Response as HttpResponse;
use OCA\Chorus\OAuth\AuthorizationPageError;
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
use OCP\Security\RateLimiting\IRateLimitExceededException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Spec: oauth, "Document URL", "Document fetch", "Document contents" and "Document clients at
 * the token endpoint".
 */
class ClientResolverTest extends TestCase {
	private const URL = 'https://app.example/client.json';
	private const CALLBACK = 'http://127.0.0.1:33418/callback';

	private FakeOAuthStore $store;
	private IClient&MockObject $http;
	private IRemoteHostValidator&MockObject $hosts;
	private ILimiter&MockObject $limiter;
	private IUser&MockObject $alice;
	private ClientResolver $resolver;
	/** @var list<array{string, array<string, mixed>}> */
	private array $requests = [];
	/** How many bytes of the body the client took before it ended the transfer. */
	private int $received = 0;

	protected function setUp(): void {
		$this->store = new FakeOAuthStore();
		$this->http = $this->createMock(IClient::class);
		$service = $this->createMock(IClientService::class);
		$service->method('newClient')->willReturn($this->http);
		$this->hosts = $this->createMock(IRemoteHostValidator::class);
		$this->hosts->method('isValid')->willReturnCallback(static fn (string $host): bool => !in_array($host, ['localhost', '127.0.0.1', '10.0.0.1'], true));
		$this->limiter = $this->createMock(ILimiter::class);
		$urls = $this->createMock(OAuthUrls::class);
		$urls->method('issuer')->willReturn('https://cloud.example/index.php/apps/chorus');
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(1796000000);
		$this->alice = $this->createMock(IUser::class);
		$this->alice->method('getUID')->willReturn('alice');
		$this->resolver = new ClientResolver($this->store, $service, $this->hosts, $this->limiter, $urls, $time);
	}

	/**
	 * @param array<string, mixed> $override
	 */
	private function serve(array $override = [], int $status = 200, ?string $body = null): void {
		$document = array_merge([
			'client_id' => self::URL,
			'client_name' => 'Desk',
			'redirect_uris' => [self::CALLBACK],
			'grant_types' => ['authorization_code', 'refresh_token'],
			'response_types' => ['code'],
			'token_endpoint_auth_method' => 'none',
		], $override);
		// A null value stands for a field left out.
		$document = array_filter($document, static fn ($value): bool => $value !== null);
		$this->answer($status, $body ?? json_encode($document, JSON_UNESCAPED_SLASHES));
	}

	/**
	 * Answers as Nextcloud's client does: the status first, then the body in pieces into the sink. A
	 * sink that takes less than it is given ends the transfer with an error, and so does an error status.
	 */
	private function answer(int $status, string $body, bool $breaksOff = false): void {
		$this->http->method('get')->willReturnCallback(function (string $url, array $options) use ($status, $body, $breaksOff): IResponse {
			$this->requests[] = [$url, $options];
			$options['on_headers'](new HttpResponse($status));
			foreach (str_split($body, 1000) as $piece) {
				$taken = $options['sink']->write($piece);
				$this->received += $taken;
				if ($taken !== strlen($piece)) {
					throw new \RuntimeException('cURL error 23: Failure writing output to destination');
				}
			}
			if ($breaksOff) {
				throw new \RuntimeException('cURL error 28: Operation timed out');
			}
			if ($status >= 400) {
				throw new \RuntimeException('Client error');
			}
			$response = $this->createMock(IResponse::class);
			$response->method('getStatusCode')->willReturn($status);
			return $response;
		});
	}

	private function assertRefused(string $message, string $url = self::URL): void {
		try {
			$this->resolver->fetch($url, $this->alice);
			$this->fail('expected a refusal');
		} catch (AuthorizationPageError $e) {
			$this->assertSame($message, $e->getMessage());
		}
	}

	public function testTellsDocumentUrlsFromRegisteredIds(): void {
		$this->assertTrue(ClientResolver::isDocumentUrl(self::URL));
		$this->assertFalse(ClientResolver::isDocumentUrl('abcdefghijklmnopqrstuvwxyz012345'));
		$this->assertFalse(ClientResolver::isDocumentUrl('http://app.example/client.json'));
		$this->assertSame(hash('sha256', self::URL), ClientResolver::storedId(self::URL));
		$this->assertSame('abcdefghijklmnopqrstuvwxyz012345', ClientResolver::storedId('abcdefghijklmnopqrstuvwxyz012345'));
		// A stored document client is reached only through its URL.
		$this->assertNull(ClientResolver::storedId(hash('sha256', self::URL)));
	}

	public function testFetchesChecksAndStoresADocument(): void {
		$this->serve();
		$this->limiter->expects($this->once())->method('registerUserRequest')->with('chorus-oauth-client-metadata', 60, 3600, $this->alice);

		$client = $this->resolver->fetch(self::URL, $this->alice);

		$this->assertSame(hash('sha256', self::URL), $client->clientId);
		$this->assertSame('Desk', $client->name);
		$this->assertSame([self::CALLBACK], $client->redirectUris);
		$this->assertSame(self::URL, $client->documentUrl);
		$this->assertSame('app.example', $client->documentHost());
		$this->assertEquals($client, $this->resolver->find(self::URL));
		[$url, $options] = $this->requests[0];
		$this->assertSame(self::URL, $url);
		$this->assertFalse($options['allow_redirects']);
		$this->assertSame(5, $options['timeout']);
		$this->assertSame('application/json', $options['headers']['Accept']);
		$this->assertFalse($options['nextcloud']['allow_local_address']);
	}

	public function testARefetchReplacesTheStoredClient(): void {
		$this->store->addClient(new Client(hash('sha256', self::URL), 'Old name', ['https://old.example/cb'], 1795000000));
		$this->serve();
		$this->resolver->fetch(self::URL, $this->alice);
		$stored = $this->store->findClient(hash('sha256', self::URL));
		$this->assertSame('Desk', $stored?->name);
		$this->assertSame(1796000000, $stored?->createdAt);
	}

	public function testTheNameDefaultsToTheHost(): void {
		$this->serve(['client_name' => null]);
		$this->assertSame('app.example', $this->resolver->fetch(self::URL, $this->alice)->name);
	}

	public function testFindNeverFetches(): void {
		$this->http->expects($this->never())->method('get');
		$this->assertNull($this->resolver->find(self::URL));
		$this->assertNull($this->resolver->find('nosuchclient'));
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function refusedUrls(): array {
		return [
			'root path' => ['https://app.example/'],
			'no path' => ['https://app.example'],
			'query' => ['https://app.example/client.json?x=1'],
			'fragment' => ['https://app.example/client.json#x'],
			'userinfo' => ['https://me@app.example/client.json'],
			'dot segment' => ['https://app.example/a/../client.json'],
			'single dot' => ['https://app.example/./client.json'],
			'encoded dot' => ['https://app.example/a/%2e%2e/client.json'],
			'local host' => ['https://localhost/client.json'],
			'private address' => ['https://10.0.0.1/client.json'],
			'own host' => ['https://cloud.example/client.json'],
			'space' => ['https://app.example/my client.json'],
			'too long' => ['https://app.example/' . str_repeat('a', 2000)],
		];
	}

	#[DataProvider('refusedUrls')]
	public function testRefusesADocumentUrl(string $url): void {
		$this->http->expects($this->never())->method('get');
		$this->assertRefused('The client\'s metadata document URL is not allowed', $url);
	}

	public function testRefusesAFailedFetch(): void {
		$this->http->method('get')->willThrowException(new \RuntimeException('Connection refused'));
		$this->assertRefused('The client\'s metadata could not be fetched');
	}

	/**
	 * @return array<string, array{int}>
	 */
	public static function refusedStatuses(): array {
		return ['redirect' => [302], 'not found' => [404], 'no content' => [204]];
	}

	#[DataProvider('refusedStatuses')]
	public function testRefusesAStatusOtherThan200(int $status): void {
		$this->serve(status: $status);
		$this->assertRefused('The client\'s metadata could not be fetched');
	}

	/**
	 * @return array<string, array{int}>
	 */
	public static function largeBodies(): array {
		return ['one byte over' => [5121], 'one piece over' => [6000], 'far over' => [2_000_000]];
	}

	#[DataProvider('largeBodies')]
	public function testEndsTheTransferOfABodyOver5120Bytes(int $length): void {
		$this->answer(200, str_repeat(' ', $length));
		$this->assertRefused('The client\'s metadata document is not valid: it is larger than 5120 bytes');
		$this->assertSame(5121, $this->received);
	}

	public function testTakesABodyOf5120Bytes(): void {
		$document = json_encode(['client_id' => self::URL, 'redirect_uris' => [self::CALLBACK]], JSON_UNESCAPED_SLASHES);
		$this->answer(200, str_pad($document, 5120));
		$this->assertSame('app.example', $this->resolver->fetch(self::URL, $this->alice)->name);
	}

	public function testRefusesALargeErrorPageForItsStatus(): void {
		$this->answer(404, str_repeat(' ', 6000));
		$this->assertRefused('The client\'s metadata could not be fetched');
		$this->assertSame(5121, $this->received);
	}

	public function testRefusesATransferThatBreaksOff(): void {
		$document = json_encode(['client_id' => self::URL, 'redirect_uris' => [self::CALLBACK]], JSON_UNESCAPED_SLASHES);
		$this->answer(200, $document, breaksOff: true);
		$this->assertRefused('The client\'s metadata could not be fetched');
		$this->assertNull($this->store->findClient(hash('sha256', self::URL)));
	}

	public function testRefusesPastTheRateLimit(): void {
		$this->limiter->method('registerUserRequest')->willThrowException(new class extends \Exception implements IRateLimitExceededException {
		});
		$this->http->expects($this->never())->method('get');
		$this->assertRefused('Too many client metadata fetches. Try again later.');
	}

	/**
	 * @return array<string, array{array<string, mixed>|null, string, ?string}>
	 */
	public static function invalidDocuments(): array {
		return [
			'not JSON' => [null, 'it is not a JSON object', 'not json'],
			'a list' => [null, 'it is not a JSON object', '[1]'],
			'other client_id' => [['client_id' => 'https://other.example/client.json'], 'client_id must be its own URL', null],
			'no client_id' => [['client_id' => null], 'client_id must be its own URL', null],
			'secret' => [['client_secret' => 's3cret'], 'a public client has no client_secret', null],
			'secret expiry' => [['client_secret_expires_at' => 0], 'a public client has no client_secret', null],
			'shared secret' => [['token_endpoint_auth_method' => 'client_secret_basic'], 'token_endpoint_auth_method must be none', null],
			'no none among methods' => [['token_endpoint_auth_methods_supported' => ['private_key_jwt']], 'token_endpoint_auth_methods_supported must hold none', null],
			'no redirect' => [['redirect_uris' => []], 'redirect_uris must list 1 to 10 allowed URIs', null],
			'bad redirect' => [['redirect_uris' => ['http://example.com/cb']], 'redirect_uris must list 1 to 10 allowed URIs', null],
			'no code grant' => [['grant_types' => ['refresh_token']], 'grant_types must hold authorization_code and only supported types', null],
			'implicit grant' => [['grant_types' => ['authorization_code', 'implicit']], 'grant_types must hold authorization_code and only supported types', null],
			'no code response' => [['response_types' => ['token']], 'response_types must hold code', null],
		];
	}

	/**
	 * @param array<string, mixed>|null $override
	 */
	#[DataProvider('invalidDocuments')]
	public function testRefusesAnInvalidDocument(?array $override, string $reason, ?string $body): void {
		$this->serve($override ?? [], body: $body);
		$this->assertRefused('The client\'s metadata document is not valid: ' . $reason);
		$this->assertNull($this->store->findClient(hash('sha256', self::URL)));
	}

	public function testOptionalFieldsMayBeLeftOut(): void {
		$this->serve(['grant_types' => null, 'response_types' => null, 'token_endpoint_auth_method' => null]);
		$this->assertSame('Desk', $this->resolver->fetch(self::URL, $this->alice)->name);
	}
}
