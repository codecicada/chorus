<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Controller;

use OCA\Chorus\Controller\AuthorizationServerController;
use OCA\Chorus\Controller\UserSignInGuard;
use OCA\Chorus\OAuth\Client;
use OCA\Chorus\OAuth\ClientRegistration;
use OCA\Chorus\OAuth\ClientResolver;
use OCA\Chorus\OAuth\OAuthConfig;
use OCA\Chorus\OAuth\OAuthUrls;
use OCA\Chorus\OAuth\TokenService;
use OCA\Chorus\Tests\Unit\OAuth\FakeOAuthStore;
use OCP\App\IAppManager;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IRequest;
use OCP\ISession;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\Security\IRemoteHostValidator;
use OCP\Security\ISecureRandom;
use OCP\Security\RateLimiting\ILimiter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * spec: oauth. Nextcloud's middleware (CSRF, rate limits, brute force) does not run here; scripts/smoke.sh covers it.
 */
class AuthorizationServerControllerTest extends TestCase {
	private const ISSUER = 'https://cloud.example/index.php/apps/chorus';
	private const RESOURCE = self::ISSUER . '/mcp';
	private const CALLBACK = 'http://127.0.0.1:33418/callback';
	private const VERIFIER = 'dBjftJeZ4CVP-mJ92K1lA9ZJp3IhsNqbt0gbx2xWUxH';
	private const CHALLENGE = 'jLmo2wKx-TgARuHK3gd7FwxcTwkQs-T0fG_8JMi6IaQ';
	private const DOCUMENT = 'https://app.example/client.json';

	private FakeOAuthStore $store;
	private bool $enabled = true;
	private bool $registrationOn = true;
	private int $fetches = 0;
	private ?IUser $user = null;
	private bool $hasChorus = true;
	private bool $aliceEnabled = true;
	/** @var array<string, mixed> */
	private array $params = [];
	/** @var array<string, mixed> */
	private array $session = [];
	private int $counter = 0;

	protected function setUp(): void {
		$this->store = new FakeOAuthStore();
		$this->store->addClient(new Client('desk', 'Desk', [self::CALLBACK], 1796000000));
		$this->user = $this->createMock(IUser::class);
		$this->user->method('getUID')->willReturn('alice');
		$this->user->method('getDisplayName')->willReturn('Alice');
	}

	private function controller(): AuthorizationServerController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturnCallback(fn (): array => $this->params);
		$request->method('getParam')->willReturnCallback(fn (string $key, $default = null) => $this->params[$key] ?? $default);
		$request->method('getRequestUri')->willReturn('/index.php/apps/chorus/oauth/authorize?client_id=desk');
		$config = $this->createMock(OAuthConfig::class);
		$config->method('isEnabled')->willReturnCallback(fn (): bool => $this->enabled);
		$config->method('isRegistrationEnabled')->willReturnCallback(fn (): bool => $this->registrationOn);
		$urls = $this->createMock(OAuthUrls::class);
		$urls->method('issuer')->willReturn(self::ISSUER);
		$urls->method('resource')->willReturn(self::RESOURCE);
		$urls->method('isResource')->willReturnCallback(static fn (string $url): bool => $url === self::RESOURCE);
		$urls->method('resourceMetadata')->willReturn(self::ISSUER . '/.well-known/oauth-protected-resource');
		$urls->method('authorization')->willReturn(self::ISSUER . '/oauth/authorize');
		$urls->method('token')->willReturn(self::ISSUER . '/oauth/token');
		$urls->method('registration')->willReturn(self::ISSUER . '/oauth/register');
		$urls->method('login')->willReturnCallback(static fn (string $uri): string => '/index.php/login?redirect_url=' . urlencode($uri));
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturnCallback(fn (): ?IUser => $this->user);
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isEnabledForUser')->willReturnCallback(fn (): bool => $this->hasChorus);
		$session = $this->createMock(ISession::class);
		$session->method('get')->willReturnCallback(fn (string $key) => $this->session[$key] ?? null);
		$session->method('set')->willReturnCallback(function (string $key, $value): void {
			$this->session[$key] = $value;
		});
		$session->method('remove')->willReturnCallback(function (string $key): void {
			unset($this->session[$key]);
		});
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(1796000000);
		$random = $this->createMock(ISecureRandom::class);
		$random->method('generate')->willReturnCallback(fn (int $length): string => str_pad('r' . (++$this->counter), $length, 'x'));

		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('get')->willReturnCallback(function (string $uid): ?IUser {
			$user = $this->createMock(IUser::class);
			$user->method('isEnabled')->willReturn($this->aliceEnabled);
			return $uid === 'alice' ? $user : null;
		});
		// UserSignInGuardTest covers what counts as the user's own sign-in.
		$guard = $this->createMock(UserSignInGuard::class);
		$guard->method('isUserSignIn')->willReturnCallback(fn (): bool => $this->user !== null && !isset($this->session['app_password']));
		return new AuthorizationServerController(
			$request,
			$this->resolver($urls, $time),
			new ClientRegistration($this->store, $time, $random),
			new TokenService($this->store, $time, $random, $userManager),
			$config,
			$urls,
			$userSession,
			$appManager,
			$session,
			$guard,
			$random,
		);
	}

	/** A resolver whose HTTP client serves the Desk metadata document at self::DOCUMENT. */
	private function resolver(OAuthUrls $urls, ITimeFactory $time): ClientResolver {
		$http = $this->createMock(IClient::class);
		$http->method('get')->willReturnCallback(function (): IResponse {
			$this->fetches++;
			$stream = fopen('php://memory', 'r+');
			fwrite($stream, (string)json_encode(['client_id' => self::DOCUMENT, 'client_name' => 'Desk', 'redirect_uris' => [self::CALLBACK]], JSON_UNESCAPED_SLASHES));
			rewind($stream);
			$response = $this->createMock(IResponse::class);
			$response->method('getStatusCode')->willReturn(200);
			$response->method('getBody')->willReturn($stream);
			return $response;
		});
		$service = $this->createMock(IClientService::class);
		$service->method('newClient')->willReturn($http);
		$hosts = $this->createMock(IRemoteHostValidator::class);
		$hosts->method('isValid')->willReturn(true);
		return new ClientResolver($this->store, $service, $hosts, $this->createMock(ILimiter::class), $urls, $time);
	}

	/** @return array<string, mixed> */
	private function json(Response $response, int $status = Http::STATUS_OK): array {
		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame($status, $response->getStatus());
		return $response->getData();
	}

	/** @return array<string, mixed> */
	private static function authorizeParams(array $override = []): array {
		return array_merge([
			'response_type' => 'code', 'client_id' => 'desk', 'redirect_uri' => self::CALLBACK,
			'code_challenge' => self::CHALLENGE, 'code_challenge_method' => 'S256', 'state' => 'xyz', 'resource' => self::RESOURCE,
		], $override);
	}

	/** @return array<string, string> the query of a redirect to the client */
	private function clientRedirect(Response $response): array {
		$this->assertInstanceOf(RedirectResponse::class, $response);
		$this->assertStringStartsWith(self::CALLBACK . '?', $response->getRedirectURL());
		parse_str((string)parse_url($response->getRedirectURL(), PHP_URL_QUERY), $query);
		return $query;
	}

	/** Shows the consent page and returns its nonce. */
	private function consentNonce(string $clientId = 'desk'): string {
		$this->params = self::authorizeParams(['client_id' => $clientId]);
		$page = $this->controller()->authorize();
		$this->assertInstanceOf(TemplateResponse::class, $page);
		return $page->getParams()['nonce'];
	}

	/** @return array<string, mixed> the token response */
	private function approveAndExchange(string $clientId = 'desk'): array {
		$this->params = ['nonce' => $this->consentNonce($clientId), 'decision' => 'allow', 'level' => 'read'];
		$code = $this->clientRedirect($this->controller()->consent())['code'];
		$this->params = ['grant_type' => 'authorization_code', 'code' => $code, 'client_id' => $clientId, 'redirect_uri' => self::CALLBACK, 'code_verifier' => self::VERIFIER];
		return $this->json($this->controller()->token());
	}

	/** @return iterable<string, array{string}> */
	public static function routes(): iterable {
		foreach (['protectedResource', 'metadata', 'register', 'authorize', 'consent', 'token'] as $method) {
			yield $method => [$method];
		}
	}

	#[DataProvider('routes')]
	public function testEveryRouteIs404WhileOAuthIsOff(string $method): void {
		$this->enabled = false;
		$controller = $this->controller();
		$response = PhpInputStream::withBody('{}', static fn (): Response => $controller->$method());
		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}

	public function testProtectedResourceMetadata(): void {
		$this->assertSame([
			'resource' => self::RESOURCE,
			'authorization_servers' => [self::ISSUER],
			'scopes_supported' => ['mcp'],
			'bearer_methods_supported' => ['header'],
			'resource_name' => 'Chorus',
		], $this->json($this->controller()->protectedResource()));
	}

	public function testAuthorizationServerMetadata(): void {
		$this->assertSame([
			'issuer' => self::ISSUER,
			'authorization_endpoint' => self::ISSUER . '/oauth/authorize',
			'token_endpoint' => self::ISSUER . '/oauth/token',
			'registration_endpoint' => self::ISSUER . '/oauth/register',
			'response_types_supported' => ['code'],
			'grant_types_supported' => ['authorization_code', 'refresh_token'],
			'code_challenge_methods_supported' => ['S256'],
			'token_endpoint_auth_methods_supported' => ['none'],
			'scopes_supported' => ['mcp'],
			'authorization_response_iss_parameter_supported' => true,
			'client_id_metadata_document_supported' => true,
		], $this->json($this->controller()->metadata()));
	}

	public function testRegistrationOff(): void {
		$this->registrationOn = false;
		$controller = $this->controller();

		$response = PhpInputStream::withBody('{"redirect_uris":["http://127.0.0.1:1/cb"]}', static fn (): Response => $controller->register());
		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertArrayNotHasKey('registration_endpoint', $this->json($controller->metadata()));
		$this->assertTrue($this->json($controller->metadata())['client_id_metadata_document_supported']);

		// A client registered before still signs in and refreshes.
		$tokens = $this->approveAndExchange();
		$this->params = ['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'], 'client_id' => 'desk'];
		$this->assertArrayHasKey('access_token', $this->json($this->controller()->token()));
	}

	public function testSignInWithAMetadataDocument(): void {
		$this->params = self::authorizeParams(['client_id' => self::DOCUMENT]);
		$page = $this->controller()->authorize();
		$this->assertInstanceOf(TemplateResponse::class, $page);
		$this->assertSame(['Desk', '127.0.0.1', 'app.example', true], [$page->getParams()['client'], $page->getParams()['host'], $page->getParams()['clientHost'], $page->getParams()['loopbackOnly']]);

		$this->params = ['nonce' => $page->getParams()['nonce'], 'decision' => 'allow', 'level' => 'read'];
		$code = $this->clientRedirect($this->controller()->consent())['code'];
		$this->params = ['grant_type' => 'authorization_code', 'code' => $code, 'client_id' => self::DOCUMENT, 'redirect_uri' => self::CALLBACK, 'code_verifier' => self::VERIFIER];
		$tokens = $this->json($this->controller()->token());
		$this->params = ['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'], 'client_id' => self::DOCUMENT];
		$this->assertArrayHasKey('access_token', $this->json($this->controller()->token()));

		// Fetched once, by the authorization request: never by the approval or the token endpoint.
		$this->assertSame(1, $this->fetches);
		$this->assertSame(hash('sha256', self::DOCUMENT), array_values($this->store->tokens)[0]->clientId ?? null);
	}

	public function testUnknownDocumentClientAtTheTokenEndpoint(): void {
		$this->params = ['grant_type' => 'authorization_code', 'code' => 'nope', 'client_id' => 'https://never.example/client.json', 'redirect_uri' => self::CALLBACK, 'code_verifier' => self::VERIFIER];
		$this->assertSame('invalid_client', $this->json($this->controller()->token(), Http::STATUS_BAD_REQUEST)['error']);

		// The stored id of a document client is not a client_id.
		$this->approveAndExchange(self::DOCUMENT);
		$this->params = ['grant_type' => 'refresh_token', 'refresh_token' => 'nope', 'client_id' => hash('sha256', self::DOCUMENT)];
		$this->assertSame('invalid_client', $this->json($this->controller()->token(), Http::STATUS_BAD_REQUEST)['error']);
		$this->assertSame(1, $this->fetches);
	}

	public function testConsentPageForAWebClient(): void {
		$this->store->addClient(new Client('web', 'Web', ['https://app.example/cb', self::CALLBACK], 1796000000));
		$this->params = self::authorizeParams(['client_id' => 'web', 'redirect_uri' => self::CALLBACK]);
		$page = $this->controller()->authorize();
		$this->assertInstanceOf(TemplateResponse::class, $page);
		$this->assertFalse($page->getParams()['loopbackOnly']);
	}

	public function testRegister(): void {
		$controller = $this->controller();
		$response = PhpInputStream::withBody('{"client_name":"Desk 2","redirect_uris":["http://127.0.0.1:1/cb"]}', static fn (): Response => $controller->register());
		$data = $this->json($response, Http::STATUS_CREATED);
		$this->assertSame(['Desk 2', ['http://127.0.0.1:1/cb'], 'none'], [$data['client_name'], $data['redirect_uris'], $data['token_endpoint_auth_method']]);
		$this->assertNotNull($this->store->findClient($data['client_id']));
	}

	public function testRegisterRefusals(): void {
		$controller = $this->controller();
		$bad = PhpInputStream::withBody('{"redirect_uris":["http://example.com/cb"]}', static fn (): Response => $controller->register());
		$this->assertSame('invalid_redirect_uri', $this->json($bad, Http::STATUS_BAD_REQUEST)['error']);
		$notJson = PhpInputStream::withBody('nope', static fn (): Response => $controller->register());
		$this->assertSame('invalid_client_metadata', $this->json($notJson, Http::STATUS_BAD_REQUEST)['error']);
	}

	private function assertAppPasswordRefused(Response $page): void {
		$this->assertInstanceOf(TemplateResponse::class, $page);
		$this->assertSame(['oauth/error', Http::STATUS_BAD_REQUEST], [$page->getTemplateName(), $page->getStatus()]);
		$this->assertStringContainsString('app password', $page->getParams()['message']);
		$this->assertSame(['app_password' => 'secret'], $this->session, 'no approval is left waiting');
		$this->assertSame([], $this->store->codes);
	}

	/**
	 * spec: oauth, "Only the user approves a client": an app password gets no consent page and no nonce, even when
	 * the session held one, and its metadata document is not fetched.
	 */
	public function testAnAppPasswordGetsNoConsentPage(): void {
		$this->consentNonce();
		$this->session['app_password'] = 'secret';
		foreach (['desk', self::DOCUMENT] as $clientId) {
			$this->params = self::authorizeParams(['client_id' => $clientId]);
			$this->assertAppPasswordRefused($this->controller()->authorize());
		}
		$this->assertNull($this->store->findClient(ClientResolver::storedId(self::DOCUMENT)));
	}

	/**
	 * spec: oauth, "Only the user approves a client": refused with a valid nonce too, whatever the decision.
	 */
	public function testAnAppPasswordApprovesNothing(): void {
		foreach (['allow', 'deny'] as $decision) {
			unset($this->session['app_password']);
			$nonce = $this->consentNonce();
			$this->session['app_password'] = 'secret';
			$this->params = ['nonce' => $nonce, 'decision' => $decision, 'level' => 'read'];
			$this->assertAppPasswordRefused($this->controller()->consent());
		}
	}

	public function testNotSignedInGoesToTheLogin(): void {
		$this->user = null;
		$this->params = self::authorizeParams();
		$response = $this->controller()->authorize();
		$this->assertInstanceOf(RedirectResponse::class, $response);
		$this->assertSame('/index.php/login?redirect_url=' . urlencode('/index.php/apps/chorus/oauth/authorize?client_id=desk'), $response->getRedirectURL());
	}

	public function testConsentPage(): void {
		$this->params = self::authorizeParams();
		$page = $this->controller()->authorize();

		$this->assertInstanceOf(TemplateResponse::class, $page);
		$this->assertSame('oauth/consent', $page->getTemplateName());
		$this->assertSame('guest', $page->getRenderAs());
		$this->assertSame(['Desk', '127.0.0.1', 'Alice', null, true], [$page->getParams()['client'], $page->getParams()['host'], $page->getParams()['user'], $page->getParams()['clientHost'], $page->getParams()['loopbackOnly']]);
		$this->assertStringContainsString("form-action 'self' http://127.0.0.1:33418", $page->getContentSecurityPolicy()->buildPolicy());
	}

	public function testUnknownRedirectUriShowsAPage(): void {
		$this->params = self::authorizeParams(['redirect_uri' => 'http://127.0.0.1:33418/other']);
		$page = $this->controller()->authorize();
		$this->assertInstanceOf(TemplateResponse::class, $page);
		$this->assertSame(['oauth/error', Http::STATUS_BAD_REQUEST], [$page->getTemplateName(), $page->getStatus()]);
	}

	public function testNoPkceRedirectsWithAnError(): void {
		$this->params = self::authorizeParams(['code_challenge' => null]);
		$query = $this->clientRedirect($this->controller()->authorize());
		$this->assertSame(['invalid_request', 'xyz', self::ISSUER], [$query['error'], $query['state'], $query['iss']]);
	}

	public function testUserWithoutChorusIsDenied(): void {
		$this->hasChorus = false;
		$this->params = self::authorizeParams();
		$this->assertSame('access_denied', $this->clientRedirect($this->controller()->authorize())['error']);
	}

	public function testApprove(): void {
		$this->params = ['nonce' => $this->consentNonce(), 'decision' => 'allow', 'level' => 'read'];
		$query = $this->clientRedirect($this->controller()->consent());

		$this->assertSame(['xyz', self::ISSUER], [$query['state'], $query['iss']]);
		$this->assertCount(1, $this->store->codes);
		$this->assertArrayHasKey(hash('sha256', $query['code']), $this->store->codes);
		$this->assertSame([], $this->session, 'the nonce is single-use');
	}

	/**
	 * spec: oauth, "Cap on a client".
	 */
	public function testTheChosenLevelCapsTheCodeAndItsTokens(): void {
		foreach (['read', 'write', 'delete'] as $level) {
			$this->store->tokens = [];
			$this->params = ['nonce' => $this->consentNonce(), 'decision' => 'allow', 'level' => $level];
			$code = $this->clientRedirect($this->controller()->consent())['code'];
			$this->assertSame($level, $this->store->codes[hash('sha256', $code)]->maxLevel?->value);

			$this->params = ['grant_type' => 'authorization_code', 'code' => $code, 'client_id' => 'desk', 'redirect_uri' => self::CALLBACK, 'code_verifier' => self::VERIFIER];
			$this->json($this->controller()->token());
			$this->assertCount(2, $this->store->tokens);
			foreach ($this->store->tokens as $token) {
				$this->assertSame($level, $token->maxLevel?->value);
			}
		}
	}

	/** @return iterable<string, array{array<string, mixed>}> */
	public static function badLevels(): iterable {
		yield 'missing' => [[]];
		yield 'empty' => [['level' => '']];
		yield 'none' => [['level' => 'none']];
		yield 'unknown' => [['level' => 'admin']];
		yield 'other case' => [['level' => 'Delete']];
		yield 'a list' => [['level' => ['delete']]];
	}

	/**
	 * @param array<string, mixed> $level
	 */
	#[DataProvider('badLevels')]
	public function testAnApprovalWithoutAValidLevelIssuesNoCode(array $level): void {
		$this->params = ['nonce' => $this->consentNonce(), 'decision' => 'allow'] + $level;
		$page = $this->controller()->consent();
		$this->assertInstanceOf(TemplateResponse::class, $page);
		$this->assertSame(Http::STATUS_BAD_REQUEST, $page->getStatus());
		$this->assertSame([], $this->store->codes);
		$this->assertSame([], $this->session);
	}

	public function testDeny(): void {
		$this->params = ['nonce' => $this->consentNonce(), 'decision' => 'deny'];
		$query = $this->clientRedirect($this->controller()->consent());
		$this->assertSame(['access_denied', 'xyz'], [$query['error'], $query['state']]);
		$this->assertSame([], $this->store->codes);
	}

	public function testApprovalNeedsTheNonceOfThisSession(): void {
		$this->consentNonce();
		$this->params = ['nonce' => 'forged', 'decision' => 'allow', 'level' => 'read'];
		$page = $this->controller()->consent();
		$this->assertInstanceOf(TemplateResponse::class, $page);
		$this->assertSame(Http::STATUS_BAD_REQUEST, $page->getStatus());
		$this->assertSame([], $this->store->codes);
	}

	public function testTokenRequestAndRefresh(): void {
		$tokens = $this->approveAndExchange();
		$this->assertSame(['Bearer', 3600, 'mcp'], [$tokens['token_type'], $tokens['expires_in'], $tokens['scope']]);

		$this->params = ['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'], 'client_id' => 'desk'];
		$response = $this->controller()->token();
		$this->assertNotSame($tokens['access_token'], $this->json($response)['access_token']);
		$headers = (new \ReflectionProperty(Response::class, 'headers'))->getValue($response);
		$this->assertSame('no-store', $headers['Cache-Control']);
	}

	public function testNoTokensForADisabledUser(): void {
		$tokens = $this->approveAndExchange();
		$this->aliceEnabled = false;

		$this->params = ['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'], 'client_id' => 'desk'];
		$response = $this->controller()->token();
		$this->assertSame('invalid_grant', $this->json($response, Http::STATUS_BAD_REQUEST)['error']);
		$this->assertSame([], $this->store->tokens);
	}

	public function testTokenErrors(): void {
		$this->params = ['grant_type' => 'authorization_code', 'code' => 'nope', 'client_id' => 'desk', 'redirect_uri' => self::CALLBACK, 'code_verifier' => self::VERIFIER];
		$response = $this->controller()->token();
		$this->assertSame('invalid_grant', $this->json($response, Http::STATUS_BAD_REQUEST)['error']);
		$this->assertFalse($response->isThrottled());

		$this->params = ['grant_type' => 'password'];
		$this->assertSame('unsupported_grant_type', $this->json($this->controller()->token(), Http::STATUS_BAD_REQUEST)['error']);

		$this->params = ['grant_type' => 'authorization_code', 'client_id' => 'desk'];
		$this->assertSame('invalid_request', $this->json($this->controller()->token(), Http::STATUS_BAD_REQUEST)['error']);
	}
}
