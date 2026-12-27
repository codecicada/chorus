<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Mcp;

use OCA\Chorus\AppClients\AppClient;
use OCA\Chorus\AppClients\AppClients;
use OCA\Chorus\Grants\Level;
use OCA\Chorus\Mcp\Caller;
use OCA\Chorus\Mcp\SignIn;
use OCA\Chorus\OAuth\OAuthConfig;
use OCA\Chorus\OAuth\OAuthUrls;
use OCA\Chorus\OAuth\Token;
use OCA\Chorus\OAuth\TokenService;
use OCA\Chorus\Tests\Unit\AppClients\FakeAppClientStore;
use OCP\App\IAppManager;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Authentication\Exceptions\ExpiredTokenException;
use OCP\Authentication\Exceptions\InvalidTokenException;
use OCP\Authentication\Token\IProvider;
use OCP\Authentication\Token\IToken;
use OCP\IRequest;
use OCP\ISession;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * spec: mcp-endpoint, "Signed-in users only"; oauth, "Bearer token at the endpoint"; app-clients,
 * "Limit on an app password".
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
	private FakeAppClientStore $appClients;

	protected function setUp(): void {
		$this->alice = $this->user('alice', true);
		$this->caller = new Caller();
		$this->appClients = new FakeAppClientStore();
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

		$provider = $this->createMock(IProvider::class);
		$provider->method('getToken')->willReturnCallback(fn (string $secret): IToken => match ($secret) {
			'app-password' => $this->appPassword(1, 'alice'),
			'second-app-password' => $this->appPassword(2, 'alice'),
			'app-password-of-bob' => $this->appPassword(3, 'bob'),
			'expired-app-password' => throw new ExpiredTokenException($this->appPassword(4, 'alice')),
			default => throw new InvalidTokenException(),
		});
		$appClients = new AppClients($provider, $this->appClients, $this->createMock(ITimeFactory::class));

		$this->signIn = new SignIn($session, $users, $apps, $config, $tokens, $urls, $phpSession, $this->caller, $appClients);
		return $this->signIn->signIn($request);
	}

	private function appPassword(int $id, string $uid): IToken {
		$token = $this->createMock(IToken::class);
		$token->method('getId')->willReturn($id);
		$token->method('getUID')->willReturn($uid);
		$token->method('getName')->willReturn('Desk');
		$token->method('getType')->willReturn(IToken::PERMANENT_TOKEN);
		return $token;
	}

	private function limit(int $tokenId, Level $level): void {
		$this->appClients->clients[$tokenId] = new AppClient($tokenId, 'alice', 'Desk', 0, $level);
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

	public function testATokenAndAnAppPasswordWithoutACapAreNotCapped(): void {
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

	/**
	 * How a client can send app password 1, limited to read. PHP_AUTH_PW is what the web server or
	 * Nextcloud makes of a Basic header, whatever the case of its scheme.
	 *
	 * @return iterable<string, array{string, ?string, ?string}> header, PHP_AUTH_PW, the session's app password
	 */
	public static function limitedSignIns(): iterable {
		$basic = 'Basic ' . base64_encode('alice:app-password');
		yield 'Basic' => [$basic, 'app-password', 'app-password'];
		yield 'Bearer' => ['Bearer app-password', null, 'app-password'];
		yield 'Basic next to a browser session' => [$basic, 'app-password', null];
		yield 'Bearer next to a browser session' => ['Bearer app-password', null, null];
		yield 'lower-case bearer next to a browser session' => ['bearer app-password', null, null];
		yield 'Basic taken by the web server, next to a browser session' => ['', 'app-password', null];
		yield 'its session with a wrong password' => ['Basic ' . base64_encode('alice:nope'), 'nope', 'app-password'];
		yield 'its session with another app password' => ['Bearer second-app-password', null, 'app-password'];
		yield 'another session with it' => [$basic, 'app-password', 'second-app-password'];
		yield 'its session with a Chorus token without a cap' => ['Bearer ' . self::ALICES_TOKEN, null, 'app-password'];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('limitedSignIns')]
	public function testALimitedAppPasswordCapsTheCallerForTheRequestOnly(string $header, ?string $password, ?string $session): void {
		$this->limit(1, Level::Read);
		$this->sessionUser = $this->alice;
		$this->headers['Authorization'] = $header;
		$this->server = $password === null ? null : ['PHP_AUTH_USER' => 'alice', 'PHP_AUTH_PW' => $password];
		$this->session = $session === null ? [] : ['app_password' => $session];
		$this->assertSame($this->alice, $this->signIn());
		$this->assertSame(Level::Read, $this->caller->narrow(Level::Delete));

		$this->signIn->end();
		$this->assertSame(Level::Delete, $this->caller->narrow(Level::Delete));
	}

	public function testTheLowestLimitCountsWhicheverCredentialHoldsIt(): void {
		$this->sessionUser = $this->alice;
		$this->session = ['app_password' => 'app-password'];
		$this->headers['Authorization'] = 'Bearer ' . self::ALICES_TOKEN;
		foreach ([[Level::Read, Level::Write], [Level::Write, Level::Read]] as [$ofToken, $ofAppPassword]) {
			$this->maxLevel = $ofToken;
			$this->limit(1, $ofAppPassword);
			$this->signIn();
			$this->assertSame(Level::Read, $this->caller->narrow(Level::Delete));
		}
	}

	public function testALoginPasswordIsNoClientAndHasNoLimit(): void {
		$this->sessionUser = $this->alice;
		$this->headers['Authorization'] = 'Basic ' . base64_encode('alice:login password');
		$this->server = ['PHP_AUTH_USER' => 'alice', 'PHP_AUTH_PW' => 'login password'];
		$this->signIn();
		$this->assertSame(Level::Delete, $this->caller->narrow(Level::Delete));
		$this->assertSame([], $this->appClients->clients);
	}

	/** @return iterable<string, array{string, ?string}> the header's password, the session's app password */
	public static function appPasswordsThatDoNotSignTheUserIn(): iterable {
		yield 'of another user, in the header' => ['app-password-of-bob', null];
		yield 'of another user, in the session' => ['app-password', 'app-password-of-bob'];
		yield 'ended, in the header' => ['expired-app-password', null];
		yield 'ended since Nextcloud read the session' => ['app-password', 'rotated away'];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('appPasswordsThatDoNotSignTheUserIn')]
	public function testRefusesAnAppPasswordThatDoesNotSignTheUserIn(string $password, ?string $session): void {
		$this->sessionUser = $this->alice;
		$this->headers['Authorization'] = 'Basic ' . base64_encode('alice:' . $password);
		$this->server = ['PHP_AUTH_USER' => 'alice', 'PHP_AUTH_PW' => $password];
		$this->session = $session === null ? [] : ['app_password' => $session];
		$response = $this->signIn();
		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertArrayNotHasKey(3, $this->appClients->clients);
	}

	public function testADatabaseErrorDoesNotLiftTheLimit(): void {
		$this->limit(1, Level::Read);
		$this->appClients->failure = new \RuntimeException('database is gone');
		$this->sessionUser = $this->alice;
		$this->session = ['app_password' => 'app-password'];
		$this->headers['Authorization'] = 'Bearer app-password';
		$this->expectExceptionObject($this->appClients->failure);
		$this->signIn();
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
