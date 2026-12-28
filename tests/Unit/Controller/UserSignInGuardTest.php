<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Controller;

use OCA\Chorus\Controller\UserSignInGuard;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\AppFramework\OCSController;
use OCP\Authentication\Exceptions\InvalidTokenException;
use OCP\Authentication\Token\IProvider;
use OCP\Authentication\Token\IToken;
use OCP\IRequest;
use OCP\ISession;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Session\Exceptions\SessionNotAvailableException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * spec: oauth, "Only the user approves a client" and "Only the user changes OAuth clients and
 * settings"; grants, "Only the user changes grants".
 */
class UserSignInGuardTest extends TestCase {
	private const SESSION_ID = 'the-session-id';

	/**
	 * @param array<string, mixed> $session
	 * @param array{int, string}|null $token type and user of the token whose secret is the session id
	 */
	private function guard(array $session = [], ?array $token = null, ?string $userId = 'alice', bool $sessionAvailable = true, bool $basic = false, string $authorization = ''): UserSignInGuard {
		$request = $this->createMock(IServerRequest::class);
		$request->method('getHeader')->willReturnCallback(static fn (string $name): string => $name === 'Authorization' ? $authorization : '');
		$request->method('__isset')->willReturn(true);
		$request->method('__get')->willReturn($basic ? ['PHP_AUTH_USER' => 'alice'] : []);
		$phpSession = $this->createMock(ISession::class);
		$phpSession->method('exists')->willReturnCallback(static fn (string $key): bool => isset($session[$key]));
		if ($sessionAvailable) {
			$phpSession->method('getId')->willReturn(self::SESSION_ID);
		} else {
			$phpSession->method('getId')->willThrowException(new SessionNotAvailableException());
		}
		$user = null;
		if ($userId !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($userId);
		}
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);
		$tokens = $this->createMock(IProvider::class);
		$tokens->method('getToken')->willReturnCallback(function (string $id) use ($token): IToken {
			if ($token === null || $id !== self::SESSION_ID) {
				throw new InvalidTokenException();
			}
			$stored = $this->createMock(IToken::class);
			$stored->method('getType')->willReturn($token[0]);
			$stored->method('getUID')->willReturn($token[1]);
			return $stored;
		});
		return new UserSignInGuard($request, $phpSession, $userSession, $tokens);
	}

	public function testTheUsersOwnSignInPasses(): void {
		$login = $this->guard([], [IToken::TEMPORARY_TOKEN, 'alice']);
		$this->assertTrue($login->isUserSignIn(), 'a session of the login page or single sign-on');
		$login->requireUserSignIn();
		$login->requireUserToRead();
		$this->assertTrue($this->guard(['last-password-confirm' => 1], basic: true)->isUserSignIn(), 'the login password as Basic, which opens no session');
	}

	/** @return iterable<string, array{array<string, mixed>, array{int, string}|null, 2?: ?string, 3?: bool, 4?: bool}> */
	public static function programs(): iterable {
		yield 'an app password' => [['app_password' => 'secret'], null];
		yield 'an app password in the session of a login' => [['app_password' => 'secret', 'last-password-confirm' => 1], [IToken::TEMPORARY_TOKEN, 'alice']];
		yield 'a one-time login token, which leaves no mark' => [[], null];
		yield 'a one-time login token in a session with an old confirmation' => [['last-password-confirm' => 1], null];
		yield 'Basic that confirmed no password' => [[], null, 'alice', true, true];
		yield 'an app password as the session id' => [[], [IToken::PERMANENT_TOKEN, 'alice']];
		yield 'the session of another user, who confirmed a password' => [['last-password-confirm' => 1], [IToken::TEMPORARY_TOKEN, 'bob']];
		yield 'no session' => [[], [IToken::TEMPORARY_TOKEN, 'alice'], 'alice', false];
		yield 'nobody' => [['last-password-confirm' => 1], [IToken::TEMPORARY_TOKEN, 'alice'], null];
	}

	/**
	 * @param array<string, mixed> $session
	 * @param array{int, string}|null $token
	 */
	#[DataProvider('programs')]
	public function testEverythingElseIsRefused(array $session, ?array $token, ?string $userId = 'alice', bool $sessionAvailable = true, bool $basic = false): void {
		$guard = $this->guard($session, $token, $userId, $sessionAvailable, $basic);
		$this->assertFalse($guard->isUserSignIn());
		try {
			$guard->requireUserToRead();
			$this->fail('expected a 403');
		} catch (OCSForbiddenException $e) {
			$this->assertSame('App passwords and access tokens cannot read this list', $e->getMessage());
		}
		$this->expectException(OCSForbiddenException::class);
		$this->expectExceptionMessage('Password confirmation is required');
		$guard->requireUserSignIn();
	}

	/**
	 * A sign-in app that accepts its own Bearer tokens opens a login session for them, as for a browser.
	 */
	public function testABearerTokenIsRefusedWhateverSessionItOpened(): void {
		foreach (['Bearer token', 'bearer token', "Bearer\ttoken", ' Bearer token', 'Bearer'] as $header) {
			$guard = $this->guard(['last-password-confirm' => 1], [IToken::TEMPORARY_TOKEN, 'alice'], authorization: $header);
			$this->assertFalse($guard->isUserSignIn(), $header);
		}
		$proxy = $this->guard([], [IToken::TEMPORARY_TOKEN, 'alice'], authorization: 'Basic cHJveHk6c2VjcmV0');
		$this->assertTrue($proxy->isUserSignIn(), 'a browser behind a proxy with credentials of its own');
	}

	/**
	 * Every OCS route of Chorus that is not a GET, so that a new one cannot be forgotten.
	 *
	 * @return iterable<string, array{class-string<OCSController>, string}>
	 */
	public static function writeRoutes(): iterable {
		foreach (glob(__DIR__ . '/../../../lib/Controller/*.php') ?: [] as $file) {
			$class = 'OCA\\Chorus\\Controller\\' . basename($file, '.php');
			if (!is_subclass_of($class, OCSController::class)) {
				continue;
			}
			foreach ((new \ReflectionClass($class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
				foreach ($method->getAttributes(ApiRoute::class) as $route) {
					if ($route->newInstance()->getVerb() !== 'GET') {
						yield basename($file, '.php') . '::' . $method->getName() => [$class, $method->getName()];
					}
				}
			}
		}
	}

	/**
	 * @param class-string<OCSController> $class
	 */
	#[DataProvider('writeRoutes')]
	public function testEveryWriteApiAsksTheGuardFirst(string $class, string $method): void {
		$this->assertCount(1, (new \ReflectionMethod($class, $method))->getAttributes(PasswordConfirmationRequired::class), 'the guard comes on top of the password confirmation');
		$arguments = [];
		foreach ((new \ReflectionClass($class))->getConstructor()->getParameters() as $parameter) {
			$type = $parameter->getType()->getName();
			if ($type === UserSignInGuard::class) {
				$arguments[] = $this->guard(['app_password' => 'secret']);
				continue;
			}
			$service = $this->createMock($type);
			$service->expects($this->never())->method($this->anything());
			$arguments[] = $service;
		}
		$values = [];
		foreach ((new \ReflectionMethod($class, $method))->getParameters() as $parameter) {
			if (!$parameter->isOptional()) {
				$values[] = match ($parameter->getType()->getName()) {
					'bool' => true,
					'int' => 1,
					default => 'x',
				};
			}
		}
		$this->expectException(OCSForbiddenException::class);
		$this->expectExceptionMessage('Password confirmation is required');
		(new $class(...$arguments))->$method(...$values);
	}

	public function testTheWriteRoutesAreFound(): void {
		$this->assertGreaterThanOrEqual(6, count(iterator_to_array(self::writeRoutes())));
	}
}

/**
 * IRequest exposes the server variables as the magic property `server`; this lets a mock serve it.
 */
interface IServerRequest extends IRequest {
	public function __get(string $name): mixed;

	public function __isset(string $name): bool;
}
