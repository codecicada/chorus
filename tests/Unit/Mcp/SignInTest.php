<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Mcp;

use OCA\Chorus\Grants\Level;
use OCA\Chorus\Mcp\Caller;
use OCA\Chorus\Mcp\SignIn;
use OCA\Chorus\OAuth\OAuthConfig;
use OCA\Chorus\OAuth\OAuthUrls;
use OCA\Chorus\OAuth\Token;
use OCA\Chorus\OAuth\TokenService;
use OCP\App\IAppManager;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use OCP\ISession;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * spec: mcp-endpoint, "Signed-in users only"; oauth, "Bearer token at the endpoint".
 */
class SignInTest extends TestCase {
	private const METADATA = 'https://cloud.example/index.php/apps/chorus/.well-known/oauth-protected-resource';

	// Tokens of the form Chorus issues, 48 letters and digits.
	private const ALICES_TOKEN = 'AliceAliceAliceAliceAliceAliceAliceAliceAlice123';
	private const BOBS_TOKEN = 'BobBobBobBobBobBobBobBobBobBobBobBobBobBobBob123';
	private const DEAD_TOKEN = 'DeadDeadDeadDeadDeadDeadDeadDeadDeadDeadDead1234';

	private ?IUser $sessionUser = null;
	private ?IUser $volatile = null;
	private bool $oauth = true;
	private bool $hasChorus = true;
	/** @var array<string, string> */
	private array $headers = ['Accept' => 'application/json'];
	/** @var array<string, string>|null the request's server variables; null when the request does not expose them */
	private ?array $server = null;
	private IUser&MockObject $alice;
	/** @var array<string, mixed> the request's session */
	private array $session = [];
	private ?SignIn $signIn = null;
	private Caller $caller;
	private ?Level $maxLevel = null;

	protected function setUp(): void {
		$this->alice = $this->user('alice', true);
		$this->caller = new Caller();
	}

	private function user(string $uid, bool $enabled): IUser&MockObject {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$user->method('isEnabled')->willReturn($enabled);
		return $user;
	}

	private function signIn(): IUser|Response {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturnCallback(fn (): ?IUser => $this->volatile ?? $this->sessionUser);
		$session->method('setVolatileActiveUser')->willReturnCallback(function (?IUser $user): void {
			$this->volatile = $user;
		});
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(fn (string $uid): ?IUser => match ($uid) {
			'alice' => $this->alice,
			'bob' => $this->user('bob', false),
			default => null,
		});
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isEnabledForUser')->willReturnCallback(fn (): bool => $this->hasChorus);
		$config = $this->createMock(OAuthConfig::class);
		$config->method('isEnabled')->willReturnCallback(fn (): bool => $this->oauth);
		$tokens = $this->createMock(TokenService::class);
		$tokens->method('accessToken')->willReturnCallback(fn (string $t): ?Token => ($uid = ['good' => 'alice', self::ALICES_TOKEN => 'alice', self::BOBS_TOKEN => 'bob', 'disabled' => 'bob', 'gone' => 'carol'][$t] ?? null) === null ? null : new Token($t, Token::ACCESS, 'g1', 'desk', $uid, 1, false, $this->maxLevel));
		$urls = $this->createMock(OAuthUrls::class);
		$urls->method('resourceMetadata')->willReturn(self::METADATA);
		$urls->method('login')->willReturnCallback(static fn (string $uri): string => '/index.php/login?redirect_url=' . $uri);
		$request = $this->createMock(ServerVariablesRequest::class);
		$request->method('__isset')->willReturnCallback(fn (string $name): bool => $name === 'server' && $this->server !== null);
		$request->method('__get')->willReturnCallback(fn (string $name): mixed => $name === 'server' ? $this->server : null);
		$request->method('getHeader')->willReturnCallback(fn (string $name): string => $this->headers[$name] ?? '');
		$request->method('getRequestUri')->willReturn('/index.php/apps/chorus/mcp');

		$phpSession = $this->createMock(ISession::class);
		$phpSession->method('get')->willReturnCallback(fn (string $key) => $this->session[$key] ?? null);
		$phpSession->method('set')->willReturnCallback(function (string $key, $value): void {
			$this->session[$key] = $value;
		});
		$phpSession->method('remove')->willReturnCallback(function (string $key): void {
			unset($this->session[$key]);
		});

		$this->signIn = new SignIn($session, $users, $apps, $config, $tokens, $urls, $phpSession, $this->caller);
		return $this->signIn->signIn($request);
	}

	/** @return array<string, string> */
	private static function headersOf(Response $response): array {
		return (new \ReflectionProperty(Response::class, 'headers'))->getValue($response);
	}

	public function testNextcloudSignedInUserPasses(): void {
		$this->sessionUser = $this->alice;
		$this->headers['Authorization'] = 'Basic ' . base64_encode('alice:app-password');
		$this->assertSame($this->alice, $this->signIn());
	}

	public function testTheBasicSchemeIsCaseInsensitive(): void {
		$this->sessionUser = $this->alice;
		$this->headers['Authorization'] = 'basic ' . base64_encode('alice:app-password');
		$this->assertSame($this->alice, $this->signIn());
	}

	/**
	 * Some web servers take a Basic header for themselves and pass only PHP_AUTH_USER and
	 * PHP_AUTH_PW on, which is what Nextcloud's own Basic login reads.
	 */
	public function testBasicCredentialsTheServerTookFromTheHeaderPass(): void {
		$this->sessionUser = $this->alice;
		$this->server = ['PHP_AUTH_USER' => 'alice', 'PHP_AUTH_PW' => 'app-password'];
		$this->assertSame($this->alice, $this->signIn());
	}

	/**
	 * A browser sends its session cookie with any request, a cross-site one included, so a
	 * session without an Authorization header of its own is refused.
	 */
	public function testABrowserSessionAloneIsRefused(): void {
		$this->sessionUser = $this->alice;
		$this->server = ['REQUEST_METHOD' => 'POST'];
		$response = $this->signIn();
		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['message' => 'Current user is not logged in'], $response->getData());
		$this->assertSame('Bearer resource_metadata="' . self::METADATA . '"', self::headersOf($response)['WWW-Authenticate']);
	}

	public function testABrowserSessionAloneGoesToTheLoginWhenItAsksForHtml(): void {
		$this->sessionUser = $this->alice;
		$this->headers['Accept'] = 'text/html';
		$this->assertInstanceOf(RedirectResponse::class, $this->signIn());
	}

	/** @return iterable<string, array{string}> */
	public static function otherSchemes(): iterable {
		yield 'digest' => ['Digest username="alice"'];
		yield 'negotiate' => ['Negotiate abc'];
		yield 'scheme without credentials' => ['Basic'];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('otherSchemes')]
	public function testABrowserSessionWithAnotherSchemeIsRefused(string $header): void {
		$this->sessionUser = $this->alice;
		$this->headers['Authorization'] = $header;
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->signIn()->getStatus());
	}

	public function testBearerTokenSignsInItsUser(): void {
		$this->headers['Authorization'] = 'Bearer good';
		$this->assertSame($this->alice, $this->signIn());
		$this->assertSame($this->alice, $this->volatile);
	}

	public function testTheBearerSchemeIsCaseInsensitive(): void {
		$this->headers['Authorization'] = 'bearer good';
		$this->assertSame($this->alice, $this->signIn());
	}

	/**
	 * Some apps' services (Deck's) take the user from the session's user_id, as Nextcloud's own
	 * token login sets it. It is set for the request only: end() removes it again.
	 */
	public function testABearerSignInSetsTheSessionUserForTheRequestOnly(): void {
		$this->headers['Authorization'] = 'Bearer good';
		$this->signIn();
		$this->assertSame(['user_id' => 'alice'], $this->session);

		$this->signIn->end();
		$this->assertSame([], $this->session);
	}

	public function testANextcloudSignInLeavesTheSessionAlone(): void {
		$this->sessionUser = $this->alice;
		$this->headers['Authorization'] = 'Basic ' . base64_encode('alice:app-password');
		$this->session = ['user_id' => 'alice', 'other' => 1];
		$this->signIn();
		$this->signIn->end();
		$this->assertSame(['user_id' => 'alice', 'other' => 1], $this->session);
	}

	public function testARefusedTokenSetsNoSessionUser(): void {
		$this->headers['Authorization'] = 'Bearer nope';
		$this->signIn();
		$this->signIn->end();
		$this->assertSame([], $this->session);
	}

	/**
	 * spec: oauth, "Cap on a client".
	 */
	public function testABearerSignInCapsTheCallerForTheRequestOnly(): void {
		$this->maxLevel = Level::Read;
		$this->headers['Authorization'] = 'Bearer good';
		$this->signIn();
		$this->assertSame(Level::Read, $this->caller->narrow(Level::Delete));

		$this->signIn->end();
		$this->assertSame(Level::Delete, $this->caller->narrow(Level::Delete));
	}

	/**
	 * spec: tool-call-log, "Client".
	 */
	public function testTheCallerKnowsItsTokenForTheRequestOnly(): void {
		$this->headers['Authorization'] = 'Bearer good';
		$this->signIn();
		$this->assertSame('alice', $this->caller->token()?->userId);
		$this->signIn->end();
		$this->assertNull($this->caller->token());

		$this->sessionUser = $this->alice;
		$this->headers['Authorization'] = 'Basic ' . base64_encode('alice:app-password');
		$this->signIn();
		$this->assertNull($this->caller->token());
	}

	public function testATokenWithoutACapAndAnAppPasswordAreNotCapped(): void {
		$this->headers['Authorization'] = 'Bearer good';
		$this->signIn();
		$this->assertSame(Level::Delete, $this->caller->narrow(Level::Delete));

		$this->sessionUser = $this->alice;
		$this->headers['Authorization'] = 'Basic ' . base64_encode('alice:app-password');
		$this->signIn();
		$this->assertSame(Level::Delete, $this->caller->narrow(Level::Delete));
	}

	/**
	 * A client that also sends the user's session cookie is signed in by the session, not by its
	 * token. The token's cap still holds.
	 */
	public function testACapHoldsWhenTheRequestAlsoCarriesASession(): void {
		$this->maxLevel = Level::Read;
		$this->sessionUser = $this->alice;
		$this->headers['Authorization'] = 'Bearer ' . self::ALICES_TOKEN;
		$this->assertSame($this->alice, $this->signIn());
		$this->assertSame(Level::Read, $this->caller->narrow(Level::Delete));
	}

	/** @return iterable<string, array{string, bool}> token, whether OAuth is on */
	public static function tokensThatDoNotMatchTheSession(): iterable {
		yield 'expired, revoked or unknown' => [self::DEAD_TOKEN, true];
		yield 'of another user' => [self::BOBS_TOKEN, true];
		yield 'while OAuth is off' => [self::ALICES_TOKEN, false];
	}

	/**
	 * Without this, a capped client would get the user's full grants from the session as soon as
	 * its token ends.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('tokensThatDoNotMatchTheSession')]
	public function testASessionDoesNotStandInForAChorusToken(string $token, bool $oauth): void {
		$this->oauth = $oauth;
		$this->sessionUser = $this->alice;
		$this->session = ['user_id' => 'alice'];
		$this->headers['Authorization'] = 'Bearer ' . $token;
		$response = $this->signIn();
		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->signIn->end();
		$this->assertSame(['user_id' => 'alice'], $this->session);
	}

	/**
	 * Nextcloud itself accepts an app password as a Bearer token.
	 */
	public function testABearerThatNextcloudSignedInPasses(): void {
		$this->sessionUser = $this->alice;
		$this->headers['Authorization'] = 'Bearer aB3dE-fG4hJ-kL5mN-pQ6rS-tU7vW';
		$this->assertSame($this->alice, $this->signIn());
	}

	public function testASignInStartsWithoutTheCapOfAnEarlierOne(): void {
		$this->caller->signedIn(Level::Read);
		$this->sessionUser = $this->alice;
		$this->headers['Authorization'] = 'Basic ' . base64_encode('alice:app-password');
		$this->signIn();
		$this->assertSame(Level::Delete, $this->caller->narrow(Level::Delete));
	}

	public function testNoCredentials(): void {
		$response = $this->signIn();
		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['message' => 'Current user is not logged in'], $response->getData());
		$this->assertSame('Bearer resource_metadata="' . self::METADATA . '"', self::headersOf($response)['WWW-Authenticate']);
	}

	public function testNoChallengeWhileOAuthIsOff(): void {
		$this->oauth = false;
		$response = $this->signIn();
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertArrayNotHasKey('WWW-Authenticate', self::headersOf($response));
	}

	public function testBearerTokensAreRefusedWhileOAuthIsOff(): void {
		$this->oauth = false;
		$this->headers['Authorization'] = 'Bearer good';
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->signIn()->getStatus());
		$this->assertNull($this->volatile);
	}

	/** @return iterable<string, array{string}> */
	public static function badTokens(): iterable {
		yield 'unknown' => ['Bearer nope'];
		yield 'disabled user' => ['Bearer disabled'];
		yield 'deleted user' => ['Bearer gone'];
		yield 'empty' => ['Bearer '];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('badTokens')]
	public function testBadBearerTokenIsRefusedWithoutThrottling(string $header): void {
		$this->headers['Authorization'] = $header;
		$response = $this->signIn();
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertFalse($response->isThrottled());
		$this->assertSame('Bearer resource_metadata="' . self::METADATA . '", error="invalid_token"', self::headersOf($response)['WWW-Authenticate']);
		$this->assertNull($this->volatile);
	}

	public function testHtmlClientGoesToTheLogin(): void {
		$this->headers['Accept'] = 'text/html';
		$response = $this->signIn();
		$this->assertInstanceOf(RedirectResponse::class, $response);
		$this->assertSame('/index.php/login?redirect_url=/index.php/apps/chorus/mcp', $response->getRedirectURL());
	}

	public function testUserWithoutChorus(): void {
		$this->hasChorus = false;
		$this->sessionUser = $this->alice;
		$this->headers['Authorization'] = 'Basic ' . base64_encode('alice:app-password');
		$response = $this->signIn();
		$this->assertSame(Http::STATUS_PRECONDITION_FAILED, $response->getStatus());
		$this->assertSame(['message' => 'App is not enabled'], $response->getData());

		$this->sessionUser = null;
		$this->headers['Authorization'] = 'Bearer good';
		$this->assertSame(Http::STATUS_PRECONDITION_FAILED, $this->signIn()->getStatus());
	}
}

/**
 * IRequest exposes the server variables as the magic property `server`; this lets a mock serve it.
 */
interface ServerVariablesRequest extends IRequest {
	public function __isset(string $name): bool;

	public function __get(string $name): mixed;
}
