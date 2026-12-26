<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Controller;

use OCA\Chorus\AppClients\AppClients;
use OCA\Chorus\Controller\McpController;
use OCA\Chorus\Mcp\Caller;
use OCA\Chorus\Mcp\McpServer;
use OCA\Chorus\Mcp\SignIn;
use OCA\Chorus\OAuth\OAuthConfig;
use OCA\Chorus\OAuth\OAuthUrls;
use OCA\Chorus\OAuth\Token;
use OCA\Chorus\OAuth\TokenService;
use OCA\Chorus\Tools\ToolRegistry;
use OCP\App\IAppManager;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use OCP\ISession;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\Security\ITrustedDomainHelper;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Checks the HTTP behaviour of the MCP endpoint in openspec/specs/mcp-endpoint/spec.md.
 *
 * Nextcloud's middleware does not run here; scripts/smoke.sh covers the endpoint behind it.
 */
class McpControllerTest extends TestCase {
	private ToolRegistry&MockObject $tools;
	private ITrustedDomainHelper&MockObject $trustedDomainHelper;
	/** @var array<string, string> request headers; a missing header reads as '' as in Nextcloud */
	private array $headers = [];
	/** What SignIn answers: a user, or the response that refuses the request. */
	private ?Response $refusal = null;
	/** How often the controller ended the sign-in. */
	private int $ended = 0;

	protected function setUp(): void {
		$this->tools = $this->createMock(ToolRegistry::class);
		$this->trustedDomainHelper = $this->createMock(ITrustedDomainHelper::class);
		$this->trustedDomainHelper->method('isTrustedUrl')
			->willReturnCallback(static fn (string $url): bool => $url === 'https://cloud.example');
	}

	private function controller(?SignIn $signIn = null): McpController {
		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')
			->willReturnCallback(fn (string $name): string => $this->headers[$name] ?? '');
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getAppVersion')->willReturn('0.1.0');
		if ($signIn === null) {
			$signIn = $this->createMock(SignIn::class);
			$signIn->method('signIn')->willReturnCallback(fn (): IUser|Response => $this->refusal ?? $this->createMock(IUser::class));
			$signIn->method('end')->willReturnCallback(function (): void {
				$this->ended++;
			});
		}

		return new McpController(
			$request,
			new McpServer($this->tools, $appManager),
			$signIn,
			$this->trustedDomainHelper,
		);
	}

	private function post(string $body, ?SignIn $signIn = null): Response {
		$controller = $this->controller($signIn);
		return PhpInputStream::withBody($body, static fn (): Response => $controller->handle());
	}

	/** @return array<string, mixed> */
	private function jsonBody(Response $response): array {
		$this->assertInstanceOf(JSONResponse::class, $response);
		$data = $response->getData();
		$this->assertIsArray($data);
		return $data;
	}

	/** @return array<string, mixed> */
	private function headersOf(Response $response): array {
		// Response::getHeaders() needs a running Nextcloud, so read the headers this response set.
		return (new \ReflectionProperty(Response::class, 'headers'))->getValue($response);
	}

	// Requirement: Endpoint address and capabilities

	public function testServesPostGetAndDeleteAtMcp(): void {
		$routes = [];
		foreach (['handle', 'stream', 'endSession'] as $method) {
			$attributes = (new \ReflectionMethod(McpController::class, $method))->getAttributes(FrontpageRoute::class);
			$this->assertCount(1, $attributes);
			$arguments = $attributes[0]->getArguments();
			$routes[$method] = [$arguments['verb'], $arguments['url']];
		}

		$this->assertSame([
			'handle' => ['POST', '/mcp'],
			'stream' => ['GET', '/mcp'],
			'endSession' => ['DELETE', '/mcp'],
		], $routes);
	}

	public function testEveryMcpRouteIsRateLimitedForUsersAndAnonymousRequests(): void {
		// A Chorus access token signs in inside the controller, after Nextcloud's rate-limit
		// middleware, so its requests count against the anonymous limit.
		foreach (['handle', 'stream', 'endSession'] as $method) {
			$reflection = new \ReflectionMethod(McpController::class, $method);
			foreach ([UserRateLimit::class, AnonRateLimit::class] as $limit) {
				$attributes = $reflection->getAttributes($limit);
				$this->assertCount(1, $attributes, $method . ' must carry ' . $limit);
				$this->assertSame(['limit' => 600, 'period' => 60], $attributes[0]->getArguments(), $method);
			}
		}
	}

	// Requirement: Signed-in users only (SignInTest covers the decision itself)

	public function testThePostRouteIsAPublicPageThatSignsInItself(): void {
		$this->assertCount(1, (new \ReflectionMethod(McpController::class, 'handle'))->getAttributes(PublicPage::class));
	}

	public function testARefusedSignInIsTheResponse(): void {
		$this->refusal = new JSONResponse(['message' => 'Current user is not logged in'], Http::STATUS_UNAUTHORIZED);
		$this->headers['Origin'] = 'https://evil.example';
		$this->tools->expects($this->never())->method('listTools');

		$this->assertSame($this->refusal, $this->post('{"jsonrpc":"2.0","id":1,"method":"tools/list"}'));
	}

	public function testEveryRequestEndsTheSignIn(): void {
		$this->post('{"jsonrpc":"2.0","id":1,"method":"ping"}');
		$this->post('not json');
		$this->headers['Origin'] = 'https://evil.example';
		$this->post('{"jsonrpc":"2.0","id":1,"method":"ping"}');

		$this->assertSame(3, $this->ended);
	}

	public function testTheSignInEndsEvenWhenAToolThrows(): void {
		$this->tools->method('callTool')->willThrowException(new \RuntimeException('boom'));
		try {
			$this->post('{"jsonrpc":"2.0","id":1,"method":"tools/call","params":{"name":"files_read","arguments":{}}}');
		} catch (\RuntimeException) {
		}
		$this->assertSame(1, $this->ended);
	}

	/**
	 * A real SignIn whose only valid token is `good`, for alice; $session is the request's session.
	 *
	 * @param array<string, mixed> $session
	 */
	private function tokenSignIn(array &$session): SignIn {
		$alice = $this->createMock(IUser::class);
		$alice->method('getUID')->willReturn('alice');
		$alice->method('isEnabled')->willReturn(true);
		$userSession = $this->createMock(IUserSession::class);
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(static fn (string $uid): ?IUser => $uid === 'alice' ? $alice : null);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isEnabledForUser')->willReturn(true);
		$config = $this->createMock(OAuthConfig::class);
		$config->method('isEnabled')->willReturn(true);
		$tokens = $this->createMock(TokenService::class);
		$tokens->method('accessToken')->willReturnCallback(static fn (string $token): ?Token => $token === 'good' ? new Token('hash', Token::ACCESS, 'g1', 'desk', 'alice', 1) : null);
		$phpSession = $this->createMock(ISession::class);
		$phpSession->method('set')->willReturnCallback(function (string $key, $value) use (&$session): void {
			$session[$key] = $value;
		});
		$phpSession->method('remove')->willReturnCallback(function (string $key) use (&$session): void {
			unset($session[$key]);
		});
		return new SignIn($userSession, $users, $apps, $config, $tokens, $this->createMock(OAuthUrls::class), $phpSession, new Caller(), $this->createMock(AppClients::class));
	}

	public function testARefusedTokenLeavesNoUserInTheSession(): void {
		$session = [];
		$this->headers['Authorization'] = 'Bearer nope';

		$response = $this->post('{"jsonrpc":"2.0","id":1,"method":"ping"}', $this->tokenSignIn($session));

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame([], $session);
	}

	public function testAFailingTokenRequestLeavesNoUserInTheSession(): void {
		$session = [];
		$this->headers['Authorization'] = 'Bearer good';
		$this->tools->method('callTool')->willReturnCallback(function () use (&$session): never {
			// The tool runs while the token's user is in the session.
			$this->assertSame(['user_id' => 'alice'], $session);
			throw new \RuntimeException('boom');
		});

		try {
			$this->post('{"jsonrpc":"2.0","id":1,"method":"tools/call","params":{"name":"files_read","arguments":{}}}', $this->tokenSignIn($session));
			$this->fail('the tool did not throw');
		} catch (\RuntimeException $e) {
			$this->assertSame('boom', $e->getMessage());
		}
		$this->assertSame([], $session);
	}

	public function testAJsonRpcRequestGetsAJsonResponse(): void {
		$response = $this->post('{"jsonrpc":"2.0","id":0,"method":"ping"}');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('{"jsonrpc":"2.0","id":0,"result":{}}', $response->render());
	}

	// Requirement: Origin check

	public function testUntrustedOriginIs403(): void {
		$this->headers['Origin'] = 'https://evil.example';
		$this->tools->expects($this->never())->method('listTools');

		$response = $this->post('{"jsonrpc":"2.0","id":1,"method":"tools/list"}');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame(
			['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32600, 'message' => 'Origin not allowed']],
			$this->jsonBody($response),
		);
	}

	public function testTrustedOriginPasses(): void {
		$this->headers['Origin'] = 'https://cloud.example';

		$response = $this->post('{"jsonrpc":"2.0","id":1,"method":"ping"}');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}

	public function testMissingOriginPasses(): void {
		$this->trustedDomainHelper->expects($this->never())->method('isTrustedUrl');

		$response = $this->post('{"jsonrpc":"2.0","id":1,"method":"ping"}');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}

	// Requirement: MCP-Protocol-Version header

	public function testUnsupportedProtocolVersionHeaderIs400(): void {
		$this->headers['MCP-Protocol-Version'] = '2024-11-05';
		$this->tools->expects($this->never())->method('listTools');

		$response = $this->post('{"jsonrpc":"2.0","id":1,"method":"tools/list"}');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$body = $this->jsonBody($response);
		$this->assertSame(-32600, $body['error']['code']);
		$this->assertSame('Unsupported MCP-Protocol-Version: 2024-11-05', $body['error']['message']);
	}

	public function testSupportedProtocolVersionHeaderPasses(): void {
		$this->headers['MCP-Protocol-Version'] = McpServer::SUPPORTED_PROTOCOL_VERSIONS[0];

		$response = $this->post('{"jsonrpc":"2.0","id":1,"method":"ping"}');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}

	// Requirement: Malformed JSON

	public function testBodyThatIsNotJsonIs400ParseError(): void {
		$response = $this->post('{not json');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(
			['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32700, 'message' => 'Parse error']],
			$this->jsonBody($response),
		);
	}

	public function testBodyNestedDeeperThan64LevelsIs400ParseError(): void {
		$response = $this->post(str_repeat('[', 65) . str_repeat(']', 65));

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(-32700, $this->jsonBody($response)['error']['code']);
	}

	// Requirement: Request size

	private const MAX_BODY = 8388608;

	public function testBodyOver8MiBIs413(): void {
		$this->tools->expects($this->never())->method('listTools');
		$request = '{"jsonrpc":"2.0","id":1,"method":"tools/list"}';
		// Valid JSON once parsed, so only the size can refuse it.
		$body = str_repeat(' ', self::MAX_BODY + 1 - strlen($request)) . $request;

		$response = $this->post($body);

		$this->assertSame(Http::STATUS_REQUEST_ENTITY_TOO_LARGE, $response->getStatus());
		$this->assertSame(
			['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32600, 'message' => 'Request too large']],
			$this->jsonBody($response),
		);
	}

	public function testBodyOfExactly8MiBIsServed(): void {
		$prefix = '{"jsonrpc":"2.0","id":0,"method":"ping","params":{"pad":"';
		$suffix = '"}}';
		$body = $prefix . str_repeat('a', self::MAX_BODY - strlen($prefix) - strlen($suffix)) . $suffix;
		$this->assertSame(self::MAX_BODY, strlen($body));

		$response = $this->post($body);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('{"jsonrpc":"2.0","id":0,"result":{}}', $response->render());
	}

	public function testAnOversizedBodyIsNotReadPastTheLimit(): void {
		$this->post(str_repeat('a', 2 * self::MAX_BODY));

		// PHP's stream layer reads in chunks of 8192 bytes, so it may fetch one chunk past the limit.
		$this->assertLessThanOrEqual(self::MAX_BODY + 1 + 8192, PhpInputStream::$bytesRead);
	}

	public function testARefusedSignInWinsOverTheSizeCheck(): void {
		$this->refusal = new JSONResponse(['message' => 'Current user is not logged in'], Http::STATUS_UNAUTHORIZED);

		$this->assertSame($this->refusal, $this->post(str_repeat('a', self::MAX_BODY + 1)));
	}

	public function testAnUntrustedOriginWinsOverTheSizeCheck(): void {
		$this->headers['Origin'] = 'https://evil.example';

		$this->assertSame(Http::STATUS_FORBIDDEN, $this->post(str_repeat('a', self::MAX_BODY + 1))->getStatus());
	}

	// Requirement: No GET stream and no session

	public function testGetIs405WithAllowPost(): void {
		$response = $this->controller()->stream();

		$this->assertSame(Http::STATUS_METHOD_NOT_ALLOWED, $response->getStatus());
		$this->assertSame('POST', $this->headersOf($response)['Allow'] ?? null);
	}

	public function testDeleteIs405WithAllowPost(): void {
		$response = $this->controller()->endSession();

		$this->assertSame(Http::STATUS_METHOD_NOT_ALLOWED, $response->getStatus());
		$this->assertSame('POST', $this->headersOf($response)['Allow'] ?? null);
	}

	// Requirement: Notifications and client responses

	public function testNotificationIs202WithNoBody(): void {
		$response = $this->post('{"jsonrpc": "2.0", "method": "notifications/initialized"}');

		$this->assertSame(Http::STATUS_ACCEPTED, $response->getStatus());
		$this->assertNotInstanceOf(JSONResponse::class, $response);
		$this->assertSame('', $response->render());
	}

	public function testClientResponseIs202WithNoBody(): void {
		$response = $this->post('{"jsonrpc": "2.0", "id": 5, "result": {}}');

		$this->assertSame(Http::STATUS_ACCEPTED, $response->getStatus());
		$this->assertNotInstanceOf(JSONResponse::class, $response);
		$this->assertSame('', $response->render());
	}
}
